<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'access_retail_pos',
            'edit_own_recent_invoice',
            'create_sale_return',
            'open_close_cash_register',
            'receive_foreign_currency_payments',
            'manage_selling_prices',
            'manage_expenses',
        ];

        foreach ($permissions as $permissionName) {
            Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $cashierRole = Role::query()->firstOrCreate([
            'name' => UserRole::Cashier->value,
            'guard_name' => 'web',
        ]);
        $cashierRole->syncPermissions($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Non-destructive permission grant
    }
};
