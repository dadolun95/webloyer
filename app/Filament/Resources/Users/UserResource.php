<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\NavigationGroup;
use App\Models\Role;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::ADMINISTRATION;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'email';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true),
                    TextInput::make('bitbucket_nickname')
                        ->label('Bitbucket nickname')
                        ->helperText('Bitbucket deployments pushed by this nickname are executed as this user.')
                        ->maxLength(255),
                ]),
            Section::make('Password')
                ->columnSpanFull()
                ->columns(2)
                ->description(fn ($livewire) => $livewire instanceof CreateRecord ? null : 'Leave empty to keep the current password.')
                ->schema([
                    TextInput::make('password')
                        ->password()
                        ->revealable()
                        ->rule(Password::default())
                        ->required(fn ($livewire) => $livewire instanceof CreateRecord)
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->same('password_confirmation'),
                    TextInput::make('password_confirmation')
                        ->password()
                        ->revealable()
                        ->requiredWith('password')
                        ->dehydrated(false),
                ]),
            Section::make('Roles')
                ->columnSpanFull()
                ->schema([
                    CheckboxList::make('roles')
                        ->hiddenLabel()
                        ->relationship('roles', 'name')
                        ->descriptions(fn () => Role::query()->pluck('description', 'id')->all())
                        ->required()
                        ->helperText('Administrator: everything. Developer: projects, deployments, recipes and servers. Moderator: deployments, read-only projects, recipes and servers.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->with('roles'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('roles.name')->badge(),
                IconColumn::make('api_token')
                    ->label('API token')
                    ->state(fn (User $record) => $record->hasApiToken())
                    ->boolean(),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    static::regenerateApiTokenAction(),
                    static::revokeApiTokenAction(),
                    DeleteAction::make(),
                ]),
            ]);
    }

    public static function regenerateApiTokenAction(): Action
    {
        return Action::make('regenerateApiToken')
            ->label('Regenerate API token')
            ->icon(Heroicon::OutlinedKey)
            ->requiresConfirmation()
            ->modalDescription('The current token stops working. The new token is shown only once.')
            ->visible(fn (User $record) => Gate::allows('update', $record))
            ->action(function (User $record) {
                Gate::authorize('update', $record);
                $token = $record->regenerateApiToken();

                Notification::make()
                    ->success()
                    ->title("New API token for {$record->email}")
                    ->body("Copy it now, it will not be shown again:\n\n".$token)
                    ->persistent()
                    ->send();
            });
    }

    public static function revokeApiTokenAction(): Action
    {
        return Action::make('revokeApiToken')
            ->label('Revoke API token')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (User $record) => $record->hasApiToken() && Gate::allows('update', $record))
            ->action(function (User $record) {
                Gate::authorize('update', $record);
                $record->revokeApiToken();
                Notification::make()->success()->title('API token revoked')->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
