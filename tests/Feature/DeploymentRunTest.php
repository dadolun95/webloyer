<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\DeploymentTask;
use App\Jobs\RunDeployment;
use App\Mail\DeploymentFinished;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Deployment\DeployerRunner;
use App\Services\Deployment\DeploymentManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DeploymentRunTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDeployer();
        $this->user = User::factory()->developer()->create();
        $this->project = Project::factory()->create();
        $this->project->syncRecipes([Recipe::factory()->create()->id]);
    }

    protected function tearDown(): void
    {
        unset($_ENV['FAKE_DEP_EXIT'], $_ENV['FAKE_DEP_SLEEP']);
        parent::tearDown();
    }

    public function test_queue_numbers_deployments_and_dispatches_the_job(): void
    {
        Bus::fake();
        $manager = app(DeploymentManager::class);

        $first = $manager->queue($this->project, DeploymentTask::Deploy, $this->user);
        $second = $manager->queue($this->project, DeploymentTask::Rollback, $this->user->id);

        $this->assertSame([1, 2], [$first->number, $second->number]);
        $this->assertSame('rollback', $second->task);
        $this->assertSame(2, $this->project->maxDeployment()->value('number'));
        Bus::assertDispatchedTimes(RunDeployment::class, 2);
    }

    public function test_successful_deploy_stores_log_and_status(): void
    {
        $deployment = app(DeploymentManager::class)->queue($this->project, DeploymentTask::Deploy, $this->user);

        $deployment->refresh();
        $this->assertSame(DeploymentStatus::Success, $deployment->getStatus());
        $this->assertStringContainsString('--no-interaction deploy -v', $deployment->message);
        $this->assertStringContainsString('green output', $deployment->messageText());
        $this->assertStringContainsString('something went wrong', $deployment->message);
        $this->assertNull($deployment->process_id);

        // The log is escaped before ANSI colors are converted to HTML.
        $this->assertStringNotContainsString('<script>', $deployment->messageHtml());
        $this->assertStringContainsString('&lt;script&gt;', $deployment->messageHtml());
    }

    public function test_tasks_run_the_matching_deployer_command(): void
    {
        $manager = app(DeploymentManager::class);

        $rollback = $manager->queue($this->project, DeploymentTask::Rollback, $this->user)->fresh();
        $unlock = $manager->queue($this->project, DeploymentTask::Unlock, $this->user)->fresh();

        $this->assertStringContainsString('--no-interaction rollback', $rollback->message);
        $this->assertStringContainsString('--no-interaction deploy:unlock', $unlock->message);
    }

    public function test_any_non_zero_exit_code_is_a_failure(): void
    {
        $_ENV['FAKE_DEP_EXIT'] = '3';

        $deployment = app(DeploymentManager::class)->queue($this->project, DeploymentTask::Deploy, $this->user)->fresh();

        $this->assertSame(DeploymentStatus::RAW_FAILURE, $deployment->status);
    }

    public function test_sends_notification_mail(): void
    {
        Mail::fake();
        $this->project->update(['email_notification_recipient' => 'team@example.com']);

        app(DeploymentManager::class)->queue($this->project, DeploymentTask::Deploy, $this->user);

        Mail::assertSent(DeploymentFinished::class, fn ($mail) => $mail->hasTo('team@example.com'));
    }

    public function test_waits_for_running_and_older_pending_deployments(): void
    {
        Bus::fake();
        $manager = app(DeploymentManager::class);
        $first = $manager->queue($this->project, DeploymentTask::Deploy, $this->user);
        $second = $manager->queue($this->project, DeploymentTask::Deploy, $this->user);

        // The second deployment cannot start before the first one.
        (new RunDeployment($second))->handle(app(DeployerRunner::class), $manager);
        $this->assertNull($second->fresh()->status);

        $first->update(['status' => DeploymentStatus::RAW_RUNNING]);
        $this->assertNull($manager->dispatchNextPending($this->project));

        $first->update(['status' => DeploymentStatus::RAW_SUCCESS]);
        $this->assertTrue($manager->dispatchNextPending($this->project)->is($second));
    }

    public function test_abort_cancels_a_pending_deployment(): void
    {
        Bus::fake();
        $manager = app(DeploymentManager::class);
        $deployment = $manager->queue($this->project, DeploymentTask::Deploy, $this->user);

        $this->assertTrue($manager->abort($deployment));
        $this->assertSame(DeploymentStatus::Canceled, $deployment->getStatus());
        $this->assertStringContainsString('Deploy Canceled', $deployment->message);
        $this->assertFalse($manager->abort($deployment));

        // A canceled deployment is never executed.
        (new RunDeployment($deployment))->handle(app(DeployerRunner::class), $manager);
        $this->assertSame(DeploymentStatus::Canceled, $deployment->fresh()->getStatus());
    }

    public function test_running_process_is_stopped_when_aborted(): void
    {
        $_ENV['FAKE_DEP_SLEEP'] = '30';
        $deployment = Deployment::query()->create([
            'project_id' => $this->project->id,
            'number' => 1,
            'task' => 'deploy',
            'user_id' => $this->user->id,
            'status' => DeploymentStatus::RAW_RUNNING,
        ]);

        // Simulate an abort coming from another request while dep is running.
        $abort = function () use ($deployment) {
            pcntl_async_signals(true);
            pcntl_signal(SIGALRM, fn () => app(DeploymentManager::class)->abort($deployment->fresh()));
            pcntl_alarm(2);
        };
        $abort();

        $started = microtime(true);
        $status = app(DeployerRunner::class)->run($deployment);

        $this->assertLessThan(15, microtime(true) - $started);
        $this->assertSame(DeploymentStatus::RAW_CANCELED, $status);
        $this->assertStringContainsString('Deploy Aborted', $deployment->fresh()->message);
    }

    public function test_run_pending_command_dispatches_each_project_next_deployment(): void
    {
        Bus::fake();
        $manager = app(DeploymentManager::class);
        $manager->queue($this->project, DeploymentTask::Rollback, $this->user);
        Bus::fake();

        $this->artisan('webloyer:run-pending-deployments')->assertSuccessful();

        Bus::assertDispatched(RunDeployment::class, fn ($job) => $job->deployment->task === 'rollback');
    }

    public function test_discard_old_deployments_keeps_the_configured_number(): void
    {
        Bus::fake();
        $this->project->update(['max_number_of_deployments_to_keep' => 2]);
        foreach (range(1, 4) as $number) {
            $this->project->deployments()->create([
                'number' => $number, 'task' => 'deploy', 'user_id' => $this->user->id, 'status' => 0,
            ]);
        }

        $this->artisan('webloyer:discard-old-deployments')->assertSuccessful();

        $this->assertSame([3, 4], $this->project->deployments()->orderBy('number')->pluck('number')->all());
    }
}
