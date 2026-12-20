<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CurrencyCode: string implements HasLabel
{
    case Iqd = 'IQD';
    case Usd = 'USD';

    public function getLabel(): string
    {
        return match ($this) {
            self::Iqd => __('erp.currencies.iqd'),
            self::Usd => __('erp.currencies.usd'),
        };
    }
}
