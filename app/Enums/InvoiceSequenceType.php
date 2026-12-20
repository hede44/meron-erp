<?php

namespace App\Enums;

enum InvoiceSequenceType: string
{
    case RetailSale = 'RT';
    case WholesaleSale = 'WS';
    case Purchase = 'PU';
    case CustomerPayment = 'PAY';
    case SupplierPayment = 'SP';
    case Expense = 'EXP';
    case CreditNote = 'CN';
    case PurchaseReturn = 'PR';
    case SaleReturn = 'SR';
    case ProductionBatch = 'PB';

    public function prefix(): string
    {
        return $this->value;
    }

    public function padding(): int
    {
        return 6;
    }
}
