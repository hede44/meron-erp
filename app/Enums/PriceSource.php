<?php

namespace App\Enums;

enum PriceSource: string
{
    case LastCustomerPrice = 'last_customer_price';
    case AgreedPrice = 'agreed_price';
    case DefaultWholesale = 'default_wholesale';
    case Retail = 'retail';
    case ManualOverride = 'manual_override';
}
