<?php

namespace App\Policies;

use App\Enums\DocumentStatus;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_purchases');
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $user->can('view_purchases');
    }

    public function correct(User $user, Purchase $purchase): bool
    {
        return $this->denialReason($user, $purchase) === null;
    }

    public function denialReason(User $user, Purchase $purchase): ?string
    {
        $status = $purchase->status instanceof DocumentStatus ? $purchase->status : DocumentStatus::from((string) $purchase->status);
        if ($status === DocumentStatus::Reversed || $status === DocumentStatus::Cancelled) {
            return __('erp.errors.invoice_already_reversed');
        }

        if ($purchase->is_locked && ! $user->can('lock_invoices') && ! $user->hasRole('super_admin')) {
            return __('erp.errors.invoice_locked');
        }

        if ($user->can('edit_any_purchase') || $user->can('edit_any_invoice') || $user->hasRole('super_admin')) {
            return null;
        }

        return __('erp.errors.invoice_edit_unauthorized');
    }

    /**
     * @throws AuthorizationException
     */
    public function assertCanCorrect(User $user, Purchase $purchase): void
    {
        $reason = $this->denialReason($user, $purchase);
        if ($reason !== null) {
            throw new AuthorizationException($reason);
        }
    }
}
