<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum NumeralSystem: string implements HasLabel
{
    case Western = 'western';
    case Arabic = 'arabic';

    public function getLabel(): string
    {
        return __("erp.numeral_systems.{$this->value}");
    }
}
