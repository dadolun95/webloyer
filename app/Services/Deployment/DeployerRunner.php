<?php

declare(strict_types=1);

namespace App\Services\Deployment;

use App\Enums\DeploymentStatus;
use App\Enums\DeploymentTask;
use App\Models\Deployment;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs a Deployer task for a deployment and streams its output to the
 * database, so the panel can show the log while the task is running.
 */
class DeployerRunner
{
    /** Seconds between two log flushes / cancel checks. */
    private const float FLUSH_INTERVAL = 1.0;

    public function __construct(private readonly Filesystem $files) {}

    /**
     * @return int The final raw status stored for the deployment.
     */
    public function run(Deployment $deployment): int
    {
        $project = $deployment->project;
        $task = DeploymentTask::from($deployment->task);
        $workspace = $this->makeWorkspace($deployment);
        $log = '';

        try {
            $workspace->build();

            $process = $this->makeProcess($workspace, $task);
            $process->start();
            $this->store($deployment, ['process_id' => (string) $process->getPid()]);

            $canceled = false;
            $lastFlush = 0.0;

            while ($process->isRunning()) {
                $log .= $process->getIncrementalOutput().$process->getIncrementalErrorOutput();

                if (microtime(true) - $lastFlush >= self::FLUSH_INTERVAL) {
                    $lastFlush = microtime(true);
                    $this->store($deployment, ['message' => $log]);

                    if ($this->wasCanceled($deployment)) {
                        $canceled = true;
                        $this->terminate($process);
                        break;
                    }
                }

                $process->checkTimeout();
                usleep(200_000);
            }

            $log .= $process->getIncrementalOutput().$process->getIncrementalErrorOutput();

            if ($canceled || $this->wasCanceled($deployment)) {
                $status = DeploymentStatus::RAW_CANCELED;
                $log .= PHP_EOL.'Deploy Aborted'.PHP_EOL;
            } else {
                $status = $process->getExitCode() === 0 ? DeploymentStatus::RAW_SUCCESS : DeploymentStatus::RAW_FAILURE;
            }
        } catch (Throwable $e) {
            report($e);
            $status = DeploymentStatus::RAW_FAILURE;
            $log .= PHP_EOL.'Webloyer error: '.$e->getMessage().PHP_EOL;
        } finally {
            $workspace->cleanup();
        }

        $this->store($deployment, ['message' => $log, 'status' => $status, 'process_id' => null]);
        $deployment->refresh();

        return $status;
    }

    protected function makeWorkspace(Deployment $deployment): DeployerWorkspace
    {
        return new DeployerWorkspace($this->files, $deployment->project);
    }

    protected function makeProcess(DeployerWorkspace $workspace, DeploymentTask $task): Process
    {
        $command = array_merge(
            [$this->deployerBinary(), '--file='.$workspace->deployFile(), '--ansi', '--no-interaction'],
            $task->deployerArguments(),
        );

        $process = new Process($command, base_path(), $workspace->environment() ?: null);
        $process->setTimeout($task->timeout());

        return $process;
    }

    protected function deployerBinary(): string
    {
        return (string) config('webloyer.deployer_binary', base_path('vendor/bin/dep'));
    }

    /**
     * Stop dep and every process it started (ssh, local commands...).
     */
    private function terminate(Process $process): void
    {
        $pid = $process->getPid();
        $descendants = $pid !== null ? $this->descendants($pid) : [];

        $process->stop(10);

        if (function_exists('posix_kill')) {
            foreach ($descendants as $child) {
                @posix_kill($child, SIGTERM);
            }
        }
    }

    /**
     * @return list<int>
     */
    private function descendants(int $pid, int $depth = 0): array
    {
        if ($depth > 10) {
            return [];
        }

        $pgrep = new Process(['pgrep', '-P', (string) $pid]);
        $pgrep->run();

        $pids = [];
        foreach (array_filter(array_map('intval', preg_split('/\s+/', trim($pgrep->getOutput())))) as $child) {
            $pids = array_merge($pids, [$child], $this->descendants($child, $depth + 1));
        }

        return $pids;
    }

    private function wasCanceled(Deployment $deployment): bool
    {
        return Deployment::query()->whereKey($deployment->getKey())->value('status') === DeploymentStatus::RAW_CANCELED;
    }

    /**
     * Update columns without touching a status set concurrently by an abort.
     *
     * @param  array<string, mixed>  $values
     */
    private function store(Deployment $deployment, array $values): void
    {
        if (array_key_exists('status', $values) && $values['status'] !== DeploymentStatus::RAW_CANCELED) {
            $updated = Deployment::query()
                ->whereKey($deployment->getKey())
                ->where('status', '!=', DeploymentStatus::RAW_CANCELED)
                ->update($values + ['updated_at' => now()]);

            if ($updated > 0) {
                return;
            }
            unset($values['status']);
        }

        Deployment::query()->whereKey($deployment->getKey())->update($values + ['updated_at' => now()]);
    }
}
