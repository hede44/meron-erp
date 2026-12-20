<?php

namespace App\Domain\Sales;

use App\Domain\Accounting\JournalService;
use App\Domain\Inventory\StockService;
use App\Enums\BatchSourceType;
use App\Enums\InvoiceSequenceType;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Wastage;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class SaleReturnService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
    ) {}

    /**
     * Confirm a sales return (full, partial, credit note, or exchange for another product).
     * - Prevents over-returning beyond original quantity minus previous returns.
     * - Resellable items return to saleable inventory (Dr 1200 Inventory, Cr 5000 COGS).
     * - Non-resellable returned meat is NEVER added back to saleable stock; it is logged as wastage (Dr 5100 Waste Loss, Cr 5000 COGS).
     *
     * @param  array<int, array{sale_item_id: int, base_quantity: string|int|float, is_resellable: bool}>  $items
     * @param  array<string, mixed>|null  $exchangePayload
     */
    public function confirmReturn(
        Sale $sale,
        array $items,
        string $refundMethod = 'customer_credit',
        ?int $financialAccountId = null,
        ?string $reason = null,
        ?int $userId = null,
        bool $issueCreditNote = false,
        ?array $exchangePayload = null,
    ): SaleReturn {
        if (empty($items)) {
            throw new \InvalidArgumentException('Sales return must include at least one item.');
        }

        return DB::transaction(function () use ($sale, $items, $refundMethod, $financialAccountId, $reason, $userId, $issueCreditNote, $exchangePayload): SaleReturn {
            $lockedSale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $actorId = $userId ?? auth()->id();
            $returnNumber = $this->sequenceService->nextNumber($lockedSale->branch_id, InvoiceSequenceType::SaleReturn);

            $totalReturnAmount = 0;
            $resellableCogs = 0;
            $nonResellableCogs = 0;
            $prepared = [];

            foreach ($items as $line) {
                $saleItem = SaleItem::query()
                    ->whereKey($line['sale_item_id'])
                    ->where('sale_id', $lockedSale->id)
                    ->firstOrFail();

                $product = Product::query()->findOrFail($saleItem->product_id);
                $qty = number_format((float) $line['base_quantity'], 3, '.', '');

                $alreadyReturned = number_format((float) SaleReturnItem::query()
                    ->where('sale_item_id', $saleItem->id)
                    ->sum('base_quantity'), 3, '.', '');
                $remainingReturnable = bcsub((string) $saleItem->base_quantity, $alreadyReturned, 3);

                if (bccomp($qty, '0', 3) <= 0 || bccomp($qty, $remainingReturnable, 3) > 0) {
                    throw new \InvalidArgumentException(
                        "Return quantity ({$qty}) exceeds remaining returnable quantity ({$remainingReturnable}) for [{$saleItem->product_name_snapshot}]."
                    );
                }

                // Prorate net line total (after line discount & proportional invoice discount) cleanly
                $netLineTotal = max(0, (int) $saleItem->line_total - (int) $saleItem->allocated_invoice_discount);
                $lineTotal = bccomp($qty, (string) $saleItem->base_quantity, 3) === 0
                    ? $netLineTotal
                    : (int) round($netLineTotal * ((float) $qty / (float) $saleItem->base_quantity));
                $effectiveUnitReturnPrice = (float) $qty > 0 ? (int) round($lineTotal / (float) $qty) : $saleItem->unit_price;

                $lineCogs = Money::multiplyToIqd($qty, (string) $saleItem->unit_cost_snapshot);
                $isResellable = (bool) $line['is_resellable'];

                $totalReturnAmount += $lineTotal;
                if ($isResellable) {
                    $resellableCogs += $lineCogs;
                } else {
                    $nonResellableCogs += $lineCogs;
                }

                $prepared[] = [
                    'sale_item' => $saleItem,
                    'product' => $product,
                    'qty' => $qty,
                    'effective_unit_price' => $effectiveUnitReturnPrice,
                    'line_total' => $lineTotal,
                    'line_cogs' => $lineCogs,
                    'is_resellable' => $isResellable,
                ];
            }

            $financialAccount = $refundMethod === 'cash_refund'
                ? FinancialAccount::query()->with('glAccount')->findOrFail($financialAccountId)
                : null;

            $saleReturn = SaleReturn::query()->create([
                'branch_id' => $lockedSale->branch_id,
                'return_number' => $returnNumber,
                'sale_id' => $lockedSale->id,
                'customer_id' => $lockedSale->customer_id,
                'return_date' => now()->toDateString(),
                'total_amount' => $totalReturnAmount,
                'total_cogs_reversed' => $resellableCogs + $nonResellableCogs,
                'refund_method' => $refundMethod,
                'refund_currency' => $lockedSale->payment_currency ?? 'IQD',
                'applied_exchange_rate' => $lockedSale->applied_exchange_rate,
                'financial_account_id' => $financialAccount?->id,
                'status' => 'confirmed',
                'reason' => $reason,
                'created_by' => $actorId,
            ]);

            foreach ($prepared as $line) {
                $saleReturn->items()->create([
                    'sale_item_id' => $line['sale_item']->id,
                    'product_id' => $line['product']->id,
                    'base_quantity' => $line['qty'],
                    'unit_price' => $line['effective_unit_price'],
                    'unit_cost_snapshot' => $line['sale_item']->unit_cost_snapshot,
                    'line_total' => $line['line_total'],
                    'is_resellable' => $line['is_resellable'],
                ]);

                if ($line['is_resellable']) {
                    // Resellable item returns to saleable inventory
                    $this->stockService->receiveStock(
                        branchId: $lockedSale->branch_id,
                        product: $line['product'],
                        baseQuantity: $line['qty'],
                        baseUnitCost: (string) $line['sale_item']->unit_cost_snapshot,
                        movementType: StockMovementType::SalesReturn,
                        sourceType: BatchSourceType::SalesReturn,
                        sourceId: $saleReturn->id,
                        batchNumber: "SR-{$returnNumber}",
                        referenceType: SaleReturn::class,
                        referenceId: $saleReturn->id,
                        notes: "Resellable sales return {$returnNumber}",
                        userId: $actorId,
                    );
                } else {
                    // Non-resellable returned meat is NEVER added back to saleable stock; record wastage instead
                    Wastage::query()->create([
                        'branch_id' => $lockedSale->branch_id,
                        'product_id' => $line['product']->id,
                        'quantity' => $line['qty'],
                        'unit_cost' => $line['sale_item']->unit_cost_snapshot,
                        'total_cost' => $line['line_cogs'],
                        'reason' => 'non_resellable_return',
                        'is_embedded_in_production_cost' => false,
                        'responsible_user_id' => $actorId,
                        'wastage_date' => now()->toDateString(),
                        'notes' => "Non-resellable return {$returnNumber}: {$reason}",
                    ]);
                }
            }

            $creditAccountCode = match (true) {
                $refundMethod === 'cash_refund' && $financialAccount !== null => $financialAccount->glAccount->code,
                $refundMethod === 'exchange' && $lockedSale->customer_id === null => '2100',
                default => '1100',
            };

            $journalLines = [
                [
                    'account_code' => '4100',
                    'debit' => $totalReturnAmount,
                    'customer_id' => $lockedSale->customer_id,
                    'memo' => "Sales return {$returnNumber}",
                ],
                [
                    'account_code' => $creditAccountCode,
                    'credit' => $totalReturnAmount,
                    'customer_id' => $lockedSale->customer_id,
                    'memo' => "Return refund/credit {$returnNumber}",
                ],
            ];

            if ($resellableCogs > 0) {
                $journalLines[] = [
                    'account_code' => '1200',
                    'debit' => $resellableCogs,
                    'customer_id' => $lockedSale->customer_id,
                    'memo' => "Resellable inventory returned {$returnNumber}",
                ];
                $journalLines[] = [
                    'account_code' => '5000',
                    'credit' => $resellableCogs,
                    'customer_id' => $lockedSale->customer_id,
                    'memo' => "COGS reversed {$returnNumber}",
                ];
            }

            if ($nonResellableCogs > 0) {
                $journalLines[] = [
                    'account_code' => '5100',
                    'debit' => $nonResellableCogs,
                    'customer_id' => $lockedSale->customer_id,
                    'memo' => "Non-resellable returned meat waste {$returnNumber}",
                ];
                $journalLines[] = [
                    'account_code' => '5000',
                    'credit' => $nonResellableCogs,
                    'customer_id' => $lockedSale->customer_id,
                    'memo' => "COGS reclassified to waste {$returnNumber}",
                ];
            }

            $journalEntry = $this->journalService->post(
                branchId: $lockedSale->branch_id,
                entryDate: now()->toDateString(),
                description: "Sales Return {$returnNumber}",
                lines: $journalLines,
                referenceType: SaleReturn::class,
                referenceId: $saleReturn->id,
                createdBy: $actorId,
            );

            $saleReturn->forceFill(['journal_entry_id' => $journalEntry->id])->save();

            if ($refundMethod === 'cash_refund' && $financialAccount) {
                FinancialTransaction::query()->create([
                    'branch_id' => $lockedSale->branch_id,
                    'financial_account_id' => $financialAccount->id,
                    'transaction_type' => 'refund',
                    'direction' => 'out',
                    'amount' => $totalReturnAmount,
                    'reference_type' => SaleReturn::class,
                    'reference_id' => $saleReturn->id,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $actorId,
                    'transaction_date' => now(),
                    'notes' => "Cash refund for sales return {$returnNumber}",
                ]);
            } elseif ($lockedSale->customer_id) {
                $customer = Customer::query()->whereKey($lockedSale->customer_id)->lockForUpdate()->firstOrFail();

                CustomerLedgerEntry::query()->create([
                    'branch_id' => $lockedSale->branch_id,
                    'customer_id' => $customer->id,
                    'entry_date' => now(),
                    'entry_type' => 'sale_return',
                    'reference_type' => SaleReturn::class,
                    'reference_id' => $saleReturn->id,
                    'reference_number' => $returnNumber,
                    'debit' => 0,
                    'credit' => $totalReturnAmount,
                    'running_balance' => $customer->current_balance - $totalReturnAmount,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $actorId,
                    'created_at' => now(),
                ]);

                $newRemaining = max(0, $lockedSale->remaining_amount - $totalReturnAmount);
                $lockedSale->forceFill([
                    'remaining_amount' => $newRemaining,
                    'payment_status' => $newRemaining === 0 ? PaymentStatus::Paid->value : $lockedSale->payment_status->value,
                ])->save();
            }

            if ($issueCreditNote || $refundMethod === 'credit_note') {
                $cnNumber = $this->sequenceService->nextNumber($lockedSale->branch_id, InvoiceSequenceType::CreditNote);
                $creditNote = CreditNote::query()->create([
                    'branch_id' => $lockedSale->branch_id,
                    'credit_note_number' => $cnNumber,
                    'sale_id' => $lockedSale->id,
                    'customer_id' => $lockedSale->customer_id,
                    'issue_date' => now()->toDateString(),
                    'total_amount' => $totalReturnAmount,
                    'reason' => $reason,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $actorId,
                ]);
                foreach ($prepared as $line) {
                    $creditNote->items()->create([
                        'product_id' => $line['product']->id,
                        'description' => $line['sale_item']->product_name_snapshot,
                        'quantity' => $line['qty'],
                        'unit_price' => $line['effective_unit_price'],
                        'line_total' => $line['line_total'],
                    ]);
                }
            }

            if ($refundMethod === 'exchange' && ! empty($exchangePayload['items'])) {
                $exchangeSale = app(RetailPosService::class)->checkout(array_merge([
                    'branch_id' => $lockedSale->branch_id,
                    'pos_terminal_id' => $lockedSale->pos_terminal_id,
                    'cash_register_session_id' => $lockedSale->cash_register_session_id,
                    'customer_id' => $lockedSale->customer_id,
                    'customer_free_name' => $lockedSale->customer_free_name,
                    'user_id' => $actorId,
                    'notes' => "Exchange for return {$returnNumber}",
                ], $exchangePayload));
                $saleReturn->forceFill(['exchange_sale_id' => $exchangeSale->id])->save();
            }

            return $saleReturn->load('items', 'exchangeSale', 'journalEntry.lines');
        });
    }
}
