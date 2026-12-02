<?php

namespace Tests\Feature;

use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Servers\Pages\ListServers;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Recipe;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_view_modal_does_not_leak_host_passwords_to_moderators(): void
    {
        $server = Server::factory()->create(['body' => "production:\n  hostname: example.com\n  password: TOPSECRETPW\n"]);
        $this->actingAs(User::factory()->moderator()->create());

        $component = Livewire::test(ListServers::class)
            ->mountAction(TestAction::make('view')->table($server));

        $this->assertStringNotContainsString('TOPSECRETPW', json_encode($component->snapshot));
        $this->assertStringNotContainsString('TOPSECRETPW', $component->html());
    }

    public function test_editing_a_project_keeps_or_removes_webhook_secrets(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin);
        $project = Project::factory()->create([
            'github_webhook_secret' => 'GHSECRET', 'github_webhook_user_id' => $admin->id,
            'bitbucket_webhook_secret' => 'BBSECRET',
        ]);
        $project->syncRecipes([Recipe::factory()->create()->id]);

        $component = Livewire::test(EditProject::class, ['record' => $project->getRouteKey()]);
        $this->assertStringNotContainsString('GHSECRET', json_encode($component->snapshot));
        $component->fillForm(['name' => 'Renamed'])->call('save')->assertHasNoFormErrors();

        $project->refresh();
        $this->assertSame('GHSECRET', $project->github_webhook_secret);
        $this->assertSame('BBSECRET', $project->bitbucket_webhook_secret);

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->fillForm(['remove_bitbucket_webhook_secret' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($project->fresh()->bitbucket_webhook_secret);
        $this->assertSame('GHSECRET', $project->fresh()->github_webhook_secret);
    }

    public function test_api_token_is_only_accepted_in_the_authorization_header(): void
    {
        Bus::fake();
        $user = User::factory()->developer()->create();
        $token = $user->regenerateApiToken();
        $project = Project::factory()->create();
        $body = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'deploy', 'params' => ['project_id' => $project->id]];

        $this->postJson('/api/v1/jsonrpc?api_token='.$token, $body)->assertUnauthorized();
        $this->postJson('/api/v1/jsonrpc', $body + ['api_token' => $token])->assertUnauthorized();
        $this->postJson('/api/v1/jsonrpc', $body, ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('result.number', 1);
    }

    public function test_webhook_execute_by_user_must_be_allowed_to_deploy(): void
    {
        Bus::fake();
        $noRole = User::factory()->create();
        $project = Project::factory()->create(['github_webhook_secret' => 's3cret', 'github_webhook_user_id' => $noRole->id]);
        $payload = json_encode(['ref' => 'refs/heads/'.$project->stage]);

        $this->call('POST', "/api/webhook/github/v1/projects/{$project->id}/deployments", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 's3cret'),
        ], $payload)->assertForbidden();

        $this->assertSame(0, Deployment::query()->count());
    }

    public function test_malformed_ansi_output_does_not_break_the_log(): void
    {
        $html = (new Deployment(['message' => "ok \e[3xm<b>x</b> \e[38;5;999mdone"]))->messageHtml();

        $this->assertStringContainsString('done', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }
}
