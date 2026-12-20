<?php

namespace App\Domain\Debts;

use App\Enums\DocumentStatus;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Sale;
use Carbon\Carbon;

class StatementService
{
    /**
     * Type 1: Summary Account Statement with accurate period opening & closing balance.
     *
     * @return array<string, mixed>
     */
    public function summaryStatement(Customer $customer, ?string $fromDate = null, ?string $toDate = null): array
    {
        $openingBalance = $this->calculateOpeningBalance($customer, $fromDate);

        $query = CustomerLedgerEntry::query()
            ->where('customer_id', $customer->id)
            ->orderBy('entry_date', 'asc')
            ->orderBy('id', 'asc');

        if ($fromDate) {
            $query->where('entry_date', '>=', Carbon::parse($fromDate)->startOfDay());
        }
        if ($toDate) {
            $query->where('entry_date', '<=', Carbon::parse($toDate)->endOfDay());
        }

        $entries = $query->get();
        $running = $openingBalance;
        $rows = [];

        foreach ($entries as $entry) {
            $running += ($entry->debit - $entry->credit);
            $rows[] = [
                'date' => $entry->entry_date->toDateTimeString(),
                'entry_type' => $entry->entry_type,
                'reference_number' => $entry->reference_number,
                'reference_type' => $entry->reference_type,
                'reference_id' => $entry->reference_id,
                'debit' => $entry->debit,
                'credit' => $entry->credit,
                'running_balance' => $running,
            ];
        }

        return [
            'customer' => $customer,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'opening_balance' => $openingBalance,
            'closing_balance' => $running,
            'entries' => $rows,
        ];
    }

    /**
     * Type 2: Detailed Account Statement (Summary + full original product breakdown for every invoice).
     *
     * @return array<string, mixed>
     */
    public function detailedStatement(Customer $customer, ?string $fromDate = null, ?string $toDate = null): array
    {
        $summary = $this->summaryStatement($customer, $fromDate, $toDate);

        $saleIds = collect($summary['entries'])
            ->where('reference_type', Sale::class)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->all();

        $salesById = Sale::query()
            ->with('items')
            ->whereIn('id', $saleIds)
            ->get()
            ->keyBy('id');

        foreach ($summary['entries'] as &$row) {
            if ($row['reference_type'] === Sale::class && isset($salesById[$row['reference_id']])) {
                $sale = $salesById[$row['reference_id']];
                $row['invoice_total'] = $sale->total_amount;
                $row['invoice_paid'] = $sale->paid_amount;
                $row['invoice_remaining'] = $sale->remaining_amount;
                $row['payment_status'] = $sale->payment_status->value;
                $row['items'] = $sale->items->map(static fn ($item): array => [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name_snapshot,
                    'quantity' => (string) $item->quantity,
                    'unit' => (string) $item->unit_name_snapshot,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount_amount,
                    'line_total' => $item->line_total,
                ])->all();
            }
        }
        unset($row);

        return $summary;
    }

