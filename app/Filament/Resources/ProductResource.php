<?php

namespace App\Filament\Resources;

use App\Enums\InventoryMode;
use App\Enums\NavigationGroup;
use App\Enums\ProductType;
use App\Filament\Resources\ProductResource\Pages;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\Unit;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.products');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.products');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_products') || auth()->user()?->can('manage_products');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name_ckb')->label('ناوی بەرهەم (کوردی)')->required(),
                Select::make('category_id')
                    ->label(__('erp.nav_items.categories'))
                    ->relationship('category', 'name_ckb')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, callable $get, callable $set): void {
                        $productType = $get('product_type') instanceof ProductType
                            ? $get('product_type')->value
                            : (string) ($get('product_type') ?? ProductType::WeightBased->value);

                        if (! in_array($productType, [ProductType::WeightBased->value, ProductType::RawMaterial->value], true)) {
                            return;
                        }

                        $poolId = Product::defaultPoolIdForCategory($state ? (int) $state : null);
                        if ($poolId) {
                            $set('inventory_mode', InventoryMode::SharedPool->value);
                            $set('meat_stock_pool_id', $poolId);
                        } else {
                            $set('inventory_mode', InventoryMode::Individual->value);
                            $set('meat_stock_pool_id', null);
                        }
                    }),
                Select::make('product_type')->label(__('erp.fields.section'))->options(ProductType::class)->default(ProductType::WeightBased->value)->required()->live(),
                Select::make('base_unit_id')
                    ->label('یەکەی کۆگا (کڕین)')
                    ->relationship('baseUnit', 'name_ckb')
                    ->default(static fn (): ?int => Unit::query()->where('code', 'kg')->value('id'))
                    ->required()
                    ->live()
                    ->preload(),
                Select::make('default_selling_unit_id')
                    ->label('یەکەی فرۆشتن')
                    ->relationship('defaultSellingUnit', 'name_ckb')
                    ->default(static fn (): ?int => Unit::query()->where('code', 'kg')->value('id'))
                    ->required()
                    ->live()
                    ->preload(),
                TextInput::make('selling_piece_weight_kg')
                    ->label('کێشی کەمکردنەوە لە کۆگا بۆ هەر دانەیەک (کگم)')
                    ->helperText('بۆ نموونە: 0.5 واتە هەر دانەیەک فرۆشرا لە کۆگا نیو کیلۆ کەم دەکاتەوە')
                    ->numeric()
                    ->step('0.001')
                    ->minValue(0.001)
                    ->default(0.5)
                    ->suffix('kg')
                    ->visible(fn ($get): bool => ! empty($get('default_selling_unit_id'))
                        && ! empty($get('base_unit_id'))
                        && (int) $get('default_selling_unit_id') !== (int) $get('base_unit_id'))
                    ->afterStateHydrated(static function (TextInput $component, ?Product $record): void {
                        if (! $record || ! $record->default_selling_unit_id || $record->default_selling_unit_id === $record->base_unit_id) {
                            return;
                        }

                        $factor = ProductUnitConversion::query()
                            ->where('product_id', $record->id)
                            ->where('from_unit_id', $record->default_selling_unit_id)
                            ->value('to_base_factor');

                        if ($factor !== null) {
                            $component->state((float) $factor);
                        }
                    }),
                Select::make('inventory_mode')->label('شێوازی کۆگا')->options(InventoryMode::class)->default(InventoryMode::Individual->value)->live(),
                Select::make('meat_stock_pool_id')->label(__('erp.fields.meat_pool'))->relationship('meatStockPool', 'name_ckb')->searchable()->preload()->visible(fn ($get): bool => ($get('inventory_mode')?->value ?? $get('inventory_mode')) === InventoryMode::SharedPool->value),
                TextInput::make('retail_price')->label('نرخی فرۆشتن بە تاک')->numeric()->integer()->required()->default(0)->suffix('IQD'),
                TextInput::make('wholesale_price')->label('نرخی فرۆشتن بە جوملە')->numeric()->integer()->required()->default(0)->suffix('IQD'),
            ]),
            Section::make(__('erp.fields.optional_details'))
                ->collapsed()
                ->columns(3)
                ->schema([
                    TextInput::make('sku')->label('کۆد (SKU)')->default(static fn (): string => 'PRD-'.strtoupper(\Illuminate\Support\Str::random(6)))->required()->unique(ignoreRecord: true),
                    TextInput::make('primary_barcode')->label('بارکۆد'),
                    TextInput::make('name_en')->label('ناو (ئینگلیزی)'),
                    TextInput::make('name_ar')->label('ناو (عەرەبی)'),
                    TextInput::make('brand')->label('براند'),
                    Select::make('default_purchase_unit_id')->label('یەکەی کڕین')->relationship('defaultPurchaseUnit', 'name_ckb')->preload(),
                    TextInput::make('min_selling_price')->label('کەمترین نرخی ڕێگەپێدراو')->numeric()->integer()->default(0)->suffix('IQD'),
                    TextInput::make('min_stock_level')->label('کەمترین ئاستی کۆگا')->numeric()->default(0),
                    FileUpload::make('image_path')->label('وێنە')->image()->disk('public')->directory('products'),
                    Toggle::make('track_inventory')->label('چاودێری کۆگا')->default(true),
                    Toggle::make('track_expiry')->label('بەرواری بەسەرچوون')->default(true),
                    Toggle::make('track_batches')->label('چاودێری بەشەکان')->default(true),
                    Toggle::make('show_in_pos_quick')->label('پیشاندان لە خێرا فرۆشتن (POS)')->default(true),
                    Toggle::make('is_active')->label(__('erp.fields.is_active'))->default(true),
                    Textarea::make('notes')->label(__('erp.fields.notes'))->columnSpanFull(),
                ]),
            Section::make('بارکۆد و گۆڕینی یەکەکان')
                ->collapsed()
                ->columns(2)
                ->schema([
                    Repeater::make('barcodes')
                        ->label('بارکۆدی زیاتر')
                        ->relationship()
                        ->schema([
                            TextInput::make('barcode')->label('بارکۆد')->required(),
                            Select::make('unit_id')->label(__('erp.nav_items.units'))->relationship('unit', 'name_ckb')->preload(),
                            Toggle::make('is_scale_code')->label('تەرازوو')->default(false),
                            TextInput::make('scale_plu_code')->label('کۆدی PLU'),
                        ])
                        ->columns(2)
                        ->defaultItems(0),
                    Repeater::make('unitConversions')
                        ->label('گۆڕینی یەکەکان (کارتۆن/پاکەت)')
                        ->relationship()
                        ->schema([
                            Select::make('from_unit_id')->label('لە یەکەی')->relationship('fromUnit', 'name_ckb')->required()->preload(),
                            TextInput::make('to_base_factor')->label('ژمارە لە یەکەی سەرەکی')->numeric()->required(),
                            Toggle::make('is_purchase_allowed')->label('بۆ کڕین')->default(true),
                            Toggle::make('is_sale_allowed')->label('بۆ فرۆشتن')->default(true),
                        ])
                        ->columns(2)
                        ->defaultItems(0),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn ($query) => $query->with(['barcodes', 'baseUnit', 'category', 'meatStockPool']))
            ->columns([
                ImageColumn::make('image_url')->label('وێنە')->circular(),
                TextColumn::make('sku')->label('کۆد')->searchable()->sortable()->badge(),
                TextColumn::make('primary_barcode')
                    ->label('PLU تەرازوو')
                    ->searchable(query: static function ($query, string $search): void {
                        $query->where(function ($sub) use ($search): void {
                            $sub->where('primary_barcode', 'like', "%{$search}%")
                                ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', 'like', "%{$search}%")->orWhere('scale_plu_code', 'like', "%{$search}%"));
                        });
                    })
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(static function (?string $state, Product $record): string {
                        $scalePlu = $record->barcodes->firstWhere('is_scale_code', true)?->scale_plu_code;
                        if ($scalePlu) {
                            return $scalePlu;
                        }

                        if ($state && ctype_digit($state) && strlen($state) === 7 && str_starts_with($state, '20')) {
                            return substr($state, 2, 5);
                        }

                        return $state ?? '-';
                    }),
                TextColumn::make('name_ckb')->label(__('erp.fields.name'))->searchable()->sortable(),
                TextColumn::make('category.name_ckb')->label(__('erp.nav_items.categories'))->sortable(),
                TextColumn::make('product_type')->label(__('erp.fields.section'))->badge(),
                TextColumn::make('average_cost')
                    ->label(__('erp.fields.cost_per_kg'))
                    ->visible(fn (): bool => auth()->user()?->can('view_purchase_costs') ?? false)
                    ->formatStateUsing(static fn ($state): string => number_format((float) $state, 0).' IQD'),
                TextColumn::make('retail_price')
                    ->label('نرخی تاک')
                    ->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('wholesale_price')
                    ->label('نرخی جوملە')
                    ->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('current_stock')
                    ->label(__('erp.messages.available_stock'))
                    ->state(static fn (Product $record): string => $record->getCurrentStock().' '.$record->baseUnit?->symbol_ckb)
                    ->badge()
                    ->color(static fn (Product $record): string => (float) $record->getCurrentStock() <= (float) $record->min_stock_level ? 'danger' : 'success'),
                IconColumn::make('is_active')->label(__('erp.fields.is_active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('category_id')->relationship('category', 'name_ckb'),
                SelectFilter::make('product_type')->options(ProductType::class),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
