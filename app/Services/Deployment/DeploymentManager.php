<?php

declare(strict_types=1);

namespace App\Services\Deployment;

use App\Enums\DeploymentStatus;
use App\Enums\DeploymentTask;
use App\Jobs\RunDeployment;
use App\Models\Deployment;
use App\Models\MaxDeployment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Entry point to create, start and abort deployments. Used by the admin
 * panel, the JSON-RPC API, the webhooks and the scheduled commands.
 */
class DeploymentManager
{
    /**
     * Create a pending deployment and hand it to the queue.
     */
    public function queue(Project $project, DeploymentTask $task, User|int $user): Deployment
    {
        $userId = $user instanceof User ? $user->getKey() : $user;

        $deployment = DB::transaction(function () use ($project, $task, $userId): Deployment {
            $max = MaxDeployment::query()
                ->where('project_id', $project->getKey())
                ->lockForUpdate()
                ->first()
                ?? MaxDeployment::query()->create(['project_id' => $project->getKey(), 'number' => 0]);

            $number = $max->number + 1;
            $max->update(['number' => $number]);

            return $project->deployments()->create([
                'number' => $number,
                'task' => $task->value,
                'status' => null,
                'message' => null,
                'user_id' => $userId,
            ]);
        });

        $this->dispatch($deployment);

        return $deployment;
    }

    /**
     * Dispatch a pending deployment to the queue.
     */
    public function dispatch(Deployment $deployment): void
    {
        if (DeploymentTask::tryFrom($deployment->task) === null) {
            return;
        }

        RunDeployment::dispatch($deployment)->afterCommit();
    }

    /**
     * Dispatch the oldest pending deployment of the project, unless another
     * one is still running.
     */
    public function dispatchNextPending(Project $project): ?Deployment
    {
        if ($project->hasRunningDeployment()) {
            return null;
        }

        $next = $project->nextPendingDeployment();
        if ($next !== null) {
            $this->dispatch($next);
        }

        return $next;
    }

    /**
     * Cancel a pending deployment or abort a running one. A running dep
     * process notices the status change and is stopped by the worker,
     * which also appends "Deploy Aborted" to the log.
     */
    public function abort(Deployment $deployment): bool
    {
        $status = $deployment->getStatus();

        if ($status === DeploymentStatus::Pending) {
            $updated = Deployment::query()
                ->whereKey($deployment->getKey())
                ->whereNull('status')
                ->update([
                    'status' => DeploymentStatus::RAW_CANCELED,
                    'message' => trim((string) $deployment->message.PHP_EOL.'Deploy Canceled'),
                    'updated_at' => now(),
                ]);
        } elseif ($status === DeploymentStatus::Running) {
            $updated = Deployment::query()
                ->whereKey($deployment->getKey())
                ->where('status', DeploymentStatus::RAW_RUNNING)
                ->update([
                    'status' => DeploymentStatus::RAW_CANCELED,
                    'updated_at' => now(),
                ]);
        } else {
            return false;
        }

        $deployment->refresh();

        return $updated > 0;
    }
}
