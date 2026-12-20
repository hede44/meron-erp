<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Exceptions\UnbalancedJournalException;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JournalService
{
    /**
     * Post a strictly balanced double-entry journal entry.
     *
     * @param  array<int, array{account_code: string, debit?: int, credit?: int, customer_id?: int|null, supplier_id?: int|null, memo?: string|null}>  $lines
     */
    public function post(
        int $branchId,
        string|CarbonInterface $entryDate,
        string $description,
        array $lines,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $createdBy = null,
    ): JournalEntry {
        $filteredLines = array_values(array_filter(
            $lines,
            static fn (array $line): bool => (($line['debit'] ?? 0) > 0) || (($line['credit'] ?? 0) > 0),
        ));

        if (count($filteredLines) < 2) {
            throw new UnbalancedJournalException('A journal entry requires at least two non-zero lines.');
        }

        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($filteredLines as $line) {
            $debit = (int) ($line['debit'] ?? 0);
            $credit = (int) ($line['credit'] ?? 0);

            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)) {
                throw new UnbalancedJournalException('Each journal line must have either a positive debit or positive credit.');
            }

            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        if ($totalDebit <= 0 || $totalDebit !== $totalCredit) {
            throw new UnbalancedJournalException("Journal entry is unbalanced: debit={$totalDebit}, credit={$totalCredit}.");
        }

        return DB::transaction(function () use ($branchId, $entryDate, $description, $filteredLines, $referenceType, $referenceId, $createdBy): JournalEntry {
            $accountCodes = array_unique(array_column($filteredLines, 'account_code'));
            $accounts = ChartOfAccount::query()
                ->whereIn('code', $accountCodes)
                ->pluck('id', 'code');

            foreach ($accountCodes as $code) {
                if (! isset($accounts[$code])) {
                    throw new UnbalancedJournalException("Chart of account [{$code}] not found.");
                }
            }

            $entry = JournalEntry::query()->create([
                'branch_id' => $branchId,
                'entry_number' => 'JE-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'entry_date' => $entryDate,
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'status' => 'posted',
                'created_by' => $createdBy ?? auth()->id(),
            ]);

            foreach ($filteredLines as $line) {
                $entry->lines()->create([
                    'account_id' => $accounts[$line['account_code']],
                    'debit' => (int) ($line['debit'] ?? 0),
                    'credit' => (int) ($line['credit'] ?? 0),
                    'customer_id' => $line['customer_id'] ?? null,
                    'supplier_id' => $line['supplier_id'] ?? null,
                    'memo' => $line['memo'] ?? null,
                ]);
            }

            return $entry->load('lines.account');
        });
    }
}
