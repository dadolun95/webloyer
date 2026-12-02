<?php

declare(strict_types=1);

namespace App\Console\Commands\Webloyer;

use App\Models\Project;
use App\Specifications\OldDeploymentSpecification;
use DateTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DiscardOldDeployments extends Command
{
    protected $signature = 'webloyer:discard-old-deployments';

    protected $description = 'Discard old deployments according to each project retention settings';

    public function handle(): int
    {
        $spec = new OldDeploymentSpecification(new DateTime);

        Project::query()->each(function (Project $project) use ($spec) {
            DB::transaction(function () use ($project, $spec) {
                $oldDeployments = $spec->satisfyingElementsFrom($project);
                if ($oldDeployments->isNotEmpty()) {
                    $project->deleteDeployments($oldDeployments);
                }
            });
        });

        return self::SUCCESS;
    }
}
