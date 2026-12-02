<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Project;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'stage' => 'production',
            'repository' => 'git@github.com:example/app.git',
            'server_id' => Server::factory(),
            'keep_last_deployment' => false,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Project $project) {
            $project->maxDeployment()->firstOrCreate([], ['number' => 0]);
        });
    }
}
