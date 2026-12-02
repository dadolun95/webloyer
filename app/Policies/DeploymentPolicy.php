<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;

class DeploymentPolicy
{
    public function viewAny(User $user): bool
    {
        return RolePermissions::allows($user, 'deployment', RolePermissions::VIEW);
    }

    public function view(User $user, Deployment $deployment): bool
    {
        return RolePermissions::allows($user, 'deployment', RolePermissions::VIEW);
    }

    /**
     * Start a deploy / rollback / unlock on the given project.
     */
    public function create(User $user, ?Project $project = null): bool
    {
        return RolePermissions::allows($user, 'deployment', RolePermissions::CREATE);
    }

    /**
     * Abort a pending or running deployment.
     */
    public function abort(User $user, Deployment $deployment): bool
    {
        return RolePermissions::allows($user, 'deployment', RolePermissions::DELETE);
    }

    public function update(User $user, Deployment $deployment): bool
    {
        return false;
    }

    public function delete(User $user, Deployment $deployment): bool
    {
        return false;
    }
}
