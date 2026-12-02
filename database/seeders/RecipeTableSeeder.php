<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Recipe;
use Illuminate\Database\Seeder;

/**
 * Creates the default Deployer recipes when they do not exist yet.
 * Existing recipes are never modified or deleted.
 */
class RecipeTableSeeder extends Seeder
{
    public function run(): void
    {
        $recipes = [
            'deployer-magento-recipe' => [
                'description' => 'This recipe is specifically for deploying Magento2 projects.',
                'body' => "<?php\nnamespace Deployer;\n\nrequire 'recipe/magento2.php';\n",
            ],
            'deployer-wordpress-recipe' => [
                'description' => 'This recipe is specifically for deploying WordPress projects.',
                'body' => "<?php\nnamespace Deployer;\n\nrequire 'recipe/wordpress.php';\n",
            ],
            'deployer-laravel-recipe' => [
                'description' => 'This recipe is specifically for deploying Laravel projects.',
                'body' => "<?php\nnamespace Deployer;\n\nrequire 'recipe/laravel.php';\n",
            ],
        ];

        foreach ($recipes as $name => $attributes) {
            Recipe::query()->firstOrCreate(['name' => $name], $attributes);
        }
    }
}
