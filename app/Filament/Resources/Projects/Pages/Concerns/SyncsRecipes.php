<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Pages\Concerns;

use App\Models\Project;

/**
 * The ordered recipe list is edited through the virtual "recipe_ids" field
 * and stored in the project_recipe pivot table (recipe_order column).
 */
trait SyncsRecipes
{
    /** @var array<int, int|string> */
    protected array $recipeIds = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function pullRecipeIds(array $data): array
    {
        $this->recipeIds = array_values($data['recipe_ids'] ?? []);
        unset($data['recipe_ids']);

        return $data;
    }

    protected function syncRecipes(Project $project): void
    {
        $project->syncRecipes($this->recipeIds);
    }
}
