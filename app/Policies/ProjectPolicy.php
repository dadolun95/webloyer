<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return RolePermissions::allows($user, 'project', RolePermissions::VIEW);
    }

    public function view(User $user, Project $project): bool
    {
        return RolePermissions::allows($user, 'project', RolePermissions::VIEW);
    }

    public function create(User $user): bool
    {
        return RolePermissions::allows($user, 'project', RolePermissions::CREATE);
    }

    public function update(User $user, Project $project): bool
    {
        return RolePermissions::allows($user, 'project', RolePermissions::UPDATE);
    }

    public function delete(User $user, Project $project): bool
    {
        return RolePermissions::allows($user, 'project', RolePermissions::DELETE);
    }

    public function deleteAny(User $user): bool
    {
        return RolePermissions::allows($user, 'project', RolePermissions::DELETE);
    }
}
