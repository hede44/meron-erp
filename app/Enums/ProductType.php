<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProductType: string implements HasLabel
{
    case WeightBased = 'weight_based';
    case PieceBased = 'piece_based';
    case PackageBased = 'package_based';
    case CartonBased = 'carton_based';
    case RawMaterial = 'raw_material';
    case Manufactured = 'manufactured';
    case Frozen = 'frozen';
    case Service = 'service';

    public function getLabel(): string
    {
        return __("erp.product_types.{$this->value}");
    }
}
