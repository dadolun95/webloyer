<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Enums\DeploymentStatus;
use App\Enums\DeploymentTask;
use App\Filament\Resources\Projects\DeploymentActions;
use App\Filament\Resources\Projects\Pages\ViewDeployment;
use App\Models\Deployment;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DeploymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'deployments';

    protected static ?string $recordTitleAttribute = 'number';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('number', 'desc')
            ->poll('5s')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('number')->label('#')->prefix('#')->sortable(),
                TextColumn::make('task')->badge()->color('gray'),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (Deployment $record) => $record->getStatus()),
                TextColumn::make('user.email')->label('Executed by')->placeholder('-'),
                TextColumn::make('created_at')->label('Started')->dateTime()->sortable(),
                TextColumn::make('updated_at')->label('Updated')->since()->dateTimeTooltip(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(DeploymentStatus::class)
                    ->query(function ($query, array $data) {
                        return match ($data['value'] ?? null) {
                            DeploymentStatus::Pending->value => $query->whereNull('status'),
                            DeploymentStatus::Running->value => $query->where('status', DeploymentStatus::RAW_RUNNING),
                            DeploymentStatus::Success->value => $query->where('status', DeploymentStatus::RAW_SUCCESS),
                            DeploymentStatus::Canceled->value => $query->where('status', DeploymentStatus::RAW_CANCELED),
                            DeploymentStatus::Failure->value => $query->whereNotNull('status')->whereNotIn('status', [
                                DeploymentStatus::RAW_SUCCESS, DeploymentStatus::RAW_CANCELED, DeploymentStatus::RAW_RUNNING,
                            ]),
                            default => $query,
                        };
                    }),
            ])
            ->recordUrl(fn (Deployment $record) => ViewDeployment::getUrl(['record' => $this->getOwnerRecord(), 'number' => $record->number]))
            ->headerActions([
                DeploymentActions::task(DeploymentTask::Deploy, fn () => $this->getOwnerRecord()),
                DeploymentActions::group(fn () => $this->getOwnerRecord()),
            ])
            ->recordActions([
                Action::make('log')
                    ->label('Log')
                    ->icon(Heroicon::OutlinedCommandLine)
                    ->url(fn (Deployment $record) => ViewDeployment::getUrl(['record' => $this->getOwnerRecord(), 'number' => $record->number])),
                DeploymentActions::abort(),
            ]);
    }
}
