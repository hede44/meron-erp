<?php

namespace App\Domain\Finance;

use App\Enums\DocumentStatus;
use App\Enums\PaymentOption;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\FinancialTransaction;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class CashRegisterService
{
    public function openSession(CashRegister $register, int $openingBalanceIqd, ?int $userId = null, ?string $notes = null): CashRegisterSession
    {
        if ($openingBalanceIqd < 0) {
            throw new \InvalidArgumentException('Opening cash balance cannot be negative.');
        }

        return DB::transaction(function () use ($register, $openingBalanceIqd, $userId, $notes): CashRegisterSession {
            $existing = CashRegisterSession::query()
                ->where('cash_register_id', $register->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw new \RuntimeException("Cash register [{$register->name}] already has an open session.");
            }

            return CashRegisterSession::query()->create([
                'cash_register_id' => $register->id,
                'user_id' => $userId ?? auth()->id(),
                'opened_at' => now(),
                'opening_balance' => $openingBalanceIqd,
                'status' => 'open',
                'notes' => $notes,
            ]);
        });
    }

    public function expectedCashBalance(CashRegisterSession $session): int
    {
        $cashIn = (int) FinancialTransaction::query()
            ->where('cash_register_session_id', $session->id)
            ->where('direction', 'in')
            ->sum('amount');

        $cashOut = (int) FinancialTransaction::query()
            ->where('cash_register_session_id', $session->id)
            ->where('direction', 'out')
            ->sum('amount');

        return $session->opening_balance + $cashIn - $cashOut;
    }

    public function closeSession(
        CashRegisterSession $session,
        int $actualCountedCashIqd,
        bool $requireApprovalOnDiscrepancy = false,
        ?string $notes = null,
    ): CashRegisterSession {
        if ($actualCountedCashIqd < 0) {
            throw new \InvalidArgumentException('Counted cash cannot be negative.');
        }

        return DB::transaction(function () use ($session, $actualCountedCashIqd, $requireApprovalOnDiscrepancy, $notes): CashRegisterSession {
            $locked = CashRegisterSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'open') {
                throw new \RuntimeException('Cash register session is not open.');
            }

            $expected = $this->expectedCashBalance($locked);
            $discrepancy = $actualCountedCashIqd - $expected;
            $status = ($requireApprovalOnDiscrepancy && $discrepancy !== 0) ? 'pending_approval' : 'closed';

            $locked->forceFill([
                'closed_at' => now(),
                'expected_closing_balance' => $expected,
                'actual_counted_cash' => $actualCountedCashIqd,
                'discrepancy_amount' => $discrepancy,
                'status' => $status,
                'notes' => $notes ?? $locked->notes,
            ])->save();

            activity('cash_register')
                ->performedOn($locked)
                ->causedBy(auth()->id() ?? $locked->user_id)
                ->event('closed')
                ->withProperties([
                    'expected_closing_balance' => $expected,
                    'actual_counted_cash' => $actualCountedCashIqd,
                    'discrepancy_amount' => $discrepancy,
                ])
                ->log("Closed cash register session #{$locked->id}");

            return $locked->fresh();
        });
    }

    /**
     * Detailed End-of-Day (Z-Report) summary for printing the cashier's shift closing receipt.
     *
     * @return array<string, mixed>
     */
    public function shiftSummary(CashRegisterSession $session): array
    {
        $session->loadMissing('cashRegister', 'user');

        $sales = Sale::query()
            ->where('cash_register_session_id', $session->id)
            ->where('status', DocumentStatus::Confirmed->value)
            ->get();

        $cashIn = (int) FinancialTransaction::query()
            ->where('cash_register_session_id', $session->id)
            ->where('direction', 'in')
            ->sum('amount');

        $cashOut = (int) FinancialTransaction::query()
            ->where('cash_register_session_id', $session->id)
            ->where('direction', 'out')
            ->sum('amount');

        $usdCollected = '0.00';
        foreach ($sales as $sale) {
            if ((float) $sale->received_usd_amount > 0) {
                $usdCollected = bcadd($usdCollected, number_format((float) $sale->received_usd_amount, 2, '.', ''), 2);
            }
        }

        $expected = $session->expected_closing_balance ?? ($session->opening_balance + $cashIn - $cashOut);

        return [
            'session' => $session,
            'sales_count' => $sales->count(),
            'gross_sales' => (int) $sales->sum('subtotal_amount'),
            'total_discounts' => (int) $sales->sum('discount_amount'),
            'net_sales' => (int) $sales->sum('total_amount'),
            'cash_sales_iqd' => (int) $sales->filter(static fn (Sale $sale): bool => $sale->payment_option === PaymentOption::PosCash)->sum('total_amount'),
            'card_sales_iqd' => (int) $sales->filter(static fn (Sale $sale): bool => $sale->payment_option === PaymentOption::PosCard)->sum('total_amount'),
            'transfer_sales_iqd' => (int) $sales->filter(static fn (Sale $sale): bool => $sale->payment_option === PaymentOption::PosTransfer)->sum('total_amount'),
            'usd_collected' => $usdCollected,
            'usd_iqd_equivalent' => (int) $sales->sum('received_usd_iqd_equivalent'),
            'opening_balance' => $session->opening_balance,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_closing_balance' => $expected,
            'actual_counted_cash' => $session->actual_counted_cash,
            'discrepancy_amount' => $session->discrepancy_amount,
        ];
    }
}
