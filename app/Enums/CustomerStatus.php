<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CustomerStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case OnHold = 'on_hold';
    case Blocked = 'blocked';
    case Inactive = 'inactive';

    public function getLabel(): string
    {
        return __("erp.statuses.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::OnHold => 'warning',
            self::Blocked => 'danger',
            self::Inactive => 'gray',
        };
    }
}
