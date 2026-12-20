<?php

namespace App\Domain\Sales;

use App\Enums\InvoiceSequenceType;
use App\Models\InvoiceSequence;
use Illuminate\Support\Facades\DB;

class InvoiceSequenceService
{
    public function nextNumber(int $branchId, InvoiceSequenceType $type): string
    {
        return DB::transaction(function () use ($branchId, $type): string {
            $sequence = InvoiceSequence::query()
                ->where('branch_id', $branchId)
                ->where('type', $type->value)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = InvoiceSequence::query()->create([
                    'branch_id' => $branchId,
                    'type' => $type->value,
                    'prefix' => $type->prefix(),
                    'current_number' => 0,
                    'padding' => $type->padding(),
                ]);

                $sequence = InvoiceSequence::query()
                    ->whereKey($sequence->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $sequence->current_number++;
            $sequence->save();

            $padded = str_pad((string) $sequence->current_number, $sequence->padding, '0', STR_PAD_LEFT);

            return "{$sequence->prefix}-{$padded}";
        });
    }
}
