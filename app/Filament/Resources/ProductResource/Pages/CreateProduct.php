<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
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

        return $data;
    }
}
