<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Server;
use App\Models\User;

class ServerPolicy
{
    public function viewAny(User $user): bool
    {
        return RolePermissions::allows($user, 'server', RolePermissions::VIEW);
    }

    public function view(User $user, Server $server): bool
    {
        return RolePermissions::allows($user, 'server', RolePermissions::VIEW);
    }

    public function create(User $user): bool
    {
        return RolePermissions::allows($user, 'server', RolePermissions::CREATE);
    }

    public function update(User $user, Server $server): bool
    {
        return RolePermissions::allows($user, 'server', RolePermissions::UPDATE);
    }

    public function delete(User $user, Server $server): bool
    {
        return RolePermissions::allows($user, 'server', RolePermissions::DELETE);
    }

    public function deleteAny(User $user): bool
    {
        return RolePermissions::allows($user, 'server', RolePermissions::DELETE);
    }
}
