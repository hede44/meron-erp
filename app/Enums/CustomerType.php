<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CustomerType: string implements HasLabel
{
    case Restaurant = 'restaurant';
    case Hotel = 'hotel';
    case WholesaleBusiness = 'wholesale_business';
    case RetailWalkin = 'retail_walkin';

    public function getLabel(): string
    {
        return __("erp.customer_types.{$this->value}");
    }
}
