<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reads_legacy_serialized_project_attributes(): void
    {
        $project = Project::factory()->create();
        DB::table('projects')->where('id', $project->id)->update(['attributes' => '{"deploy_path":"/var/www/legacy"}']);
        $this->assertSame('/var/www/legacy', $project->fresh()->deploy_path);

        DB::table('projects')->where('id', $project->id)->update(['attributes' => '{"deployPath":"/var/www/camel"}']);
        $this->assertSame('/var/www/camel', $project->fresh()->deploy_path);

        DB::table('projects')->where('id', $project->id)->update(['attributes' => '']);
        $this->assertNull($project->fresh()->deploy_path);
    }

    public function test_writes_project_deploy_path(): void
    {
        $project = Project::factory()->create(['deploy_path' => '/srv/app']);
        $this->assertSame('{"deploy_path":"/srv/app"}', DB::table('projects')->where('id', $project->id)->value('attributes'));

        $project->update(['deploy_path' => '']);
        $this->assertSame('{}', DB::table('projects')->where('id', $project->id)->value('attributes'));
        $this->assertNull($project->fresh()->deploy_path);
    }

    public function test_project_secrets_are_hidden_from_serialization(): void
    {
        $project = Project::factory()->create(['github_webhook_secret' => 'gh', 'bitbucket_webhook_secret' => 'bb']);

        $this->assertArrayNotHasKey('github_webhook_secret', $project->toArray());
        $this->assertArrayNotHasKey('bitbucket_webhook_secret', $project->toArray());
    }

    public function test_api_token_is_stored_hashed(): void
    {
        $user = User::factory()->create();
        $token = $user->regenerateApiToken();

        $this->assertSame(60, strlen($token));
        $this->assertSame(hash('sha256', $token), DB::table('users')->where('id', $user->id)->value('api_token'));
        $this->assertArrayNotHasKey('api_token', $user->toArray());
    }

    public function test_mail_settings_encrypt_the_smtp_password(): void
    {
        (new MailSettings(driver: 'smtp', fromAddress: 'ci@example.com', smtpHost: 'smtp.example.com', smtpPort: 465, smtpEncryption: 'ssl', smtpPassword: 'p4ss'))->save();

        $raw = Setting::valuesFor('mail');
        $this->assertArrayNotHasKey('smtp_password', $raw);
        $this->assertNotSame('p4ss', $raw['smtp_password_encrypted']);

        $loaded = MailSettings::load();
        $this->assertSame('p4ss', $loaded->smtpPassword);

        $loaded->apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('p4ss', config('mail.mailers.smtp.password'));
        $this->assertSame('ci@example.com', config('mail.from.address'));
    }

    public function test_mail_settings_read_legacy_values(): void
    {
        Setting::query()->create(['type' => 'mail', 'attributes' => [
            'driver' => 'mail',
            'from' => ['address' => 'old@example.com', 'name' => 'Old'],
            'smtp_host' => 'smtp.mailtrap.io',
            'smtp_port' => 2525,
            'smtp_password' => 'plain',
            'sendmail_path' => '/usr/sbin/sendmail -bs; rm -rf /',
        ]]);

        $settings = MailSettings::load();
        $this->assertSame('sendmail', $settings->driver);
        $this->assertSame('plain', $settings->smtpPassword);

        $default = config('mail.mailers.sendmail.path');
        $settings->apply();
        $this->assertSame($default, config('mail.mailers.sendmail.path'), 'Unsafe sendmail commands are ignored');
    }
}
