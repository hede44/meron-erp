<?php

namespace App\Filament\Resources\ProductionBatchResource\Pages;

use App\Domain\Production\ProductionService;
use App\Filament\Resources\ProductionBatchResource;
use App\Models\Branch;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateProductionBatch extends CreateRecord
{
    protected static string $resource = ProductionBatchResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            return app(ProductionService::class)->confirmBatch([
                'branch_id' => $branchId,
                'batch_type' => $data['batch_type'] ?? 'processing',
                'recipe_id' => $data['recipe_id'] ?: null,
                'production_date' => $data['production_date'],
                'waste_weight' => $data['waste_weight'] !== null && $data['waste_weight'] !== '' ? $data['waste_weight'] : null,
                'responsible_user_id' => auth()->id(),
                'notes' => $data['notes'] ?? null,
                'inputs' => $data['inputs_data'] ?? [],
                'outputs' => $data['outputs_data'] ?? [],
            ]);
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();

            throw new Halt;
        }
    }
}
