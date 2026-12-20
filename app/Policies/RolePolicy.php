<?php

namespace App\Policies;

use App\Models\User;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage_roles');
    }

    public function view(User $user, Role $record): bool
    {
        return $user->can('manage_roles');
    }

    public function create(User $user): bool
    {
        return $user->can('manage_roles');
    }

    public function update(User $user, Role $record): bool
    {
        return $user->can('manage_roles');
    }

    public function delete(User $user, Role $record): bool
    {
        return $user->can('manage_roles') && $record->name !== 'super_admin';
    }
}
