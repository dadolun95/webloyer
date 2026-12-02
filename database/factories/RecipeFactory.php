<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Recipe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Recipe>
 */
class RecipeFactory extends Factory
{
    protected $model = Recipe::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'description' => fake()->sentence(),
            'body' => "<?php\nnamespace Deployer;\n\ntask('deploy', function () {\n    writeln('deploying');\n});\n",
        ];
    }
}
