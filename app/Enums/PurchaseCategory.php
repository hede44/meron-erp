<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PurchaseCategory: string implements HasColor, HasLabel
{
    case Market = 'market';
    case Butcher = 'butcher';
    case CleanMeat = 'clean_meat';
    case Packaged = 'packaged';

    public function getLabel(): string
    {
        return __("erp.purchase_categories.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Market => 'warning',
            self::Butcher => 'info',
            self::CleanMeat => 'success',
            self::Packaged => 'gray',
        };
    }
}
