<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            ChartOfAccountsSeeder::class,
            CoreFoundationSeeder::class,
            CatalogSeeder::class,
            ExpenseCategorySeeder::class,
        ]);
    }
}
