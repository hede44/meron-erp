<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InventoryMode: string implements HasLabel
{
    case Individual = 'individual';
    case SharedPool = 'shared_pool';

    public function getLabel(): string
    {
        return __("erp.inventory_modes.{$this->value}");
    }
}
