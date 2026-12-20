<?php

namespace App\Filament\Resources\WastageResource\Pages;

use App\Domain\Production\ProductionService;
use App\Filament\Resources\WastageResource;
use App\Models\Branch;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateWastage extends CreateRecord
{
    protected static string $resource = WastageResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            return app(ProductionService::class)->recordStandaloneWastage(
                branchId: $branchId,
                productId: (int) $data['product_id'],
                quantity: $data['quantity'],
                reason: $data['reason'],
                notes: $data['notes'] ?? null,
                userId: auth()->id(),
            );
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
