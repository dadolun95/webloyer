<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/**
 * Role based permissions, equivalent to the permissions seeded by the
 * previous ACL package:
 *
 * | resource    | administrator | developer | moderator |
 * |-------------|---------------|-----------|-----------|
 * | project     | all           | all       | view      |
 * | deployment  | all           | all       | all       |
 * | recipe      | all           | all       | view      |
 * | server      | all           | all       | view      |
 * | user        | all           | -         | -         |
 * | setting     | all           | -         | -         |
 */
final class RolePermissions
{
    public const string VIEW = 'view';

    public const string CREATE = 'create';

    public const string UPDATE = 'update';

    public const string DELETE = 'delete';

    private const array MATRIX = [
        'project' => [
            Role::ADMINISTRATOR => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::DEVELOPER => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::MODERATOR => [self::VIEW],
        ],
        'deployment' => [
            Role::ADMINISTRATOR => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::DEVELOPER => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::MODERATOR => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
        ],
        'recipe' => [
            Role::ADMINISTRATOR => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::DEVELOPER => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::MODERATOR => [self::VIEW],
        ],
        'server' => [
            Role::ADMINISTRATOR => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::DEVELOPER => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
            Role::MODERATOR => [self::VIEW],
        ],
        'user' => [
            Role::ADMINISTRATOR => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
        ],
        'setting' => [
            Role::ADMINISTRATOR => [self::VIEW, self::CREATE, self::UPDATE, self::DELETE],
        ],
    ];

    public static function allows(?User $user, string $resource, string $ability): bool
    {
        if ($user === null) {
            return false;
        }

        $user->loadMissing('roles');

        foreach ($user->roles as $role) {
            if (in_array($ability, self::MATRIX[$resource][$role->slug] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
}
