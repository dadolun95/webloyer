<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Pages;

use App\Enums\DeploymentTask;
use App\Filament\Resources\Projects\DeploymentActions;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeploymentActions::task(DeploymentTask::Deploy),
            DeploymentActions::group(),
            EditAction::make(),
        ];
    }
}
