<?php

namespace App\Domain\Sales;

use App\Domain\Accounting\JournalService;
use App\Domain\Inventory\StockService;
use App\Domain\Purchasing\MeatPurchaseService;
use App\Domain\Purchasing\PackagedPurchaseService;
use App\Enums\BatchSourceType;
use App\Enums\DocumentStatus;
use App\Enums\PurchaseMode;
use App\Enums\SaleChannel;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\InvoiceRevision;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseRevision;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierLedgerEntry;
use App\Models\User;
use App\Policies\PurchasePolicy;
use App\Policies\SalePolicy;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class InvoiceCorrectionService
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
        private readonly RetailPosService $retailPosService,
        private readonly WholesaleSaleService $wholesaleSaleService,
        private readonly MeatPurchaseService $meatPurchaseService,
        private readonly PackagedPurchaseService $packagedPurchaseService,
    ) {}

    /**
     * Perform an auditable correction on a Sale (draft or confirmed).
     * Confirmed invoices are reversed atomically (restoring inventory, reversing financial & AR entries)
     * and replaced with a linked new revision so original invoices are never silently overwritten.
     *
     * @param  array<string, mixed>  $newPayload
     */
    public function correctSale(Sale $original, array $newPayload, string $reason, User $actor): Sale
    {
        app(SalePolicy::class)->assertCanCorrect($actor, $original);

        if (trim($reason) === '') {
            throw new \InvalidArgumentException('A reason is required to correct an invoice.');
        }

        return DB::transaction(function () use ($original, $newPayload, $reason, $actor): Sale {
            $lockedOriginal = Sale::query()
                ->with(['items.product', 'returns', 'paymentAllocations.payment', 'journalEntry.lines'])
                ->whereKey($original->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOriginal->returns()->exists()) {
                throw new \RuntimeException('Cannot directly correct an invoice that already has recorded returns. Issue a credit note or handle via return.');
            }

            // Check if standalone follow-up payments were allocated after invoice issue
            $issuePaymentAmt = (int) $lockedOriginal->payment_received_at_issue;
            $allocatedAmt = (int) $lockedOriginal->paymentAllocations()->sum('allocated_amount');
            if ($allocatedAmt > $issuePaymentAmt) {
                throw new \RuntimeException('Cannot correct this invoice because subsequent standalone customer debt payments have already been allocated to it.');
            }

            $beforeSnapshot = $this->snapshotSale($lockedOriginal);
            $nextRevision = (int) $lockedOriginal->revision_number + 1;

            if ($lockedOriginal->status === DocumentStatus::Confirmed) {
                // 1. Restore sold inventory back into stock (reversing the original sale deductions)
                foreach ($lockedOriginal->items as $item) {
                    if ($item->product && $item->product->track_inventory) {
                        $this->stockService->receiveStock(
                            branchId: $lockedOriginal->branch_id,
                            product: $item->product,
                            baseQuantity: (string) $item->base_quantity,
                            baseUnitCost: (string) $item->unit_cost_snapshot,
                            movementType: StockMovementType::Adjustment,
                            sourceType: BatchSourceType::Adjustment,
                            sourceId: $lockedOriginal->id,
                            batchNumber: "CORR-{$lockedOriginal->invoice_number}",
                            referenceType: Sale::class,
                            referenceId: $lockedOriginal->id,
                            notes: "Reversal for correction of {$lockedOriginal->invoice_number}: {$reason}",
                            userId: $actor->id,
                        );
                    }
                }

                // 2. Reverse Customer Ledger & Financial Transactions & Journal Entries
                $reversingLines = [];
                if ($lockedOriginal->journalEntry) {
                    foreach ($lockedOriginal->journalEntry->lines as $line) {
                        $reversingLines[] = [
                            'account_code' => $line->account->code,
                            'debit' => (int) $line->credit,
                            'credit' => (int) $line->debit,
                            'customer_id' => $line->customer_id,
                            'supplier_id' => $line->supplier_id,
                            'memo' => "Reversal of {$lockedOriginal->invoice_number}: {$reason}",
                        ];
                    }
                }

                $reversalJournal = null;
                if (! empty($reversingLines)) {
                    $reversalJournal = $this->journalService->post(
                        branchId: $lockedOriginal->branch_id,
                        entryDate: now()->toDateString(),
                        description: "Correction Reversal {$lockedOriginal->invoice_number}",
                        lines: $reversingLines,
                        referenceType: Sale::class,
                        referenceId: $lockedOriginal->id,
                        createdBy: $actor->id,
                    );
                }

                // Reverse cash/bank movements tied to the original sale
                $originalCashTxns = FinancialTransaction::query()
                    ->where('reference_type', Sale::class)
                    ->where('reference_id', $lockedOriginal->id)
                    ->get();

                foreach ($originalCashTxns as $txn) {
                    FinancialTransaction::query()->create([
                        'branch_id' => $txn->branch_id,
                        'financial_account_id' => $txn->financial_account_id,
                        'cash_register_session_id' => $txn->cash_register_session_id,
                        'transaction_type' => 'correction_reversal',
                        'direction' => $txn->direction === 'in' ? 'out' : 'in',
                        'amount' => $txn->amount,
                        'currency_code' => $txn->currency_code,
                        'original_amount' => $txn->original_amount,
                        'applied_exchange_rate' => $txn->applied_exchange_rate,
                        'reference_type' => Sale::class,
                        'reference_id' => $lockedOriginal->id,
                        'journal_entry_id' => $reversalJournal?->id,
                        'created_by' => $actor->id,
                        'transaction_date' => now(),
                        'notes' => "Reversal for correction of {$lockedOriginal->invoice_number}",
                    ]);
                }

                if ($lockedOriginal->customer_id) {
                    $customer = Customer::query()->whereKey($lockedOriginal->customer_id)->lockForUpdate()->firstOrFail();
                    $outstandingCreditPortion = $lockedOriginal->total_amount - $lockedOriginal->paid_amount;
                    if ($outstandingCreditPortion > 0) {
                        CustomerLedgerEntry::query()->create([
                            'branch_id' => $lockedOriginal->branch_id,
                            'customer_id' => $customer->id,
                            'entry_date' => now(),
                            'entry_type' => 'reversal',
                            'reference_type' => Sale::class,
                            'reference_id' => $lockedOriginal->id,
                            'reference_number' => $lockedOriginal->invoice_number,
                            'debit' => 0,
                            'credit' => $outstandingCreditPortion,
                            'running_balance' => $customer->current_balance - $outstandingCreditPortion,
                            'journal_entry_id' => $reversalJournal?->id,
                            'created_by' => $actor->id,
                            'created_at' => now(),
                        ]);
                    }
                }

                $lockedOriginal->forceFill([
                    'status' => DocumentStatus::Reversed->value,
                    'remaining_amount' => 0,
                    'reversed_sale_id' => $lockedOriginal->id,
                ])->save();
            }

            // 3. Create replacement invoice using the channel's authoritative domain service
            $newPayload['branch_id'] = $newPayload['branch_id'] ?? $lockedOriginal->branch_id;
            $newPayload['user_id'] = $actor->id;

            $newSale = $lockedOriginal->channel === SaleChannel::Wholesale
                ? $this->wholesaleSaleService->confirm(array_merge([
                    'customer_id' => $lockedOriginal->customer_id,
                    'payment_option' => $lockedOriginal->payment_option->value,
                    'amount_received' => $lockedOriginal->paid_amount,
                ], $newPayload))
                : $this->retailPosService->checkout(array_merge([
                    'pos_terminal_id' => $lockedOriginal->pos_terminal_id,
                    'cash_register_session_id' => $lockedOriginal->cash_register_session_id,
                    'payment_option' => $lockedOriginal->payment_option->value,
                    'customer_free_name' => $lockedOriginal->customer_free_name,
                ], $newPayload));

            $newSale->forceFill([
                'correction_of_sale_id' => $lockedOriginal->id,
                'revision_number' => $nextRevision,
            ])->save();

            $lockedOriginal->forceFill([
                'corrected_by_sale_id' => $newSale->id,
            ])->save();

            $afterSnapshot = $this->snapshotSale($newSale->fresh('items'));

            // Record revision history on both the original and replacement invoice
            InvoiceRevision::query()->create([
                'sale_id' => $lockedOriginal->id,
                'revision_number' => $nextRevision,
                'reason' => $reason,
                'before_snapshot' => $beforeSnapshot,
                'after_snapshot' => $afterSnapshot,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            InvoiceRevision::query()->create([
                'sale_id' => $newSale->id,
                'revision_number' => $nextRevision,
                'reason' => $reason,
                'before_snapshot' => $beforeSnapshot,
                'after_snapshot' => $afterSnapshot,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            activity('sales')
                ->performedOn($newSale)
                ->causedBy($actor->id)
                ->event('corrected')
                ->withProperties([
                    'original_invoice' => $lockedOriginal->invoice_number,
                    'replacement_invoice' => $newSale->invoice_number,
                    'revision_number' => $nextRevision,
                    'reason' => $reason,
                ])
                ->log("Corrected invoice {$lockedOriginal->invoice_number} -> {$newSale->invoice_number}");

            return $newSale->load('items', 'revisions', 'correctionOf');
        });
    }

    /**
     * Perform an auditable correction on a Purchase invoice.
     *
     * @param  array<string, mixed>  $newPayload
     */
    public function correctPurchase(Purchase $original, array $newPayload, string $reason, User $actor): Purchase
    {
        app(PurchasePolicy::class)->assertCanCorrect($actor, $original);

        if (trim($reason) === '') {
            throw new \InvalidArgumentException('A reason is required to correct a purchase invoice.');
        }

        return DB::transaction(function () use ($original, $newPayload, $reason, $actor): Purchase {
            $lockedOriginal = Purchase::query()
                ->with(['items.product', 'returns', 'paymentAllocations', 'journalEntry.lines'])
                ->whereKey($original->id)
                ->lockForUpdate()
                ->firstOrFail();

            $beforeSnapshot = $this->snapshotPurchase($lockedOriginal);
            $nextRevision = (int) $lockedOriginal->revision_number + 1;

            $this->reverseConfirmedPurchase($lockedOriginal, $reason, $actor);

            $newPayload['branch_id'] = $newPayload['branch_id'] ?? $lockedOriginal->branch_id;
            $newPayload['user_id'] = $actor->id;

            $newPurchase = $lockedOriginal->purchase_mode === PurchaseMode::PackagedIndividual
                ? $this->packagedPurchaseService->confirm(array_merge([
                    'supplier_id' => $lockedOriginal->supplier_id,
                    'currency_code' => $lockedOriginal->currency_code,
                    'financial_account_id' => $lockedOriginal->financial_account_id,
                    'purchase_date' => $lockedOriginal->purchase_date?->toDateString(),
                    'notes' => $lockedOriginal->notes,
                ], $newPayload))
                : $this->meatPurchaseService->confirm(array_merge([
                    'purchase_category' => $lockedOriginal->purchase_category?->value ?? 'butcher',
                    'supplier_id' => $lockedOriginal->supplier_id,
                    'seller_name' => $lockedOriginal->seller_name,
                    'seller_phone' => $lockedOriginal->seller_phone,
                    'meat_stock_pool_id' => $lockedOriginal->meat_stock_pool_id,
                    'product_id' => $lockedOriginal->items->first()?->product_id,
                    'currency_code' => $lockedOriginal->currency_code,
                    'financial_account_id' => $lockedOriginal->financial_account_id,
                    'purchase_date' => $lockedOriginal->purchase_date?->toDateString(),
                    'notes' => $lockedOriginal->notes,
                ], $newPayload));

            $newPurchase->forceFill([
                'correction_of_purchase_id' => $lockedOriginal->id,
                'revision_number' => $nextRevision,
            ])->save();

            $lockedOriginal->forceFill([
                'corrected_by_purchase_id' => $newPurchase->id,
            ])->save();

            $afterSnapshot = $this->snapshotPurchase($newPurchase->fresh('items'));

            foreach ([$lockedOriginal->id, $newPurchase->id] as $pid) {
                PurchaseRevision::query()->create([
                    'purchase_id' => $pid,
                    'revision_number' => $nextRevision,
                    'reason' => $reason,
                    'before_snapshot' => $beforeSnapshot,
                    'after_snapshot' => $afterSnapshot,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            activity('purchases')
                ->performedOn($newPurchase)
                ->causedBy($actor->id)
                ->event('corrected')
                ->withProperties([
                    'original_invoice' => $lockedOriginal->invoice_number,
                    'replacement_invoice' => $newPurchase->invoice_number,
                    'revision_number' => $nextRevision,
                    'reason' => $reason,
                ])
                ->log("Corrected purchase {$lockedOriginal->invoice_number} -> {$newPurchase->invoice_number}");

            return $newPurchase->load('items', 'revisions', 'correctionOf');
        });
    }

    /**
     * Reverse/cancel a confirmed purchase invoice atomically (reversing stock batches, supplier balance, cash & GL).
     */
    public function reversePurchase(Purchase $original, string $reason, User $actor): Purchase
    {
        app(PurchasePolicy::class)->assertCanCorrect($actor, $original);

        if (trim($reason) === '') {
            $reason = 'Deleted purchase invoice';
        }

        return DB::transaction(function () use ($original, $reason, $actor): Purchase {
            $lockedOriginal = Purchase::query()
                ->with(['items.product', 'returns', 'paymentAllocations', 'journalEntry.lines'])
                ->whereKey($original->id)
                ->lockForUpdate()
                ->firstOrFail();

            $beforeSnapshot = $this->snapshotPurchase($lockedOriginal);
            $nextRevision = (int) $lockedOriginal->revision_number + 1;

            $this->reverseConfirmedPurchase($lockedOriginal, $reason, $actor);

            $afterSnapshot = array_merge($this->snapshotPurchase($lockedOriginal->fresh('items')), [
                'status' => DocumentStatus::Reversed->value,
            ]);

            PurchaseRevision::query()->create([
                'purchase_id' => $lockedOriginal->id,
                'revision_number' => $nextRevision,
                'reason' => $reason,
                'before_snapshot' => $beforeSnapshot,
                'after_snapshot' => $afterSnapshot,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            activity('purchases')
                ->performedOn($lockedOriginal)
                ->causedBy($actor->id)
                ->event('reversed')
                ->withProperties([
                    'invoice_number' => $lockedOriginal->invoice_number,
                    'reason' => $reason,
                ])
                ->log("Reversed purchase {$lockedOriginal->invoice_number}: {$reason}");

            return $lockedOriginal->fresh('items', 'revisions');
        });
    }

    private function reverseConfirmedPurchase(Purchase $lockedOriginal, string $reason, User $actor): void
    {
        if ($lockedOriginal->returns()->exists()) {
            throw new \RuntimeException('Cannot modify or delete a purchase that already has purchase returns.');
        }

        if ($lockedOriginal->paymentAllocations()->exists()) {
            throw new \RuntimeException('Cannot modify or delete this purchase because supplier debt payments have already been allocated to it.');
        }

        if ($lockedOriginal->status !== DocumentStatus::Confirmed) {
            return;
        }

        if ($lockedOriginal->is_yield_processed) {
            $this->stockService->reversePurchaseBatches(
                branchId: $lockedOriginal->branch_id,
                purchaseId: $lockedOriginal->id,
                referenceType: Purchase::class,
                notes: "Reversal of purchase {$lockedOriginal->invoice_number}: {$reason}",
                userId: $actor->id,
            );
        }

        $reversingLines = [];
        if ($lockedOriginal->journalEntry) {
            foreach ($lockedOriginal->journalEntry->lines as $line) {
                $reversingLines[] = [
                    'account_code' => $line->account->code,
                    'debit' => (int) $line->credit,
                    'credit' => (int) $line->debit,
                    'customer_id' => $line->customer_id,
                    'supplier_id' => $line->supplier_id,
                    'memo' => "Reversal of {$lockedOriginal->invoice_number}: {$reason}",
                ];
            }
        }

        $reversalJournal = null;
        if (! empty($reversingLines)) {
            $reversalJournal = $this->journalService->post(
                branchId: $lockedOriginal->branch_id,
                entryDate: now()->toDateString(),
                description: "Purchase Reversal {$lockedOriginal->invoice_number}",
                lines: $reversingLines,
                referenceType: Purchase::class,
                referenceId: $lockedOriginal->id,
                createdBy: $actor->id,
            );
        }

        $originalCashTxns = FinancialTransaction::query()
            ->where('reference_type', Purchase::class)
            ->where('reference_id', $lockedOriginal->id)
            ->get();

        foreach ($originalCashTxns as $txn) {
            FinancialTransaction::query()->create([
                'branch_id' => $txn->branch_id,
                'financial_account_id' => $txn->financial_account_id,
                'transaction_type' => 'correction_reversal',
                'direction' => $txn->direction === 'in' ? 'out' : 'in',
                'amount' => $txn->amount,
                'currency_code' => $txn->currency_code,
                'original_amount' => $txn->original_amount,
                'applied_exchange_rate' => $txn->applied_exchange_rate,
                'reference_type' => Purchase::class,
                'reference_id' => $lockedOriginal->id,
                'journal_entry_id' => $reversalJournal?->id,
                'created_by' => $actor->id,
                'transaction_date' => now(),
                'notes' => "Reversal of {$lockedOriginal->invoice_number}",
            ]);
        }

        if ($lockedOriginal->supplier_id && $lockedOriginal->remaining_amount > 0) {
            $supplier = Supplier::query()->whereKey($lockedOriginal->supplier_id)->lockForUpdate()->firstOrFail();
            SupplierLedgerEntry::query()->create([
                'branch_id' => $lockedOriginal->branch_id,
                'supplier_id' => $supplier->id,
                'entry_date' => now(),
                'entry_type' => 'reversal',
                'reference_type' => Purchase::class,
                'reference_id' => $lockedOriginal->id,
                'reference_number' => $lockedOriginal->invoice_number,
                'debit' => $lockedOriginal->remaining_amount,
                'credit' => 0,
                'running_balance' => $supplier->current_balance - $lockedOriginal->remaining_amount,
                'journal_entry_id' => $reversalJournal?->id,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
        }

        $lockedOriginal->forceFill([
            'status' => DocumentStatus::Reversed->value,
            'remaining_amount' => 0,
        ])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotSale(Sale $sale): array
    {
        return [
            'invoice_number' => $sale->invoice_number,
            'customer' => $sale->customer_name_snapshot,
            'subtotal_amount' => $sale->subtotal_amount,
            'discount_amount' => $sale->discount_amount,
            'total_amount' => $sale->total_amount,
            'paid_amount' => $sale->paid_amount,
            'remaining_amount' => $sale->remaining_amount,
            'total_cogs' => $sale->total_cogs,
            'items' => $sale->items->map(static fn ($i): array => [
                'product_id' => $i->product_id,
                'name' => $i->product_name_snapshot,
                'quantity' => (string) $i->quantity,
                'unit_price' => $i->unit_price,
                'discount_amount' => $i->discount_amount,
                'line_total' => $i->line_total,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotPurchase(Purchase $purchase): array
    {
        return [
            'invoice_number' => $purchase->invoice_number,
            'seller' => $purchase->seller_name ?? $purchase->supplier?->name,
            'total_amount' => $purchase->total_amount,
            'acquisition_expenses_total' => $purchase->acquisition_expenses_total,
            'paid_amount' => $purchase->paid_amount,
            'remaining_amount' => $purchase->remaining_amount,
            'items' => $purchase->items->map(static fn ($i): array => [
                'product_id' => $i->product_id,
                'name' => $i->product_name_snapshot,
                'quantity' => (string) $i->quantity,
                'unit_cost' => (string) $i->unit_cost,
                'line_total' => $i->line_total,
            ])->all(),
        ];
    }
}
