<?php

namespace App\Domain\Debts;

use App\Domain\Accounting\JournalService;
use App\Domain\Currency\ExchangeRateService;
use App\Domain\Sales\InvoiceSequenceService;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceSequenceType;
use App\Enums\PaymentStatus;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierLedgerEntry;
use App\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;

class SupplierPaymentService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly JournalService $journalService,
        private readonly ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Pay supplier debt in IQD or USD (oldest-first or manual invoice selection).
     * NEVER creates an operating expense.
     */
    public function paySupplier(array $payload): SupplierPayment
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = SupplierPayment::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('allocations', 'journalEntry.lines');
            }
        }

        $currencyCode = strtoupper((string) ($payload['currency_code'] ?? 'IQD'));
        $exchangeRate = null;
        $appliedRate = null;
        $originalAmount = null;

        if ($currencyCode === 'USD') {
            $exchangeRate = $this->exchangeRateService->requireUsableRate();
            $appliedRate = (string) $exchangeRate->rate_per_unit;
            $rawUsd = $payload['original_amount'] ?? $payload['amount'] ?? 0;
            $converted = $this->exchangeRateService->convertUsdToIqd($rawUsd, $exchangeRate);
            $originalAmount = $converted['usd_amount'];
            $amount = $converted['iqd_amount'];
        } else {
            $currencyCode = 'IQD';
            $amount = (int) ($payload['amount'] ?? $payload['original_amount'] ?? 0);
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Supplier payment amount must be greater than zero.');
        }

        return DB::transaction(function () use ($payload, $currencyCode, $exchangeRate, $appliedRate, $originalAmount, $amount): SupplierPayment {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();
            $supplier = Supplier::query()->whereKey($payload['supplier_id'])->lockForUpdate()->firstOrFail();
            $account = FinancialAccount::query()->with('glAccount')->findOrFail($payload['financial_account_id']);
            $mode = $payload['allocation_mode'] ?? 'auto_oldest';

            $receiptNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::SupplierPayment);

            $payment = SupplierPayment::query()->create([
                'branch_id' => $branchId,
                'receipt_number' => $receiptNumber,
                'supplier_id' => $supplier->id,
                'payment_date' => now(),
                'amount' => $amount,
                'currency_code' => $currencyCode,
                'original_amount' => $originalAmount,
                'applied_exchange_rate' => $appliedRate,
                'exchange_rate_id' => $exchangeRate?->id,
                'payment_method' => $payload['payment_method'] ?? 'cash',
                'financial_account_id' => $account->id,
                'allocation_mode' => $mode,
                'status' => 'confirmed',
                'paid_by' => $userId,
                'notes' => $payload['notes'] ?? null,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
            ]);

            $remainingToAllocate = $amount;

            if ($mode === 'manual' && ! empty($payload['manual_allocations'])) {
                foreach ($payload['manual_allocations'] as $purchaseId => $allocAmount) {
                    $alloc = min((int) $allocAmount, $remainingToAllocate);
                    if ($alloc <= 0) {
                        continue;
                    }

                    $purchase = Purchase::query()
                        ->whereKey($purchaseId)
                        ->where('supplier_id', $supplier->id)
                        ->where('status', DocumentStatus::Confirmed->value)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $apply = min($alloc, $purchase->remaining_amount);
                    if ($apply > 0) {
                        $this->applyToPurchase($payment, $purchase, $apply);
                        $remainingToAllocate -= $apply;
                    }
                }
            } else {
                $outstanding = Purchase::query()
                    ->where('supplier_id', $supplier->id)
                    ->where('status', DocumentStatus::Confirmed->value)
                    ->where('remaining_amount', '>', 0)
                    ->orderBy('purchase_date', 'asc')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get();

                foreach ($outstanding as $purchase) {
                    if ($remainingToAllocate <= 0) {
                        break;
                    }

                    $apply = min($remainingToAllocate, $purchase->remaining_amount);
                    $this->applyToPurchase($payment, $purchase, $apply);
                    $remainingToAllocate -= $apply;
                }
            }

            $journalEntry = $this->journalService->post(
                branchId: $branchId,
                entryDate: now()->toDateString(),
                description: "Supplier Payment {$receiptNumber}",
                lines: [
                    [
                        'account_code' => '2000',
                        'debit' => $amount,
                        'supplier_id' => $supplier->id,
                        'memo' => "Supplier payable settled {$receiptNumber}",
                    ],
                    [
                        'account_code' => $account->glAccount->code,
                        'credit' => $amount,
                        'supplier_id' => $supplier->id,
                        'memo' => "Supplier payment {$receiptNumber}",
                    ],
                ],
                referenceType: SupplierPayment::class,
                referenceId: $payment->id,
                createdBy: $userId,
            );

            $payment->forceFill(['journal_entry_id' => $journalEntry->id])->save();

            FinancialTransaction::query()->create([
                'branch_id' => $branchId,
                'financial_account_id' => $account->id,
                'transaction_type' => 'supplier_payment',
                'direction' => 'out',
                'amount' => $amount,
                'currency_code' => $account->currency_code ?? $currencyCode,
                'original_amount' => ($account->currency_code === 'USD' || $currencyCode === 'USD') ? $originalAmount : null,
                'applied_exchange_rate' => $appliedRate,
                'reference_type' => SupplierPayment::class,
                'reference_id' => $payment->id,
                'journal_entry_id' => $journalEntry->id,
                'created_by' => $userId,
                'transaction_date' => now(),
                'notes' => "Supplier payment {$receiptNumber}",
            ]);

            SupplierLedgerEntry::query()->create([
                'branch_id' => $branchId,
                'supplier_id' => $supplier->id,
                'entry_date' => now(),
                'entry_type' => 'payment',
                'reference_type' => SupplierPayment::class,
                'reference_id' => $payment->id,
                'reference_number' => $receiptNumber,
                'debit' => $amount,
                'credit' => 0,
                'running_balance' => $supplier->current_balance - $amount,
                'journal_entry_id' => $journalEntry->id,
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            return $payment->load('allocations', 'journalEntry.lines');
        });
    }

    private function applyToPurchase(SupplierPayment $payment, Purchase $purchase, int $amount): void
    {
        $payment->allocations()->create([
            'purchase_id' => $purchase->id,
            'allocated_amount' => $amount,
        ]);

        $newPaid = $purchase->paid_amount + $amount;
        $newRemaining = max(0, $purchase->total_amount - $newPaid);

        $purchase->forceFill([
            'paid_amount' => $newPaid,
            'remaining_amount' => $newRemaining,
            'payment_status' => $newRemaining === 0 ? PaymentStatus::Paid->value : PaymentStatus::Partial->value,
        ])->save();
    }
}
