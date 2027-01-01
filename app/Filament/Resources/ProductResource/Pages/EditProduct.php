<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected ?float $pendingPieceWeightKg = null;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->pendingPieceWeightKg = isset($data['selling_piece_weight_kg']) && is_numeric($data['selling_piece_weight_kg'])
            ? (float) $data['selling_piece_weight_kg']
            : null;
        unset($data['selling_piece_weight_kg']);

        return $data;
    }

    protected function afterSave(): void
    {
        $record = $this->record;
        if (! $record instanceof Product || ! $record->default_selling_unit_id || $record->default_selling_unit_id === $record->base_unit_id) {
            return;
        }

        $factor = $this->pendingPieceWeightKg && $this->pendingPieceWeightKg > 0
            ? $this->pendingPieceWeightKg
            : 0.5;

        ProductUnitConversion::query()->updateOrCreate(
            [
                'product_id' => $record->id,
                'from_unit_id' => $record->default_selling_unit_id,
            ],
            [
                'to_base_factor' => number_format($factor, 4, '.', ''),
                'is_purchase_allowed' => false,
                'is_sale_allowed' => true,
            ],
        );
    }
}
