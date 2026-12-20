<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PosTerminal extends Model
{
    protected $fillable = [
        'branch_id',
        'uuid',
        'code',
        'name',
        'cash_register_id',
        'display_token',
        'receipt_printer_config',
        'default_printer_name',
        'silent_print_bridge_url',
        'auto_print_receipt',
        'scale_barcode_config',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'receipt_printer_config' => 'array',
            'auto_print_receipt' => 'boolean',
            'scale_barcode_config' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PosTerminal $terminal): void {
            if (empty($terminal->uuid)) {
                $terminal->uuid = (string) Str::uuid();
            }

            if (empty($terminal->display_token)) {
                $terminal->display_token = Str::random(40);
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }
}
