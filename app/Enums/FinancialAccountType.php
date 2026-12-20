<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FinancialAccountType: string implements HasLabel
{
    case MainCash = 'main_cash';
    case PosRegister = 'pos_register';
    case Bank = 'bank';
    case CardClearing = 'card_clearing';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("erp.financial_account_types.{$this->value}");
    }
}
