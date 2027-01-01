<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Enums\InventoryMode;
use App\Enums\ProductType;
use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['name_en'])) {
            $data['name_en'] = $data['name_ckb'];
        }

        if (empty($data['default_purchase_unit_id']) && ! empty($data['base_unit_id'])) {
            $data['default_purchase_unit_id'] = $data['base_unit_id'];
        }

        if (empty($data['default_selling_unit_id']) && ! empty($data['base_unit_id'])) {
            $data['default_selling_unit_id'] = $data['base_unit_id'];
        }

        $productType = $data['product_type'] instanceof ProductType
            ? $data['product_type']->value
            : (string) ($data['product_type'] ?? ProductType::WeightBased->value);

        $inventoryMode = $data['inventory_mode'] instanceof InventoryMode
            ? $data['inventory_mode']->value
            : ($data['inventory_mode'] ?? null);

        if (in_array($productType, [ProductType::WeightBased->value, ProductType::RawMaterial->value], true)
            && ($inventoryMode === null || $inventoryMode === InventoryMode::SharedPool->value)
            && empty($data['meat_stock_pool_id'])) {
            $poolId = Product::defaultPoolIdForCategory(! empty($data['category_id']) ? (int) $data['category_id'] : null);
            if ($poolId) {
                $data['meat_stock_pool_id'] = $poolId;
                $data['inventory_mode'] = InventoryMode::SharedPool->value;
            }
        }

        return $data;
    }
}
