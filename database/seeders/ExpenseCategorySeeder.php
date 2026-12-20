<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

class ExpenseCategorySeeder extends Seeder
{
    public function run(): void
    {
        $opexGl = ChartOfAccount::query()->where('code', '6000')->firstOrFail();
        $equipGl = ChartOfAccount::query()->where('code', '1500')->firstOrFail();
        $drawingsGl = ChartOfAccount::query()->where('code', '3100')->firstOrFail();

        $categories = [
            ['RENT', 'کرێی دوکان', 'Rent', 'الإيجار', 'operating_expense', $opexGl->id],
            ['ELECTRICITY', 'کارەبا و مۆلیدە', 'Electricity & Generator', 'الكهرباء والمولد', 'operating_expense', $opexGl->id],
            ['SALARIES', 'مووچەی کارمەندان', 'Salaries', 'الرواتب', 'operating_expense', $opexGl->id],
            ['TRANSPORT', 'گواستنەوە', 'Transportation', 'النقل', 'operating_expense', $opexGl->id],
            ['FUEL', 'سووتەمەنی', 'Fuel', 'الوقود', 'operating_expense', $opexGl->id],
            ['PACKAGING', 'پاکەت و نایلۆن', 'Packaging', 'التغليف', 'operating_expense', $opexGl->id],
            ['CLEANING', 'پاککردنەوە', 'Cleaning', 'التنظيف', 'operating_expense', $opexGl->id],
            ['MAINTENANCE', 'چاککردنەوە', 'Maintenance', 'الصيانة', 'operating_expense', $opexGl->id],
            ['EQUIPMENT', 'کڕینی ئامێر (سەروەت)', 'Capital Equipment', 'معدات رأسمالية', 'capital_equipment', $equipGl->id],
            ['MARKETING', 'ڕیکلام و بازاڕگەری', 'Marketing', 'التسويق', 'operating_expense', $opexGl->id],
            ['INTERNET', 'ئینتەرنێت و پەیوەندی', 'Internet & Telecom', 'الإنترنت والاتصالات', 'operating_expense', $opexGl->id],
            ['GOV-FEES', 'ڕسومات و مۆڵەت', 'Government & Licensing Fees', 'رسوم حكومية وتراخيص', 'operating_expense', $opexGl->id],
            ['OWNER-DRAW', 'ڕاکێشانی خاوەنکار', 'Owner Withdrawal', 'مسحوبات المالك', 'owner_withdrawal', $drawingsGl->id],
            ['OTHER', 'خەرجی تر', 'Other Expenses', 'مصروفات أخرى', 'operating_expense', $opexGl->id],
        ];

        foreach ($categories as [$code, $ckb, $en, $ar, $classification, $glId]) {
            ExpenseCategory::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name_ckb' => $ckb,
                    'name_en' => $en,
                    'name_ar' => $ar,
                    'classification' => $classification,
                    'gl_account_id' => $glId,
                    'is_active' => true,
                ],
            );
        }
    }
}
