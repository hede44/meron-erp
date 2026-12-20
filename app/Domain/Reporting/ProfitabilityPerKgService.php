<?php

namespace App\Domain\Reporting;

use App\Enums\DocumentStatus;
use App\Enums\SaleChannel;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\Wastage;
use App\Support\Money;

class ProfitabilityPerKgService
{
    /**
     * Compute accurate historical and current profitability per kilogram
     * for weight-based meat products and shared meat stock pools.
     *
     * Formula for realized gross profit per kg:
     *   (Net sales revenue - historical COGS) / net sold kg
     * NEVER recalculates historical COGS using current purchase cost.
     *
     * @return array<string, mixed>
     */
    public function weightBasedReport(string $fromDate, string $toDate): array
    {
        $products = Product::query()
            ->with(['baseUnit', 'meatStockPool', 'category'])
            ->whereHas('baseUnit', fn ($q) => $q->where('is_weight', true))
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $rows = [];
        $totals = [
            'purchased_kg' => '0.000',
            'sold_kg' => '0.000',
            'wasted_kg' => '0.000',
            'net_revenue' => 0,
            'actual_cogs' => 0,
            'gross_profit' => 0,
        ];

        foreach ($products as $product) {
            $purchasedKg = (string) PurchaseItem::query()
                ->where('product_id', $product->id)
                ->whereHas('purchase', fn ($q) => $q
                    ->where('status', DocumentStatus::Confirmed->value)
                    ->where('is_yield_processed', true)
                    ->whereDate('purchase_date', '>=', $fromDate)
                    ->whereDate('purchase_date', '<=', $toDate))
                ->sum('base_quantity');

            $saleItems = SaleItem::query()
                ->with(['sale.customer'])
                ->where('product_id', $product->id)
                ->whereHas('sale', fn ($q) => $q
                    ->where('status', DocumentStatus::Confirmed->value)
                    ->whereDate('sale_date', '>=', $fromDate)
                    ->whereDate('sale_date', '<=', $toDate))
                ->get();

            $grossSoldKg = '0.000';
            $grossSalesRevenue = 0;
            $grossCogs = 0;
            $retailRevenue = 0;
            $retailCogs = 0;
            $wholesaleRevenue = 0;
            $wholesaleCogs = 0;
            $byRestaurant = [];

            foreach ($saleItems as $item) {
                $qty = (string) $item->base_quantity;
                $netLineRev = max(0, (int) $item->line_total - (int) $item->allocated_invoice_discount);
                $lineCogs = (int) $item->total_cogs;

                $grossSoldKg = bcadd($grossSoldKg, $qty, 3);
                $grossSalesRevenue += $netLineRev;
                $grossCogs += $lineCogs;

                if ($item->sale?->channel === SaleChannel::Wholesale) {
                    $wholesaleRevenue += $netLineRev;
                    $wholesaleCogs += $lineCogs;

                    $custId = $item->sale->customer_id ?? 0;
                    $custName = $item->sale->customer_name_snapshot ?? '-';
                    if (! isset($byRestaurant[$custId])) {
                        $byRestaurant[$custId] = [
                            'customer_name' => $custName,
                            'sold_kg' => '0.000',
                            'revenue' => 0,
                            'cogs' => 0,
                            'profit' => 0,
                        ];
                    }
                    $byRestaurant[$custId]['sold_kg'] = bcadd($byRestaurant[$custId]['sold_kg'], $qty, 3);
                    $byRestaurant[$custId]['revenue'] += $netLineRev;
                    $byRestaurant[$custId]['cogs'] += $lineCogs;
                    $byRestaurant[$custId]['profit'] += ($netLineRev - $lineCogs);
                } else {
                    $retailRevenue += $netLineRev;
                    $retailCogs += $lineCogs;
                }
            }

            $returnItems = SaleReturnItem::query()
                ->where('product_id', $product->id)
                ->whereHas('saleReturn', fn ($q) => $q
                    ->whereDate('return_date', '>=', $fromDate)
                    ->whereDate('return_date', '<=', $toDate))
                ->get();

            $returnedKg = '0.000';
            $returnedRev = 0;
            $returnedCogs = 0;
            foreach ($returnItems as $ret) {
                $returnedKg = bcadd($returnedKg, (string) $ret->base_quantity, 3);
                $returnedRev += (int) $ret->line_total;
                if ($ret->is_resellable) {
                    $returnedCogs += Money::multiplyToIqd((string) $ret->base_quantity, (string) $ret->unit_cost_snapshot);
                }
            }

            $netSoldKg = bcsub($grossSoldKg, $returnedKg, 3);
            if (bccomp($netSoldKg, '0', 3) < 0) {
                $netSoldKg = '0.000';
            }

            $netRevenue = $grossSalesRevenue - $returnedRev;
            $actualCogs = $grossCogs - $returnedCogs;
            $grossProfit = $netRevenue - $actualCogs;

            $wastedKg = number_format((float) Wastage::query()
                ->where('product_id', $product->id)
                ->whereDate('wastage_date', '>=', $fromDate)
                ->whereDate('wastage_date', '<=', $toDate)
                ->sum('quantity'), 3, '.', '');

            $remainingKg = $product->getCurrentStock();
            $avgCost = (float) $product->effectiveUnitCost();
            $lastCost = (float) $product->effectiveLastPurchaseCost();

            $soldFloat = (float) $netSoldKg;
            $avgSellPerKg = $soldFloat > 0 ? round($netRevenue / $soldFloat) : 0;
            $actualCogsPerKg = $soldFloat > 0 ? round($actualCogs / $soldFloat) : 0;
            $realizedProfitPerKg = $soldFloat > 0 ? round($grossProfit / $soldFloat) : 0;
            $estimatedProfitPerKg = (int) round($product->retail_price - $avgCost);
            $marginPercent = $netRevenue > 0 ? round(($grossProfit * 100) / $netRevenue, 2) : 0.0;

            $totals['purchased_kg'] = bcadd($totals['purchased_kg'], number_format((float) $purchasedKg, 3, '.', ''), 3);
            $totals['sold_kg'] = bcadd($totals['sold_kg'], $netSoldKg, 3);
            $totals['wasted_kg'] = bcadd($totals['wasted_kg'], $wastedKg, 3);
            $totals['net_revenue'] += $netRevenue;
            $totals['actual_cogs'] += $actualCogs;
            $totals['gross_profit'] += $grossProfit;

            $rows[] = [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->localized_name,
                'pool_name' => $product->meatStockPool?->localized_name,
                'inventory_mode' => $product->usesSharedPool() ? 'shared_pool' : 'individual',
                'purchased_kg' => number_format((float) $purchasedKg, 3, '.', ''),
                'sold_kg' => $netSoldKg,
                'remaining_kg' => $remainingKg,
                'wasted_kg' => $wastedKg,
                'average_cost_per_kg' => round($avgCost, 2),
                'last_purchase_cost_per_kg' => round($lastCost, 2),
                'current_retail_price' => $product->retail_price,
                'average_selling_price_per_kg' => (int) $avgSellPerKg,
                'actual_cogs_per_kg' => (int) $actualCogsPerKg,
                'actual_gross_profit_per_kg' => (int) $realizedProfitPerKg,
                'estimated_gross_profit_per_kg' => $estimatedProfitPerKg,
                'net_revenue' => $netRevenue,
                'actual_cogs' => $actualCogs,
                'total_gross_profit' => $grossProfit,
                'gross_margin_percent' => $marginPercent,
                'retail_profit' => $retailRevenue - $retailCogs,
                'wholesale_profit' => $wholesaleRevenue - $wholesaleCogs,
                'by_restaurant' => array_values($byRestaurant),
            ];
        }

        // Pool-level rollups (avoid double-counting remaining_kg across cuts sharing a pool)
        $pools = MeatStockPool::query()->where('is_active', true)->get()->map(function (MeatStockPool $pool) use ($rows): array {
            $poolRows = array_filter($rows, static fn (array $r): bool => $r['pool_name'] === $pool->localized_name);
            $soldKg = '0.000';
            $rev = 0;
            $cogs = 0;
            foreach ($poolRows as $r) {
                $soldKg = bcadd($soldKg, $r['sold_kg'], 3);
                $rev += $r['net_revenue'];
                $cogs += $r['actual_cogs'];
            }
            $profit = $rev - $cogs;
            $soldFloat = (float) $soldKg;

            return [
                'pool_id' => $pool->id,
                'name' => $pool->localized_name,
                'remaining_kg' => $pool->getCurrentStock(),
                'average_cost_per_kg' => (float) $pool->average_cost,
                'last_purchase_cost_per_kg' => (float) $pool->last_purchase_cost,
                'sold_kg' => $soldKg,
                'net_revenue' => $rev,
                'actual_cogs' => $cogs,
                'total_gross_profit' => $profit,
                'realized_profit_per_kg' => $soldFloat > 0 ? (int) round($profit / $soldFloat) : 0,
            ];
        })->all();

        $packagedRows = $this->packagedUnitProfitability($fromDate, $toDate);

        return [
            'rows' => $rows,
            'pools' => $pools,
            'packaged' => $packagedRows,
            'totals' => $totals,
        ];
    }

