<?php

namespace Tests\Feature;

use App\Domain\Debts\CustomerPaymentService;
use App\Domain\Debts\StatementService;
use App\Domain\Pricing\CustomerPricingService;
use App\Domain\Purchasing\BulkMeatPurchaseService;
use App\Domain\Sales\SaleReturnService;
use App\Domain\Sales\WholesaleSaleService;
use App\Enums\CustomerType;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Enums\PriceSource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\JournalEntryLine;
use App\Models\Product;
use App\Models\User;
use App\Models\Wastage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Phase5And6WholesaleAndDebtsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Product $beef;

    private Product $lamb;

    private Product $chicken;

    private FinancialAccount $mainCash;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->branch = Branch::query()->firstOrFail();
        $this->beef = Product::query()->where('sku', 'BEEF-FRESH-01')->firstOrFail();
        $this->lamb = Product::query()->where('sku', 'LAMB-FRESH-01')->firstOrFail();
        $this->chicken = Product::query()->where('sku', 'CHKN-FRESH-01')->firstOrFail();
        $this->mainCash = FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();
        $this->admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();

        // Stock sufficient fresh meat
        $bulk = app(BulkMeatPurchaseService::class);
        $bulk->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $this->beef->id,
            'total_weight_kg' => '200.000',
            'total_price_iqd' => 2500000,
            'paid_amount_iqd' => 2500000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);
        $bulk->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $this->lamb->id,
            'total_weight_kg' => '100.000',
            'total_price_iqd' => 1800000,
            'paid_amount_iqd' => 1800000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);
        $bulk->confirm([
            'branch_id' => $this->branch->id,
            'product_id' => $this->chicken->id,
            'total_weight_kg' => '100.000',
            'total_price_iqd' => 400000,
            'paid_amount_iqd' => 400000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_acceptance_4_5_6_and_14_customer_specific_pricing_and_immutable_historical_invoices(): void
    {
        $restaurantA = Customer::query()->create([
            'code' => 'REST-A',
            'customer_type' => CustomerType::Restaurant->value,
            'business_name' => 'Erbil Grill House',
        ]);
        $restaurantB = Customer::query()->create([
            'code' => 'REST-B',
            'customer_type' => CustomerType::Restaurant->value,
            'business_name' => 'Citadel Kebab',
        ]);

        $wholesale = app(WholesaleSaleService::class);
        $pricing = app(CustomerPricingService::class);

        // Sell beef to Restaurant A at 14,000 and Restaurant B at 14,800
        $saleA = $wholesale->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $restaurantA->id,
            'payment_option' => PaymentOption::Credit->value,
            'user_id' => $this->admin->id,
            'items' => [['product_id' => $this->beef->id, 'quantity' => '10.000', 'unit_price' => 14000]],
        ]);

        $wholesale->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $restaurantB->id,
            'payment_option' => PaymentOption::Credit->value,
            'user_id' => $this->admin->id,
            'items' => [['product_id' => $this->beef->id, 'quantity' => '10.000', 'unit_price' => 14800]],
        ]);

        // Acceptance #4 & #5: each restaurant retrieves its own last confirmed price
        $resolvedA = $pricing->resolvePrice($restaurantA, $this->beef);
        $resolvedB = $pricing->resolvePrice($restaurantB, $this->beef);

        $this->assertSame(14000, $resolvedA['suggested_price']);
        $this->assertSame(PriceSource::LastCustomerPrice, $resolvedA['price_source']);
        $this->assertSame(14800, $resolvedB['suggested_price']);
        $this->assertSame(PriceSource::LastCustomerPrice, $resolvedB['price_source']);

        // Acceptance #6 & #14: changing product selling price & name later does NOT change historical invoices
        $this->beef->update(['wholesale_price' => 17000, 'name_ckb' => 'Renamed Beef']);
        $reloadedSaleA = $saleA->fresh()->load('items');
        $this->assertSame(14000, $reloadedSaleA->items->first()->unit_price);
        $this->assertSame(140000, $reloadedSaleA->total_amount);
        $this->assertSame('گۆشتی گوێرەکەی تازە', $reloadedSaleA->items->first()->product_name_snapshot);

        // Duplicate as draft does NOT alter price history
        $draft = $wholesale->duplicateAsDraft($saleA, $this->admin->id);
        $this->assertSame('draft', $draft->status->value);
        $this->assertNull($draft->invoice_number);
    }

    public function test_acceptance_7_8_9_10_all_wholesale_payment_calculation_scenarios(): void
    {
        $wholesale = app(WholesaleSaleService::class);

        // Helper to create a restaurant with 1,250,000 IQD previous debt
        $makeRestaurantWithPrevDebt = function (string $code): Customer {
            return Customer::query()->create([
                'code' => $code,
                'customer_type' => CustomerType::Restaurant->value,
                'business_name' => "Restaurant {$code}",
                'opening_balance' => 1250000,
            ]);
        };

        $items500k = [
            ['product_id' => $this->beef->id, 'quantity' => '20.000', 'unit_price' => 14500], // 290,000
            ['product_id' => $this->lamb->id, 'quantity' => '8.000', 'unit_price' => 20000],  // 160,000
            ['product_id' => $this->chicken->id, 'quantity' => '10.000', 'unit_price' => 5000], // 50,000
        ]; // Total = 500,000 IQD

        // Acceptance #7: Credit sale -> 1,250,000 + 500,000 = 1,750,000 IQD
        $r1 = $makeRestaurantWithPrevDebt('R-CRED');
        $wholesale->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $r1->id,
            'payment_option' => PaymentOption::Credit->value,
            'user_id' => $this->admin->id,
            'items' => $items500k,
        ]);
        $this->assertSame(1750000, $r1->fresh()->current_balance);

        // Acceptance #8: Partial payment of 200,000 -> remaining debt 1,550,000 IQD
        $r2 = $makeRestaurantWithPrevDebt('R-PART');
        $s2 = $wholesale->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $r2->id,
            'payment_option' => PaymentOption::Partial->value,
            'amount_received' => 200000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
            'items' => $items500k,
        ]);
        $this->assertSame(1550000, $r2->fresh()->current_balance);
        $this->assertSame(200000, $s2->paid_amount);
        $this->assertSame(300000, $s2->remaining_amount);
        $this->assertSame(PaymentStatus::Partial, $s2->payment_status);

        // Acceptance #9: Pay current 500,000 invoice only -> previous debt 1,250,000 unchanged
        $r3 = $makeRestaurantWithPrevDebt('R-CURR');
        $s3 = $wholesale->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $r3->id,
            'payment_option' => PaymentOption::CurrentOnly->value,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
            'items' => $items500k,
        ]);
        $this->assertSame(1250000, $r3->fresh()->current_balance);
        $this->assertSame(0, $s3->remaining_amount);
        $this->assertSame(PaymentStatus::Paid, $s3->payment_status);

        // Acceptance #10: Full settlement (1,750,000) -> customer debt becomes 0
        $r4 = $makeRestaurantWithPrevDebt('R-FULL');
        $wholesale->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $r4->id,
            'payment_option' => PaymentOption::FullSettlement->value,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
            'items' => $items500k,
        ]);
        $this->assertSame(0, $r4->fresh()->current_balance);
    }

    public function test_acceptance_11_12_13_and_24_debt_collection_creates_no_revenue_and_statement_reconciles(): void
    {
        $restaurant = Customer::query()->create([
            'code' => 'REST-DEBT',
            'customer_type' => CustomerType::Restaurant->value,
            'business_name' => 'Divan Restaurant',
        ]);

        $sale = app(WholesaleSaleService::class)->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $restaurant->id,
            'payment_option' => PaymentOption::Credit->value,
            'user_id' => $this->admin->id,
            'items' => [
                ['product_id' => $this->beef->id, 'quantity' => '20.000', 'unit_price' => 14500],
                ['product_id' => $this->lamb->id, 'quantity' => '8.000', 'unit_price' => 20000],
                ['product_id' => $this->chicken->id, 'quantity' => '10.000', 'unit_price' => 5000],
            ],
        ]);

        $revenueBefore = (int) JournalEntryLine::query()
            ->whereHas('account', fn ($q) => $q->whereIn('code', ['4000', '4010']))
            ->sum('credit');

        // Acceptance #11 & #12: Receive 200,000 IQD old debt payment -> NO new revenue, invoice remaining = 300,000
        $payment = app(CustomerPaymentService::class)->receivePayment([
            'branch_id' => $this->branch->id,
            'customer_id' => $restaurant->id,
            'amount' => 200000,
            'financial_account_id' => $this->mainCash->id,
            'user_id' => $this->admin->id,
        ]);

        $revenueAfter = (int) JournalEntryLine::query()
            ->whereHas('account', fn ($q) => $q->whereIn('code', ['4000', '4010']))
            ->sum('credit');

        $this->assertSame($revenueBefore, $revenueAfter);
        $this->assertTrue($payment->journalEntry->isBalanced());
        $this->assertSame(300000, $sale->fresh()->remaining_amount);
        $this->assertSame(300000, $restaurant->fresh()->current_balance);

        // Acceptance #13 & #24: Detailed debt statement shows original products, weights, prices & reconciles with ledger
        $statements = app(StatementService::class);
        $outstanding = $statements->outstandingDebtStatement($restaurant);
        $detailed = $statements->detailedStatement($restaurant);

        $this->assertSame(300000, $outstanding['ledger_balance']);
        $this->assertSame(300000, $outstanding['total_outstanding_invoices']);
        $this->assertSame(300000, $detailed['closing_balance']);
        $this->assertCount(3, $outstanding['invoices'][0]['items']);
        $this->assertSame('20.000', $outstanding['invoices'][0]['items'][0]['quantity']);
        $this->assertSame(14500, $outstanding['invoices'][0]['items'][0]['unit_price']);

        // Printable statement route renders cleanly
        $this->actingAs($this->admin)
            ->get(route('erp.statement.print', ['customer' => $restaurant->id, 'type' => 'detailed']))
            ->assertOk()
            ->assertSee('Divan Restaurant')
            ->assertSee($sale->invoice_number);
    }

    public function test_acceptance_15_and_16_non_resellable_returned_meat_is_not_added_to_saleable_stock(): void
    {
        $restaurant = Customer::query()->create([
            'code' => 'REST-RET',
            'customer_type' => CustomerType::Restaurant->value,
            'business_name' => 'Test Return Restaurant',
        ]);

        $sale = app(WholesaleSaleService::class)->confirm([
            'branch_id' => $this->branch->id,
            'customer_id' => $restaurant->id,
            'payment_option' => PaymentOption::Credit->value,
            'user_id' => $this->admin->id,
            'items' => [
                ['product_id' => $this->beef->id, 'quantity' => '10.000', 'unit_price' => 15000],
            ],
        ]);

        $stockBeforeReturn = $this->beef->fresh()->getCurrentStock($this->branch->id); // 190.000 kg

        // Return 2 kg as NON-RESELLABLE meat
        $return = app(SaleReturnService::class)->confirmReturn(
            sale: $sale,
            items: [
                [
                    'sale_item_id' => $sale->items->first()->id,
                    'base_quantity' => '2.000',
                    'is_resellable' => false,
                ],
            ],
            refundMethod: 'customer_credit',
            reason: 'Temperature compromised during transit',
            userId: $this->admin->id,
        );

        // Saleable stock MUST NOT increase!
        $this->assertSame($stockBeforeReturn, $this->beef->fresh()->getCurrentStock($this->branch->id));
        // Wastage record MUST be created
        $this->assertSame(1, Wastage::query()->where('reason', 'non_resellable_return')->count());
        // Customer debt reduced by 2 * 15,000 = 30,000 IQD (150,000 -> 120,000)
        $this->assertSame(120000, $restaurant->fresh()->current_balance);
        $this->assertTrue($return->journalEntry->isBalanced());
    }

    public function test_wholesale_sale_page_shows_notification_instead_of_500_on_insufficient_stock(): void
    {
        $restaurant = Customer::query()->create([
            'code' => 'REST-NOSTOCK',
            'customer_type' => CustomerType::Restaurant->value,
            'business_name' => 'No Stock Test Restaurant',
        ]);

        // Try to sell 999 kg lamb (only 100 kg in stock)
        Livewire::actingAs($this->admin)
            ->test(\App\Filament\Pages\WholesaleSalePage::class)
            ->set('data.customer_id', $restaurant->id)
            ->set('data.items', [
                ['product_id' => $this->lamb->id, 'quantity' => 999, 'unit_price' => 20000, 'discount_amount' => 0],
            ])
            ->call('confirmWholesaleSale')
            ->assertNotified();
    }
}
