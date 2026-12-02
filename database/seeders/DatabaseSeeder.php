<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed roles and default recipes. Create the first administrator with
     * "php artisan webloyer:install".
     */
    public function run(): void
    {
        $this->call([
            RoleTableSeeder::class,
            RecipeTableSeeder::class,
        ]);
    }
}
