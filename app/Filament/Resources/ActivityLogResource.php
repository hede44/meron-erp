<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\ActivityLogResource\Pages;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.activity_logs');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.activity_logs');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('erp.fields.created_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('causer.name')
                    ->label(__('erp.fields.causer'))
                    ->searchable(),
                TextColumn::make('event')
                    ->label(__('erp.fields.event'))
                    ->badge(),
                TextColumn::make('description')
                    ->label(__('erp.fields.description'))
                    ->searchable()
                    ->wrap(),
                TextColumn::make('subject_type')
                    ->label(__('erp.fields.subject'))
                    ->formatStateUsing(static fn (?string $state, Activity $record): string => $state ? class_basename($state)." #{$record->subject_id}" : '-')
                    ->toggleable(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivityLogs::route('/'),
        ];
    }
}
