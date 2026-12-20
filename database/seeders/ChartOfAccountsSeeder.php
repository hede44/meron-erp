<?php

namespace Database\Seeders;

use App\Enums\AccountCategory;
use App\Models\ChartOfAccount;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['1010', 'سندوقی سەرەکی (دینار)', 'Main Cash on Hand (IQD)', 'الصندوق الرئيسي (دينار)', AccountCategory::Asset],
            ['1015', 'سندوقی دۆلار (USD)', 'USD Cash on Hand', 'صندوق الدولار (USD)', AccountCategory::Asset],
            ['1020', 'سندوقەکانی کاشێر', 'POS Cash Registers', 'صناديق نقاط البيع', AccountCategory::Asset],
            ['1030', 'هەژمارە بانکییەکان', 'Bank Accounts', 'الحسابات البنكية', AccountCategory::Asset],
            ['1040', 'هەژماری کارتی بانکی', 'Card Payment Clearing', 'حساب تسوية البطاقات', AccountCategory::Asset],
            ['1100', 'قەرزی کڕیاران', 'Accounts Receivable', 'الذمم المدينة (العملاء)', AccountCategory::Asset],
            ['1200', 'سەروەتی کۆگا', 'Inventory Asset', 'أصول المخزون', AccountCategory::Asset],
            ['1500', 'ئامێر و سەروەتی جێگیر', 'Equipment & Fixed Assets', 'المعدات والأصول الثابتة', AccountCategory::Asset],
            ['2000', 'قەرزی دابینکەران', 'Accounts Payable', 'الذمم الدائنة (الموردون)', AccountCategory::Liability],
            ['2100', 'پێشەکی کڕیاران', 'Customer Advances', 'دفعات مقدمة من العملاء', AccountCategory::Liability],
            ['3000', 'سەرمایەی خاوەنکار', 'Owner Equity', 'حقوق الملكية', AccountCategory::Equity],
            ['3100', 'ڕاکێشانی خاوەنکار', 'Owner Withdrawals', 'مسحوبات المالك', AccountCategory::Equity],
            ['4000', 'داهاتی فرۆشتن بە تاک', 'Retail Sales Revenue', 'إيرادات مبيعات التجزئة', AccountCategory::Revenue],
            ['4010', 'داهاتی فرۆشتن بە جوملە', 'Wholesale Sales Revenue', 'إيرادات مبيعات الجملة', AccountCategory::Revenue],
            ['4100', 'گەڕاندنەوەی فرۆشتن', 'Sales Returns & Allowances', 'مرتجعات المبيعات', AccountCategory::Revenue],
            ['4200', 'قازانجی جیاوازی دراو', 'Foreign Exchange Gain', 'أرباح فروقات العملة', AccountCategory::Revenue],
            ['5000', 'تێچووی کاڵای فرۆشراو', 'Cost of Goods Sold (COGS)', 'تكلفة البضاعة المباعة', AccountCategory::Cogs],
            ['5100', 'زیانی بەفیڕۆچوونی کۆگا', 'Inventory Waste & Shrinkage Loss', 'خسائر هدر المخزون', AccountCategory::Expense],
            ['6000', 'خەرجییە کارپێکردنەکان', 'Operating Expenses', 'المصروفات التشغيلية', AccountCategory::Expense],
            ['6200', 'زیانی جیاوازی دراو', 'Foreign Exchange Loss', 'خسائر فروقات العملة', AccountCategory::Expense],
        ];

        foreach ($accounts as [$code, $nameCkb, $nameEn, $nameAr, $category]) {
            ChartOfAccount::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name_ckb' => $nameCkb,
                    'name_en' => $nameEn,
                    'name_ar' => $nameAr,
                    'category' => $category->value,
                    'normal_balance' => $code === '3100' || $code === '4100' ? 'debit' : $category->normalBalance(),
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }
    }
}
