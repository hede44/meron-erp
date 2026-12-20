<?php

namespace App\Policies;

use App\Domain\Settings\SettingService;
use App\Enums\DocumentStatus;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_sales');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $user->can('view_sales');
    }

    public function correct(User $user, Sale $sale): bool
    {
        return $this->denialReason($user, $sale) === null;
    }

    public function denialReason(User $user, Sale $sale): ?string
    {
        $status = $sale->status instanceof DocumentStatus ? $sale->status : DocumentStatus::from((string) $sale->status);
        if ($status === DocumentStatus::Reversed || $status === DocumentStatus::Cancelled) {
            return __('erp.errors.invoice_already_reversed');
        }

        if ($sale->is_locked && ! $user->can('lock_invoices') && ! $user->hasRole('super_admin')) {
            return __('erp.errors.invoice_locked');
        }

        if ($user->can('edit_any_invoice') || $user->hasRole('super_admin')) {
            return null;
        }

        if (! $user->can('edit_own_recent_invoice')) {
            return __('erp.errors.invoice_edit_unauthorized');
        }

        if ($user->branch_id && (int) $sale->branch_id !== (int) $user->branch_id) {
            return __('erp.errors.invoice_edit_wrong_branch');
        }

        if ((int) $sale->created_by !== (int) $user->id) {
            return __('erp.errors.invoice_edit_not_owner');
        }

        $windowHours = (int) app(SettingService::class)->get('cashier_edit_window_hours', 24, 'pos');
        $referenceTime = $sale->confirmed_at ?? $sale->sale_date ?? $sale->created_at;

        if ($referenceTime && $referenceTime->diffInHours(now()) >= $windowHours) {
            return __('erp.errors.invoice_edit_window_expired', ['hours' => $windowHours]);
        }

        return null;
    }

    /**
     * Enforce server-side invoice editing authorization.
     *
     * @throws AuthorizationException
     */
    public function assertCanCorrect(User $user, Sale $sale): void
    {
        $reason = $this->denialReason($user, $sale);
        if ($reason !== null) {
            throw new AuthorizationException($reason);
        }
    }
}
