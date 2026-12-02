<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\DeploymentStatus;
use App\Mail\DeploymentFinished;
use App\Models\Deployment;
use App\Services\Deployment\DeployerRunner;
use App\Services\Deployment\DeploymentManager;
use App\Support\MailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Execute a pending deployment (deploy, rollback or unlock).
 *
 * Deployments of the same project run one at a time, in order. When this job
 * is not the next one to run it simply returns: the deployment stays pending
 * and is picked up after the running one or by the scheduler.
 */
class RunDeployment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1900;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Deployment $deployment) {}

    public function handle(DeployerRunner $runner, DeploymentManager $manager): void
    {
        $deployment = $this->deployment->fresh();
        if ($deployment === null || $deployment->status !== null) {
            return;
        }

        $project = $deployment->project;

        $blocked = $project->deployments()
            ->where(function ($query) use ($deployment) {
                $query->where('status', DeploymentStatus::RAW_RUNNING)
                    ->orWhere(fn ($q) => $q->whereNull('status')->where('number', '<', $deployment->number));
            })
            ->exists();
        if ($blocked) {
            return;
        }

        // Claim the deployment: only one worker can switch it to running.
        $claimed = Deployment::query()
            ->whereKey($deployment->getKey())
            ->whereNull('status')
            ->update(['status' => DeploymentStatus::RAW_RUNNING, 'message' => '', 'updated_at' => now()]);
        if ($claimed === 0) {
            return;
        }

        $runner->run($deployment);

        $this->notify($deployment->fresh());

        $manager->dispatchNextPending($project);
    }

    private function notify(?Deployment $deployment): void
    {
        $recipient = $deployment?->project?->email_notification_recipient;
        if ($deployment === null || empty($recipient)) {
            return;
        }

        try {
            MailSettings::load()->apply();
            Mail::to($recipient)->send(new DeploymentFinished($deployment));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
