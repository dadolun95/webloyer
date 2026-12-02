<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\DeploymentActions;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Deployment;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * Deployment details and Deployer output. The page refreshes itself while
 * the deployment is pending or running.
 */
class ViewDeployment extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.pages.view-deployment';

    #[Locked]
    public int $number;

    public function mount(int|string $record, int|string $number): void
    {
        $this->record = $this->resolveRecord($record);
        $this->number = (int) $number;

        abort_unless(Gate::allows('view', $this->getDeployment()), 403);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;

        return $record instanceof Project
            ? Gate::allows('view', $record) && Gate::allows('viewAny', Deployment::class)
            : parent::canAccess($parameters);
    }

    public function getDeployment(): Deployment
    {
        /** @var Project $project */
        $project = $this->getRecord();

        $deployment = $project->deployments()->with('user')->where('number', $this->number)->first();
        abort_if($deployment === null, 404);

        return $deployment;
    }

    public function getTitle(): string|Htmlable
    {
        return "{$this->getRecord()->name} #{$this->number}";
    }

    public function getBreadcrumb(): string
    {
        return "Deployment #{$this->number}";
    }

    protected function getHeaderActions(): array
    {
        return [
            DeploymentActions::abort(fn () => $this->getDeployment()),
            Action::make('back')
                ->label('Project')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(ProjectResource::getUrl('view', ['record' => $this->getRecord()])),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'deployment' => $this->getDeployment(),
        ];
    }
}
