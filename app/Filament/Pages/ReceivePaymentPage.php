<?php

namespace App\Filament\Pages;

use App\Domain\Debts\CustomerPaymentService;
use App\Enums\NavigationGroup;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use UnitEnum;

class ReceivePaymentPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Debts;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.receive-payment';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public string $idempotencyKey = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.receive_payment');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.receive_payment');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('receive_customer_payment') ?? false;
    }

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $defaultAccount = FinancialAccount::query()->where('code', 'MAIN-CASH')->first();

        $this->form->fill([
            'payment_method' => 'cash',
            'allocation_mode' => 'auto_oldest',
            'financial_account_id' => $defaultAccount?->id,
            'allow_advance_credit' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()->columns(2)->schema([
                    Select::make('customer_id')
                        ->label(__('erp.nav_items.restaurants'))
                        ->options(fn (): array => Customer::query()->pluck('business_name', 'id')->all())
                        ->searchable()
                        ->live()
                        ->required(),
                    Placeholder::make('current_debt')
                        ->label(__('erp.fields.current_balance'))
                        ->content(function (Get $get): string {
                            $customerId = $get('customer_id');
                            if (! $customerId) {
                                return '-';
                            }
                            $customer = Customer::query()->find($customerId);

                            return $customer ? Money::format($customer->current_balance) : '-';
                        }),
                    TextInput::make('amount')
                        ->label(__('erp.fields.amount_iqd'))
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->required()
                        ->suffix('IQD'),
                    Select::make('financial_account_id')
                        ->label(__('erp.fields.financial_account'))
                        ->options(fn (): array => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                        ->required(),
                ]),
                Section::make(__('erp.fields.optional_details'))
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        Select::make('payment_method')
                            ->label(__('erp.fields.payment_method'))
                            ->options([
                                'cash' => __('erp.payment_options.pos_cash'),
                                'card' => __('erp.payment_options.pos_card'),
                                'bank_transfer' => __('erp.payment_options.pos_transfer'),
                            ])
                            ->required(),
                        Select::make('allocation_mode')
                            ->label(__('erp.fields.allocation_mode'))
                            ->options([
                                'auto_oldest' => __('erp.payment_options.current_plus_old'),
                                'advance_only' => __('erp.payment_options.advance_credit'),
                            ])
                            ->required(),
                        Toggle::make('allow_advance_credit')
                            ->label(__('erp.payment_options.advance_credit')),
                        Textarea::make('notes')->label(__('erp.fields.notes'))->rows(2)->columnSpanFull(),
                    ]),
            ]);
    }

    public function submitPayment(CustomerPaymentService $service): void
    {
        abort_unless(auth()->user()?->can('receive_customer_payment'), 403);

        $state = $this->form->getState();
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            $payment = $service->receivePayment([
                'branch_id' => $branchId,
                'customer_id' => (int) $state['customer_id'],
                'amount' => (int) $state['amount'],
                'financial_account_id' => (int) $state['financial_account_id'],
                'payment_method' => $state['payment_method'],
                'allocation_mode' => $state['allocation_mode'],
                'allow_advance_credit' => (bool) ($state['allow_advance_credit'] ?? false),
                'notes' => $state['notes'] ?? null,
                'idempotency_key' => $this->idempotencyKey,
            ]);

            Notification::make()
                ->title("Payment receipt {$payment->receipt_number} recorded")
                ->success()
                ->send();

            $this->mount();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }
}
