<?php

namespace App\Filament\Pages;

use App\Domain\System\BackupService;
use App\Enums\NavigationGroup;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class BackupsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.backups';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.backups');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.backups');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_backups') ?? false;
    }

    public function createBackup(BackupService $service): void
    {
        abort_unless(auth()->user()?->can('manage_backups'), 403);

        $path = $service->createBackup(auth()->id());

        Notification::make()
            ->title('Backup created: '.basename($path))
            ->success()
            ->send();
    }

    public function getViewData(): array
    {
        return [
            'backups' => app(BackupService::class)->listBackups(),
        ];
    }
}
