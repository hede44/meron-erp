<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Enums\SupplierStatus;
use App\Filament\Resources\SupplierResource\Pages;
use App\Models\Supplier;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Purchases;

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.suppliers');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.suppliers');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_suppliers') || auth()->user()?->can('view_supplier_debts');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(__('erp.supplier_fields.name'))->required(),
                TextInput::make('phone')->label(__('erp.supplier_fields.phone'))->tel(),
            ]),
            Section::make(__('erp.fields.optional_details'))
                ->collapsed()
                ->columns(2)
                ->schema([
                    TextInput::make('code')
                        ->label(__('erp.supplier_fields.code'))
                        ->helperText(__('erp.supplier_fields.code_help'))
                        ->default(static fn (): string => self::nextSupplierCode())
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(32),
                    Select::make('status')->label(__('erp.supplier_fields.status'))->options(SupplierStatus::class)->default(SupplierStatus::Active->value)->required(),
                    TextInput::make('contact_person')->label(__('erp.supplier_fields.contact_person')),
                    TextInput::make('email')->label(__('erp.supplier_fields.email'))->email(),
                    TextInput::make('credit_terms_days')->label(__('erp.supplier_fields.credit_terms_days'))->numeric()->integer()->default(0),
                    TextInput::make('opening_balance')->label(__('erp.supplier_fields.opening_balance'))->numeric()->integer()->default(0)->suffix('IQD'),
                    TextInput::make('address')->label(__('erp.supplier_fields.address'))->columnSpanFull(),
                    Textarea::make('notes')->label(__('erp.supplier_fields.notes'))->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('erp.supplier_fields.code'))->badge()->searchable(),
                TextColumn::make('name')->label(__('erp.supplier_fields.name'))->searchable()->sortable(),
                TextColumn::make('phone')->label(__('erp.supplier_fields.phone'))->searchable(),
                TextColumn::make('current_balance')
                    ->label(__('erp.supplier_fields.outstanding_debt'))
                    ->state(static fn (Supplier $record): string => Money::format($record->current_balance))
                    ->badge()
                    ->color(static fn (Supplier $record): string => $record->current_balance > 0 ? 'danger' : 'success'),
                TextColumn::make('status')->label(__('erp.supplier_fields.status'))->badge(),
            ])
            ->recordActions([EditAction::make()]);
    }

    /**
     * Next sequential supplier code, e.g. `SUP-0001`. Includes soft-deleted rows so codes are never reused.
     */
    public static function nextSupplierCode(): string
    {
        $lastNumber = Supplier::withTrashed()
            ->where('code', 'like', 'SUP-%')
            ->pluck('code')
            ->map(static fn (string $code): int => preg_match('/^SUP-(\d+)$/', $code, $matches) ? (int) $matches[1] : 0)
            ->max() ?? 0;

        return 'SUP-'.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
