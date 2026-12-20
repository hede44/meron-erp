<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PurchaseMode: string implements HasLabel
{
    case BulkMeat = 'bulk_meat';
    case PackagedIndividual = 'packaged_individual';

    public function getLabel(): string
    {
        return __("erp.purchase_modes.{$this->value}");
    }
}
