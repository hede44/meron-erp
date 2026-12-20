<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StockMovementType: string implements HasColor, HasLabel
{
    case Purchase = 'purchase';
    case RetailSale = 'retail_sale';
    case WholesaleSale = 'wholesale_sale';
    case ProductionInput = 'production_input';
    case ProductionOutput = 'production_output';
    case CuttingInput = 'cutting_input';
    case CuttingOutput = 'cutting_output';
    case PurchaseReturn = 'purchase_return';
    case SalesReturn = 'sales_return';
    case Waste = 'waste';
    case Adjustment = 'adjustment';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case OpeningStock = 'opening_stock';

    public function getLabel(): string
    {
        return __("erp.stock_movement_types.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Purchase, self::ProductionOutput, self::CuttingOutput, self::SalesReturn, self::TransferIn, self::OpeningStock => 'success',
            self::RetailSale, self::WholesaleSale, self::ProductionInput, self::CuttingInput, self::TransferOut => 'info',
            self::PurchaseReturn, self::Adjustment => 'warning',
            self::Waste => 'danger',
        };
    }
}
