<?php

namespace App\Filament\Pages;

use App\Domain\Settings\SettingService;
use App\Enums\NavigationGroup;
use App\Enums\NumeralSystem;
use App\Models\PosTerminal;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

class BusinessSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.business-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.settings');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.settings');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_settings') ?? false;
    }

    public function mount(SettingService $settingService): void
    {
        $terminal = PosTerminal::query()->first();
        $scaleConfig = $terminal?->scale_barcode_config ?? [];
        $prefixes = $scaleConfig['prefixes'] ?? ['20', '21', '22', '23', '24', '25', '26', '27', '28', '29'];

        $this->form->fill(array_merge(
            $settingService->group('business'),
            [
                'cashier_max_discount_percent' => $settingService->get('cashier_max_discount_percent', 5, 'pos'),
                'cashier_max_discount_iqd' => $settingService->get('cashier_max_discount_iqd', 10000, 'pos'),
                'cashier_edit_window_hours' => $settingService->get('cashier_edit_window_hours', 24, 'pos'),
                'default_printer_name' => $terminal?->default_printer_name ?? '',
                'silent_print_bridge_url' => $terminal?->silent_print_bridge_url ?? '',
                'auto_print_receipt' => $terminal?->auto_print_receipt ?? true,
                'scale_enabled' => (bool) ($scaleConfig['enabled'] ?? true),
                'scale_prefixes' => is_array($prefixes) ? implode(',', $prefixes) : (string) $prefixes,
                'scale_plu_start' => (int) ($scaleConfig['plu_start'] ?? 2),
                'scale_plu_length' => (int) ($scaleConfig['plu_length'] ?? 5),
                'scale_value_start' => (int) ($scaleConfig['value_start'] ?? 7),
                'scale_value_length' => (int) ($scaleConfig['value_length'] ?? 5),
                'scale_mode' => (string) ($scaleConfig['mode'] ?? 'weight_grams'),
            ],
        ));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextInput::make('business_name_ckb')
                            ->label(__('erp.fields.business_name_ckb'))
                            ->required(),
                        TextInput::make('business_name_en')
                            ->label(__('erp.fields.business_name_en'))
                            ->required(),
                        TextInput::make('business_name_ar')
                            ->label(__('erp.fields.business_name_ar')),
                        TextInput::make('business_phone')
                            ->label(__('erp.fields.business_phone'))
                            ->tel(),
                        TextInput::make('business_address')
                            ->label(__('erp.fields.business_address'))
                            ->columnSpanFull(),
                        Select::make('date_format')
                            ->label(__('erp.fields.date_format'))
                            ->options([
                                'd-m-Y' => 'DD-MM-YYYY (31-12-2026)',
                                'd/m/Y' => 'DD/MM/YYYY (31/12/2026)',
                                'Y-m-d' => 'YYYY-MM-DD (2026-12-31)',
                            ])
                            ->default('d-m-Y')
                            ->required(),
                        Select::make('numeral_system')
                            ->label(__('erp.fields.numeral_system'))
                            ->options(NumeralSystem::class)
                            ->default(NumeralSystem::Western->value)
                            ->required(),
                        Select::make('exchange_rate_location')
                            ->label(__('erp.exchange_rate.source'))
                            ->options([
                                'erbil' => 'Erbil (هەولێر)',
                                'sulaymaniah' => 'Sulaymaniah (سلێمانی)',
                                'duhok' => 'Duhok (دهۆک)',
                                'baghdad' => 'Baghdad (بەغدا)',
                                'kirkuk' => 'Kirkuk (کەرکووک)',
                            ])
                            ->default('erbil')
                            ->visible(fn (): bool => auth()->user()?->can('configure_exchange_rates') ?? false),
                        Textarea::make('receipt_footer')
                            ->label(__('erp.fields.receipt_footer'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make(app()->getLocale() === 'ckb' ? 'ڕێکخستنەکانی POS و چاپکەری گەرمی (80mm)' : 'POS Rules & Thermal Printer Configuration')
                    ->collapsed()
                    ->columns(3)
                    ->schema([
                        TextInput::make('cashier_max_discount_percent')
                            ->label(app()->getLocale() === 'ckb' ? 'ئەوپەڕی داشکاندنی کاشێر (%)' : 'Cashier Max Discount (%)')
                            ->numeric()
                            ->default(5),
                        TextInput::make('cashier_max_discount_iqd')
                            ->label(app()->getLocale() === 'ckb' ? 'ئەوپەڕی داشکاندنی کاشێر (IQD)' : 'Cashier Max Discount (IQD)')
                            ->numeric()
                            ->default(10000),
                        TextInput::make('cashier_edit_window_hours')
                            ->label(app()->getLocale() === 'ckb' ? 'ماوەی ڕێگەپێدراوی دەستکاریکردن (کاتژمێر)' : 'Cashier Edit Window (Hours)')
                            ->numeric()
                            ->default(24),
                        TextInput::make('default_printer_name')
                            ->label(app()->getLocale() === 'ckb' ? 'ناوی چاپکەری 80mm' : 'Default 80mm Thermal Printer Name')
                            ->placeholder('EPSON TM-T20III / Xprinter XP-80'),
                        TextInput::make('silent_print_bridge_url')
                            ->label(app()->getLocale() === 'ckb' ? 'ناونیشانی پردی چاپکردنی بێدەنگ (ئارەزوومەندانە)' : 'Optional Silent Print Bridge URL')
                            ->placeholder('http://127.0.0.1:9191/print'),
                        Toggle::make('auto_print_receipt')
                            ->label(__('erp.pos.auto_print'))
                            ->default(true),
                    ]),

                Section::make(app()->getLocale() === 'ckb' ? 'ڕێکخستنی بارکۆدی تەرازوو (EAN-13)' : 'Weighing Scale EAN-13 Barcode Settings')
                    ->collapsed()
                    ->columns(3)
                    ->schema([
                        Toggle::make('scale_enabled')
                            ->label(app()->getLocale() === 'ckb' ? 'کاراکردنی بارکۆدی تەرازوو' : 'Enable Scale Barcodes')
                            ->default(true),
                        TextInput::make('scale_prefixes')
                            ->label(app()->getLocale() === 'ckb' ? 'پێشگری تەرازوو (بە کۆما جیاکراوە)' : 'Scale Prefixes (comma-separated)')
                            ->default('20,21,22,23,24,25,26,27,28,29'),
                        Select::make('scale_mode')
                            ->label(app()->getLocale() === 'ckb' ? 'جۆری بەهای تەرازوو' : 'Embedded Value Mode')
                            ->options([
                                'weight_grams' => app()->getLocale() === 'ckb' ? 'کێش بە گرام (01500 = 1.500 کگم)' : 'Weight in Grams (01500 = 1.500 kg)',
                                'price_iqd' => app()->getLocale() === 'ckb' ? 'نرخ بە دینار' : 'Price in IQD',
                            ])
                            ->default('weight_grams'),
                        TextInput::make('scale_plu_start')->label('PLU Start Index')->numeric()->default(2),
                        TextInput::make('scale_plu_length')->label('PLU Digits')->numeric()->default(5),
                        TextInput::make('scale_value_start')->label('Weight Start Index')->numeric()->default(7),
                        TextInput::make('scale_value_length')->label('Weight Digits')->numeric()->default(5),
                    ]),
            ]);
    }

    public function save(SettingService $settingService): void
    {
        abort_unless(auth()->user()?->can('manage_settings'), 403);

        $validated = $this->form->getState();
        $normalized = array_map(
            static fn (mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : $value,
            $validated,
        );
        $posKeys = ['cashier_max_discount_percent', 'cashier_max_discount_iqd', 'cashier_edit_window_hours'];
        $printerKeys = [
            'default_printer_name',
            'silent_print_bridge_url',
            'auto_print_receipt',
            'scale_enabled',
            'scale_prefixes',
            'scale_plu_start',
            'scale_plu_length',
            'scale_value_start',
            'scale_value_length',
            'scale_mode',
        ];

        $businessOnly = array_diff_key($normalized, array_flip(array_merge($posKeys, $printerKeys)));
        $posOnly = array_intersect_key($normalized, array_flip($posKeys));

        $settingService->setMany($businessOnly, 'business');
        $settingService->setMany($posOnly, 'pos');

        if ($terminal = PosTerminal::query()->first()) {
            $prefixes = array_values(array_filter(array_map('trim', explode(',', (string) ($normalized['scale_prefixes'] ?? '20,21,22')))));

            $terminal->forceFill([
                'default_printer_name' => $normalized['default_printer_name'] ?: null,
                'silent_print_bridge_url' => $normalized['silent_print_bridge_url'] ?: null,
                'auto_print_receipt' => (bool) ($normalized['auto_print_receipt'] ?? true),
                'scale_barcode_config' => [
                    'enabled' => (bool) ($normalized['scale_enabled'] ?? true),
                    'prefixes' => $prefixes ?: ['20', '21', '22'],
                    'plu_start' => (int) ($normalized['scale_plu_start'] ?? 2),
                    'plu_length' => (int) ($normalized['scale_plu_length'] ?? 5),
                    'value_start' => (int) ($normalized['scale_value_start'] ?? 7),
                    'value_length' => (int) ($normalized['scale_value_length'] ?? 5),
                    'mode' => (string) ($normalized['scale_mode'] ?? 'weight_grams'),
                ],
            ])->save();
        }

        activity('settings')
            ->causedBy(auth()->user())
            ->event('updated')
            ->withProperties(['attributes' => $normalized])
            ->log('Business settings updated');

        Notification::make()
            ->title(__('erp.messages.settings_saved'))
            ->success()
            ->send();
    }
}