    /**
     * Profitability per piece / package / non-weight unit.
     *
     * @return array<int, array<string, mixed>>
     */
    public function packagedUnitProfitability(string $fromDate, string $toDate): array
    {
        $products = Product::query()
            ->with('baseUnit')
            ->whereHas('baseUnit', fn ($q) => $q->where('is_weight', false))
            ->where('track_inventory', true)
            ->where('is_active', true)
            ->get();

        $rows = [];
        foreach ($products as $product) {
            $items = SaleItem::query()
                ->where('product_id', $product->id)
                ->whereHas('sale', fn ($q) => $q
                    ->where('status', DocumentStatus::Confirmed->value)
                    ->whereDate('sale_date', '>=', $fromDate)
                    ->whereDate('sale_date', '<=', $toDate))
                ->get();

            $soldQty = '0.000';
            $rev = 0;
            $cogs = 0;
            foreach ($items as $item) {
                $soldQty = bcadd($soldQty, (string) $item->base_quantity, 3);
                $rev += max(0, (int) $item->line_total - (int) $item->allocated_invoice_discount);
                $cogs += (int) $item->total_cogs;
            }
            $profit = $rev - $cogs;
            $qtyFloat = (float) $soldQty;

            $rows[] = [
                'product_id' => $product->id,
                'name' => $product->localized_name,
                'unit' => $product->baseUnit?->localized_symbol ?? '',
                'sold_qty' => $soldQty,
                'remaining_qty' => $product->getCurrentStock(),
                'average_cost' => (float) $product->average_cost,
                'net_revenue' => $rev,
                'actual_cogs' => $cogs,
                'gross_profit' => $profit,
                'profit_per_unit' => $qtyFloat > 0 ? (int) round($profit / $qtyFloat) : (int) round($product->retail_price - (float) $product->average_cost),
            ];
        }

        return $rows;
    }
}
