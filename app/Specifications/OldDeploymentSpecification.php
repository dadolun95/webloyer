<?php

declare(strict_types=1);

namespace App\Specifications;

use App\Models\Project;
use DateTime;
use Illuminate\Support\Collection;

/**
 * Selects the deployments of a project that are older than the project's
 * retention settings (days to keep / max number to keep). Pending and
 * running deployments are never selected.
 */
class OldDeploymentSpecification extends DeploymentSpecification
{
    public function __construct(protected DateTime $currentDate) {}

    public function satisfyingElementsFrom(Project $project): Collection
    {
        $lastDeployment = $project->getLastDeployment();
        if ($lastDeployment === null) {
            return collect();
        }

        $pastDaysToKeepDeployments = collect();
        $pastNumToKeepDeployments = collect();

        if (! is_null($project->days_to_keep_deployments)) {
            $date = (clone $this->currentDate)->modify('-'.$project->days_to_keep_deployments.' days');
            $pastDaysToKeepDeployments = $project->getDeploymentsWhereCreatedAtBefore($date);

            if ($project->keep_last_deployment && $pastDaysToKeepDeployments->contains($lastDeployment)) {
                $pastDaysToKeepDeployments->shift();
            }
        }

        if (! is_null($project->max_number_of_deployments_to_keep)) {
            $number = $lastDeployment->number - $project->max_number_of_deployments_to_keep + 1;
            $pastNumToKeepDeployments = $project->getDeploymentsWhereNumberBefore($number);
        }

        return collect()
            ->merge($pastDaysToKeepDeployments)
            ->merge($pastNumToKeepDeployments)
            ->reject(fn ($deployment) => $deployment->isActive())
            ->sortByDesc('number')
            ->unique('number')
            ->values();
    }
}
