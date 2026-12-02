<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects;

use App\Enums\DeploymentTask;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewDeployment;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\DeploymentsRelationManager;
use App\Filament\Support\NavigationGroup;
use App\Models\Project;
use App\Models\Recipe;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRocketLaunch;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::DEPLOYMENTS;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Project')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('stage')
                        ->required()
                        ->maxLength(255)
                        ->helperText('Branch deployed by the webhooks and host alias used for the SSH password.'),
                    TextInput::make('repository')
                        ->required()
                        ->maxLength(255)
                        ->placeholder('git@github.com:acme/app.git')
                        ->columnSpanFull(),
                    Select::make('server_id')
                        ->label('Server')
                        ->relationship('server', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    TextInput::make('deploy_path')
                        ->label('Deploy path')
                        ->maxLength(255)
                        ->helperText('Overrides "deploy_path" of every host of the server.'),
                    Repeater::make('recipe_ids')
                        ->label('Recipes')
                        ->helperText('Recipes are loaded in this order.')
                        ->simple(
                            Select::make('recipe_id')
                                ->options(fn () => Recipe::query()->orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->required()
                                ->distinct(),
                        )
                        ->reorderable()
                        ->minItems(1)
                        ->defaultItems(1)
                        ->addActionLabel('Add recipe')
                        ->columnSpanFull(),
                ]),
            Section::make('Notifications & retention')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('email_notification_recipient')
                        ->label('E-mail notification recipient')
                        ->email()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    TextInput::make('days_to_keep_deployments')
                        ->numeric()
                        ->integer()
                        ->minValue(1),
                    TextInput::make('max_number_of_deployments_to_keep')
                        ->numeric()
                        ->integer()
                        ->minValue(1),
                    Toggle::make('keep_last_deployment')
                        ->helperText('Never discard the last deployment because of its age.'),
                ]),
            Section::make('Webhooks')
                ->description('A webhook is enabled only when its secret is set.')
                ->columnSpanFull()
                ->collapsible()
                ->columns(2)
                ->schema([
                    TextInput::make('github_webhook_secret')
                        ->label('GitHub secret')
                        ->password()
                        ->revealable()
                        ->maxLength(255)
                        // The stored secret is never sent to the browser: empty keeps it.
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->placeholder(fn (?Project $record) => filled($record?->github_webhook_secret) ? 'Configured — leave empty to keep it' : null)
                        ->helperText(fn (?Project $record) => $record
                            ? 'Payload URL: '.route('webhook.github.deployments', $record).' (content type application/json)'
                            : null),
                    Select::make('github_webhook_user_id')
                        ->label('GitHub: execute by')
                        ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->requiredWith('github_webhook_secret'),
                    TextInput::make('bitbucket_webhook_secret')
                        ->label('Bitbucket secret')
                        ->password()
                        ->revealable()
                        ->maxLength(255)
                        // The stored secret is never sent to the browser: empty keeps it.
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->placeholder(fn (?Project $record) => filled($record?->bitbucket_webhook_secret) ? 'Configured — leave empty to keep it' : null)
                        ->helperText(fn (?Project $record) => $record
                            ? 'URL: '.route('webhook.bitbucket.deployments', $record)
                            : null),
                    Select::make('bitbucket_webhook_user_id')
                        ->label('Bitbucket: execute by')
                        ->helperText('Used when the Bitbucket actor does not match a user "Bitbucket nickname".')
                        ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable(),
                    Toggle::make('remove_github_webhook_secret')
                        ->label('Disable the GitHub webhook (remove its secret)')
                        ->visible(fn (?Project $record) => filled($record?->github_webhook_secret))
                        ->dehydrated(false),
                    Toggle::make('remove_bitbucket_webhook_secret')
                        ->label('Disable the Bitbucket webhook (remove its secret)')
                        ->visible(fn (?Project $record) => filled($record?->bitbucket_webhook_secret))
                        ->dehydrated(false),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->schema([
                    Grid::make(3)->schema([
                        TextEntry::make('stage'),
                        TextEntry::make('server.name')->label('Server'),
                        TextEntry::make('deploy_path')->label('Deploy path')->placeholder('Server default'),
                        TextEntry::make('repository')->copyable()->columnSpan(2),
                        TextEntry::make('recipes.name')->label('Recipes')->badge(),
                        TextEntry::make('email_notification_recipient')->label('Notifications')->placeholder('Disabled'),
                        TextEntry::make('days_to_keep_deployments')->label('Days to keep')->placeholder('Unlimited'),
                        TextEntry::make('max_number_of_deployments_to_keep')->label('Deployments to keep')->placeholder('Unlimited'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->poll('10s')
            ->modifyQueryUsing(fn ($query) => $query->with(['server', 'lastDeployment']))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('stage')->searchable()->sortable(),
                TextColumn::make('server.name')->label('Server')->toggleable(),
                TextColumn::make('lastDeployment.status')
                    ->label('Last deployment')
                    ->badge()
                    ->state(fn (Project $record) => $record->lastDeployment?->getStatus())
                    ->description(fn (Project $record) => $record->lastDeployment
                        ? "#{$record->lastDeployment->number} {$record->lastDeployment->task}"
                        : null)
                    ->placeholder('Never deployed')
                    ->url(fn (Project $record) => $record->lastDeployment
                        ? ViewDeployment::getUrl(['record' => $record, 'number' => $record->lastDeployment->number])
                        : null),
                TextColumn::make('lastDeployment.updated_at')
                    ->label('Last activity')
                    ->since()
                    ->dateTimeTooltip(),
            ])
            ->recordUrl(fn (Project $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                DeploymentActions::task(DeploymentTask::Deploy)->button()->size('sm'),
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            DeploymentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'view' => ViewProject::route('/{record}'),
            'edit' => EditProject::route('/{record}/edit'),
            'deployment' => ViewDeployment::route('/{record}/deployments/{number}'),
        ];
    }
}
