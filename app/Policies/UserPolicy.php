<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return RolePermissions::allows($user, 'user', RolePermissions::VIEW);
    }

    public function view(User $user, User $model): bool
    {
        return RolePermissions::allows($user, 'user', RolePermissions::VIEW);
    }

    public function create(User $user): bool
    {
        return RolePermissions::allows($user, 'user', RolePermissions::CREATE);
    }

    public function update(User $user, User $model): bool
    {
        return RolePermissions::allows($user, 'user', RolePermissions::UPDATE);
    }

    /**
     * Users cannot delete themselves, so at least one administrator is left.
     */
    public function delete(User $user, User $model): bool
    {
        return $user->isNot($model) && RolePermissions::allows($user, 'user', RolePermissions::DELETE);
    }

    public function deleteAny(User $user): bool
    {
        return RolePermissions::allows($user, 'user', RolePermissions::DELETE);
    }
}
