<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Enums\NumeralSystem;
use App\Filament\Resources\EmployeeResource\Pages;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class EmployeeResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.employees');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.employees');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label(__('erp.fields.name'))
                        ->required()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label(__('erp.fields.email'))
                        ->email()
                        ->required()
                        ->unique(ignoreRecord: true),
                    TextInput::make('phone')
                        ->label(__('erp.fields.phone'))
                        ->tel()
                        ->maxLength(32),
                    Select::make('branch_id')
                        ->label(__('erp.fields.branch'))
                        ->relationship('branch', 'name_ckb')
                        ->searchable()
                        ->preload()
                        ->required(),
                    TextInput::make('password')
                        ->label(__('erp.fields.password'))
                        ->password()
                        ->revealable()
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->minLength(4)
                        ->helperText(fn (string $operation): ?string => $operation === 'edit'
                            ? (app()->getLocale() === 'ckb' ? 'بەتاڵی بهێڵەوە ئەگەر نەتەوێت وشەی نهێنی بگۆڕیت' : 'Leave blank to keep the current password.')
                            : null),
                    Select::make('roles')
                        ->label(__('erp.fields.roles'))
                        ->relationship('roles', 'name')
                        ->multiple()
                        ->preload()
                        ->required(),
                    Select::make('locale')
                        ->label(__('erp.fields.locale'))
                        ->options(collect(config('erp.locales', []))->mapWithKeys(
                            static fn (array $meta, string $code): array => [$code => $meta['name']]
                        )->all())
                        ->default('ckb')
                        ->required(),
                    Select::make('numeral_system')
                        ->label(__('erp.fields.numeral_system'))
                        ->options(NumeralSystem::class)
                        ->default(NumeralSystem::Western->value)
                        ->required(),
                    Toggle::make('is_active')
                        ->label(__('erp.fields.is_active'))
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('erp.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('erp.fields.email'))
                    ->searchable(),
                TextColumn::make('phone')
                    ->label(__('erp.fields.phone'))
                    ->toggleable(),
                TextColumn::make('roles.name')
                    ->label(__('erp.fields.roles'))
                    ->badge(),
                IconColumn::make('is_active')
                    ->label(__('erp.fields.is_active'))
                    ->boolean(),
                TextColumn::make('last_login_at')
                    ->label(__('erp.fields.last_login_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->recordActions([
                Action::make('change_password')
                    ->label(app()->getLocale() === 'ckb' ? 'گۆڕینی وشەی نهێنی' : 'Change Password')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->visible(static fn (): bool => auth()->user()?->can('manage_users') ?? false)
                    ->modalHeading(static fn (User $record): string => (app()->getLocale() === 'ckb' ? 'گۆڕینی وشەی نهێنی — ' : 'Change Password — ').$record->name)
                    ->schema([
                        TextInput::make('new_password')
                            ->label(app()->getLocale() === 'ckb' ? 'وشەی نهێنی نوێ' : 'New Password')
                            ->password()
                            ->revealable()
                            ->required()
                            ->minLength(4),
                        TextInput::make('new_password_confirmation')
                            ->label(app()->getLocale() === 'ckb' ? 'دڵنیاکردنەوەی وشەی نهێنی' : 'Confirm Password')
                            ->password()
                            ->revealable()
                            ->required()
                            ->same('new_password'),
                    ])
                    ->action(static function (User $record, array $data): void {
                        $record->forceFill([
                            'password' => (string) $data['new_password'],
                        ])->save();

                        activity('users')
                            ->performedOn($record)
                            ->causedBy(auth()->id())
                            ->event('password_changed')
                            ->log("Password updated for {$record->email}");

                        Notification::make()
                            ->title(app()->getLocale() === 'ckb'
                                ? "وشەی نهێنی بە سەرکەوتوویی گۆڕدرا ({$record->email})"
                                : "Password updated for {$record->email}")
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}
