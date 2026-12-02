<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Recipe;
use App\Models\User;

class RecipePolicy
{
    public function viewAny(User $user): bool
    {
        return RolePermissions::allows($user, 'recipe', RolePermissions::VIEW);
    }

    public function view(User $user, Recipe $recipe): bool
    {
        return RolePermissions::allows($user, 'recipe', RolePermissions::VIEW);
    }

    public function create(User $user): bool
    {
        return RolePermissions::allows($user, 'recipe', RolePermissions::CREATE);
    }

    public function update(User $user, Recipe $recipe): bool
    {
        return RolePermissions::allows($user, 'recipe', RolePermissions::UPDATE);
    }

    public function delete(User $user, Recipe $recipe): bool
    {
        return RolePermissions::allows($user, 'recipe', RolePermissions::DELETE);
    }

    public function deleteAny(User $user): bool
    {
        return RolePermissions::allows($user, 'recipe', RolePermissions::DELETE);
    }
}
