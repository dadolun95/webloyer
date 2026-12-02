<?php

declare(strict_types=1);

namespace App\Console\Commands\Webloyer;

use App\Models\Project;
use App\Services\Deployment\DeploymentManager;
use Illuminate\Console\Command;

class RunPendingDeployments extends Command
{
    protected $signature = 'webloyer:run-pending-deployments';

    protected $description = 'Dispatch the next pending deployment of every project';

    public function handle(DeploymentManager $manager): int
    {
        Project::query()
            ->whereHas('deployments', fn ($query) => $query->whereNull('status'))
            ->each(fn (Project $project) => $manager->dispatchNextPending($project));

        return self::SUCCESS;
    }
}
