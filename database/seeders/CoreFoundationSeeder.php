<?php

namespace Database\Seeders;

use App\Domain\Settings\SettingService;
use App\Enums\FinancialAccountType;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\ChartOfAccount;
use App\Models\FinancialAccount;
use App\Models\PosTerminal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CoreFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::query()->firstOrCreate(
            ['code' => 'EBL-MAIN'],
            [
                'name_ckb' => 'لقی سەرەکی هەولێر',
                'name_en' => 'Erbil Main Branch',
                'name_ar' => 'الفرع الرئيسي - أربيل',
                'phone' => '+964 750 000 0000',
                'address' => 'Erbil, Kurdistan Region, Iraq',
                'is_default' => true,
                'is_active' => true,
            ],
        );

        $mainCashGl = ChartOfAccount::query()->where('code', '1010')->firstOrFail();
        $usdCashGl = ChartOfAccount::query()->where('code', '1015')->firstOrFail();
        $posCashGl = ChartOfAccount::query()->where('code', '1020')->firstOrFail();
        $bankGl = ChartOfAccount::query()->where('code', '1030')->firstOrFail();
        $cardGl = ChartOfAccount::query()->where('code', '1040')->firstOrFail();

        FinancialAccount::query()->firstOrCreate(
            ['code' => 'MAIN-CASH'],
            [
                'branch_id' => $branch->id,
                'name_ckb' => 'سندوقی سەرەکی (دینار)',
                'name_en' => 'Main Cash Account (IQD)',
                'name_ar' => 'الصندوق الرئيسي (دينار)',
                'account_type' => FinancialAccountType::MainCash->value,
                'currency_code' => 'IQD',
                'gl_account_id' => $mainCashGl->id,
                'opening_balance' => 0,
                'is_active' => true,
            ],
        );

        FinancialAccount::query()->firstOrCreate(
            ['code' => 'USD-CASH'],
            [
                'branch_id' => $branch->id,
                'name_ckb' => 'سندوقی دۆلار (USD)',
                'name_en' => 'USD Cash Account',
                'name_ar' => 'صندوق الدولار (USD)',
                'account_type' => FinancialAccountType::MainCash->value,
                'currency_code' => 'USD',
                'gl_account_id' => $usdCashGl->id,
                'opening_balance' => 0,
                'is_active' => true,
            ],
        );

        $posAccount = FinancialAccount::query()->firstOrCreate(
            ['code' => 'POS-CASH-1'],
            [
                'branch_id' => $branch->id,
                'name_ckb' => 'سندوقی کاشێری ١',
                'name_en' => 'POS Cash Register 1',
                'name_ar' => 'صندوق الكاشير 1',
                'account_type' => FinancialAccountType::PosRegister->value,
                'gl_account_id' => $posCashGl->id,
                'opening_balance' => 0,
                'is_active' => true,
            ],
        );

        FinancialAccount::query()->firstOrCreate(
            ['code' => 'BANK-MAIN'],
            [
                'branch_id' => $branch->id,
                'name_ckb' => 'هەژماری بانکی سەرەکی',
                'name_en' => 'Main Bank Account',
                'name_ar' => 'الحساب البنكي الرئيسي',
                'account_type' => FinancialAccountType::Bank->value,
                'gl_account_id' => $bankGl->id,
                'opening_balance' => 0,
                'is_active' => true,
            ],
        );

        FinancialAccount::query()->firstOrCreate(
            ['code' => 'CARD-CLEARING'],
            [
                'branch_id' => $branch->id,
                'name_ckb' => 'هەژماری کارتی بانکی',
                'name_en' => 'Card Payment Clearing',
                'name_ar' => 'حساب البطاقات المصرفية',
                'account_type' => FinancialAccountType::CardClearing->value,
                'gl_account_id' => $cardGl->id,
                'opening_balance' => 0,
                'is_active' => true,
            ],
        );

        $register = CashRegister::query()->firstOrCreate(
            ['branch_id' => $branch->id, 'name' => 'POS Register 1'],
            [
                'financial_account_id' => $posAccount->id,
                'is_active' => true,
            ],
        );

        PosTerminal::query()->firstOrCreate(
            ['code' => 'POS-01'],
            [
                'branch_id' => $branch->id,
                'name' => 'Counter 1',
                'cash_register_id' => $register->id,
                'scale_barcode_config' => [
                    'enabled' => true,
                    'prefixes' => ['20', '21', '22', '23', '24', '25', '26', '27', '28', '29'],
                    'plu_start' => 2,
                    'plu_length' => 5,
                    'value_start' => 7,
                    'value_length' => 5,
                    'mode' => 'weight_grams',
                ],
                'is_active' => true,
            ],
        );

        $settings = app(SettingService::class);
        foreach ([
            'business_name_ckb' => 'گۆشتفرۆشی مێرۆن — MERON',
            'business_name_en' => 'MERON Meat Market ERP',
            'business_name_ar' => 'ملحمة ميرون — MERON',
            'business_phone' => '750 999 9490 / 07767909990',
            'business_address' => 'هەولێر، هەرێمی کوردستان، عێراق',
            'date_format' => 'd-m-Y',
            'numeral_system' => 'western',
            'primary_color' => '#A31621',
            'receipt_footer' => 'سوپاس بۆ سەردانتان — Thank you for shopping with MERON',
        ] as $key => $value) {
            if (\App\Models\Setting::query()->where('group', 'business')->where('key', $key)->doesntExist()) {
                $settings->set($key, $value, 'business');
            }
        }

        foreach ([
            'cashier_max_discount_percent' => 5,
            'cashier_max_discount_iqd' => 10000,
            'cashier_edit_window_hours' => 24,
        ] as $key => $value) {
            if (\App\Models\Setting::query()->where('group', 'pos')->where('key', $key)->doesntExist()) {
                $settings->set($key, $value, 'pos');
            }
        }

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@meron.com'],
            [
                'branch_id' => $branch->id,
                'name' => 'Super Admin',
                'phone' => '+964 750 000 0000',
                'password' => Hash::make('123456'),
                'locale' => 'ckb',
                'numeral_system' => 'western',
                'is_active' => true,
            ],
        );

        if (! $admin->hasRole(UserRole::SuperAdmin->value)) {
            $admin->assignRole(UserRole::SuperAdmin->value);
        }

        $cashier = User::query()->firstOrCreate(
            ['email' => 'cashier@meron.com'],
            [
                'branch_id' => $branch->id,
                'name' => 'کاشێر — Cashier',
                'phone' => '750 999 9490',
                'password' => Hash::make('123456'),
                'locale' => 'ckb',
                'numeral_system' => 'western',
                'is_active' => true,
            ],
        );

        if (! $cashier->hasRole(UserRole::Cashier->value)) {
            $cashier->assignRole(UserRole::Cashier->value);
        }
    }
}
