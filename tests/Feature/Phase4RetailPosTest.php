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
        $beef = Product::query()->where('sku', 'BEEF-FRESH-01')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $terminal = PosTerminal::query()->where('code', 'POS-01')->firstOrFail();
        $admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();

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

        // Prefix 20 + PLU 00001 (matches BEEF-FRESH-01 primary_barcode 2000001) + 00750 grams + check digit 5
        $parsed = $parser->parse('2000001007505', $terminal);

        $this->assertNotNull($parsed);
        $this->assertSame('BEEF-FRESH-01', $parsed['product']->sku);
        $this->assertSame('0.750', $parsed['quantity']);
        $this->assertTrue($parsed['is_scale_barcode']);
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
        $beef = Product::query()->where('sku', 'BEEF-FRESH-01')->firstOrFail();
        $mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();
        $terminal = PosTerminal::query()->where('code', 'POS-01')->firstOrFail();
        $admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();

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
}
