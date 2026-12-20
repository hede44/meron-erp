<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentOption: string implements HasLabel
{
    case Credit = 'credit';
    case Partial = 'partial';
    case CurrentOnly = 'current_only';
    case CurrentPlusOld = 'current_plus_old';
    case FullSettlement = 'full_settlement';
    case CustomAllocation = 'custom_allocation';
    case AdvanceCredit = 'advance_credit';
    case PosCash = 'pos_cash';
    case PosCard = 'pos_card';
    case PosTransfer = 'pos_transfer';
    case PosMixed = 'pos_mixed';

    public function getLabel(): string
    {
        return __("erp.payment_options.{$this->value}");
    }
}
