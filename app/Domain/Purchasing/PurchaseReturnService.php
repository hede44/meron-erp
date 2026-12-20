<?php

namespace App\Domain\Purchasing;

use App\Domain\Accounting\JournalService;
use App\Domain\Inventory\StockService;
use App\Domain\Sales\InvoiceSequenceService;
use App\Enums\InvoiceSequenceType;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierLedgerEntry;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class PurchaseReturnService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
    ) {}

    /**
     * @param  array<int, array{product_id: int, purchase_item_id?: int|null, base_quantity: string|int|float, unit_cost: string|int|float}>  $items
     */
    public function confirmReturn(
        Purchase $purchase,
        array $items,
        string $refundMethod = 'supplier_credit',
        ?int $financialAccountId = null,
        ?string $reason = null,
        ?int $userId = null,
    ): PurchaseReturn {
        if (empty($items)) {
            throw new \InvalidArgumentException('Purchase return must include at least one item.');
        }

        return DB::transaction(function () use ($purchase, $items, $refundMethod, $financialAccountId, $reason, $userId): PurchaseReturn {
            $lockedPurchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $actorId = $userId ?? auth()->id();
            $returnNumber = $this->sequenceService->nextNumber($lockedPurchase->branch_id, InvoiceSequenceType::PurchaseReturn);

            $totalReturnAmount = 0;
            $prepared = [];

            foreach ($items as $line) {
                $product = Product::query()->findOrFail($line['product_id']);
                $qty = number_format((float) $line['base_quantity'], 3, '.', '');
                $unitCost = number_format((float) $line['unit_cost'], 4, '.', '');
                $lineTotal = Money::multiplyToIqd($qty, $unitCost);
                $totalReturnAmount += $lineTotal;

                $prepared[] = [
                    'product' => $product,
                    'purchase_item_id' => $line['purchase_item_id'] ?? null,
                    'base_quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                ];
            }

            $financialAccount = $refundMethod === 'cash_refund'
                ? FinancialAccount::query()->with('glAccount')->findOrFail($financialAccountId)
                : null;

            $purchaseReturn = PurchaseReturn::query()->create([
                'branch_id' => $lockedPurchase->branch_id,
                'return_number' => $returnNumber,
                'purchase_id' => $lockedPurchase->id,
                'supplier_id' => $lockedPurchase->supplier_id,
                'return_date' => now()->toDateString(),
                'total_amount' => $totalReturnAmount,
                'refund_method' => $refundMethod,
                'financial_account_id' => $financialAccount?->id,
                'status' => 'confirmed',
                'reason' => $reason,
                'created_by' => $actorId,
            ]);

            foreach ($prepared as $line) {
                $deduction = $this->stockService->deductStockFefo(
                    branchId: $lockedPurchase->branch_id,
                    product: $line['product'],
                    baseQuantity: $line['base_quantity'],
                    movementType: StockMovementType::PurchaseReturn,
                    referenceType: PurchaseReturn::class,
                    referenceId: $purchaseReturn->id,
                    notes: "Purchase return {$returnNumber}",
                    userId: $actorId,
                );

                $purchaseReturn->items()->create([
                    'purchase_item_id' => $line['purchase_item_id'],
                    'product_id' => $line['product']->id,
                    'inventory_batch_id' => $deduction['deductions'][0]['batch_id'] ?? null,
                    'base_quantity' => $line['base_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => $line['line_total'],
                ]);
            }

            $debitAccountCode = $refundMethod === 'cash_refund' && $financialAccount
                ? $financialAccount->glAccount->code
                : '2000';

            $journalEntry = $this->journalService->post(
                branchId: $lockedPurchase->branch_id,
                entryDate: now()->toDateString(),
                description: "Purchase Return {$returnNumber}",
                lines: [
                    [
                        'account_code' => $debitAccountCode,
                        'debit' => $totalReturnAmount,
                        'supplier_id' => $lockedPurchase->supplier_id,
                        'memo' => "Return credit {$returnNumber}",
                    ],
                    [
                        'account_code' => '1200',
                        'credit' => $totalReturnAmount,
                        'supplier_id' => $lockedPurchase->supplier_id,
                        'memo' => "Inventory returned {$returnNumber}",
                    ],
                ],
                referenceType: PurchaseReturn::class,
                referenceId: $purchaseReturn->id,
                createdBy: $actorId,
            );

            $purchaseReturn->forceFill(['journal_entry_id' => $journalEntry->id])->save();

            if ($refundMethod === 'cash_refund' && $financialAccount) {
                FinancialTransaction::query()->create([
                    'branch_id' => $lockedPurchase->branch_id,
                    'financial_account_id' => $financialAccount->id,
                    'transaction_type' => 'refund',
                    'direction' => 'in',
                    'amount' => $totalReturnAmount,
                    'reference_type' => PurchaseReturn::class,
                    'reference_id' => $purchaseReturn->id,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $actorId,
                    'transaction_date' => now(),
                    'notes' => "Cash refund for purchase return {$returnNumber}",
                ]);
            } elseif ($lockedPurchase->supplier_id) {
                $supplier = Supplier::query()->whereKey($lockedPurchase->supplier_id)->lockForUpdate()->firstOrFail();

                SupplierLedgerEntry::query()->create([
                    'branch_id' => $lockedPurchase->branch_id,
                    'supplier_id' => $supplier->id,
                    'entry_date' => now(),
                    'entry_type' => 'purchase_return',
                    'reference_type' => PurchaseReturn::class,
                    'reference_id' => $purchaseReturn->id,
                    'reference_number' => $returnNumber,
                    'debit' => $totalReturnAmount,
                    'credit' => 0,
                    'running_balance' => $supplier->current_balance - $totalReturnAmount,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $actorId,
                    'created_at' => now(),
                ]);

                $newRemaining = max(0, $lockedPurchase->remaining_amount - $totalReturnAmount);
                $lockedPurchase->forceFill([
                    'remaining_amount' => $newRemaining,
                    'payment_status' => $newRemaining === 0 ? PaymentStatus::Paid->value : $lockedPurchase->payment_status->value,
                ])->save();
            }

            return $purchaseReturn->load('items', 'journalEntry.lines');
        });
    }
}
