<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum NavigationGroup: string implements HasIcon, HasLabel
{
    case Management = 'management';
    case Purchases = 'purchases';
    case Sales = 'sales';
    case Customers = 'customers';
    case Debts = 'debts';
    case Production = 'production';
    case Finance = 'finance';
    case System = 'system';

    public function getLabel(): string
    {
        return __("erp.nav_groups.{$this->value}");
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Management => 'heroicon-o-squares-2x2',
            self::Purchases => 'heroicon-o-shopping-bag',
            self::Sales => 'heroicon-o-shopping-cart',
            self::Customers => 'heroicon-o-building-storefront',
            self::Debts => 'heroicon-o-scale',
            self::Production => 'heroicon-o-cog-6-tooth',
            self::Finance => 'heroicon-o-banknotes',
            self::System => 'heroicon-o-wrench-screwdriver',
        };
    }
}
