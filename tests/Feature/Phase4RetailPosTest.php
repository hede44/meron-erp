<?php

namespace Tests\Feature;

use App\Domain\Finance\CashRegisterService;
use App\Domain\Inventory\WeightBarcodeParser;
use App\Domain\Purchasing\BulkMeatPurchaseService;
use App\Domain\Sales\RetailPosService;
use App\Enums\UserRole;
use App\Events\PosDisplayUpdated;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase4RetailPosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_acceptance_2_and_21_retail_pos_sells_0_750_kg_and_blocks_duplicate_checkout(): void
    {
        $branch = Branch::query()->firstOrFail();
        $beef = Product::query()->where('sku', 'LAMB-OFFAL-01')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $terminal = PosTerminal::query()->where('code', 'POS-01')->firstOrFail();
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();

        // Stock 100 kg @ 12,500 IQD/kg
        app(BulkMeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'product_id' => $beef->id,
            'total_weight_kg' => '100.000',
            'total_price_iqd' => 1250000,
            'paid_amount_iqd' => 1250000,
            'financial_account_id' => $mainCash->id,
            'user_id' => $admin->id,
        ]);

        $idempotencyKey = (string) Str::uuid();
        $posService = app(RetailPosService::class);

        $sale = $posService->checkout([
            'branch_id' => $branch->id,
            'pos_terminal_id' => $terminal->id,
            'received_cash' => 15000,
            'idempotency_key' => $idempotencyKey,
            'user_id' => $admin->id,
            'items' => [
                [
                    'product_id' => $beef->id,
                    'quantity' => '0.750',
                ],
            ],
        ]);

        // Duplicate press of Checkout with same idempotency_key must NOT create a second sale
        $duplicate = $posService->checkout([
            'branch_id' => $branch->id,
            'pos_terminal_id' => $terminal->id,
            'received_cash' => 15000,
            'idempotency_key' => $idempotencyKey,
            'user_id' => $admin->id,
            'items' => [
                [
                    'product_id' => $beef->id,
                    'quantity' => '0.750',
                ],
            ],
        ]);

        $this->assertSame($sale->id, $duplicate->id);
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame('RT-000001', $sale->invoice_number);
        $this->assertSame(12000, $sale->total_amount); // 0.750 * 16,000
        $this->assertSame(3000, $sale->change_amount); // 15,000 - 12,000
        $this->assertSame(9375, $sale->total_cogs);    // 0.750 * 12,500
        $this->assertSame('99.250', $beef->fresh()->getCurrentStock($branch->id));
        $this->assertTrue($sale->journalEntry->isBalanced());
    }

    public function test_weighing_scale_embedded_barcode_parses_plu_and_weight(): void
    {
        $terminal = PosTerminal::query()->where('code', 'POS-01')->firstOrFail();
        $parser = app(WeightBarcodeParser::class);

        // Prefix 20 + PLU 00106 (matches LAMB-OFFAL-01 primary_barcode 2000106) + 00750 grams + check digit 4
        $parsed = $parser->parse('2000106007504', $terminal);

        $this->assertNotNull($parsed);
        $this->assertSame('LAMB-OFFAL-01', $parsed['product']->sku);
        $this->assertSame('0.750', $parsed['quantity']);
        $this->assertTrue($parsed['is_scale_barcode']);

        // Valid GS1 EAN-13 with calculated check digit for "بەرخ کامل" (PLU 00101, 1.350 kg)
        $ean13WholeLamb = WeightBarcodeParser::buildScaleEan13('00101', 1350, '20');
        $this->assertSame(13, strlen($ean13WholeLamb));
        $parsedWholeLamb = $parser->parse($ean13WholeLamb, $terminal);
        $this->assertNotNull($parsedWholeLamb);
        $this->assertSame('LAMB-WHOLE-01', $parsedWholeLamb['product']->sku);
        $this->assertSame('1.350', $parsedWholeLamb['quantity']);

        // Alternative scale prefix 21 still resolves seeded scale PLU 00103 ("بەرزۆلە")
        $ean13Prefix21 = WeightBarcodeParser::buildScaleEan13('103', 750, '21');
        $parsedBerzole = $parser->parse($ean13Prefix21, $terminal);
        $this->assertNotNull($parsedBerzole);
        $this->assertSame('LAMB-CHOP-01', $parsedBerzole['product']->sku);
        $this->assertSame('0.750', $parsedBerzole['quantity']);

        // POS terminal Livewire component resolves scanned EAN-13 directly into cart
        $cashier = User::query()->where('email', 'cashier@meron.com')->firstOrFail();
        \Livewire\Livewire::actingAs($cashier)
            ->test(\App\Livewire\Pos\PosTerminalComponent::class)
            ->set('barcodeInput', $ean13WholeLamb)
            ->call('scanBarcode')
            ->assertDispatched('pos-focus-barcode')
            ->assertSet('cart.0.product_id', $parsedWholeLamb['product']->id)
            ->assertSet('cart.0.quantity', '1.350');
    }

    public function test_acceptance_20_customer_display_updates_only_assigned_terminal_and_strips_sensitive_data(): void
    {
        Event::fake([PosDisplayUpdated::class]);

        $branch = Branch::query()->firstOrFail();
        $terminalA = PosTerminal::query()->where('code', 'POS-01')->firstOrFail();
        $terminalB = PosTerminal::query()->create([
            'branch_id' => $branch->id,
            'code' => 'POS-02',
            'name' => 'Counter 2',
            'is_active' => true,
        ]);

        // Broadcast for Terminal A with sensitive fields injected to verify sanitization
        PosDisplayUpdated::broadcastForTerminal($terminalA, [
            'state' => 'active',
            'items' => [
                [
                    'name' => 'Fresh Local Beef',
                    'quantity' => '1.000',
                    'unit' => 'kg',
                    'unit_price' => 16000,
                    'discount' => 0,
                    'line_total' => 16000,
                    'average_cost' => 12500, // sensitive! must be stripped
                    'profit' => 3500,        // sensitive! must be stripped
                ],
            ],
            'total' => 16000,
            'restaurant_debt' => 9999999,    // sensitive! must be stripped
        ]);

        Event::assertDispatched(PosDisplayUpdated::class, function (PosDisplayUpdated $event) use ($terminalA): bool {
            $channels = array_map(static fn ($ch) => $ch->name, $event->broadcastOn());

            return $event->terminalUuid === $terminalA->uuid
                && in_array("pos-display.{$terminalA->uuid}", $channels, true)
                && ! array_key_exists('restaurant_debt', $event->payload)
                && ! array_key_exists('average_cost', $event->payload['items'][0])
                && ! array_key_exists('profit', $event->payload['items'][0]);
        });

        // Terminal B cache remains untouched
        $this->assertNotNull(Cache::get(PosDisplayUpdated::cacheKey($terminalA->uuid)));
        $this->assertNull(Cache::get(PosDisplayUpdated::cacheKey($terminalB->uuid)));

        // Customer display route renders publicly without auth
        $this->get(route('erp.customer-display', ['terminal' => $terminalA->uuid]))
            ->assertOk()
            ->assertSee('Fresh Local Beef');
    }

    public function test_acceptance_23_cash_register_session_reconciles_with_cash_sales(): void
    {
        $branch = Branch::query()->firstOrFail();
        $beef = Product::query()->where('sku', 'LAMB-OFFAL-01')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();
        $terminal = PosTerminal::query()->where('code', 'POS-01')->firstOrFail();
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();

        app(BulkMeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'product_id' => $beef->id,
            'total_weight_kg' => '20.000',
            'total_price_iqd' => 250000,
            'paid_amount_iqd' => 250000,
            'financial_account_id' => $mainCash->id,
            'user_id' => $admin->id,
        ]);

        $registerService = app(CashRegisterService::class);
        $session = $registerService->openSession($register, 100000, $admin->id);

        app(RetailPosService::class)->checkout([
            'branch_id' => $branch->id,
            'pos_terminal_id' => $terminal->id,
            'cash_register_session_id' => $session->id,
            'received_cash' => 16000,
            'user_id' => $admin->id,
            'items' => [
                ['product_id' => $beef->id, 'quantity' => '1.000'],
            ],
        ]);

        $closed = $registerService->closeSession($session, 116000);

        $this->assertSame(116000, $closed->expected_closing_balance);
        $this->assertSame(116000, $closed->actual_counted_cash);
        $this->assertSame(0, $closed->discrepancy_amount);
        $this->assertSame('closed', $closed->status);
    }

    public function test_pos_route_enforces_authorization_and_renders_for_cashier(): void
    {
        $branch = Branch::query()->firstOrFail();
        $cashier = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $cashier->assignRole(UserRole::Cashier->value);

        $butcher = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $butcher->assignRole(UserRole::ButcherProduction->value);

        $this->actingAs($cashier)->get('/pos')->assertOk();

        auth()->logout();
        $this->flushSession();

        $this->actingAs($butcher)->get('/pos')->assertForbidden();
    }

    public function test_seeded_cashier_only_account_27_kurdish_products_with_images_and_auto_print_receipt(): void
    {
        $cashier = User::query()->where('email', 'cashier@meron.com')->firstOrFail();

        $this->assertTrue($cashier->hasRole(UserRole::Cashier->value));
        $this->assertFalse($cashier->hasRole(UserRole::SuperAdmin->value));
        $this->assertFalse($cashier->can('view_dashboard'));
        $this->assertTrue($cashier->can('access_retail_pos'));

        // Cashier landing on / or /admin redirects straight to /pos and cannot open any admin pages
        $this->actingAs($cashier)->get('/')->assertRedirect(route('erp.pos'));
        $this->actingAs($cashier)->get('/admin')->assertRedirect(route('erp.pos'));
        $this->actingAs($cashier)->get('/admin/products')->assertForbidden();
        $this->actingAs($cashier)->get('/admin/sales')->assertForbidden();
        $this->actingAs($cashier)->get('/admin/cash-register-sessions')->assertForbidden();
        $this->actingAs($cashier)->get('/admin/exchange-rates')->assertForbidden();
        $this->actingAs($cashier)->get('/admin/business-settings-page')->assertForbidden();
        $this->actingAs($cashier)->get('/admin/expenses')->assertForbidden();
        $this->actingAs($cashier)->get('/products-plu-list')->assertForbidden();
        $this->actingAs($cashier)->get('/pos')->assertOk();

        // All 27 requested Kurdish butcher products exist with real images on disk
        $expectedItems = [
            'بەرخ کامل', 'ڕانی بەرخی', 'پشتی بەرخی', 'بەرزۆلە', 'ملی بەرخی',
            'قۆزی بەرخ', 'جەرگوناوی بەرخ', 'جەرگی بەرخی', 'جەرگی گۆلکی', 'نەرمکی بەرخ',
            'کەبابی بەرخ', 'پەراسوی بەرخ', 'سەروپێ بەرخ', 'نەرمکی گۆلک', 'پشتی گۆلکی',
            'ڕانی گۆلکی', 'ملی گۆلکی(بە ئێسک)', 'ملی گۆلکی(بێ ئێسک)', 'سیپەلاک بەرخ',
            'سیپەلاک گۆلک', 'کەبابی گۆلک', 'سەروپێی گۆلک', 'پەراسوی گۆلک بە ئێسک',
            'پەراسوی گۆلک بێ ئێسک', 'ستەیک', 'حەبلی بەرخ', 'حەبلی گۆلک', 'دونگی بەرخ',
            'دەستی بەرخ', 'نەرمکی پشتی بەرخ', 'پشتی گۆلک بێ ئێسک', 'جەرگوناوی گۆلک',
            'فاتەرەشەی بەرخ', 'گونی بەرخ', 'لولەقی گۆلک', 'ئێسکی بەرخ',
        ];

        $this->assertSame(36, Product::query()->count());

        foreach ($expectedItems as $nameCkb) {
            $product = Product::query()->where('name_ckb', $nameCkb)->first();
            $this->assertNotNull($product, "Missing seeded product: {$nameCkb}");
            $this->assertNotEmpty($product->image_path, "Missing image_path for {$nameCkb}");
            $this->assertFileExists(public_path('images/'.$product->image_path));
            $this->assertNotNull($product->image_url);
        }

        // Every lamb ("بەرخ") product shares POOL-LAMB so bulk lamb stock populates all lamb cuts/offal
        $lambPool = \App\Models\MeatStockPool::query()->where('code', 'POOL-LAMB')->firstOrFail();
        $lambItems = Product::query()->where('name_ckb', 'like', '%بەرخ%')->get();
        $this->assertGreaterThanOrEqual(12, $lambItems->count());
        foreach ($lambItems as $lambItem) {
            $this->assertSame($lambPool->id, $lambItem->meat_stock_pool_id, "{$lambItem->name_ckb} must link to POOL-LAMB");
            $this->assertSame(\App\Enums\InventoryMode::SharedPool, $lambItem->inventory_mode);
        }

        // Verify checkout auto-print event & redesigned receipt font + phone numbers
        $branch = Branch::query()->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $lamb = Product::query()->where('sku', 'LAMB-WHOLE-01')->firstOrFail();
        $admin = User::query()->where('email', 'admin@meron.com')->firstOrFail();

        app(BulkMeatPurchaseService::class)->confirm([
            'branch_id' => $branch->id,
            'product_id' => $lamb->id,
            'total_weight_kg' => '20.000',
            'total_price_iqd' => 300000,
            'paid_amount_iqd' => 300000,
            'financial_account_id' => $mainCash->id,
            'user_id' => $admin->id,
        ]);

        $sale = app(RetailPosService::class)->checkout([
            'branch_id' => $branch->id,
            'received_cash' => 24000,
            'user_id' => $cashier->id,
            'items' => [
                ['product_id' => $lamb->id, 'quantity' => '1.000'],
            ],
        ]);

        $this->actingAs($cashier)
            ->get(route('erp.receipt.print', ['sale' => $sale->id, 'auto' => 1]))
            ->assertOk()
            ->assertSee('IBM Plex Sans Arabic')
            ->assertSee('750 999 9490')
            ->assertSee('07767909990')
            ->assertSee('window.print()', false);

        // erp:reset-transactions clears all sales/purchases/stock/journals while keeping 27 products & custom prices
        $lamb->update(['retail_price' => 19500]);
        $this->artisan('erp:reset-transactions', ['--force' => true])->assertExitCode(0);

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(0, \App\Models\Purchase::query()->count());
        $this->assertSame(36, Product::query()->count());
        $this->assertSame(19500, $lamb->fresh()->retail_price);
        $this->assertSame('0.000', $lamb->fresh()->getCurrentStock($branch->id));
    }
}
