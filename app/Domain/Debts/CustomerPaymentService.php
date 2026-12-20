<?php

namespace App\Domain\Debts;

use App\Domain\Accounting\JournalService;
use App\Domain\Sales\InvoiceSequenceService;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceSequenceType;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\CustomerPayment;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class CustomerPaymentService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly JournalService $journalService,
    ) {}

    /**
     * Collect an independent debt payment from a customer without creating a sales invoice.
     * NEVER creates new sales revenue or profit.
     *
     * @param  array{
     *     branch_id: int,
     *     customer_id: int,
     *     amount: int,
     *     financial_account_id: int,
     *     payment_method?: string,
     *     allocation_mode?: string, // auto_oldest, manual, advance_only
     *     manual_allocations?: array<int, int>, // [sale_id => amount]
     *     allow_advance_credit?: bool,
     *     cash_register_session_id?: int|null,
     *     notes?: string|null,
     *     idempotency_key?: string|null,
     *     user_id?: int|null,
     * }  $payload
     */
    public function receivePayment(array $payload): CustomerPayment
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = CustomerPayment::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('allocations', 'journalEntry.lines');
            }
        }

        $amount = (int) $payload['amount'];
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Payment amount must be greater than zero.');
        }

        return DB::transaction(function () use ($payload, $amount): CustomerPayment {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();
            $customer = Customer::query()->whereKey($payload['customer_id'])->lockForUpdate()->firstOrFail();
            $account = FinancialAccount::query()->with('glAccount')->findOrFail($payload['financial_account_id']);
            $mode = $payload['allocation_mode'] ?? 'auto_oldest';
            $allowAdvance = (bool) ($payload['allow_advance_credit'] ?? false);

            $receiptNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::CustomerPayment);

            $payment = CustomerPayment::query()->create([
                'branch_id' => $branchId,
                'receipt_number' => $receiptNumber,
                'customer_id' => $customer->id,
                'payment_date' => now(),
                'amount' => $amount,
                'unallocated_advance_amount' => 0,
                'payment_method' => $payload['payment_method'] ?? 'cash',
                'financial_account_id' => $account->id,
                'cash_register_session_id' => $payload['cash_register_session_id'] ?? null,
                'allocation_mode' => $mode,
                'status' => 'confirmed',
                'received_by' => $userId,
                'notes' => $payload['notes'] ?? null,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
            ]);

            $remainingToAllocate = $amount;
            $allocatedToInvoices = 0;

            if ($mode === 'manual' && ! empty($payload['manual_allocations'])) {
                foreach ($payload['manual_allocations'] as $saleId => $allocAmount) {
                    $alloc = min((int) $allocAmount, $remainingToAllocate);
                    if ($alloc <= 0) {
                        continue;
                    }

                    $sale = Sale::query()
                        ->whereKey($saleId)
                        ->where('customer_id', $customer->id)
                        ->where('status', DocumentStatus::Confirmed->value)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $apply = min($alloc, $sale->remaining_amount);
                    if ($apply <= 0) {
                        continue;
                    }

                    $this->applyAllocationToSale($payment, $sale, $apply);
                    $allocatedToInvoices += $apply;
                    $remainingToAllocate -= $apply;
                }
            } elseif ($mode !== 'advance_only') {
                // Oldest-invoice-first automatic allocation
                $outstandingSales = Sale::query()
                    ->where('customer_id', $customer->id)
                    ->where('status', DocumentStatus::Confirmed->value)
                    ->where('remaining_amount', '>', 0)
                    ->orderBy('sale_date', 'asc')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get();

                foreach ($outstandingSales as $sale) {
                    if ($remainingToAllocate <= 0) {
                        break;
                    }

                    $apply = min($remainingToAllocate, $sale->remaining_amount);
                    $this->applyAllocationToSale($payment, $sale, $apply);
                    $allocatedToInvoices += $apply;
                    $remainingToAllocate -= $apply;
                }
            }

            // Remaining amount beyond invoices: either reduces opening balance debt or becomes advance credit
            $openingDebtCovered = 0;
            $advanceAmount = 0;

            if ($remainingToAllocate > 0) {
                $currentBalance = $customer->current_balance;
                $nonInvoiceReceivable = max(0, $currentBalance - $allocatedToInvoices);

                if ($mode !== 'advance_only' && $nonInvoiceReceivable > 0) {
                    $openingDebtCovered = min($remainingToAllocate, $nonInvoiceReceivable);
                    $remainingToAllocate -= $openingDebtCovered;
                }

                if ($remainingToAllocate > 0) {
                    if (! $allowAdvance && $mode !== 'advance_only') {
                        throw new \InvalidArgumentException(
                            "Payment exceeds outstanding balance by {$remainingToAllocate} IQD. Explicit confirmation is required to record advance credit."
                        );
                    }
                    $advanceAmount = $remainingToAllocate;
                }
            }

            $receivableSettled = $allocatedToInvoices + $openingDebtCovered;

            $journalLines = [
                [
                    'account_code' => $account->glAccount->code,
                    'debit' => $amount,
                    'customer_id' => $customer->id,
                    'memo' => "Customer payment {$receiptNumber}",
                ],
            ];

            if ($receivableSettled > 0) {
                $journalLines[] = [
                    'account_code' => '1100',
                    'credit' => $receivableSettled,
                    'customer_id' => $customer->id,
                    'memo' => "Debt collection {$receiptNumber}",
                ];
            }

            if ($advanceAmount > 0) {
                $journalLines[] = [
                    'account_code' => '2100',
                    'credit' => $advanceAmount,
                    'customer_id' => $customer->id,
                    'memo' => "Customer advance credit {$receiptNumber}",
                ];
            }

            $journalEntry = $this->journalService->post(
                branchId: $branchId,
                entryDate: now()->toDateString(),
                description: "Customer Payment {$receiptNumber}",
                lines: $journalLines,
                referenceType: CustomerPayment::class,
                referenceId: $payment->id,
                createdBy: $userId,
            );

            $payment->forceFill([
                'unallocated_advance_amount' => $advanceAmount,
                'journal_entry_id' => $journalEntry->id,
            ])->save();

            FinancialTransaction::query()->create([
                'branch_id' => $branchId,
                'financial_account_id' => $account->id,
                'cash_register_session_id' => $payload['cash_register_session_id'] ?? null,
                'transaction_type' => 'debt_collection',
                'direction' => 'in',
                'amount' => $amount,
                'reference_type' => CustomerPayment::class,
                'reference_id' => $payment->id,
                'journal_entry_id' => $journalEntry->id,
                'created_by' => $userId,
                'transaction_date' => now(),
                'notes' => "Customer payment {$receiptNumber}",
            ]);

            $runningAfter = $customer->current_balance - $amount;

            CustomerLedgerEntry::query()->create([
                'branch_id' => $branchId,
                'customer_id' => $customer->id,
                'entry_date' => now(),
                'entry_type' => $advanceAmount > 0 && $receivableSettled === 0 ? 'advance_credit' : 'payment',
                'reference_type' => CustomerPayment::class,
                'reference_id' => $payment->id,
                'reference_number' => $receiptNumber,
                'debit' => 0,
                'credit' => $amount,
                'running_balance' => $runningAfter,
                'journal_entry_id' => $journalEntry->id,
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            activity('payments')
                ->performedOn($payment)
                ->causedBy($userId)
                ->event('received')
                ->withProperties([
                    'receipt_number' => $receiptNumber,
                    'customer_id' => $customer->id,
                    'amount' => $amount,
                    'allocated_to_invoices' => $allocatedToInvoices,
                    'advance_amount' => $advanceAmount,
                ])
                ->log("Received customer payment {$receiptNumber}");

            return $payment->load('allocations', 'journalEntry.lines');
        });
    }

    private function applyAllocationToSale(CustomerPayment $payment, Sale $sale, int $amount): void
    {
        $payment->allocations()->create([
            'sale_id' => $sale->id,
            'sale_item_id' => null,
            'allocated_amount' => $amount,
        ]);

        $newPaid = $sale->paid_amount + $amount;
        $newRemaining = max(0, $sale->total_amount - $newPaid);

        $sale->forceFill([
            'paid_amount' => $newPaid,
            'remaining_amount' => $newRemaining,
            'payment_status' => $newRemaining === 0 ? PaymentStatus::Paid->value : PaymentStatus::Partial->value,
        ])->save();
    }
}
