<?php

namespace Tests\Feature;

use App\Domain\Inventory\Exceptions\InsufficientStockException;
use App\Domain\Inventory\StockService;
use App\Domain\Purchasing\BulkMeatPurchaseService;
use App\Domain\Purchasing\PackagedPurchaseService;
use App\Domain\Purchasing\PurchaseReturnService;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2ProductsAndPurchasingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_acceptance_1_bulk_meat_purchase_100kg_for_1250000_calculates_12500_per_kg(): void
    {
        $branch = Branch::query()->firstOrFail();
        $beef = Product::query()->where('sku', 'LAMB-OFFAL-01')->firstOrFail();
        $supplier = Supplier::query()->where('code', 'SUP-EBL-001')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();

        $service = app(BulkMeatPurchaseService::class);
        $purchase = $service->confirm([
            'branch_id' => $branch->id,
            'product_id' => $beef->id,
            'supplier_id' => $supplier->id,
            'total_weight_kg' => '100.000',
            'total_price_iqd' => 1250000,
            'paid_amount_iqd' => 500000,
            'financial_account_id' => $mainCash->id,
            'purchase_date' => '2026-12-06',
            'user_id' => $admin->id,
        ]);

        $this->assertSame('PU-000001', $purchase->invoice_number);
        $this->assertSame(1250000, $purchase->total_amount);
        $this->assertSame(500000, $purchase->paid_amount);
        $this->assertSame(750000, $purchase->remaining_amount);
        $this->assertSame(PaymentStatus::Partial, $purchase->payment_status);

        // Cost per kg = 12,500.0000 IQD
        $this->assertSame('12500.0000', (string) $purchase->items->first()->base_unit_cost);
        $this->assertSame('12500.0000', (string) $beef->fresh()->average_cost);
        $this->assertSame('100.000', $beef->fresh()->getCurrentStock($branch->id));

        // Supplier balance = 750,000 IQD
        $this->assertSame(750000, $supplier->fresh()->current_balance);

        // Journal entry must balance (Dr 1,250,000 = Cr 500,000 + Cr 750,000)
        $this->assertTrue($purchase->journalEntry->isBalanced());
        $this->assertSame(1250000, (int) $purchase->journalEntry->lines()->sum('debit'));
        $this->assertSame(1250000, (int) $purchase->journalEntry->lines()->sum('credit'));
    }

    public function test_acceptance_3_purchasing_5_cartons_of_20_packages_adds_100_packages(): void
    {
        $branch = Branch::query()->firstOrFail();
        $cartonUnit = Unit::query()->where('code', 'ctn')->firstOrFail();
        $pkgUnit = Unit::query()->where('code', 'pkg')->firstOrFail();
        $burgerCat = \App\Models\Category::query()->where('slug', 'burgers')->firstOrFail();
        $burger = Product::query()->create([
            'sku' => 'FRZ-BRG-TEST-01',
            'name_ckb' => 'بەرگەری بەستوو (پاکەت)',
            'name_en' => 'Frozen Beef Burger (Pack)',
            'category_id' => $burgerCat->id,
            'product_type' => \App\Enums\ProductType::Frozen->value,
            'base_unit_id' => $pkgUnit->id,
            'default_purchase_unit_id' => $cartonUnit->id,
            'default_selling_unit_id' => $pkgUnit->id,
            'retail_price' => 6000,
        ]);
        \App\Models\ProductUnitConversion::query()->create([
            'product_id' => $burger->id,
            'from_unit_id' => $cartonUnit->id,
            'to_base_factor' => 20,
            'is_purchase_allowed' => true,
            'is_sale_allowed' => true,
        ]);
        $supplier = Supplier::query()->where('code', 'SUP-EBL-001')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();

        $service = app(PackagedPurchaseService::class);
        $purchase = $service->confirm([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'paid_amount_iqd' => 400000,
            'financial_account_id' => $mainCash->id,
            'user_id' => $admin->id,
            'items' => [
                [
                    'product_id' => $burger->id,
                    'unit_id' => $cartonUnit->id,
                    'quantity' => 5,
                    'unit_cost' => 80000, // 80,000 IQD per carton => 400,000 total => 4,000 IQD per package
                    'expiry_date' => '2027-06-30',
                ],
            ],
        ]);

        $this->assertSame(400000, $purchase->total_amount);
        $this->assertSame('100.000', $burger->fresh()->getCurrentStock($branch->id));
        $this->assertSame('4000.0000', (string) $burger->fresh()->average_cost);
        $this->assertTrue($purchase->journalEntry->isBalanced());
    }

    public function test_acceptance_2_deducting_0_750_kg_follows_fefo_and_blocks_negative_stock(): void
    {
        $branch = Branch::query()->firstOrFail();
        $beef = Product::query()->where('sku', 'LAMB-OFFAL-01')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();

        $bulkService = app(BulkMeatPurchaseService::class);
        $bulkService->confirm([
            'branch_id' => $branch->id,
            'product_id' => $beef->id,
            'total_weight_kg' => '2.000',
            'total_price_iqd' => 25000,
            'paid_amount_iqd' => 25000,
            'financial_account_id' => $mainCash->id,
            'expiry_date' => '2026-12-10',
            'user_id' => $admin->id,
        ]);

        $stockService = app(StockService::class);
        $deduction = $stockService->deductStockFefo(
            branchId: $branch->id,
            product: $beef,
            baseQuantity: '0.750',
            movementType: StockMovementType::RetailSale,
            userId: $admin->id,
        );

        $this->assertSame('1.250', $beef->fresh()->getCurrentStock($branch->id));
        $this->assertSame(9375, $deduction['total_cogs']); // 0.750 * 12,500 = 9,375 IQD

        $this->expectException(InsufficientStockException::class);
        $stockService->deductStockFefo(
            branchId: $branch->id,
            product: $beef,
            baseQuantity: '5.000',
            movementType: StockMovementType::RetailSale,
            userId: $admin->id,
        );
    }

    public function test_purchase_idempotency_and_purchase_return_reverses_stock_and_supplier_debt(): void
    {
        $branch = Branch::query()->firstOrFail();
        $lamb = Product::query()->where('sku', 'LAMB-LIVER-01')->firstOrFail();
        $supplier = Supplier::query()->where('code', 'SUP-EBL-001')->firstOrFail();
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();
        $idempotencyKey = (string) Str::uuid();

        $bulkService = app(BulkMeatPurchaseService::class);
        $first = $bulkService->confirm([
            'branch_id' => $branch->id,
            'product_id' => $lamb->id,
            'supplier_id' => $supplier->id,
            'total_weight_kg' => '50.000',
            'total_price_iqd' => 900000,
            'paid_amount_iqd' => 0,
            'idempotency_key' => $idempotencyKey,
            'user_id' => $admin->id,
        ]);

        $duplicate = $bulkService->confirm([
            'branch_id' => $branch->id,
            'product_id' => $lamb->id,
            'supplier_id' => $supplier->id,
            'total_weight_kg' => '50.000',
            'total_price_iqd' => 900000,
            'paid_amount_iqd' => 0,
            'idempotency_key' => $idempotencyKey,
            'user_id' => $admin->id,
        ]);

        $this->assertSame($first->id, $duplicate->id);
        $this->assertSame(1, Purchase::query()->count());
        $this->assertSame('50.000', $lamb->fresh()->getCurrentStock($branch->id));
        $this->assertSame(900000, $supplier->fresh()->current_balance);

        // Return 10 kg (180,000 IQD) as supplier credit
        $returnService = app(PurchaseReturnService::class);
        $return = $returnService->confirmReturn(
            purchase: $first,
            items: [
                [
                    'product_id' => $lamb->id,
                    'purchase_item_id' => $first->items->first()->id,
                    'base_quantity' => '10.000',
                    'unit_cost' => '18000.0000',
                ],
            ],
            refundMethod: 'supplier_credit',
            reason: 'Quality issue',
            userId: $admin->id,
        );

        $this->assertSame('40.000', $lamb->fresh()->getCurrentStock($branch->id));
        $this->assertSame(720000, $supplier->fresh()->current_balance);
        $this->assertSame(720000, $first->fresh()->remaining_amount);
        $this->assertTrue($return->journalEntry->isBalanced());
    }

    public function test_phase_2_filament_pages_render_for_authorized_admin(): void
    {
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();

        $this->actingAs($admin)->get('/admin/products')->assertOk();
        $this->actingAs($admin)->get('/admin/categories')->assertOk();
        $this->actingAs($admin)->get('/admin/units')->assertOk();
        $this->actingAs($admin)->get('/admin/suppliers')->assertOk();
        $this->actingAs($admin)->get('/admin/purchases')->assertOk();
        $this->actingAs($admin)->get('/admin/inventory-batches')->assertOk();
        $this->actingAs($admin)->get('/admin/stock-movements')->assertOk();
        $this->actingAs($admin)->get('/admin/wholesale-meat-purchase-page')->assertOk();
        $this->actingAs($admin)->get('/admin/packaged-purchase-page')->assertOk();
    }
}
