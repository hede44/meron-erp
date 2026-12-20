<?php

namespace App\Domain\Finance;

use App\Domain\Accounting\JournalService;
use App\Domain\Currency\ExchangeRateService;
use App\Domain\Sales\InvoiceSequenceService;
use App\Enums\InvoiceSequenceType;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ExpenseService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly JournalService $journalService,
        private readonly ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Record an expense in IQD or USD (operating expense, capital equipment, or owner withdrawal).
     * Automatically converts USD to IQD using ExchangeRateService and preserves the historical exchange rate.
     *
     * @param  array{
     *     branch_id: int,
     *     expense_category_id: int,
     *     description: string,
     *     amount?: int|string|float,
     *     currency_code?: string,
     *     original_amount?: int|string|float|null,
     *     expense_date?: string|null,
     *     payment_method?: string,
     *     financial_account_id: int,
     *     cash_register_session_id?: int|null,
     *     is_recurring?: bool,
     *     recurrence_interval?: string|null,
     *     receipt_path?: string|null,
     *     notes?: string|null,
     *     user_id?: int|null,
     * }  $payload
     */
    public function recordExpense(array $payload): Expense
    {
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
            $amountIqd = $converted['iqd_amount'];
        } else {
            $currencyCode = 'IQD';
            $amountIqd = (int) ($payload['amount'] ?? $payload['original_amount'] ?? 0);
        }

        if ($amountIqd <= 0) {
            throw new \InvalidArgumentException('Expense amount must be greater than zero.');
        }

        return DB::transaction(function () use ($payload, $currencyCode, $exchangeRate, $appliedRate, $originalAmount, $amountIqd): Expense {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();
            $category = ExpenseCategory::query()->with('glAccount')->findOrFail($payload['expense_category_id']);
            $account = FinancialAccount::query()->with('glAccount')->findOrFail($payload['financial_account_id']);
            $expenseDate = ! empty($payload['expense_date'])
                ? Carbon::parse($payload['expense_date'])->toDateString()
                : now()->toDateString();

            $expenseNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::Expense);

            $expense = Expense::query()->create([
                'branch_id' => $branchId,
                'expense_number' => $expenseNumber,
                'expense_category_id' => $category->id,
                'description' => $payload['description'],
                'amount' => $amountIqd,
                'currency_code' => $currencyCode,
                'original_amount' => $originalAmount,
                'applied_exchange_rate' => $appliedRate,
                'exchange_rate_id' => $exchangeRate?->id,
                'exchange_rate_source' => $exchangeRate ? "{$exchangeRate->provider}:{$exchangeRate->location}" : null,
                'exchange_rate_observed_at' => $exchangeRate?->source_observed_at,
                'expense_date' => $expenseDate,
                'payment_method' => $payload['payment_method'] ?? 'cash',
                'financial_account_id' => $account->id,
                'cash_register_session_id' => $payload['cash_register_session_id'] ?? null,
                'is_recurring' => (bool) ($payload['is_recurring'] ?? false),
                'recurrence_interval' => $payload['recurrence_interval'] ?? null,
                'receipt_path' => $payload['receipt_path'] ?? null,
                'approval_status' => 'approved',
                'approved_by' => $userId,
                'created_by' => $userId,
                'notes' => $payload['notes'] ?? null,
            ]);

            $journalEntry = $this->journalService->post(
                branchId: $branchId,
                entryDate: $expenseDate,
                description: "Expense {$expenseNumber}: {$payload['description']}",
                lines: [
                    [
                        'account_code' => $category->glAccount->code,
                        'debit' => $amountIqd,
                        'memo' => $payload['description'],
                    ],
                    [
                        'account_code' => $account->glAccount->code,
                        'credit' => $amountIqd,
                        'memo' => "Paid {$expenseNumber}",
                    ],
                ],
                referenceType: Expense::class,
                referenceId: $expense->id,
                createdBy: $userId,
            );

            $expense->forceFill(['journal_entry_id' => $journalEntry->id])->save();

            FinancialTransaction::query()->create([
                'branch_id' => $branchId,
                'financial_account_id' => $account->id,
                'cash_register_session_id' => $payload['cash_register_session_id'] ?? null,
                'transaction_type' => 'expense',
                'direction' => 'out',
                'amount' => $amountIqd,
                'currency_code' => $account->currency_code ?? $currencyCode,
                'original_amount' => ($account->currency_code === 'USD' || $currencyCode === 'USD') ? $originalAmount : null,
                'applied_exchange_rate' => $appliedRate,
                'reference_type' => Expense::class,
                'reference_id' => $expense->id,
                'journal_entry_id' => $journalEntry->id,
                'created_by' => $userId,
                'transaction_date' => now(),
                'notes' => "Expense {$expenseNumber}: {$payload['description']}",
            ]);

            activity('expenses')
                ->performedOn($expense)
                ->causedBy($userId)
                ->event('recorded')
                ->withProperties([
                    'expense_number' => $expenseNumber,
                    'currency_code' => $currencyCode,
                    'original_amount' => $originalAmount,
                    'applied_exchange_rate' => $appliedRate,
                    'amount_iqd' => $amountIqd,
                ])
                ->log("Recorded expense {$expenseNumber}");

            return $expense->load('category', 'journalEntry.lines');
        });
    }

    /**
     * Transfer funds between two financial accounts (completely neutral to revenue & expenses).
     */
    public function transferBetweenAccounts(
        int $branchId,
        int $fromAccountId,
        int $toAccountId,
        int $amount,
        ?string $notes = null,
        ?int $userId = null,
    ): JournalEntry {
        if ($amount <= 0 || $fromAccountId === $toAccountId) {
            throw new \InvalidArgumentException('Transfer requires positive amount and two distinct accounts.');
        }

        return DB::transaction(function () use ($branchId, $fromAccountId, $toAccountId, $amount, $notes, $userId): JournalEntry {
            $actorId = $userId ?? auth()->id();
            $from = FinancialAccount::query()->with('glAccount')->findOrFail($fromAccountId);
            $to = FinancialAccount::query()->with('glAccount')->findOrFail($toAccountId);

            $journal = $this->journalService->post(
                branchId: $branchId,
                entryDate: now()->toDateString(),
                description: "Account Transfer: {$from->code} -> {$to->code}",
                lines: [
                    ['account_code' => $to->glAccount->code, 'debit' => $amount, 'memo' => $notes],
                    ['account_code' => $from->glAccount->code, 'credit' => $amount, 'memo' => $notes],
                ],
                createdBy: $actorId,
            );

            FinancialTransaction::query()->create([
                'branch_id' => $branchId,
                'financial_account_id' => $from->id,
                'transaction_type' => 'transfer_out',
                'direction' => 'out',
                'amount' => $amount,
                'currency_code' => $from->currency_code ?? 'IQD',
                'journal_entry_id' => $journal->id,
                'created_by' => $actorId,
                'transaction_date' => now(),
                'notes' => $notes,
            ]);

            FinancialTransaction::query()->create([
                'branch_id' => $branchId,
                'financial_account_id' => $to->id,
                'transaction_type' => 'transfer_in',
                'direction' => 'in',
                'amount' => $amount,
                'currency_code' => $to->currency_code ?? 'IQD',
                'journal_entry_id' => $journal->id,
                'created_by' => $actorId,
                'transaction_date' => now(),
                'notes' => $notes,
            ]);

            return $journal;
        });
    }
}
