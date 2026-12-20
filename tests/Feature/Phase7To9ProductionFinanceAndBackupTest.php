<?php

namespace Tests\Feature;

use App\Domain\Finance\ExpenseService;
use App\Domain\Production\ProductionService;
use App\Domain\Purchasing\BulkMeatPurchaseService;
use App\Domain\Reporting\FinancialReportService;
use App\Domain\Sales\RetailPosService;
use App\Domain\System\BackupService;
use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wastage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Phase7To9ProductionFinanceAndBackupTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private FinancialAccount $mainCash;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->branch = Branch::query()->firstOrFail();
        $this->mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $this->admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();
    }

    public function test_acceptance_17_18_and_19_production_batch_no_double_deduction_and_no_double_waste_counting(): void
    {
        $kg = Unit::query()->where('code', 'kg')->firstOrFail();
        $kebabCat = Category::query()->where('slug', 'kebab')->firstOrFail();
        $beef = Product::query()->where('sku', 'BEEF-FRESH-01')->firstOrFail();

        $fat = Product::query()->create([
            'sku' => 'RAW-FAT-01',
            'name_ckb' => 'بەز (چەوری)',
            'name_en' => 'Animal Fat',
            'category_id' => $beef->category_id,
            'product_type' => ProductType::RawMaterial->value,
            'base_unit_id' => $kg->id,
            'default_purchase_unit_id' => $kg->id,
            'default_selling_unit_id' => $kg->id,
        ]);

        $spice = Product::query()->create([
            'sku' => 'RAW-SPC-01',
            'name_ckb' => 'بەهاراتی کەباب',
            'name_en' => 'Kebab Seasoning',
            'category_id' => $beef->category_id,
            'product_type' => ProductType::RawMaterial->value,
            'base_unit_id' => $kg->id,
            'default_purchase_unit_id' => $kg->id,
            'default_selling_unit_id' => $kg->id,
        ]);

        $kebab = Product::query()->create([
            'sku' => 'MFG-KEBAB-01',
            'name_ckb' => 'کەبابی ئامادەکراو',
            'name_en' => 'Prepared Kebab',
            'category_id' => $kebabCat->id,
            'product_type' => ProductType::Manufactured->value,
            'base_unit_id' => $kg->id,
            'default_purchase_unit_id' => $kg->id,
            'default_selling_unit_id' => $kg->id,
            'retail_price' => 18000,
            'wholesale_price' => 16500,
        ]);

        $bulk = app(BulkMeatPurchaseService::class);
        $bulk->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $beef->id,
            'total_weight_kg' => '20.000',
            'total_price_iqd' => 240000, // 12,000 / kg
            'paid_amount_iqd' => 240000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);
        $bulk->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $fat->id,
            'total_weight_kg' => '5.000',
            'total_price_iqd' => 25000, // 5,000 / kg
            'paid_amount_iqd' => 25000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);
        $bulk->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $spice->id,
            'total_weight_kg' => '2.000',
            'total_price_iqd' => 10000, // 5,000 / kg
            'paid_amount_iqd' => 10000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);

        // Acceptance #17: 10 kg beef (120k) + 2 kg fat (10k) + 1 kg spice (5k) = 13 kg input (135,000 IQD) -> 12.5 kg kebab + 0.5 kg loss
        $prodService = app(ProductionService::class);
        $batch = $prodService->confirmBatch([
            'branch_id' => $this->branch->id,
            'batch_type' => 'processing',
            'responsible_user_id' => $this->admin->id,
            'inputs' => [
                ['product_id' => $beef->id, 'base_quantity' => '10.000'],
                ['product_id' => $fat->id, 'base_quantity' => '2.000'],
                ['product_id' => $spice->id, 'base_quantity' => '1.000'],
            ],
            'outputs' => [
                ['product_id' => $kebab->id, 'base_quantity' => '12.500'],
            ],
        ]);

        $this->assertSame('10.000', $beef->fresh()->getCurrentStock($this->branch->id));
        $this->assertSame('3.000', $fat->fresh()->getCurrentStock($this->branch->id));
        $this->assertSame('1.000', $spice->fresh()->getCurrentStock($this->branch->id));
        $this->assertSame('12.500', $kebab->fresh()->getCurrentStock($this->branch->id));
        $this->assertSame('0.500', (string) $batch->waste_weight);
        $this->assertSame(135000, $batch->total_input_cost);
        $this->assertSame('10800.0000', (string) $kebab->fresh()->average_cost); // 135,000 / 12.5 = 10,800 IQD/kg

        // Acceptance #18: Selling 2.5 kg pre-manufactured kebab deducts ONLY kebab (12.5 -> 10.0), NOT raw beef/fat again!
        app(RetailPosService::class)->checkout([
            'branch_id' => $this->branch->id,
            'received_cash' => 45000,
            'user_id' => $this->admin->id,
            'items' => [['product_id' => $kebab->id, 'quantity' => '2.500']],
        ]);

        $this->assertSame('10.000', $kebab->fresh()->getCurrentStock($this->branch->id));
        $this->assertSame('10.000', $beef->fresh()->getCurrentStock($this->branch->id)); // unchanged!
        $this->assertSame('3.000', $fat->fresh()->getCurrentStock($this->branch->id));   // unchanged!

        // Acceptance #19: Embedded 0.5 kg production loss MUST NOT appear as separate P&L waste expense (no double counting!)
        $pnlBeforeStandaloneWaste = app(FinancialReportService::class)->profitAndLoss(now()->toDateString(), now()->toDateString());
        $this->assertSame(0, $pnlBeforeStandaloneWaste['inventory_waste_loss']);
        $this->assertSame(1, Wastage::query()->where('is_embedded_in_production_cost', true)->count());

        // Standalone spoiled waste of 1.000 kg beef (12,000 IQD) DOES post to 5100 Waste Loss
        $prodService->recordStandaloneWastage($this->branch->id, $beef->id, '1.000', 'spoiled', 'Chiller issue', $this->admin->id);
        $pnlAfterStandaloneWaste = app(FinancialReportService::class)->profitAndLoss(now()->toDateString(), now()->toDateString());
        $this->assertSame(12000, $pnlAfterStandaloneWaste['inventory_waste_loss']);
    }

    public function test_acceptance_22_and_25_expenses_pnl_reconciliation_and_authorization(): void
    {
        $rentCat = ExpenseCategory::query()->where('code', 'RENT')->firstOrFail();
        $equipCat = ExpenseCategory::query()->where('code', 'EQUIPMENT')->firstOrFail();
        $bank = FinancialAccount::query()->where('code', 'BANK-MAIN')->firstOrFail();

        $expenseService = app(ExpenseService::class);
        $expenseService->recordExpense([
            'branch_id' => $this->branch->id,
            'expense_category_id' => $rentCat->id,
            'description' => 'December shop rent',
            'amount' => 500000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);

        // Capital equipment (1,000,000) MUST NOT be counted as an operating expense in P&L
        $expenseService->recordExpense([
            'branch_id' => $this->branch->id,
            'expense_category_id' => $equipCat->id,
            'description' => 'New meat grinder',
            'amount' => 1000000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);

        // Account transfer MUST NOT create revenue or expense
        $expenseService->transferBetweenAccounts($this->branch->id, $this->mainCash->id, $bank->id, 250000, 'Bank deposit', $this->admin->id);

        $reports = app(FinancialReportService::class);
        $pnl = $reports->profitAndLoss(now()->toDateString(), now()->toDateString());
        $recon = $reports->reconciliationReport();

        $this->assertSame(500000, $pnl['operating_expenses']); // Only Rent, NOT Equipment or Transfer!
        $this->assertSame(0, $pnl['net_sales_revenue']);
        $this->assertTrue($recon['trial_balance']['is_balanced']); // Acceptance #25

        // Acceptance #22: Cashier cannot access Profit & Loss or Backups
        $cashier = User::factory()->create(['branch_id' => $this->branch->id, 'is_active' => true]);
        $cashier->assignRole(UserRole::Cashier->value);

        $this->actingAs($cashier)->get('/admin/profit-and-loss-page')->assertForbidden();
        $this->actingAs($cashier)->get('/admin/backups-page')->assertForbidden();

        auth()->logout();
        $this->flushSession();

        $this->actingAs($this->admin)->get('/admin/profit-and-loss-page')->assertOk();
        $this->actingAs($this->admin)->get('/admin/backups-page')->assertOk();
    }

    public function test_acceptance_26_backup_and_restore_work_in_test_environment(): void
    {
        $backupService = app(BackupService::class);
        $zipPath = $backupService->createBackup($this->admin->id);

        $this->assertFileExists($zipPath);

        $snapshot = $backupService->inspectBackup($zipPath);
        $this->assertArrayHasKey('tables', $snapshot);
        $this->assertArrayHasKey('products', $snapshot['tables']);
        $this->assertNotEmpty($snapshot['tables']['products']);

        // Simulate data edit and restore from backup
        $beef = Product::query()->where('sku', 'BEEF-FRESH-01')->firstOrFail();
        $originalName = $beef->name_ckb;
        $beef->update(['name_ckb' => 'CORRUPTED']);
        $this->assertSame('CORRUPTED', $beef->fresh()->name_ckb);

        $restoredCount = $backupService->restoreTableFromBackup($zipPath, 'products');
        $this->assertGreaterThan(0, $restoredCount);
        $this->assertSame($originalName, $beef->fresh()->name_ckb);

        // Clean up test archive
        File::delete($zipPath);
    }
}
