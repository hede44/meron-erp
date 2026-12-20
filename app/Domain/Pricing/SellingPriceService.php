<?php

namespace App\Domain\Pricing;

use App\Models\Product;
use App\Models\ProductPriceHistory;
use Illuminate\Support\Facades\DB;

class SellingPriceService
{
    /**
     * Bulk or single update of standard selling prices with full employee audit logging.
     * Historical sales invoices are NEVER modified.
     *
     * @param  array<int, array{
     *     product_id: int,
     *     retail_price?: int|null,
     *     wholesale_price?: int|null,
     *     min_selling_price?: int|null,
     *     reason?: string|null,
     * }>  $updates
     */
    public function updatePrices(array $updates, ?int $userId = null): int
    {
        $actorId = $userId ?? auth()->id();
        $changedCount = 0;

        DB::transaction(function () use ($updates, $actorId, &$changedCount): void {
            foreach ($updates as $row) {
                $product = Product::query()->whereKey($row['product_id'])->lockForUpdate()->firstOrFail();
                $reason = isset($row['reason']) && trim((string) $row['reason']) !== '' ? trim((string) $row['reason']) : null;

                $priceMap = [
                    'retail' => ['column' => 'retail_price', 'value' => $row['retail_price'] ?? null],
                    'wholesale' => ['column' => 'wholesale_price', 'value' => $row['wholesale_price'] ?? null],
                    'min_selling' => ['column' => 'min_selling_price', 'value' => $row['min_selling_price'] ?? null],
                ];

                $dirty = [];

                foreach ($priceMap as $type => $spec) {
                    if ($spec['value'] === null) {
                        continue;
                    }

                    $newValue = max(0, (int) $spec['value']);
                    $oldValue = (int) $product->{$spec['column']};

                    if ($newValue !== $oldValue) {
                        ProductPriceHistory::query()->create([
                            'product_id' => $product->id,
                            'price_type' => $type,
                            'old_price' => $oldValue,
                            'new_price' => $newValue,
                            'reason' => $reason,
                            'changed_by' => $actorId,
                            'changed_at' => now(),
                        ]);

                        $dirty[$spec['column']] = $newValue;
                        $changedCount++;
                    }
                }

                if (! empty($dirty)) {
                    $product->forceFill($dirty)->save();
                }
            }
        });

        return $changedCount;
    }
}
