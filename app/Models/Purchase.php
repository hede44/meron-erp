<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseCategory;
use App\Enums\PurchaseMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    protected $fillable = [
        'branch_id',
        'invoice_number',
        'supplier_invoice_number',
        'supplier_id',
        'seller_name',
        'seller_phone',
        'purchase_mode',
        'purchase_category',
        'meat_stock_pool_id',
        'animal_count',
        'live_weight_kg',
        'carcass_weight_kg',
        'usable_weight_kg',
        'is_yield_processed',
        'currency_code',
        'status',
        'purchase_date',
        'due_date',
        'subtotal_amount',
        'discount_amount',
        'transportation_cost',
        'preparation_cost',
        'other_acquisition_cost',
        'acquisition_expenses_total',
        'total_amount',
        'original_total_amount',
        'paid_amount',
        'original_paid_amount',
        'applied_exchange_rate',
        'exchange_rate_id',
        'exchange_rate_source',
        'exchange_rate_observed_at',
        'remaining_amount',
        'payment_status',
        'financial_account_id',
        'journal_entry_id',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'is_locked',
        'correction_of_purchase_id',
        'corrected_by_purchase_id',
        'revision_number',
        'notes',
        'receipt_path',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'purchase_mode' => PurchaseMode::class,
            'purchase_category' => PurchaseCategory::class,
            'status' => DocumentStatus::class,
            'payment_status' => PaymentStatus::class,
            'purchase_date' => 'date',
            'due_date' => 'date',
            'confirmed_at' => 'datetime',
            'animal_count' => 'integer',
            'live_weight_kg' => 'decimal:3',
            'carcass_weight_kg' => 'decimal:3',
            'usable_weight_kg' => 'decimal:3',
            'is_yield_processed' => 'boolean',
            'is_locked' => 'boolean',
            'subtotal_amount' => 'integer',
            'discount_amount' => 'integer',
            'transportation_cost' => 'integer',
            'preparation_cost' => 'integer',
            'other_acquisition_cost' => 'integer',
            'acquisition_expenses_total' => 'integer',
            'total_amount' => 'integer',
            'original_total_amount' => 'decimal:2',
            'paid_amount' => 'integer',
            'original_paid_amount' => 'decimal:2',
            'applied_exchange_rate' => 'decimal:4',
            'exchange_rate_observed_at' => 'datetime',
            'remaining_amount' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function meatStockPool(): BelongsTo
    {
        return $this->belongsTo(MeatStockPool::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PurchaseRevision::class)->orderByDesc('revision_number');
    }

    public function correctionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'correction_of_purchase_id');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrected_by_purchase_id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }
}
