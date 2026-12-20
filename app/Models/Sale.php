<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Enums\SaleChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'branch_id',
        'pos_terminal_id',
        'cash_register_session_id',
        'invoice_number',
        'channel',
        'status',
        'customer_id',
        'customer_name_snapshot',
        'customer_free_name',
        'customer_phone_snapshot',
        'customer_address_snapshot',
        'business_snapshot',
        'sale_date',
        'due_date',
        'subtotal_amount',
        'invoice_discount_type',
        'invoice_discount_value',
        'invoice_discount_amount',
        'discount_amount',
        'total_amount',
        'total_cogs',
        'previous_balance_at_issue',
        'payment_received_at_issue',
        'remaining_balance_at_issue',
        'paid_amount',
        'remaining_amount',
        'payment_status',
        'payment_option',
        'payment_currency',
        'received_cash',
        'received_usd_amount',
        'received_usd_iqd_equivalent',
        'applied_exchange_rate',
        'exchange_rate_id',
        'exchange_rate_source',
        'exchange_rate_observed_at',
        'change_amount',
        'journal_entry_id',
        'reversed_sale_id',
        'correction_of_sale_id',
        'corrected_by_sale_id',
        'revision_number',
        'is_locked',
        'discount_approved_by',
        'print_attempts',
        'last_printed_at',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'notes',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'channel' => SaleChannel::class,
            'status' => DocumentStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_option' => PaymentOption::class,
            'business_snapshot' => 'array',
            'sale_date' => 'datetime',
            'due_date' => 'date',
            'confirmed_at' => 'datetime',
            'subtotal_amount' => 'integer',
            'invoice_discount_value' => 'decimal:2',
            'invoice_discount_amount' => 'integer',
            'discount_amount' => 'integer',
            'is_locked' => 'boolean',
            'revision_number' => 'integer',
            'print_attempts' => 'integer',
            'last_printed_at' => 'datetime',
            'total_amount' => 'integer',
            'total_cogs' => 'integer',
            'previous_balance_at_issue' => 'integer',
            'payment_received_at_issue' => 'integer',
            'remaining_balance_at_issue' => 'integer',
            'paid_amount' => 'integer',
            'remaining_amount' => 'integer',
            'received_cash' => 'integer',
            'received_usd_amount' => 'decimal:2',
            'received_usd_iqd_equivalent' => 'integer',
            'applied_exchange_rate' => 'decimal:4',
            'exchange_rate_observed_at' => 'datetime',
            'change_amount' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function posTerminal(): BelongsTo
    {
        return $this->belongsTo(PosTerminal::class);
    }

    public function cashRegisterSession(): BelongsTo
    {
        return $this->belongsTo(CashRegisterSession::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(InvoiceRevision::class)->orderByDesc('revision_number');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function correctionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'correction_of_sale_id');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrected_by_sale_id');
    }
}
