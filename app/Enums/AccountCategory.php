<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AccountCategory: string implements HasLabel
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Cogs = 'cogs';
    case Expense = 'expense';

    public function getLabel(): string
    {
        return __("erp.account_categories.{$this->value}");
    }

    public function normalBalance(): string
    {
        return match ($this) {
            self::Asset, self::Cogs, self::Expense => 'debit',
            self::Liability, self::Equity, self::Revenue => 'credit',
        };
    }
}
