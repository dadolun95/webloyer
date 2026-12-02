<?php

namespace Tests\Feature\Api;

use App\Jobs\RunDeployment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->user = User::factory()->developer()->create();
    }

    private function github(Project $project, array $payload, array $headers = [])
    {
        $body = json_encode($payload);

        return $this->call('POST', "/api/webhook/github/v1/projects/{$project->id}/deployments", [], [], [],
            $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json']), $body);
    }

    private function githubSignature(array $payload, string $secret, string $algo = 'sha256'): string
    {
        return $algo.'='.hash_hmac($algo, json_encode($payload), $secret);
    }

    public function test_github_webhook_is_disabled_without_secret(): void
    {
        $project = Project::factory()->create(['github_webhook_user_id' => $this->user->id]);

        $this->github($project, ['ref' => 'refs/heads/production'])->assertForbidden();
        Bus::assertNothingDispatched();
    }

    public function test_github_webhook_rejects_bad_signatures(): void
    {
        $project = Project::factory()->create(['github_webhook_secret' => 'secret', 'github_webhook_user_id' => $this->user->id]);
        $payload = ['ref' => 'refs/heads/production'];

        $this->github($project, $payload)->assertUnauthorized();
        $this->github($project, $payload, ['X-Hub-Signature-256' => $this->githubSignature($payload, 'wrong')])->assertUnauthorized();
        Bus::assertNothingDispatched();
    }

    public function test_github_webhook_deploys_the_stage_branch(): void
    {
        $project = Project::factory()->create(['github_webhook_secret' => 'secret', 'github_webhook_user_id' => $this->user->id]);

        $other = ['ref' => 'refs/heads/feature'];
        $this->github($project, $other, ['X-Hub-Signature-256' => $this->githubSignature($other, 'secret')])
            ->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'Ignored'));

        $ping = ['zen' => 'hi'];
        $this->github($project, $ping, ['X-GitHub-Event' => 'ping', 'X-Hub-Signature-256' => $this->githubSignature($ping, 'secret')])
            ->assertOk()->assertJsonPath('message', 'pong');

        $push = ['ref' => 'refs/heads/production'];
        $this->github($project, $push, ['X-Hub-Signature' => $this->githubSignature($push, 'secret', 'sha1')])
            ->assertOk()
            ->assertJsonPath('task', 'deploy')
            ->assertJsonPath('user_id', $this->user->id);

        Bus::assertDispatchedTimes(RunDeployment::class, 1);
    }

    private function bitbucket(Project $project, array $payload, array $headers = [], string $query = '')
    {
        return $this->call('POST', "/api/webhook/bitbucket/v1/projects/{$project->id}/deployments$query", [], [], [],
            $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json']), json_encode($payload));
    }

    private function bitbucketPayload(string $branch, string $nickname = 'someone'): array
    {
        return ['actor' => ['nickname' => $nickname], 'push' => ['changes' => [['new' => ['name' => $branch]]]]];
    }

    public function test_bitbucket_webhook_authentication(): void
    {
        $project = Project::factory()->create(['bitbucket_webhook_user_id' => $this->user->id]);
        $payload = $this->bitbucketPayload('production');

        $this->bitbucket($project, $payload)->assertForbidden();

        $project->update(['bitbucket_webhook_secret' => 'secret']);
        $this->bitbucket($project, $payload)->assertUnauthorized();
        $this->bitbucket($project, $payload, [], '?secret='.base64_encode('wrong'))->assertUnauthorized();
        $this->bitbucket($project, $payload, ['X-Hub-Signature' => 'sha256=bad'])->assertUnauthorized();

        Bus::assertNothingDispatched();
    }

    public function test_bitbucket_webhook_deploys_with_signature_or_legacy_secret(): void
    {
        $nicknameUser = User::factory()->developer()->create(['bitbucket_nickname' => 'jdoe']);
        $project = Project::factory()->create(['bitbucket_webhook_secret' => 'secret', 'bitbucket_webhook_user_id' => $this->user->id]);

        $payload = $this->bitbucketPayload('production', 'jdoe');
        $signature = 'sha256='.hash_hmac('sha256', json_encode($payload), 'secret');
        $this->bitbucket($project, $payload, ['X-Hub-Signature' => $signature])
            ->assertOk()
            ->assertJsonPath('user_id', $nicknameUser->id);

        // Same push delivered twice within a minute is ignored.
        $this->bitbucket($project, $payload, ['X-Hub-Signature' => $signature])
            ->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'duplicated'));

        $this->travel(2)->minutes();
        $this->bitbucket($project, $this->bitbucketPayload('production'), [], '?secret='.base64_encode('secret'))
            ->assertOk()
            ->assertJsonPath('user_id', $this->user->id);

        $this->bitbucket($project, $this->bitbucketPayload('develop'), [], '?secret='.base64_encode('secret'))
            ->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'Ignored'));

        Bus::assertDispatchedTimes(RunDeployment::class, 2);
    }

    public function test_unknown_project_returns_404(): void
    {
        $this->postJson('/api/webhook/github/v1/projects/999/deployments', [])->assertNotFound();
    }
}