    /**
     * Type 3: Outstanding Debt Statement (unpaid & partially paid invoices with products + aggregated products view).
     * Strictly preserves invoice-level partial payments (never fabricates per-product debt).
     *
     * @return array<string, mixed>
     */
    public function outstandingDebtStatement(Customer $customer): array
    {
        $outstandingSales = Sale::query()
            ->with('items')
            ->where('customer_id', $customer->id)
            ->where('status', DocumentStatus::Confirmed->value)
            ->where('remaining_amount', '>', 0)
            ->orderBy('sale_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $invoices = [];
        $aggregatedProducts = [];

        foreach ($outstandingSales as $sale) {
            $invoiceItems = [];

            foreach ($sale->items as $item) {
                $invoiceItems[] = [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name_snapshot,
                    'quantity' => (string) $item->quantity,
                    'unit' => (string) $item->unit_name_snapshot,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount_amount,
                    'line_total' => $item->line_total,
                ];

                $pid = $item->product_id;
                if (! isset($aggregatedProducts[$pid])) {
                    $aggregatedProducts[$pid] = [
                        'product_id' => $pid,
                        'product_name' => $item->product_name_snapshot,
                        'unit' => (string) $item->unit_name_snapshot,
                        'total_quantity' => '0.000',
                        'original_value' => 0,
                        'min_price' => $item->unit_price,
                        'max_price' => $item->unit_price,
                        'last_price' => $item->unit_price,
                        'invoice_numbers' => [],
                    ];
                }

                $aggregatedProducts[$pid]['total_quantity'] = bcadd($aggregatedProducts[$pid]['total_quantity'], (string) $item->quantity, 3);
                $aggregatedProducts[$pid]['original_value'] += $item->line_total;
                $aggregatedProducts[$pid]['min_price'] = min($aggregatedProducts[$pid]['min_price'], $item->unit_price);
                $aggregatedProducts[$pid]['max_price'] = max($aggregatedProducts[$pid]['max_price'], $item->unit_price);
                $aggregatedProducts[$pid]['last_price'] = $item->unit_price;
                if (! in_array($sale->invoice_number, $aggregatedProducts[$pid]['invoice_numbers'], true)) {
                    $aggregatedProducts[$pid]['invoice_numbers'][] = $sale->invoice_number;
                }
            }

            $invoices[] = [
                'sale_id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'sale_date' => $sale->sale_date->toDateString(),
                'due_date' => $sale->due_date?->toDateString(),
                'total_amount' => $sale->total_amount,
                'paid_amount' => $sale->paid_amount,
                'remaining_amount' => $sale->remaining_amount,
                'payment_status' => $sale->payment_status->value,
                'items' => $invoiceItems,
            ];
        }

        return [
            'customer' => $customer,
            'ledger_balance' => $customer->current_balance,
            'total_outstanding_invoices' => (int) $outstandingSales->sum('remaining_amount'),
            'outstanding_invoice_count' => $outstandingSales->count(),
            'invoices' => $invoices,
            'aggregated_products' => array_values($aggregatedProducts),
        ];
    }

    /**
     * Debt aging calculated strictly from individual invoice due dates and remaining balances.
     *
     * @return array{current: int, days_1_30: int, days_31_60: int, days_61_90: int, days_90_plus: int, total: int}
     */
    public function debtAging(Customer $customer, ?Carbon $asOf = null): array
    {
        $referenceDate = ($asOf ?? now())->startOfDay();

        $buckets = [
            'current' => 0,
            'days_1_30' => 0,
            'days_31_60' => 0,
            'days_61_90' => 0,
            'days_90_plus' => 0,
            'total' => 0,
        ];

        $sales = Sale::query()
            ->where('customer_id', $customer->id)
            ->where('status', DocumentStatus::Confirmed->value)
            ->where('remaining_amount', '>', 0)
            ->get();

        foreach ($sales as $sale) {
            $dueDate = ($sale->due_date ?? $sale->sale_date)->copy()->startOfDay();
            $daysPastDue = $dueDate->diffInDays($referenceDate, false);
            $amount = $sale->remaining_amount;

            if ($daysPastDue <= 0) {
                $buckets['current'] += $amount;
            } elseif ($daysPastDue <= 30) {
                $buckets['days_1_30'] += $amount;
            } elseif ($daysPastDue <= 60) {
                $buckets['days_31_60'] += $amount;
            } elseif ($daysPastDue <= 90) {
                $buckets['days_61_90'] += $amount;
            } else {
                $buckets['days_90_plus'] += $amount;
            }

            $buckets['total'] += $amount;
        }

        return $buckets;
    }

    private function calculateOpeningBalance(Customer $customer, ?string $fromDate): int
    {
        $opening = (int) ($customer->opening_balance ?? 0);

        if (! $fromDate) {
            return $opening;
        }

        $start = Carbon::parse($fromDate)->startOfDay();
        $priorDebit = (int) CustomerLedgerEntry::query()
            ->where('customer_id', $customer->id)
            ->where('entry_date', '<', $start)
            ->sum('debit');
        $priorCredit = (int) CustomerLedgerEntry::query()
            ->where('customer_id', $customer->id)
            ->where('entry_date', '<', $start)
            ->sum('credit');

        return $opening + $priorDebit - $priorCredit;
    }
}
