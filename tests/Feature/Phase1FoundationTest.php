<?php

namespace Tests\Feature;

use App\Domain\Sales\InvoiceSequenceService;
use App\Domain\Settings\SettingService;
use App\Enums\InvoiceSequenceType;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use App\Support\LocaleHelper;
use App\Support\Money;
use App\Support\NumeralConverter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Phase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_default_locale_is_kurdish_sorani_rtl_and_timezone_is_baghdad(): void
    {
        $this->assertSame('Asia/Baghdad', config('app.timezone'));
        $this->assertSame('ckb', config('app.locale'));
        $this->assertTrue(LocaleHelper::isRtl('ckb'));
        $this->assertTrue(LocaleHelper::isRtl('ar'));
        $this->assertFalse(LocaleHelper::isRtl('en'));
    }

    public function test_money_helper_formats_iqd_and_uses_exact_bcmath_arithmetic(): void
    {
        $this->assertSame('1,250,000 د.ع', Money::format(1250000, true, 'ckb', 'western'));
        $this->assertSame('1,250,000 IQD', Money::format(1250000, true, 'en', 'western'));
        $this->assertSame('١,٢٥٠,٠٠٠ د.ع', Money::format(1250000, true, 'ckb', 'arabic'));

        // 1,250,000 IQD / 100 kg = 12,500.0000 IQD/kg
        $this->assertSame('12500.0000', Money::divideUnitCost(1250000, '100'));

        // 0.750 kg * 14,500 IQD/kg = 10,875 IQD
        $this->assertSame(10875, Money::multiplyToIqd('0.750', 14500));

        // Numeral parsing handles Arabic-Indic digits safely
        $this->assertSame(500000, Money::parse('٥٠٠,٠٠٠ د.ع'));
        $this->assertSame('123456', NumeralConverter::toWestern('١٢٣٤٥٦'));
    }

    public function test_invoice_sequence_service_generates_independent_padded_sequences(): void
    {
        $branch = Branch::query()->firstOrFail();
        $sequenceService = app(InvoiceSequenceService::class);

        $this->assertSame('RT-000001', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::RetailSale));
        $this->assertSame('RT-000002', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::RetailSale));
        $this->assertSame('WS-000001', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::WholesaleSale));
        $this->assertSame('PU-000001', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::Purchase));
        $this->assertSame('PAY-000001', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::CustomerPayment));
        $this->assertSame('SP-000001', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::SupplierPayment));
        $this->assertSame('EXP-000001', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::Expense));
        $this->assertSame('CN-000001', $sequenceService->nextNumber($branch->id, InvoiceSequenceType::CreditNote));
    }

    public function test_setting_service_persists_and_retrieves_typed_settings(): void
    {
        $settings = app(SettingService::class);

        $this->assertSame('گۆشتفرۆشی مێرۆن — MERON', $settings->get('business_name_ckb', null, 'business'));

        $settings->set('allow_negative_stock', false, 'inventory');
        $this->assertFalse($settings->get('allow_negative_stock', true, 'inventory'));

        $settings->set('low_stock_alert_days', 7, 'inventory');
        $this->assertSame(7, $settings->get('low_stock_alert_days', 0, 'inventory'));
    }

    public function test_rbac_enforces_server_side_authorization_between_super_admin_and_cashier(): void
    {
        $branch = Branch::query()->firstOrFail();

        $admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();
        $cashier = User::factory()->create([
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $cashier->assignRole(UserRole::Cashier->value);

        $this->assertTrue($admin->can('view_financial_reports'));
        $this->assertTrue($admin->can('view_purchase_costs'));
        $this->assertTrue($admin->can('manage_settings'));

        $this->assertTrue($cashier->can('access_retail_pos'));
        $this->assertFalse($cashier->can('view_financial_reports'));
        $this->assertFalse($cashier->can('view_purchase_costs'));
        $this->assertFalse($cashier->can('view_profit'));
        $this->assertFalse($cashier->can('manage_settings'));
        $this->assertFalse($cashier->can('manage_users'));

        $this->actingAs($cashier)
            ->get('/admin/business-settings-page')
            ->assertForbidden();

        auth()->logout();
        $this->flushSession();

        $this->actingAs($admin)
            ->get('/admin/business-settings-page')
            ->assertOk();
    }

    public function test_admin_panel_renders_kurdish_rtl_and_switches_language(): void
    {
        $admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('dir="rtl"', false);

        $this->actingAs($admin)
            ->get('/locale/en')
            ->assertRedirect();

        $this->assertSame('en', $admin->fresh()->locale);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('dir="ltr"', false);
    }

    public function test_business_settings_page_saves_numeral_system_enum_without_error(): void
    {
        $admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(\App\Filament\Pages\BusinessSettingsPage::class)
            ->set('data.numeral_system', \App\Enums\NumeralSystem::Arabic)
            ->set('data.exchange_rate_location', 'erbil')
            ->call('save')
            ->assertNotified();

        $this->assertSame('arabic', app(SettingService::class)->get('numeral_system', null, 'business'));
    }

    public function test_default_date_format_is_dd_mm_yyyy_and_tables_render_it(): void
    {
        $this->assertSame('d-m-Y', LocaleHelper::dateFormat());
        $this->assertSame('31-12-2026', LocaleHelper::formatDate('2026-12-31'));
        $this->assertSame('31-12-2026 21:15', LocaleHelper::formatDateTime('2026-12-31 21:15:30'));

        $admin = User::query()->where('email', 'admin@younis-meat.local')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/activity-logs')
            ->assertOk()
            ->assertSee(now()->format('d-m-Y'));
    }
}
