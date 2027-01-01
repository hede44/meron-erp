<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Hash;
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

        $posOnlyPermissions = [
            'access_retail_pos',
            'edit_own_recent_invoice',
            'create_sale_return',
            'open_close_cash_register',
            'receive_foreign_currency_payments',
        ];

        foreach ($posOnlyPermissions as $permissionName) {
            Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $cashierRole = Role::query()->firstOrCreate([
            'name' => UserRole::Cashier->value,
            'guard_name' => 'web',
        ]);
        $cashierRole->syncPermissions($posOnlyPermissions);

        $branchId = Branch::query()->where('is_default', true)->value('id')
            ?? Branch::query()->value('id');

        if ($branchId) {
            $cashier = User::query()->firstOrCreate(
                ['email' => 'cashier@meron.com'],
                [
                    'branch_id' => $branchId,
                    'name' => 'کاشێر — Cashier',
                    'phone' => '750 999 9490',
                    'password' => Hash::make('123456'),
                    'locale' => 'ckb',
                    'numeral_system' => 'western',
                    'is_active' => true,
                ],
            );

            $cashier->forceFill([
                'is_active' => true,
                'password' => Hash::make('123456'),
            ])->save();

            $cashier->syncRoles([UserRole::Cashier->value]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Non-destructive role restriction migration
    }
};
