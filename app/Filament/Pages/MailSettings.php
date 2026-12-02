<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\NavigationGroup;
use App\Policies\RolePermissions;
use App\Support\MailSettings as MailSettingsData;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class MailSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::ADMINISTRATION;

    protected static ?int $navigationSort = 20;

    protected static ?string $title = 'E-mail settings';

    protected static ?string $slug = 'settings/email';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return RolePermissions::allows(auth()->user(), 'setting', RolePermissions::UPDATE);
    }

    public function mount(): void
    {
        $this->form->fill(MailSettingsData::load()->toFormData());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Deployment notifications')
                    ->description('Used to e-mail the result of a deployment to the project notification recipient.')
                    ->columns(2)
                    ->schema([
                        Select::make('driver')
                            ->options(MailSettingsData::DRIVERS)
                            ->required()
                            ->live(),
                        TextInput::make('from_address')->label('From address')->email()->required()->maxLength(255),
                        TextInput::make('from_name')->label('From name')->maxLength(255),
                    ]),
                Section::make('SMTP')
                    ->columns(2)
                    ->visible(fn (Get $get) => $get('driver') === 'smtp')
                    ->schema([
                        TextInput::make('smtp_host')->label('Host')->required()->maxLength(255),
                        TextInput::make('smtp_port')->label('Port')->numeric()->integer()->minValue(1)->maxValue(65535)->required(),
                        Select::make('smtp_encryption')->label('Encryption')->options(MailSettingsData::ENCRYPTIONS)->placeholder('None / automatic'),
                        TextInput::make('smtp_username')->label('Username')->maxLength(255),
                        TextInput::make('smtp_password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->helperText('Stored encrypted. Leave empty to keep the current password.'),
                    ]),
                Section::make('Sendmail')
                    ->visible(fn (Get $get) => $get('driver') === 'sendmail')
                    ->schema([
                        TextInput::make('sendmail_path')
                            ->label('Sendmail command')
                            ->placeholder('/usr/sbin/sendmail -bs -i')
                            ->regex(MailSettingsData::SENDMAIL_PATH_PATTERN)
                            ->maxLength(255),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $current = MailSettingsData::load();

        // Fields of hidden sections are not part of the state: keep their current values.
        $value = fn (string $key, mixed $current) => array_key_exists($key, $data) ? $data[$key] : $current;

        $settings = new MailSettingsData(
            driver: $data['driver'],
            fromAddress: $data['from_address'] ?? null,
            fromName: $data['from_name'] ?? null,
            smtpHost: $value('smtp_host', $current->smtpHost),
            smtpPort: ($port = $value('smtp_port', $current->smtpPort)) !== null ? (int) $port : null,
            smtpEncryption: $value('smtp_encryption', $current->smtpEncryption),
            smtpUsername: $value('smtp_username', $current->smtpUsername),
            smtpPassword: filled($data['smtp_password'] ?? null) ? $data['smtp_password'] : $current->smtpPassword,
            sendmailPath: $value('sendmail_path', $current->sendmailPath),
        );
        $settings->save();

        $this->form->fill($settings->toFormData());

        Notification::make()->success()->title('Saved')->send();
    }
}
