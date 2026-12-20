<?php

namespace App\Domain\Pricing;

use App\Enums\PriceSource;
use App\Models\Customer;
use App\Models\CustomerPriceHistory;
use App\Models\CustomerProductPrice;
use App\Models\Product;

class CustomerPricingService
{
    /**
     * Resolve customer-specific wholesale selling price according to strict 3-tier priority:
     * 1. Last confirmed selling price for this customer & product.
     * 2. Customer's agreed contract price, if active.
     * 3. Product's standard wholesale price.
     *
     * @return array{
     *     suggested_price: int,
     *     price_source: PriceSource,
     *     last_sold_price: int|null,
     *     last_sold_at: string|null,
     *     agreed_price: int|null,
     *     default_wholesale_price: int,
     * }
     */
    public function resolvePrice(Customer $customer, Product $product): array
    {
        $lastHistory = CustomerPriceHistory::query()
            ->where('customer_id', $customer->id)
            ->where('product_id', $product->id)
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->first();

        $today = now()->toDateString();
        $agreed = CustomerProductPrice::query()
            ->where('customer_id', $customer->id)
            ->where('product_id', $product->id)
            ->where(function ($query) use ($today): void {
                $query->whereNull('effective_from')->orWhere('effective_from', '<=', $today);
            })
            ->where(function ($query) use ($today): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->first();

        if ($lastHistory) {
            $suggestedPrice = $lastHistory->unit_price;
            $source = PriceSource::LastCustomerPrice;
        } elseif ($agreed) {
            $suggestedPrice = $agreed->agreed_price;
            $source = PriceSource::AgreedPrice;
        } else {
            $suggestedPrice = $product->wholesale_price;
            $source = PriceSource::DefaultWholesale;
        }

        return [
            'suggested_price' => $suggestedPrice,
            'price_source' => $source,
            'last_sold_price' => $lastHistory?->unit_price,
            'last_sold_at' => $lastHistory?->sold_at?->toDateTimeString(),
            'agreed_price' => $agreed?->agreed_price,
            'default_wholesale_price' => $product->wholesale_price,
        ];
    }
}
