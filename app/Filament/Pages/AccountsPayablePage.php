<?php

namespace App\Filament\Pages;

use App\Domain\Debts\SupplierPaymentService;
use App\Enums\DocumentStatus;
use App\Enums\NavigationGroup;
use App\Enums\PurchaseCategory;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\Money;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;
use UnitEnum;

class AccountsPayablePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Debts;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.accounts-payable-page';

    public string $search = '';

    public ?int $selectedSupplierId = null;

    public string $currencyCode = 'IQD';

    public string $paymentAmount = '0';

    public string $allocationMode = 'auto_oldest';

    /** @var array<int, int> */
    public array $selectedInvoiceIds = [];

    public ?int $financialAccountId = null;

    public string $paymentNotes = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.accounts_payable');
    }

    public function getTitle(): string
    {
        return __('erp.quick_actions.our_debts');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->can('view_accounts_payable') || $user?->can('view_supplier_debts') || false;
    }

    public function mount(): void
    {
        $this->financialAccountId = FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id');
    }

    public function selectSupplier(int $supplierId): void
    {
        $this->selectedSupplierId = $this->selectedSupplierId === $supplierId ? null : $supplierId;
        $this->selectedInvoiceIds = [];
        $supplier = Supplier::query()->find($supplierId);
        if ($supplier && $this->currencyCode === 'IQD') {
            $this->paymentAmount = (string) max(0, $supplier->current_balance);
        }
    }

    public function settleSelectedInvoices(SupplierPaymentService $service): void
    {
        if (! $this->selectedSupplierId) {
            return;
        }

        if (! auth()->user()?->can('make_supplier_payment')) {
            Notification::make()->title(__('erp.errors.invoice_edit_unauthorized'))->danger()->send();

            return;
        }

        try {
            $branchId = auth()->user()?->branch_id ?? Branch::query()->where('is_default', true)->value('id');
            $accountId = $this->financialAccountId ?? FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id');

            $manualAllocations = [];
            if ($this->allocationMode === 'manual' && ! empty($this->selectedInvoiceIds)) {
                $invoices = Purchase::query()
                    ->where('supplier_id', $this->selectedSupplierId)
                    ->whereIn('id', $this->selectedInvoiceIds)
                    ->where('remaining_amount', '>', 0)
                    ->get();
                foreach ($invoices as $inv) {
                    $manualAllocations[$inv->id] = $inv->remaining_amount;
                }
            }

            $payment = $service->paySupplier([
                'branch_id' => $branchId,
                'supplier_id' => $this->selectedSupplierId,
                'amount' => $this->currencyCode === 'IQD' ? (int) $this->paymentAmount : null,
                'original_amount' => $this->currencyCode === 'USD' ? $this->paymentAmount : null,
                'currency_code' => $this->currencyCode,
                'financial_account_id' => $accountId,
                'allocation_mode' => $this->allocationMode,
                'manual_allocations' => $manualAllocations,
                'notes' => $this->paymentNotes ?: 'Settled via Accounts Payable dashboard',
                'idempotency_key' => (string) Str::uuid(),
            ]);

            Notification::make()
                ->title("{$payment->receipt_number} — ".Money::format($payment->amount))
                ->success()
                ->send();

            $this->selectedInvoiceIds = [];
            $this->paymentAmount = '0';
            $this->paymentNotes = '';
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function getPayablesDataProperty(): array
    {
        $suppliers = Supplier::query()
            ->with(['purchases' => fn ($q) => $q
                ->with(['items', 'paymentAllocations'])
                ->where('status', DocumentStatus::Confirmed->value)
                ->orderByDesc('purchase_date'),
            ])
            ->when(trim($this->search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))
            ->get()
            ->map(function (Supplier $supplier): array {
                $balance = $supplier->current_balance;
                $unpaidPurchases = $supplier->purchases->where('remaining_amount', '>', 0);
                $overdue = $unpaidPurchases
                    ->filter(fn (Purchase $p): bool => $p->due_date && $p->due_date->isPast())
                    ->sum('remaining_amount');

                $categories = $supplier->purchases->pluck('purchase_category')->filter()->map(
                    fn ($cat): string => $cat instanceof PurchaseCategory ? $cat->value : (string) $cat
                )->unique()->values()->all();

                $lastPaymentDate = $supplier->ledgerEntries()
                    ->where('entry_type', 'payment')
                    ->latest('entry_date')
                    ->value('entry_date');

                return [
                    'supplier' => $supplier,
                    'balance' => $balance,
                    'unpaid_count' => $unpaidPurchases->count(),
                    'overdue_amount' => (int) $overdue,
                    'last_payment_date' => $lastPaymentDate,
                    'categories' => $categories,
                    'unpaid_purchases' => $unpaidPurchases,
                ];
            })
            ->filter(fn (array $row): bool => $row['balance'] > 0)
            ->sortByDesc('balance')
            ->values();

        $totals = [
            'total_payable' => $suppliers->sum('balance'),
            'total_overdue' => $suppliers->sum('overdue_amount'),
            'indebted_suppliers' => $suppliers->count(),
            'unpaid_invoices' => $suppliers->sum('unpaid_count'),
        ];

        return [
            'totals' => $totals,
            'rows' => $suppliers,
            'accounts' => FinancialAccount::query()->where('is_active', true)->get(),
        ];
    }
}
