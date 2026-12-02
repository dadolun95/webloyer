<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\MailSettings as MailSettingsPage;
use App\Filament\Resources\Servers\Pages\CreateServer;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Role;
use App\Models\User;
use App\Support\MailSettings;
use Database\Seeders\RoleTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UsersAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleTableSeeder::class);
        $this->admin = User::factory()->administrator()->create();
        $this->actingAs($this->admin);
    }

    public function test_create_user_with_role(): void
    {
        $developer = Role::query()->where('slug', Role::DEVELOPER)->value('id');

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Dev',
                'email' => 'dev@example.com',
                'password' => 'a-strong-password',
                'password_confirmation' => 'a-strong-password',
                'roles' => [$developer],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::query()->where('email', 'dev@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('a-strong-password', $user->password));
        $this->assertTrue($user->hasRole(Role::DEVELOPER));
        $this->assertFalse($user->hasRole(Role::ADMINISTRATOR));
    }

    public function test_password_confirmation_and_unique_email(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'X', 'email' => $this->admin->email, 'password' => 'a-strong-password', 'password_confirmation' => 'different'])
            ->call('create')
            ->assertHasFormErrors(['email' => 'unique', 'password', 'roles' => 'required']);
    }

    public function test_edit_user_keeps_password_when_empty(): void
    {
        $user = User::factory()->developer()->create();
        $hash = $user->password;

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['name' => 'Renamed', 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed', $user->fresh()->name);
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_administrator_cannot_remove_own_admin_role(): void
    {
        $moderator = Role::query()->where('slug', Role::MODERATOR)->value('id');

        Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
            ->fillForm(['roles' => [$moderator]])
            ->call('save')
            ->assertNotified('You cannot remove your own administrator role.');

        $this->assertTrue($this->admin->fresh()->isAdministrator());
    }

    public function test_regenerate_api_token(): void
    {
        $user = User::factory()->developer()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->callAction('regenerateApiToken')
            ->assertNotified();

        $this->assertSame(64, strlen(DB::table('users')->where('id', $user->id)->value('api_token')));
    }

    public function test_mail_settings_are_saved_with_encrypted_password(): void
    {
        Livewire::test(MailSettingsPage::class)
            ->fillForm([
                'driver' => 'smtp',
                'from_address' => 'deploy@example.com',
                'from_name' => 'Deploy',
                'smtp_host' => 'smtp.example.com',
                'smtp_port' => 587,
                'smtp_encryption' => 'tls',
                'smtp_username' => 'user',
                'smtp_password' => 'secret-pass',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Saved');

        $settings = MailSettings::load();
        $this->assertSame('smtp.example.com', $settings->smtpHost);
        $this->assertSame('secret-pass', $settings->smtpPassword);

        // Saving again without a password keeps the stored one.
        Livewire::test(MailSettingsPage::class)
            ->assertFormSet(['smtp_host' => 'smtp.example.com', 'smtp_password' => null])
            ->fillForm(['smtp_port' => 2525])
            ->call('save');

        $this->assertSame('secret-pass', MailSettings::load()->smtpPassword);
        $this->assertSame(2525, MailSettings::load()->smtpPort);
    }

    public function test_server_yaml_is_validated(): void
    {
        Livewire::test(CreateServer::class)
            ->fillForm(['name' => 'Bad', 'body' => 'production: [unclosed'])
            ->call('create')
            ->assertHasFormErrors(['body']);
    }
}
