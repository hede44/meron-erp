<?php

namespace App\Domain\Purchasing;

use App\Enums\SupplierStatus;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Support\Str;

class SellerLookupService
{
    /**
     * Search distinct seller / butcher / supplier names for fast autocomplete.
     *
     * @return array<string, string>
     */
    public function searchSuggestions(string $query = '', int $limit = 20): array
    {
        $needle = trim($query);
        $suggestions = [];

        $suppliers = Supplier::query()
            ->when($needle !== '', fn ($q) => $q->where('name', 'like', "%{$needle}%"))
            ->orderBy('name')
            ->limit($limit)
            ->get(['name', 'phone']);

        foreach ($suppliers as $supplier) {
            $suggestions[$supplier->name] = $supplier->phone
                ? "{$supplier->name} ({$supplier->phone})"
                : $supplier->name;
        }

        $historicalNames = Purchase::query()
            ->whereNotNull('seller_name')
            ->where('seller_name', '!=', '')
            ->when($needle !== '', fn ($q) => $q->where('seller_name', 'like', "%{$needle}%"))
            ->distinct()
            ->orderBy('seller_name')
            ->limit($limit)
            ->pluck('seller_name');

        foreach ($historicalNames as $name) {
            if (! isset($suggestions[$name])) {
                $suggestions[$name] = $name;
            }
        }

        return array_slice($suggestions, 0, $limit, true);
    }

    /**
     * Resolve an existing supplier or auto-create a lightweight supplier account
     * when a purchase creates an outstanding payable balance. Cash purchases may omit a supplier.
     */
    public function resolveOrCreateSupplier(
        ?int $supplierId,
        ?string $sellerName,
        ?string $sellerPhone = null,
        bool $requiresPayableAccount = false,
        ?string $notes = null,
    ): ?Supplier {
        if ($supplierId) {
            return Supplier::query()->whereKey($supplierId)->lockForUpdate()->firstOrFail();
        }

        $cleanName = $sellerName !== null ? trim($sellerName) : '';
        if ($cleanName === '') {
            if ($requiresPayableAccount) {
                throw new \InvalidArgumentException('A seller or supplier name is required when a purchase leaves an unpaid balance.');
            }

            return null;
        }

        // Prevent duplicate suppliers using normalized case-insensitive matching
        $normalized = mb_strtolower($cleanName);
        $existing = Supplier::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normalized])
            ->lockForUpdate()
            ->first();

        if ($existing) {
            if ($sellerPhone && empty($existing->phone)) {
                $existing->forceFill(['phone' => $sellerPhone])->save();
            }

            return $existing;
        }

        if (! $requiresPayableAccount) {
            return null;
        }

        $code = 'SUP-'.strtoupper(Str::random(6));
        while (Supplier::query()->where('code', $code)->exists()) {
            $code = 'SUP-'.strtoupper(Str::random(6));
        }

        return Supplier::query()->create([
            'code' => $code,
            'name' => $cleanName,
            'phone' => $sellerPhone,
            'credit_terms_days' => 0,
            'opening_balance' => 0,
            'status' => SupplierStatus::Active->value,
            'is_lightweight' => true,
            'notes' => $notes,
        ]);
    }
}
