<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UserRole: string implements HasLabel
{
    case SuperAdmin = 'super_admin';
    case Owner = 'owner';
    case Manager = 'manager';
    case Accountant = 'accountant';
    case Cashier = 'cashier';
    case WholesaleSales = 'wholesale_sales';
    case InventoryEmployee = 'inventory_employee';
    case ButcherProduction = 'butcher_production';

    public function getLabel(): string
    {
        return __("erp.roles.{$this->value}");
    }
}
