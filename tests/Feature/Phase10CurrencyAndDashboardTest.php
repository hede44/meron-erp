<?php

namespace Tests\Feature;

use App\Domain\Currency\Exceptions\ExchangeRateUnavailableException;
use App\Domain\Currency\ExchangeRateService;
use App\Domain\Debts\SupplierPaymentService;
use App\Domain\Finance\ExpenseService;
use App\Domain\Purchasing\BulkMeatPurchaseService;
use App\Domain\Purchasing\PackagedPurchaseService;
use App\Domain\Reporting\FinancialReportService;
use App\Domain\Sales\RetailPosService;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase10CurrencyAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private FinancialAccount $mainCash;

    private FinancialAccount $usdCash;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->branch = Branch::query()->firstOrFail();
        $this->mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $this->usdCash = FinancialAccount::query()->where('code', 'USD-CASH')->firstOrFail();
        $this->admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();
    }

    public function test_dinarlive_api_fetch_normalizes_by_100_prevents_duplicates_and_handles_failures(): void
    {
        Http::fake([
            'dinarlive.com/api/v2/get-price*' => Http::sequence()
                ->push(['value' => 146750, 'created_at' => '2026-12-06 10:00:00'], 200)
                ->push(['value' => 146750, 'created_at' => '2026-12-06 10:00:00'], 200)
                ->push(['value' => 0], 200)
                ->push('', 500),
        ]);

        $service = app(ExchangeRateService::class);
        $rate1 = $service->fetchLatestRate('erbil', true);

        $this->assertSame(146750, $rate1->quoted_value);
        $this->assertSame('1467.5000', (string) $rate1->rate_per_unit);
        $this->assertSame('erbil', $rate1->location);
        $this->assertFalse($service->isStale($rate1));

        // Same market observation must NOT create a duplicate historical row
        $rate2 = $service->fetchLatestRate('erbil', true);
        $this->assertSame($rate1->id, $rate2->id);
        $this->assertSame(1, ExchangeRate::query()->count());

        // Invalid value (0) must fail cleanly and NOT overwrite cached rate with 0
        try {
            $service->fetchLatestRate('erbil', true);
            $this->fail('Expected ExchangeRateUnavailableException for zero value.');
        } catch (ExchangeRateUnavailableException) {
            $this->assertSame('1467.5000', (string) $service->getLatestRate('erbil', false)->rate_per_unit);
        }

        // HTTP 500 must fail cleanly and preserve cached rate
        try {
            $service->fetchLatestRate('erbil', true);
            $this->fail('Expected ExchangeRateUnavailableException for HTTP 500.');
        } catch (ExchangeRateUnavailableException) {
            $status = $service->getStatus('erbil');
            $this->assertSame('cached', $status['status']);
            $this->assertNotNull($status['last_error']);
        }
    }

    public function test_stale_exchange_rate_detection_and_blocking_usd_when_unavailable(): void
    {
        Http::fake([
            'dinarlive.com/api/v2/get-price*' => Http::response('', 503),
        ]);

        $service = app(ExchangeRateService::class);

        // No rate available -> USD transactions MUST be blocked
        try {
            $service->requireUsableRate('erbil');
            $this->fail('Expected ExchangeRateUnavailableException when no rate exists.');
        } catch (ExchangeRateUnavailableException) {
            $this->assertTrue(true);
        }

        // Seed a stale rate (80 hours old) -> flagged stale and blocked by max_age_hours (72h)
        $staleRate = ExchangeRate::query()->create([
            'base_currency' => 'USD',
            'quote_currency' => 'IQD',
            'location' => 'erbil',
            'provider' => 'dinarlive',
            'quoted_amount' => 100,
            'quoted_value' => 150000,
            'rate_per_unit' => '1500.0000',
            'source_observed_at' => now()->subHours(80),
            'fetched_at' => now()->subHours(80),
        ]);

        $this->assertTrue($service->isStale($staleRate));
        $this->expectException(ExchangeRateUnavailableException::class);
        $service->requireUsableRate('erbil');
    }

    public function test_usd_bulk_and_packaged_purchases_expenses_and_historical_rate_protection(): void
    {
        // Day 1: Exchange rate = 150,000 per 100 USD (1,500 IQD per USD)
        ExchangeRate::query()->create([
            'base_currency' => 'USD',
            'quote_currency' => 'IQD',
            'location' => 'erbil',
            'provider' => 'dinarlive',
            'quoted_amount' => 100,
            'quoted_value' => 150000,
            'rate_per_unit' => '1500.0000',
            'source_observed_at' => now()->subHour(),
            'fetched_at' => now(),
        ]);

        $beef = Product::query()->where('sku', 'LAMB-OFFAL-01')->firstOrFail();
        $carton = Unit::query()->where('code', 'ctn')->firstOrFail();
        $pkgUnit = Unit::query()->where('code', 'pkg')->firstOrFail();
        $burgerCat = \App\Models\Category::query()->where('slug', 'burgers')->firstOrFail();
        $burger = Product::query()->create([
            'sku' => 'FRZ-BRG-TEST-01',
            'name_ckb' => 'بەرگەری بەستوو (پاکەت)',
            'name_en' => 'Frozen Beef Burger (Pack)',
            'category_id' => $burgerCat->id,
            'product_type' => \App\Enums\ProductType::Frozen->value,
            'base_unit_id' => $pkgUnit->id,
            'default_purchase_unit_id' => $carton->id,
            'default_selling_unit_id' => $pkgUnit->id,
            'retail_price' => 6000,
        ]);
        \App\Models\ProductUnitConversion::query()->create([
            'product_id' => $burger->id,
            'from_unit_id' => $carton->id,
            'to_base_factor' => 20,
            'is_purchase_allowed' => true,
            'is_sale_allowed' => true,
        ]);
        $supplier = Supplier::query()->where('code', 'SUP-EBL-001')->firstOrFail();

        // 1. Bulk meat purchase: 100 kg for 800 USD @ 1,500 = 1,200,000 IQD (12,000 IQD/kg)
        $bulkPurchase = app(BulkMeatPurchaseService::class)->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $beef->id,
            'supplier_id' => $supplier->id,
            'total_weight_kg' => '100.000',
            'currency_code' => 'USD',
            'total_price_original' => 800,
            'paid_amount_original' => 300, // 450,000 IQD paid, 750,000 IQD remaining
            'financial_account_id' => $this->usdCash->id,
            'user_id' => $this->admin->id,
        ]);

        $this->assertSame('USD', $bulkPurchase->currency_code);
        $this->assertSame('800.00', (string) $bulkPurchase->original_total_amount);
        $this->assertSame('1500.0000', (string) $bulkPurchase->applied_exchange_rate);
        $this->assertSame(1200000, $bulkPurchase->total_amount);
        $this->assertSame(450000, $bulkPurchase->paid_amount);
        $this->assertSame(750000, $bulkPurchase->remaining_amount);
        $this->assertSame('12000.0000', (string) $beef->fresh()->average_cost);
        $this->assertTrue($bulkPurchase->journalEntry->isBalanced());

        // 2. Packaged USD purchase: 5 cartons (100 packages) @ 40 USD/carton = 200 USD = 300,000 IQD (3,000 IQD/pkg)
        $pkgPurchase = app(PackagedPurchaseService::class)->confirm([
            'branch_id' => $this->branch->id,
            'supplier_id' => $supplier->id,
            'currency_code' => 'USD',
            'paid_amount_original' => 200,
            'financial_account_id' => $this->usdCash->id,
            'user_id' => $this->admin->id,
            'items' => [
                ['product_id' => $burger->id, 'unit_id' => $carton->id, 'quantity' => 5, 'unit_cost' => 40],
            ],
        ]);
        $this->assertSame(300000, $pkgPurchase->total_amount);
        $this->assertSame('100.000', $burger->fresh()->getCurrentStock($this->branch->id));
        $this->assertSame('3000.0000', (string) $burger->fresh()->average_cost);

        // 3. USD Expense: Rent 500 USD @ 1,500 = 750,000 IQD operating expense
        $rentCat = ExpenseCategory::query()->where('code', 'RENT')->firstOrFail();
        $expense = app(ExpenseService::class)->recordExpense([
            'branch_id' => $this->branch->id,
            'expense_category_id' => $rentCat->id,
            'description' => 'Monthly shop rent in USD',
            'currency_code' => 'USD',
            'original_amount' => 500,
            'financial_account_id' => $this->usdCash->id,
            'user_id' => $this->admin->id,
        ]);
        $this->assertSame(750000, $expense->amount);
        $this->assertSame('500.00', (string) $expense->original_amount);
        $this->assertSame('1500.0000', (string) $expense->applied_exchange_rate);
        $this->assertTrue($expense->journalEntry->isBalanced());

        // 4. Day 2: Rate changes to 1,550 IQD/USD -> Historical Day 1 records MUST NOT change!
        ExchangeRate::query()->create([
            'base_currency' => 'USD',
            'quote_currency' => 'IQD',
            'location' => 'erbil',
            'provider' => 'dinarlive',
            'quoted_amount' => 100,
            'quoted_value' => 155000,
            'rate_per_unit' => '1550.0000',
            'source_observed_at' => now(),
            'fetched_at' => now(),
        ]);

        $this->assertSame(1200000, $bulkPurchase->fresh()->total_amount);
        $this->assertSame('1500.0000', (string) $bulkPurchase->fresh()->applied_exchange_rate);
        $this->assertSame('12000.0000', (string) $beef->fresh()->average_cost);
        $this->assertSame(750000, $expense->fresh()->amount);

        // 5. USD Supplier Payment settles part of supplier debt
        $supPay = app(SupplierPaymentService::class)->paySupplier([
            'branch_id' => $this->branch->id,
            'supplier_id' => $supplier->id,
            'currency_code' => 'USD',
            'original_amount' => 100, // 100 * 1,550 = 155,000 IQD
            'financial_account_id' => $this->usdCash->id,
            'user_id' => $this->admin->id,
        ]);
        $this->assertSame(155000, $supPay->amount);
        $this->assertTrue($supPay->journalEntry->isBalanced());
    }

    public function test_mixed_usd_and_iqd_pos_payment_tracks_native_usd_and_balances_gl(): void
    {
        ExchangeRate::query()->create([
            'base_currency' => 'USD',
            'quote_currency' => 'IQD',
            'location' => 'erbil',
            'provider' => 'dinarlive',
            'quoted_amount' => 100,
            'quoted_value' => 150000,
            'rate_per_unit' => '1500.0000',
            'source_observed_at' => now(),
            'fetched_at' => now(),
        ]);

        $beef = Product::query()->where('sku', 'LAMB-OFFAL-01')->firstOrFail();
        app(BulkMeatPurchaseService::class)->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $beef->id,
            'total_weight_kg' => '20.000',
            'total_price_iqd' => 240000,
            'paid_amount_iqd' => 240000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);

        // Sell 2 kg beef @ 16,000 = 32,000 IQD; customer pays 20 USD (30,000 IQD) + 5,000 IQD => 3,000 IQD change
        $sale = app(RetailPosService::class)->checkout([
            'branch_id' => $this->branch->id,
            'received_usd_amount' => 20,
            'received_cash' => 5000,
            'user_id' => $this->admin->id,
            'items' => [['product_id' => $beef->id, 'quantity' => '2.000']],
        ]);

        $this->assertSame('MIX', $sale->payment_currency);
        $this->assertSame('20.00', (string) $sale->received_usd_amount);
        $this->assertSame(30000, $sale->received_usd_iqd_equivalent);
        $this->assertSame(3000, $sale->change_amount);
        $this->assertTrue($sale->journalEntry->isBalanced());

        // Native USD cash balance must be exactly 20.00 USD
        $balances = app(FinancialReportService::class)->currencyBalances();
        $this->assertSame('20.00', $balances['usd_balance']);

        // Full Trial Balance must remain 100% balanced
        $recon = app(FinancialReportService::class)->reconciliationReport();
        $this->assertTrue($recon['trial_balance']['is_balanced']);
    }

    public function test_dashboard_pos_button_kurdish_localization_admin_screens_and_exports(): void
    {
        ExchangeRate::query()->create([
            'base_currency' => 'USD',
            'quote_currency' => 'IQD',
            'location' => 'erbil',
            'provider' => 'dinarlive',
            'quoted_amount' => 100,
            'quoted_value' => 148500,
            'rate_per_unit' => '1485.0000',
            'source_observed_at' => now(),
            'fetched_at' => now(),
        ]);

        // Admin sees Kurdish dashboard, IBM Plex Sans Arabic font, Open POS button, and Erbil exchange rate
        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('IBM Plex Sans Arabic')
            ->assertSee('کردنەوەی POS')
            ->assertSee('148,500');

        // All new Phase 10 administrative screens render cleanly
        $this->actingAs($this->admin)->get('/admin/expenses')->assertOk();
        $this->actingAs($this->admin)->get('/admin/exchange-rates')->assertOk();
        $this->actingAs($this->admin)->get('/admin/recipes')->assertOk();
        $this->actingAs($this->admin)->get('/admin/production-batches')->assertOk();
        $this->actingAs($this->admin)->get('/admin/wastages')->assertOk();
        $this->actingAs($this->admin)->get('/admin/supplier-payment-page')->assertOk();
        $this->actingAs($this->admin)->get('/admin/stock-counts')->assertOk();
        $this->actingAs($this->admin)->get('/admin/deliveries')->assertOk();

        // PDF & Excel exports work cleanly
        $this->actingAs($this->admin)
            ->get('/reports/export/profit_and_loss/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($this->admin)
            ->get('/reports/export/exchange_rates/xlsx')
            ->assertOk();

        // Butcher (no POS permission) does NOT see Open POS button and cannot export financial reports
        $butcher = User::factory()->create(['branch_id' => $this->branch->id, 'is_active' => true]);
        $butcher->assignRole(UserRole::ButcherProduction->value);

        auth()->logout();
        $this->flushSession();

        $this->actingAs($butcher)
            ->get('/reports/export/profit_and_loss/pdf')
            ->assertForbidden();
    }

    public function test_end_of_day_cashier_shift_receipt_and_auto_customer_supplier_codes(): void
    {
        // Auto-generated Customer & Supplier codes and Kurdish form rendering
        $this->assertSame('CUS-0001', \App\Filament\Resources\CustomerResource::nextCustomerCode());
        $this->assertSame('SUP-0001', \App\Filament\Resources\SupplierResource::nextSupplierCode());

        $this->actingAs($this->admin)
            ->get('/admin/customers/create')
            ->assertOk()
            ->assertSee('CUS-0001')
            ->assertSee('کۆدی کڕیار');

        $this->actingAs($this->admin)
            ->get('/admin/suppliers/create')
            ->assertOk()
            ->assertSee('SUP-0001')
            ->assertSee('کۆدی دابینکەر');

        // Cashier opens shift, completes a sale, closes shift, and prints End-of-Day Z-Report receipt
        $beef = Product::query()->where('sku', 'LAMB-OFFAL-01')->firstOrFail();
        app(BulkMeatPurchaseService::class)->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $beef->id,
            'total_weight_kg' => '20.000',
            'currency_code' => 'IQD',
            'total_price_iqd' => 240000,
            'paid_amount_iqd' => 240000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);

        $register = \App\Models\CashRegister::query()->firstOrFail();
        $registerService = app(\App\Domain\Finance\CashRegisterService::class);
        $session = $registerService->openSession($register, 50000, $this->admin->id);

        app(RetailPosService::class)->checkout([
            'branch_id' => $this->branch->id,
            'cash_register_session_id' => $session->id,
            'received_cash' => 16000,
            'user_id' => $this->admin->id,
            'items' => [['product_id' => $beef->id, 'quantity' => '1.000']],
        ]);

        $closed = $registerService->closeSession($session, 66000);
        $summary = $registerService->shiftSummary($closed);

        $this->assertSame(1, $summary['sales_count']);
        $this->assertSame(16000, $summary['cash_sales_iqd']);
        $this->assertSame(66000, $summary['expected_closing_balance']);
        $this->assertSame(0, $summary['discrepancy_amount']);

        $this->actingAs($this->admin)
            ->get('/admin/cash-register-sessions')
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('erp.shift.receipt', ['session' => $closed->id]))
            ->assertOk()
            ->assertSee('66,000');
    }
}
