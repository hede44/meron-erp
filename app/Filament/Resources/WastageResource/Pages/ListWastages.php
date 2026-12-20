<?php

namespace App\Filament\Resources\WastageResource\Pages;

use App\Filament\Resources\WastageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWastages extends ListRecords
{
    protected static string $resource = WastageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
