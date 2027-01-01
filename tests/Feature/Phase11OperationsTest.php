<?php

namespace Tests\Feature;

use App\Domain\Inventory\MeatStockPoolService;
use App\Domain\Inventory\StockService;
use App\Domain\Pricing\SellingPriceService;
use App\Domain\Production\ProductionService;
use App\Domain\Purchasing\MeatPurchaseService;
use App\Domain\Purchasing\SellerLookupService;
use App\Domain\Reporting\FinancialReportService;
use App\Domain\Reporting\ProfitabilityPerKgService;
use App\Domain\Reporting\ReportExportService;
use App\Domain\Sales\InvoiceCorrectionService;
use App\Domain\Sales\RetailPosService;
use App\Domain\Sales\SaleReturnService;
use App\Enums\InventoryMode;
use App\Enums\ProductType;
use App\Enums\PurchaseCategory;
use App\Enums\UserRole;
use App\Filament\Pages\AccountsPayablePage;
use App\Filament\Pages\InventoryDashboardPage;
use App\Filament\Pages\MeatPurchasePage;
use App\Filament\Pages\ProfitabilityPerKgPage;
use App\Filament\Pages\QuickPriceManagementPage;
use App\Filament\Pages\ReportsCenterPage;
use App\Filament\Widgets\DashboardQuickActionsWidget;
use App\Livewire\Pos\PosTerminalComponent;
use App\Models\Branch;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\FinancialAccount;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Policies\SalePolicy;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\CoreFoundationSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Phase11OperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            ChartOfAccountsSeeder::class,
            CoreFoundationSeeder::class,
            CatalogSeeder::class,
            ExpenseCategorySeeder::class,
        ]);
    }

    public function test_dashboard_quick_actions_respect_user_permissions(): void
    {
        $branch = Branch::query()->firstOrFail();

        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();
        $this->actingAs($admin);

        $widget = new DashboardQuickActionsWidget;
        $this->assertCount(11, $widget->getButtons());
        $this->assertTrue(MeatPurchasePage::canAccess());
        $this->assertTrue(AccountsPayablePage::canAccess());
        $this->assertTrue(QuickPriceManagementPage::canAccess());
        $this->assertTrue(InventoryDashboardPage::canAccess());
        $this->assertTrue(ReportsCenterPage::canAccess());
        $this->assertTrue(ProfitabilityPerKgPage::canAccess());

        $cashier = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $cashier->assignRole(UserRole::Cashier->value);
        $this->actingAs($cashier);

        $cashierButtons = $widget->getButtons();
        $this->assertCount(1, $cashierButtons); // POS only
        $this->assertSame(route('erp.pos'), $cashierButtons[0]['url']);
        $this->assertFalse(AccountsPayablePage::canAccess());
        $this->assertFalse(QuickPriceManagementPage::canAccess());
        $this->assertFalse(ReportsCenterPage::canAccess());
        $this->assertFalse(ProfitabilityPerKgPage::canAccess());
    }

    public function test_market_live_animal_weight_is_not_immediately_saleable_until_yield_is_recorded(): void
    {
        $branch = Branch::query()->firstOrFail();
        $lambPool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $lamb = Product::query()->where('sku', 'KEBAB-LAMB-01')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();

        $stockService = app(StockService::class);
        $meatPurchase = app(MeatPurchaseService::class);
        $poolService = app(MeatStockPoolService::class);

        $this->assertSame('0.000', $stockService->currentStock($branch->id, $lamb->id));

        // Buy 4 live lambs weighing 180 kg live weight
        $purchase = $meatPurchase->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Market->value,
            'meat_stock_pool_id' => $lambPool->id,
            'animal_count' => 4,
            'live_weight_kg' => '180.000',
            'seller_name' => 'Kaka Azad Market',
            'total_price_iqd' => 1400000,
            'paid_amount_iqd' => 1400000,
            'financial_account_id' => $mainCash->id,
        ]);

        $this->assertFalse($purchase->is_yield_processed);
        // Live weight MUST NOT become saleable meat inventory
        $this->assertSame('0.000', $stockService->currentStock($branch->id, $lamb->id));
        $this->assertNull($purchase->supplier_id); // Cash purchase without mandatory registered supplier

        // Record actual slaughter yield = 100.000 kg usable meat
        $processed = $poolService->recordMarketPurchaseYield($purchase, [
            'carcass_weight_kg' => '108.000',
            'usable_weight_kg' => '100.000',
        ]);

        $this->assertTrue($processed->is_yield_processed);
        $this->assertSame('100.000', $stockService->currentStock($branch->id, $lamb->id));
        $this->assertSame('14000.0000', $lambPool->fresh()->average_cost);
    }

    public function test_clean_meat_capitalizes_acquisition_costs_without_double_counting_and_creates_lightweight_supplier_on_credit(): void
    {
        $branch = Branch::query()->firstOrFail();
        $veal = Product::query()->where('sku', 'VEAL-SOFT-01')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();

        $meatPurchase = app(MeatPurchaseService::class);
        $lookup = app(SellerLookupService::class);
        $reportService = app(FinancialReportService::class);

        // Clean meat: 100 kg = 900,000 + Transport 20,000 + Prep 30,000 = 950,000 (9,500 IQD/kg)
        $purchase = $meatPurchase->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::CleanMeat->value,
            'product_id' => $veal->id,
            'usable_weight_kg' => '100.000',
            'seller_name' => 'Butcher Sherwan',
            'seller_phone' => '+9647501234567',
            'total_price_iqd' => 900000,
            'paid_amount_iqd' => 400000, // 500,000 remaining debt
            'transportation_cost' => 20000,
            'preparation_cost' => 30000,
            'financial_account_id' => $mainCash->id,
        ]);

        $this->assertNotNull($purchase->supplier_id);
        $supplier = Supplier::query()->findOrFail($purchase->supplier_id);
        $this->assertTrue($supplier->is_lightweight);
        $this->assertSame(500000, $supplier->current_balance);
        $this->assertSame('9500.0000', $veal->meatStockPool->fresh()->average_cost);

        // Autocomplete finds the entered seller without duplicates
        $suggestions = $lookup->searchSuggestions('Sherwan');
        $this->assertArrayHasKey('Butcher Sherwan', $suggestions);

        // Second purchase with same lowercase/trimmed name reuses existing supplier (no duplicates)
        $purchase2 = $meatPurchase->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'product_id' => $veal->id,
            'usable_weight_kg' => '50.000',
            'seller_name' => ' butcher sherwan ',
            'total_price_iqd' => 475000,
            'paid_amount_iqd' => 0,
            'financial_account_id' => $mainCash->id,
        ]);

        $this->assertSame($supplier->id, $purchase2->supplier_id);
        $this->assertSame(1, Supplier::query()->where('name', 'Butcher Sherwan')->count());

        // Operating expenses (6000) MUST NOT include capitalized acquisition expenses
        $pnl = $reportService->profitAndLoss(now()->toDateString(), now()->toDateString());
        $this->assertSame(0, $pnl['operating_expenses']);

        $recon = $reportService->reconciliationReport();
        $this->assertTrue($recon['trial_balance']['is_balanced']);
        $this->assertSame($recon['inventory']['gl_balance'], $recon['inventory']['batch_valuation']);
        $this->assertSame($recon['accounts_payable']['gl_balance'], $recon['accounts_payable']['supplier_subledger']);
    }

    public function test_shared_lamb_stock_pool_deducts_across_cuts_without_duplication_and_separates_individual_cuts(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lambPool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $lambGeneral = Product::query()->where('sku', 'LAMB-WHOLE-01')->firstOrFail();
        $lambLeg = Product::query()->where('sku', 'LAMB-LEG-01')->firstOrFail();
        $lambRibs = Product::query()->where('sku', 'LAMB-RIBS-01')->firstOrFail();

        $stockService = app(StockService::class);
        $meatPurchase = app(MeatPurchaseService::class);
        $posService = app(RetailPosService::class);
        $productionService = app(ProductionService::class);

        // Purchase 50 kg of lamb into shared pool @ 16,000 IQD/kg
        $meatPurchase->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::CleanMeat->value,
            'meat_stock_pool_id' => $lambPool->id,
            'usable_weight_kg' => '50.000',
            'seller_name' => 'Erbil Meat Depot',
            'total_price_iqd' => 800000,
            'paid_amount_iqd' => 800000,
            'financial_account_id' => $mainCash->id,
        ]);

        // All cuts show the shared pool's 50.000 kg (never 50 x 4)
        $this->assertSame('50.000', $stockService->currentStock($branch->id, $lambLeg->id));
        $this->assertSame('50.000', $stockService->currentStock($branch->id, $lambRibs->id));

        // Sell 5 kg leg, 3 kg ribs, 4.5 kg standard lamb = 12.5 kg sold => 37.500 kg remaining
        $posService->checkout([
            'branch_id' => $branch->id,
            'items' => [
                ['product_id' => $lambLeg->id, 'quantity' => '5.000'],
                ['product_id' => $lambRibs->id, 'quantity' => '3.000'],
                ['product_id' => $lambGeneral->id, 'quantity' => '4.500'],
            ],
        ]);

        $this->assertSame('37.500', $stockService->currentPoolStock($branch->id, $lambPool->id));
        $this->assertSame('37.500', $stockService->currentStock($branch->id, $lambLeg->id));

        // Individually tracked processed cut from meat cutting is strictly separate from pool
        $kg = Unit::query()->where('code', 'kg')->firstOrFail();
        $catLamb = Category::query()->where('slug', 'lamb')->firstOrFail();
        $packedCut = Product::query()->create([
            'sku' => 'LAMB-CHOP-IND',
            'name_ckb' => 'چۆپی بەرخی پاکەتکراو',
            'name_en' => 'Individually Tracked Lamb Chops',
            'category_id' => $catLamb->id,
            'inventory_mode' => InventoryMode::Individual->value,
            'product_type' => ProductType::WeightBased->value,
            'base_unit_id' => $kg->id,
            'default_purchase_unit_id' => $kg->id,
            'default_selling_unit_id' => $kg->id,
            'retail_price' => 26000,
            'wholesale_price' => 24000,
            'min_selling_price' => 21000,
        ]);

        $productionService->confirmBatch([
            'branch_id' => $branch->id,
            'batch_type' => 'meat_cutting',
            'waste_weight' => '1.500',
            'inputs' => [['product_id' => $lambGeneral->id, 'base_quantity' => '10.000']],
            'outputs' => [['product_id' => $packedCut->id, 'base_quantity' => '8.500', 'output_type' => 'premium_cut']],
        ]);

        // Pool went from 37.5 -> 27.5; individual cut now independently holds 8.500 kg
        $this->assertSame('27.500', $stockService->currentPoolStock($branch->id, $lambPool->id));
        $this->assertSame('8.500', $stockService->currentStock($branch->id, $packedCut->id));
    }

    public function test_pos_optional_customer_name_discounts_limits_dual_currency_receipts_and_autoprint(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lamb = Product::query()->where('sku', 'KEBAB-LAMB-01')->firstOrFail();
        $pool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();

        ExchangeRate::query()->create([
            'base_currency' => 'USD',
            'quote_currency' => 'IQD',
            'location' => 'erbil',
            'provider' => 'dinarlive',
            'quoted_amount' => 100,
            'quoted_value' => 150000,
            'rate_per_unit' => '1500.0000',
            'source_observed_at' => now()->subMinutes(5),
            'fetched_at' => now()->subMinutes(5),
        ]);

        app(MeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::CleanMeat->value,
            'meat_stock_pool_id' => $pool->id,
            'usable_weight_kg' => '40.000',
            'total_price_iqd' => 600000,
            'paid_amount_iqd' => 600000,
            'financial_account_id' => $mainCash->id,
        ]);

        $cashier = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $cashier->assignRole(UserRole::Cashier->value);

        // Cashier discount exceeding 5% limit is blocked server-side unless manager approves
        $posService = app(RetailPosService::class);
        try {
            $posService->checkout([
                'branch_id' => $branch->id,
                'user_id' => $cashier->id,
                'customer_free_name' => 'Kak Soran',
                'invoice_discount_type' => 'percentage',
                'invoice_discount_value' => 20, // Exceeds 5% limit
                'items' => [['product_id' => $lamb->id, 'quantity' => '2.000']],
            ]);
            $this->fail('Expected cashier excessive discount to be blocked.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('exceeds cashier limit', $exception->getMessage());
        }

        // Valid Livewire POS flow with optional customer name, hold/resume preservation, and auto-print dispatch
        $this->actingAs($cashier);

        Livewire::test(PosTerminalComponent::class)
            ->call('addProductToCart', $lamb->id, '5.000') // 5 * 22,000 = 110,000 IQD
            ->set('customerFreeName', 'Kak Soran')
            ->set('invoiceDiscountType', 'fixed')
            ->set('invoiceDiscountValue', 5000) // Allowed within 5%/10,000 limit
            ->call('holdOrder')
            ->assertSet('customerFreeName', '')
            ->assertCount('cart', 0);

        $heldId = \App\Models\HeldOrder::query()->latest()->value('id');

        $component = Livewire::test(PosTerminalComponent::class)
            ->call('resumeOrder', $heldId)
            ->assertSet('customerFreeName', 'Kak Soran')
            ->assertSet('invoiceDiscountValue', 5000)
            ->call('checkout')
            ->assertDispatched('pos-auto-print')
            ->assertSet('customerFreeName', '')
            ->assertCount('cart', 0);

        // Second click with same cleared cart & new idempotency cannot double-charge; verify sale snapshot & receipt
        $sale = Sale::query()->latest('id')->firstOrFail();
        $this->assertSame('Kak Soran', $sale->customer_free_name);
        $this->assertSame(105000, $sale->total_amount);
        $this->assertSame(5000, $sale->items->first()->allocated_invoice_discount);
        $this->assertSame('1500.0000', $sale->applied_exchange_rate);

        // Change exchange rate today -> old receipt reprint must still show 1,500 IQD/USD ($70.00)
        ExchangeRate::query()->create([
            'base_currency' => 'USD',
            'quote_currency' => 'IQD',
            'location' => 'erbil',
            'provider' => 'dinarlive',
            'quoted_amount' => 100,
            'quoted_value' => 160000,
            'rate_per_unit' => '1600.0000',
            'source_observed_at' => now(),
            'fetched_at' => now(),
        ]);

        $response = $this->get(route('erp.receipt.print', ['sale' => $sale->id]));
        $response->assertOk();
        $response->assertSee('Kak Soran');
        $response->assertSee('$70.00');
        $response->assertSee('1,500.00');
    }

    public function test_cashier_24h_invoice_correction_restrictions_and_atomic_reconciliation(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lamb = Product::query()->where('sku', 'KEBAB-LAMB-01')->firstOrFail();

        app(MeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::CleanMeat->value,
            'product_id' => $lamb->id,
            'usable_weight_kg' => '30.000',
            'total_price_iqd' => 450000,
            'paid_amount_iqd' => 450000,
            'financial_account_id' => $mainCash->id,
        ]);

        $cashier1 = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $cashier1->assignRole(UserRole::Cashier->value);
        $cashier2 = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $cashier2->assignRole(UserRole::Cashier->value);
        $manager = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $manager->assignRole(UserRole::Manager->value);

        $sale = app(RetailPosService::class)->checkout([
            'branch_id' => $branch->id,
            'user_id' => $cashier1->id,
            'items' => [['product_id' => $lamb->id, 'quantity' => '4.000']],
        ]);

        $policy = app(SalePolicy::class);
        $correctionService = app(InvoiceCorrectionService::class);

        // Cashier2 cannot edit Cashier1's invoice
        $this->assertFalse($policy->correct($cashier2, $sale));
        try {
            $correctionService->correctSale($sale, ['items' => [['product_id' => $lamb->id, 'quantity' => '3.000']]], 'Wrong cashier', $cashier2);
            $this->fail('Cashier2 should be blocked.');
        } catch (AuthorizationException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }

        // Cashier1 CAN correct own invoice within 24h
        $this->assertTrue($policy->correct($cashier1, $sale));
        $corrected = $correctionService->correctSale(
            $sale,
            ['items' => [['product_id' => $lamb->id, 'quantity' => '2.500']]],
            'Customer changed order weight',
            $cashier1,
        );

        $this->assertSame('reversed', $sale->fresh()->status->value);
        $this->assertSame(2, $corrected->revision_number);
        $this->assertSame(55000, $corrected->total_amount);
        // Net stock: 30 - 2.5 = 27.500 kg
        $this->assertSame('27.500', app(StockService::class)->currentStock($branch->id, $lamb->id));
        $this->assertCount(1, $corrected->revisions);

        // After 24h, cashier1 is blocked while manager remains authorized
        $corrected->forceFill(['confirmed_at' => now()->subHours(26)])->save();
        $this->assertFalse($policy->correct($cashier1->fresh(), $corrected));
        $this->assertTrue($policy->correct($manager, $corrected));

        $recon = app(FinancialReportService::class)->reconciliationReport();
        $this->assertTrue($recon['trial_balance']['is_balanced']);
        $this->assertSame($recon['inventory']['gl_balance'], $recon['inventory']['batch_valuation']);
    }

    public function test_price_history_per_kg_profitability_and_pdf_excel_reports(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $beef = Product::query()->where('sku', 'VEAL-LEG-01')->firstOrFail();

        // Set standard retail price = 12,000 IQD/kg and record history
        app(SellingPriceService::class)->updatePrices([
            ['product_id' => $beef->id, 'retail_price' => 12000, 'reason' => 'Season baseline'],
        ]);
        $this->assertSame(1, ProductPriceHistory::query()->where('product_id', $beef->id)->count());

        // Example from spec 11.21: 100 kg @ 7,000 + 300 kg @ 9,000 = 400 kg @ 8,500 avg cost
        $meatPurchase = app(MeatPurchaseService::class);
        $meatPurchase->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::CleanMeat->value,
            'product_id' => $beef->id,
            'usable_weight_kg' => '100.000',
            'total_price_iqd' => 700000,
            'paid_amount_iqd' => 700000,
            'financial_account_id' => $mainCash->id,
        ]);
        $meatPurchase->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::CleanMeat->value,
            'product_id' => $beef->id,
            'usable_weight_kg' => '300.000',
            'total_price_iqd' => 2700000,
            'paid_amount_iqd' => 2700000,
            'financial_account_id' => $mainCash->id,
        ]);

        // Sell 50 kg @ 12,000 = 600,000 revenue, 425,000 COGS, 175,000 profit = 3,500/kg
        app(RetailPosService::class)->checkout([
            'branch_id' => $branch->id,
            'items' => [['product_id' => $beef->id, 'quantity' => '50.000']],
        ]);

        $perKg = app(ProfitabilityPerKgService::class)->weightBasedReport(now()->toDateString(), now()->toDateString());
        $beefRow = collect($perKg['rows'])->firstWhere('sku', 'VEAL-LEG-01');

        $this->assertNotNull($beefRow);
        $this->assertSame('50.000', $beefRow['sold_kg']);
        $this->assertSame(600000, $beefRow['net_revenue']);
        $this->assertSame(425000, $beefRow['actual_cogs']);
        $this->assertSame(175000, $beefRow['total_gross_profit']);
        $this->assertSame(3500, $beefRow['actual_gross_profit_per_kg']);

        // Partial sales return with over-return protection & non-resellable waste check
        $sale = Sale::query()->latest('id')->firstOrFail();
        $returnService = app(SaleReturnService::class);
        $returnService->confirmReturn(
            $sale,
            [['sale_item_id' => $sale->items->first()->id, 'base_quantity' => '10.000', 'is_resellable' => false]],
            'cash_refund',
            $mainCash->id,
            'Spoiled cut',
            null,
            true,
        );

        try {
            $returnService->confirmReturn(
                $sale,
                [['sale_item_id' => $sale->items->first()->id, 'base_quantity' => '45.000', 'is_resellable' => true]],
                'cash_refund',
                $mainCash->id,
                'Exceeds remaining',
            );
            $this->fail('Should prevent returning more than original sold quantity minus previous returns.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('exceeds remaining returnable quantity', $exception->getMessage());
        }

        // Verify Comprehensive Business Report + Kurdish RTL PDF + OpenSpout Excel exports
        $exporter = app(ReportExportService::class);
        $pdf = $exporter->generatePdf('comprehensive_business', now()->toDateString(), now()->toDateString());
        $this->assertStringStartsWith('%PDF', $pdf);

        $xlsxPath = $exporter->generateXlsx('profitability_per_kg', now()->toDateString(), now()->toDateString());
        $this->assertFileExists($xlsxPath);
        @unlink($xlsxPath);
    }

    public function test_cashier_can_edit_and_return_own_recent_invoice_directly_inside_pos(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lamb = Product::query()->where('sku', 'KEBAB-LAMB-01')->firstOrFail();

        app(MeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'product_id' => $lamb->id,
            'usable_weight_kg' => '20.000',
            'total_price_iqd' => 320000,
            'paid_amount_iqd' => 320000,
            'financial_account_id' => $mainCash->id,
        ]);

        $cashier = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $cashier->assignRole(UserRole::Cashier->value);
        $this->actingAs($cashier);

        $sale = app(RetailPosService::class)->checkout([
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'items' => [['product_id' => $lamb->id, 'quantity' => '4.000']],
        ]);

        // Load invoice directly into POS cart, update weight from 4 kg -> 2 kg, and save correction
        Livewire::test(PosTerminalComponent::class)
            ->call('startEditingInvoice', $sale->id)
            ->assertSet('editingSaleId', $sale->id)
            ->call('updateQuantity', 0, '2.000')
            ->set('receivedCash', 44000)
            ->set('correctionReason', 'Wrong scale weight entered')
            ->call('checkout')
            ->assertSet('editingSaleId', null);

        $corrected = $sale->fresh()->correctedBy;
        $this->assertNotNull($corrected);
        $this->assertSame(44000, $corrected->total_amount);
        $this->assertSame('18.000', app(StockService::class)->currentStock($branch->id, $lamb->id));

        // Perform a partial return directly inside the POS screen
        Livewire::test(PosTerminalComponent::class)
            ->call('openReturnModal', $corrected->id)
            ->set('returnItems.0.quantity', '0.500')
            ->set('returnItems.0.is_resellable', true)
            ->set('returnReason', 'Cut returned in POS')
            ->call('submitPosReturn')
            ->assertSet('returningSaleId', null);

        $this->assertSame('18.500', app(StockService::class)->currentStock($branch->id, $lamb->id));
    }

    public function test_butcher_purchase_page_supports_selecting_specific_product_alongside_meat_category(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lambPool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $lambLiver = Product::query()->where('sku', 'LAMB-LIVER-01')->firstOrFail();

        $owner = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);
        $this->actingAs($owner);

        Livewire::test(MeatPurchasePage::class)
            ->call('switchMode', PurchaseCategory::Butcher->value)
            ->set('data.meat_stock_pool_id', $lambPool->id)
            ->set('data.product_id', $lambLiver->id)
            ->set('data.seller_name', 'قەسابی ئازاد')
            ->set('data.usable_weight_kg', '15.000')
            ->set('data.total_price', 240000)
            ->set('data.payment_mode', 'paid_all')
            ->set('data.financial_account_id', $mainCash->id)
            ->call('confirmPurchase')
            ->assertHasNoFormErrors();

        $purchase = Purchase::query()->with('items')->latest('id')->first();
        $this->assertNotNull($purchase);
        $this->assertSame(PurchaseCategory::Butcher, $purchase->purchase_category);
        $this->assertSame($lambPool->id, $purchase->meat_stock_pool_id);
        $this->assertSame('قەسابی ئازاد', $purchase->seller_name);
        $this->assertSame($lambLiver->id, $purchase->items->first()?->product_id);
        $this->assertSame($lambLiver->name_ckb, $purchase->items->first()?->product_name_snapshot);

        $lambWhole = Product::query()->where('sku', 'LAMB-WHOLE-01')->firstOrFail();
        $this->assertSame('15.000', app(StockService::class)->currentStock($branch->id, $lambLiver->id));
        $this->assertSame('15.000', app(StockService::class)->currentStock($branch->id, $lambWhole->id));
    }

    public function test_reset_transactions_command_resets_all_buying_and_selling_receipts_to_zero(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lambPool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $lamb = Product::query()->where('sku', 'LAMB-WHOLE-01')->firstOrFail();

        app(MeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'meat_stock_pool_id' => $lambPool->id,
            'product_id' => $lamb->id,
            'usable_weight_kg' => '25.000',
            'total_price_iqd' => 350000,
            'paid_amount_iqd' => 350000,
            'financial_account_id' => $mainCash->id,
        ]);

        app(RetailPosService::class)->checkout([
            'branch_id' => $branch->id,
            'items' => [['product_id' => $lamb->id, 'quantity' => '2.000']],
        ]);

        $this->assertGreaterThan(0, Purchase::query()->count());
        $this->assertGreaterThan(0, Sale::query()->count());

        $this->artisan('erp:reset-transactions', ['--force' => true])
            ->assertExitCode(0);

        $this->assertSame(0, Purchase::query()->count());
        $this->assertSame(0, Sale::query()->count());
        $this->assertSame('0.000', app(StockService::class)->currentStock($branch->id, $lamb->id));
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('invoice_sequences')->max('current_number'));
        $this->assertGreaterThan(0, Product::query()->count());
    }

    public function test_creating_a_product_in_lamb_or_veal_category_automatically_shares_stock_pool(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lambCategory = Category::query()->where('slug', 'lamb')->firstOrFail();
        $beefCategory = Category::query()->where('slug', 'beef')->firstOrFail();
        $lambPool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $vealPool = MeatStockPool::query()->where('code', 'POOL-VEAL')->firstOrFail();

        $owner = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);
        $this->actingAs($owner);

        // Creating a product under Lamb category via Filament ProductResource automatically selects SharedPool + POOL-LAMB
        Livewire::test(\App\Filament\Resources\ProductResource\Pages\CreateProduct::class)
            ->fillForm([
                'name_ckb' => 'پارچەی تایبەتی بەرخ',
                'category_id' => $lambCategory->id,
                'retail_price' => 23000,
                'wholesale_price' => 21000,
            ])
            ->assertFormSet([
                'inventory_mode' => InventoryMode::SharedPool,
                'meat_stock_pool_id' => $lambPool->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        // Creating a product under Veal/Beef category automatically selects SharedPool + POOL-VEAL
        Livewire::test(\App\Filament\Resources\ProductResource\Pages\CreateProduct::class)
            ->fillForm([
                'name_ckb' => 'پارچەی تایبەتی گۆلک',
                'category_id' => $beefCategory->id,
                'retail_price' => 21000,
                'wholesale_price' => 19500,
            ])
            ->assertFormSet([
                'inventory_mode' => InventoryMode::SharedPool,
                'meat_stock_pool_id' => $vealPool->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $customLamb = Product::query()->where('name_ckb', 'پارچەی تایبەتی بەرخ')->firstOrFail();
        $customVeal = Product::query()->where('name_ckb', 'پارچەی تایبەتی گۆلک')->firstOrFail();

        $this->assertSame($lambPool->id, $customLamb->meat_stock_pool_id);
        $this->assertSame($vealPool->id, $customVeal->meat_stock_pool_id);

        // Buy bulk Lamb (40 kg) & bulk Veal (60 kg) -> custom category products immediately reflect stock
        $meatService = app(MeatPurchaseService::class);
        $meatService->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'meat_stock_pool_id' => $lambPool->id,
            'usable_weight_kg' => '40.000',
            'total_price_iqd' => 560000,
            'paid_amount_iqd' => 560000,
            'financial_account_id' => $mainCash->id,
        ]);

        $meatService->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'meat_stock_pool_id' => $vealPool->id,
            'usable_weight_kg' => '60.000',
            'total_price_iqd' => 780000,
            'paid_amount_iqd' => 780000,
            'financial_account_id' => $mainCash->id,
        ]);

        $stockService = app(StockService::class);
        $this->assertSame('40.000', $stockService->currentStock($branch->id, $customLamb->id));
        $this->assertSame('60.000', $stockService->currentStock($branch->id, $customVeal->id));
    }

    public function test_spleen_and_veal_shank_buy_in_kg_and_sell_by_piece_with_editable_kg_deduction(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lambPool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $vealPool = MeatStockPool::query()->where('code', 'POOL-VEAL')->firstOrFail();
        $lambSpleen = Product::query()->where('sku', 'LAMB-SPLEEN-01')->firstOrFail();
        $vealShank = Product::query()->where('sku', 'VEAL-SHANK-01')->firstOrFail();
        $pcsUnit = Unit::query()->where('code', 'pcs')->firstOrFail();

        $owner = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);
        $this->actingAs($owner);

        // Buy Lamb & Veal in KG (10.000 kg each)
        $meatService = app(MeatPurchaseService::class);
        $meatService->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'meat_stock_pool_id' => $lambPool->id,
            'product_id' => $lambSpleen->id,
            'usable_weight_kg' => '10.000',
            'total_price_iqd' => 120000,
            'paid_amount_iqd' => 120000,
            'financial_account_id' => $mainCash->id,
        ]);

        $meatService->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'meat_stock_pool_id' => $vealPool->id,
            'product_id' => $vealShank->id,
            'usable_weight_kg' => '10.000',
            'total_price_iqd' => 140000,
            'paid_amount_iqd' => 140000,
            'financial_account_id' => $mainCash->id,
        ]);

        // Sell 3 pieces of سیپەلاک بەرخ in POS -> deducts 3 * 0.500 = 1.500 kg (leaves 8.500 kg)
        Livewire::test(PosTerminalComponent::class)
            ->call('addProductToCart', $lambSpleen->id, '1.000')
            ->call('stepQuantity', 0, 2.0)
            ->assertSet('cart.0.unit_id', $pcsUnit->id)
            ->assertSet('cart.0.is_piece_converted', true)
            ->assertSet('cart.0.conversion_factor', '0.500')
            ->set('receivedCash', 42000)
            ->call('checkout');

        $this->assertSame('8.500', app(StockService::class)->currentStock($branch->id, $lambSpleen->id));
        $spleenSaleItem = Sale::query()->with('items')->latest('id')->firstOrFail()->items->firstOrFail();
        $this->assertSame('دانە', $spleenSaleItem->unit_name_snapshot);
        $this->assertSame('3.000', $spleenSaleItem->quantity);
        $this->assertSame('1.500', $spleenSaleItem->base_quantity);

        // Sell 2 pieces of لولەقی گۆلک in POS and adjust kg deduction per piece to 0.750 kg -> deducts 1.500 kg
        Livewire::test(PosTerminalComponent::class)
            ->call('addProductToCart', $vealShank->id, '1.000')
            ->call('stepQuantity', 0, 1.0)
            ->call('updateLineConversionFactor', 0, '0.750')
            ->assertSet('cart.0.conversion_factor', '0.750')
            ->set('receivedCash', 33000)
            ->call('checkout');

        $this->assertSame('8.500', app(StockService::class)->currentStock($branch->id, $vealShank->id));
        $shankSaleItem = Sale::query()->with('items')->latest('id')->firstOrFail()->items->firstOrFail();
        $this->assertSame('2.000', $shankSaleItem->quantity);
        $this->assertSame('0.7500', $shankSaleItem->conversion_factor);
        $this->assertSame('1.500', $shankSaleItem->base_quantity);

        // Change default piece weight permanently in EditProduct (0.800 kg/piece)
        Livewire::test(\App\Filament\Resources\ProductResource\Pages\EditProduct::class, ['record' => $vealShank->id])
            ->fillForm(['selling_piece_weight_kg' => 0.8])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(
            '0.8000',
            (string) \App\Models\ProductUnitConversion::query()
                ->where('product_id', $vealShank->id)
                ->where('from_unit_id', $pcsUnit->id)
                ->value('to_base_factor')
        );
    }

    public function test_seeding_preserves_custom_product_names_and_lamb_bone_uses_000132(): void
    {
        $lambBone = Product::query()->where('sku', 'LAMB-BONE-01')->firstOrFail();
        $this->assertSame('ئێسکی بەرخ', $lambBone->name_ckb);
        $this->assertSame('000132', $lambBone->primary_barcode);

        // Scanning either literal 000132 or scale EAN-13 with PLU 00132 resolves to Lamb Bone
        $parser = app(\App\Domain\Inventory\WeightBarcodeParser::class);
        $directMatch = $parser->parse('000132');
        $this->assertNotNull($directMatch);
        $this->assertSame($lambBone->id, $directMatch['product']->id);

        $eanFirst12 = '200013201250';
        $checkDigit = \App\Domain\Inventory\WeightBarcodeParser::calculateEan13CheckDigit($eanFirst12);
        $scaleMatch = $parser->parse($eanFirst12.$checkDigit);
        $this->assertNotNull($scaleMatch);
        $this->assertSame($lambBone->id, $scaleMatch['product']->id);
        $this->assertSame('1.250', $scaleMatch['quantity']);

        // User renames a seeded product and updates its price, then deploy runs db:seed
        $lambBone->update([
            'name_ckb' => 'ئێسکی بەرخی تایبەت',
            'retail_price' => 9500,
        ]);

        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $afterReseed = $lambBone->fresh();
        $this->assertSame('ئێسکی بەرخی تایبەت', $afterReseed->name_ckb);
        $this->assertSame(9500, $afterReseed->retail_price);

        // Product updates log primary_barcode changes to activity_log for auditability
        $lambBone->update(['primary_barcode' => '888999111']);
        $logRow = \Illuminate\Support\Facades\DB::table('activity_log')
            ->where('subject_type', Product::class)
            ->where('subject_id', $lambBone->id)
            ->latest('id')
            ->first();
        $decoded = json_decode((string) ($logRow->attribute_changes ?? $logRow->properties ?? '[]'), true);
        $this->assertSame('888999111', $decoded['attributes']['primary_barcode'] ?? null);
    }

    public function test_products_plu_list_and_excel_export_reflect_live_product_edits(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);

        $lamb = Product::query()->where('sku', 'LAMB-WHOLE-01')->firstOrFail();
        $lamb->update([
            'name_ckb' => 'بەرخی نوێی هەولێر',
            'primary_barcode' => '009999',
        ]);

        $this->actingAs($owner)
            ->get(route('erp.products.plu-list'))
            ->assertOk()
            ->assertSee('بەرخی نوێی هەولێر')
            ->assertSee('009999');

        $xlsxPath = app(ReportExportService::class)->generateXlsx('products_plu');
        $this->assertFileExists($xlsxPath);
        @unlink($xlsxPath);
    }

    public function test_serupe_category_uses_pieces_without_touching_barcodes_or_stock(): void
    {
        $serupeCategory = Category::query()->where('slug', 'serupe')->firstOrFail();
        $pcsUnit = Unit::query()->where('code', 'pcs')->firstOrFail();
        $lambSerupe = Product::query()->where('sku', 'LAMB-SERUPE-01')->firstOrFail();
        $vealSerupe = Product::query()->where('sku', 'VEAL-SERUPE-01')->firstOrFail();

        $this->assertSame('سەروپێ', $serupeCategory->name_ckb);
        $this->assertSame($serupeCategory->id, $lambSerupe->category_id);
        $this->assertSame($serupeCategory->id, $vealSerupe->category_id);

        foreach ([$lambSerupe, $vealSerupe] as $item) {
            $this->assertSame(ProductType::PieceBased, $item->product_type);
            $this->assertSame($pcsUnit->id, $item->base_unit_id);
            $this->assertSame($pcsUnit->id, $item->default_purchase_unit_id);
            $this->assertSame($pcsUnit->id, $item->default_selling_unit_id);
        }

        // Barcodes remain untouched
        $this->assertSame('2000111', $lambSerupe->primary_barcode);
        $this->assertSame('2000120', $vealSerupe->primary_barcode);

        // POS cart adds it as pieces (1, 2, ...) without kg conversion
        $owner = User::factory()->create(['is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);
        $this->actingAs($owner);

        Livewire::test(PosTerminalComponent::class)
            ->call('addProductToCart', $lambSerupe->id, '1.000')
            ->assertSet('cart.0.unit_id', $pcsUnit->id)
            ->assertSet('cart.0.is_weight', false)
            ->assertSet('cart.0.is_piece_converted', false);
    }

    public function test_meat_purchase_page_supports_category_and_product_selection_in_market_and_butcher(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $serupeCategory = Category::query()->where('slug', 'serupe')->firstOrFail();
        $lambSerupe = Product::query()->where('sku', 'LAMB-SERUPE-01')->firstOrFail();
        $lambBone = Product::query()->where('sku', 'LAMB-BONE-01')->firstOrFail();
        $lambCategory = Category::query()->where('slug', 'lamb')->firstOrFail();

        $owner = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);
        $this->actingAs($owner);

        // Select سەروپێ category + سەروپێ بەرخ (pieces) in Butcher mode
        Livewire::test(MeatPurchasePage::class)
            ->call('switchMode', PurchaseCategory::Butcher->value)
            ->set('data.category_id', $serupeCategory->id)
            ->set('data.product_id', $lambSerupe->id)
            ->set('data.seller_name', 'قەسابی هەولێر')
            ->set('data.usable_weight_kg', '8')
            ->set('data.total_price', 80000)
            ->set('data.payment_mode', 'paid_all')
            ->set('data.financial_account_id', $mainCash->id)
            ->call('confirmPurchase')
            ->assertHasNoFormErrors();

        $butcherPurchase = Purchase::query()->with('items')->latest('id')->firstOrFail();
        $this->assertSame($lambSerupe->id, $butcherPurchase->items->first()?->product_id);
        $this->assertSame('8.000', $butcherPurchase->usable_weight_kg);

        // Select Lamb category + Lamb Bone in Market mode (with usable weight checked)
        Livewire::test(MeatPurchasePage::class)
            ->call('switchMode', PurchaseCategory::Market->value)
            ->set('data.category_id', $lambCategory->id)
            ->set('data.product_id', $lambBone->id)
            ->set('data.has_usable_weight', true)
            ->set('data.usable_weight_kg', '12.000')
            ->set('data.total_price', 60000)
            ->set('data.payment_mode', 'paid_all')
            ->set('data.financial_account_id', $mainCash->id)
            ->call('confirmPurchase')
            ->assertHasNoFormErrors();

        $marketPurchase = Purchase::query()->with('items')->latest('id')->firstOrFail();
        $this->assertSame(PurchaseCategory::Market, $marketPurchase->purchase_category);
        $this->assertSame($lambBone->id, $marketPurchase->items->first()?->product_id);
        $this->assertSame('20.000', app(StockService::class)->currentStock($branch->id, $lambBone->id));
    }

    public function test_buying_by_category_updates_all_products_in_that_category(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $kg = Unit::query()->where('code', 'kg')->firstOrFail();

        $owner = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);
        $this->actingAs($owner);

        // 1. Custom category with multiple products without prior shared pool -> auto-pools and updates every product in category
        $customCat = Category::query()->create([
            'name_ckb' => 'گۆشتی مەڕی تایبەت',
            'name_en' => 'Special Mutton',
            'slug' => 'special-mutton',
            'is_active' => true,
        ]);

        $cutA = Product::query()->create([
            'sku' => 'MUT-CUT-A',
            'name_ckb' => 'ڕانی مەڕ',
            'name_en' => 'Mutton Leg',
            'category_id' => $customCat->id,
            'inventory_mode' => InventoryMode::Individual->value,
            'product_type' => ProductType::WeightBased->value,
            'base_unit_id' => $kg->id,
            'default_purchase_unit_id' => $kg->id,
            'default_selling_unit_id' => $kg->id,
            'retail_price' => 20000,
            'wholesale_price' => 18500,
        ]);

        $cutB = Product::query()->create([
            'sku' => 'MUT-CUT-B',
            'name_ckb' => 'پەراسوی مەڕ',
            'name_en' => 'Mutton Ribs',
            'category_id' => $customCat->id,
            'inventory_mode' => InventoryMode::Individual->value,
            'product_type' => ProductType::WeightBased->value,
            'base_unit_id' => $kg->id,
            'default_purchase_unit_id' => $kg->id,
            'default_selling_unit_id' => $kg->id,
            'retail_price' => 19000,
            'wholesale_price' => 17500,
        ]);

        Livewire::test(MeatPurchasePage::class)
            ->call('switchMode', PurchaseCategory::Butcher->value)
            ->set('data.category_id', $customCat->id)
            ->set('data.product_id', null)
            ->set('data.usable_weight_kg', '30.000')
            ->set('data.total_price', 420000)
            ->set('data.payment_mode', 'paid_all')
            ->set('data.financial_account_id', $mainCash->id)
            ->call('confirmPurchase')
            ->assertHasNoFormErrors();

        $stockService = app(StockService::class);
        $this->assertSame('30.000', $stockService->currentStock($branch->id, $cutA->id));
        $this->assertSame('30.000', $stockService->currentStock($branch->id, $cutB->id));

        // 2. Mixed-pool category (سەروپێ spans POOL-LAMB & POOL-VEAL) -> updates both سەروپێ بەرخ and سەروپێی گۆلک accurately
        $serupeCategory = Category::query()->where('slug', 'serupe')->firstOrFail();
        $lambSerupe = Product::query()->where('sku', 'LAMB-SERUPE-01')->firstOrFail();
        $vealSerupe = Product::query()->where('sku', 'VEAL-SERUPE-01')->firstOrFail();

        Livewire::test(MeatPurchasePage::class)
            ->call('switchMode', PurchaseCategory::Butcher->value)
            ->set('data.category_id', $serupeCategory->id)
            ->set('data.product_id', null)
            ->set('data.usable_weight_kg', '10')
            ->set('data.total_price', 100000)
            ->set('data.payment_mode', 'paid_all')
            ->set('data.financial_account_id', $mainCash->id)
            ->call('confirmPurchase')
            ->assertHasNoFormErrors();

        $this->assertSame('5.000', $stockService->currentStock($branch->id, $lambSerupe->id));
        $this->assertSame('5.000', $stockService->currentStock($branch->id, $vealSerupe->id));
    }

    public function test_invoice_return_defaults_to_restoring_stock_kg_without_marking_wasted(): void
    {
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lambPool = MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $lambLeg = Product::query()->where('sku', 'LAMB-LEG-01')->firstOrFail();

        $owner = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $owner->assignRole(UserRole::Owner->value);
        $this->actingAs($owner);

        app(MeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'purchase_category' => PurchaseCategory::Butcher->value,
            'meat_stock_pool_id' => $lambPool->id,
            'product_id' => $lambLeg->id,
            'usable_weight_kg' => '20.000',
            'total_price_iqd' => 300000,
            'paid_amount_iqd' => 300000,
            'financial_account_id' => $mainCash->id,
        ]);

        $sale = app(RetailPosService::class)->checkout([
            'branch_id' => $branch->id,
            'user_id' => $owner->id,
            'items' => [['product_id' => $lambLeg->id, 'quantity' => '4.000']],
        ]);

        $stockService = app(StockService::class);
        $this->assertSame('16.000', $stockService->currentStock($branch->id, $lambLeg->id));

        // Return 1.500 kg via POS modal without manually checking is_resellable -> defaults true, returns to stock, 0 waste
        Livewire::test(PosTerminalComponent::class)
            ->call('openReturnModal', $sale->id)
            ->assertSet('returnItems.0.is_resellable', true)
            ->set('returnItems.0.quantity', '1.500')
            ->call('submitPosReturn');

        $this->assertSame('17.500', $stockService->currentStock($branch->id, $lambLeg->id));
        $this->assertSame(0, \App\Models\Wastage::query()->count());

        // Return remaining 2.500 kg via SaleReturnPage -> also restores stock kg with 0 waste
        Livewire::test(\App\Filament\Pages\SaleReturnPage::class)
            ->set('data.sale_id', $sale->id)
            ->assertSet('data.items.0.is_resellable', true)
            ->call('confirmReturn')
            ->assertHasNoFormErrors();

        $this->assertSame('20.000', $stockService->currentStock($branch->id, $lambLeg->id));
        $this->assertSame(0, \App\Models\Wastage::query()->count());
    }

    public function test_cashier_can_change_selling_prices_and_record_expenses_inside_pos_without_admin_access(): void
    {
        $cashier = User::query()->where('email', 'cashier@meron.com')->firstOrFail();
        $lambWhole = Product::query()->where('sku', 'LAMB-WHOLE-01')->firstOrFail();
        $expenseCategory = \App\Models\ExpenseCategory::query()->where('is_active', true)->firstOrFail();
        $posCash = FinancialAccount::query()->where('code', 'POS-CASH-1')->firstOrFail();

        $this->assertTrue($cashier->can('manage_selling_prices'));
        $this->assertTrue($cashier->can('manage_expenses'));

        // Cashier still cannot open admin panel pages
        $this->actingAs($cashier)->get('/admin/expenses')->assertForbidden();
        $this->actingAs($cashier)->get('/admin/quick-price-management-page')->assertForbidden();

        // Cashier updates price inside POS modal
        Livewire::test(PosTerminalComponent::class)
            ->call('openPriceModal')
            ->assertSet('showPriceModal', true)
            ->set("posPrices.{$lambWhole->id}.retail_price", 19250)
            ->set('posPriceReason', 'بۆنە')
            ->call('savePosPrices')
            ->assertSet('showPriceModal', false);

        $this->assertSame(19250, $lambWhole->fresh()->retail_price);
        $this->assertTrue(ProductPriceHistory::query()->where('product_id', $lambWhole->id)->where('new_price', 19250)->exists());

        // Cashier records expense inside POS modal
        Livewire::test(PosTerminalComponent::class)
            ->call('openExpenseModal')
            ->assertSet('showExpenseModal', true)
            ->set('expenseCategoryId', $expenseCategory->id)
            ->set('expenseCurrency', 'IQD')
            ->set('expenseAmount', 15000)
            ->set('expenseAccountId', $posCash->id)
            ->set('expenseDescription', 'گواستنەوە')
            ->call('submitPosExpense')
            ->assertSet('showExpenseModal', false);

        $expense = \App\Models\Expense::query()->latest('id')->firstOrFail();
        $this->assertSame(15000, $expense->amount);
        $this->assertSame($cashier->id, $expense->created_by);

        // Cashier can also open & close shift inside POS and view/print end-of-day shift receipt
        Livewire::test(PosTerminalComponent::class)
            ->call('openShiftModal')
            ->assertSet('showShiftModal', true)
            ->set('shiftCashInput', 50000)
            ->call('openShift')
            ->assertSet('showShiftModal', false)
            ->call('openShiftModal')
            ->assertSet('shiftCashInput', 50000)
            ->call('closeShift')
            ->assertSet('showShiftModal', false)
            ->assertDispatched('pos-auto-print');

        $closedSession = \App\Models\CashRegisterSession::query()->latest('id')->firstOrFail();
        $this->assertSame('closed', $closedSession->status);
        $this->actingAs($cashier)
            ->get(route('erp.shift.receipt', ['session' => $closedSession->id]))
            ->assertOk();
    }

    public function test_admin_can_change_any_users_password_from_employees_resource(): void
    {
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@meron.com')->firstOrFail();
        $this->actingAs($admin);

        // Quick row action "Change Password" on Employees table supports 4+ character passwords
        Livewire::test(\App\Filament\Resources\EmployeeResource\Pages\ListEmployees::class)
            ->callTableAction('change_password', $cashier, [
                'new_password' => '654321',
                'new_password_confirmation' => '654321',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('654321', $cashier->fresh()->password));

        // EditEmployee form also accepts updating password with 4+ chars
        Livewire::test(\App\Filament\Resources\EmployeeResource\Pages\EditEmployee::class, ['record' => $cashier->id])
            ->fillForm(['password' => '123456'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('123456', $cashier->fresh()->password));
    }
}
