<?php

namespace App\Enums;

enum BatchSourceType: string
{
    case Purchase = 'purchase';
    case Production = 'production';
    case Cutting = 'cutting';
    case OpeningStock = 'opening_stock';
    case SalesReturn = 'sales_return';
    case Adjustment = 'adjustment';
}
