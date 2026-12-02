<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Creates (or updates) the built-in roles. Safe to run more than once.
 */
class RoleTableSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            Role::ADMINISTRATOR => ['Administrator', 'Manage administration privileges.'],
            Role::DEVELOPER => ['Developer', 'Manage developer privileges.'],
            Role::MODERATOR => ['Moderator', 'Manage moderator privileges.'],
        ];

        foreach ($roles as $slug => [$name, $description]) {
            Role::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'description' => $description]);
        }
    }
}
