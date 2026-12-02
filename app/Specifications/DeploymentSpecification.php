<?php

declare(strict_types=1);

namespace App\Specifications;

use App\Models\Project;
use Illuminate\Support\Collection;

class DeploymentSpecification
{
    public function satisfyingElementsFrom(Project $project): Collection
    {
        return $project->getDeployments();
    }
}
