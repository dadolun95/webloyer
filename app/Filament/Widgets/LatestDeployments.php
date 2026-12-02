<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Projects\Pages\ViewDeployment;
use App\Models\Deployment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;

class LatestDeployments extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Deployment::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Latest deployments')
            ->poll('10s')
            ->query(fn () => Deployment::query()->with(['project', 'user'])->latest('id'))
            ->defaultPaginationPageOption(10)
            ->columns([
                TextColumn::make('project.name')->label('Project'),
                TextColumn::make('number')->label('#')->prefix('#'),
                TextColumn::make('task')->badge()->color('gray'),
                TextColumn::make('status')->badge()->state(fn (Deployment $record) => $record->getStatus()),
                TextColumn::make('user.email')->label('Executed by')->placeholder('-'),
                TextColumn::make('created_at')->label('Started')->since()->dateTimeTooltip(),
            ])
            ->recordUrl(fn (Deployment $record) => ViewDeployment::getUrl(['record' => $record->project_id, 'number' => $record->number]));
    }
}
