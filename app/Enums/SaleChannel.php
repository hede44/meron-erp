<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SaleChannel: string implements HasLabel
{
    case RetailPos = 'retail_pos';
    case Wholesale = 'wholesale';

    public function getLabel(): string
    {
        return __("erp.sale_channels.{$this->value}");
    }
}
