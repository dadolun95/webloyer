<?php

declare(strict_types=1);

namespace App\Filament\Resources\Servers;

use App\Filament\Resources\Servers\Pages\CreateServer;
use App\Filament\Resources\Servers\Pages\EditServer;
use App\Filament\Resources\Servers\Pages\ListServers;
use App\Filament\Support\NavigationGroup;
use App\Models\Server;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\CodeEditor\Enums\Language;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use UnitEnum;

class ServerResource extends Resource
{
    protected static ?string $model = Server::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::CONFIGURATION;

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255),
                    Textarea::make('description')
                        ->rows(2)
                        ->maxLength(65535),
                    CodeEditor::make('body')
                        ->label('Hosts')
                        ->helperText(
                            'Deployer host list (YAML), one entry per host alias. The host whose alias matches the project '
                            .'stage may define a "password" used for SSH password authentication (requires sshpass); it is '
                            .'never written to the generated Deployer files.'
                        )
                        ->language(Language::Yaml)
                        // The host list may contain SSH passwords: only users who can edit servers see it.
                        ->visible(fn (?Server $record) => $record === null
                            ? auth()->user()?->can('create', Server::class)
                            : auth()->user()?->can('update', $record))
                        ->required()
                        ->rules([
                            fn (): Closure => function (string $attribute, $value, Closure $fail) {
                                try {
                                    $parsed = Yaml::parse((string) $value);
                                } catch (ParseException $e) {
                                    $fail('Invalid YAML: '.$e->getMessage());

                                    return;
                                }
                                if (! is_array($parsed)) {
                                    $fail('The host list must be a YAML mapping of host aliases.');
                                }
                            },
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('description')->limit(80)->toggleable(),
                TextColumn::make('projects_count')->counts('projects')->label('Projects')->sortable(),
                TextColumn::make('updated_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                ViewAction::make()
                    ->hidden(fn (Server $record) => auth()->user()?->can('update', $record))
                    // Never send the host list (it may contain SSH passwords) to read-only users.
                    ->fillForm(fn (Server $record): array => $record->only(['name', 'description'])),
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Server $record) => $record->projects()->exists())
                    ->tooltip(fn (Server $record) => $record->projects()->exists() ? 'Used by projects' : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServers::route('/'),
            'create' => CreateServer::route('/create'),
            'edit' => EditServer::route('/{record}/edit'),
        ];
    }
}
