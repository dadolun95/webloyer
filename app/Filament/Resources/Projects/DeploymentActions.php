<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects;

use App\Enums\DeploymentTask;
use App\Filament\Resources\Projects\Pages\ViewDeployment;
use App\Models\Deployment;
use App\Models\Project;
use App\Services\Deployment\DeploymentManager;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/**
 * Deploy / rollback / unlock / abort actions shared by the project pages.
 */
final class DeploymentActions
{
    /**
     * @param  Closure(): Project|null  $project  Resolves the project when the action is not bound to a project record.
     */
    public static function task(DeploymentTask $task, ?Closure $project = null): Action
    {
        $resolve = fn (mixed $record): Project => $project ? $project() : $record;

        [$label, $icon, $color] = match ($task) {
            DeploymentTask::Deploy => ['Deploy', Heroicon::OutlinedRocketLaunch, 'primary'],
            DeploymentTask::Rollback => ['Rollback', Heroicon::OutlinedArrowUturnLeft, 'warning'],
            DeploymentTask::Unlock => ['Unlock', Heroicon::OutlinedLockOpen, 'gray'],
        };

        return Action::make($task->value)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->requiresConfirmation()
            ->modalHeading(fn (mixed $record) => "$label {$resolve($record)->name}")
            ->modalDescription(fn (mixed $record) => sprintf(
                'Run the Deployer "%s" task on stage "%s"?',
                implode(' ', $task->deployerArguments()),
                $resolve($record)->stage,
            ))
            ->visible(fn (mixed $record) => Gate::allows('create', [Deployment::class, $resolve($record)]))
            ->action(function (mixed $record, DeploymentManager $manager) use ($resolve, $task, $label) {
                $project = $resolve($record);
                Gate::authorize('create', [Deployment::class, $project]);

                $deployment = $manager->queue($project, $task, auth()->user());

                Notification::make()
                    ->success()
                    ->title("$label #{$deployment->number} queued")
                    ->actions([
                        Action::make('log')
                            ->label('Show log')
                            ->url(ViewDeployment::getUrl(['record' => $project, 'number' => $deployment->number])),
                    ])
                    ->send();
            });
    }

    /**
     * @param  Closure(): Project|null  $project
     */
    public static function group(?Closure $project = null): ActionGroup
    {
        return ActionGroup::make([
            self::task(DeploymentTask::Rollback, $project),
            self::task(DeploymentTask::Unlock, $project),
        ])
            ->label('More')
            ->icon(Heroicon::OutlinedEllipsisVertical)
            ->button()
            ->color('gray');
    }

    public static function abort(?Closure $deployment = null): Action
    {
        $resolve = fn (mixed $record): Deployment => $deployment ? $deployment() : $record;

        return Action::make('abort')
            ->label('Abort')
            ->icon(Heroicon::OutlinedStopCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('Cancel this deployment, or stop the Deployer process if it is already running?')
            ->visible(fn (mixed $record) => $resolve($record)->isActive() && Gate::allows('abort', $resolve($record)))
            ->action(function (mixed $record, DeploymentManager $manager) use ($resolve) {
                $deployment = $resolve($record);
                Gate::authorize('abort', $deployment);

                if ($manager->abort($deployment)) {
                    Notification::make()->success()->title("Deployment #{$deployment->number} aborted")->send();
                } else {
                    Notification::make()->warning()->title("Deployment #{$deployment->number} already finished")->send();
                }
            });
    }
}
