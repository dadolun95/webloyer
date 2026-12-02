<?php

namespace Tests\Feature\Api;

use App\Jobs\RunDeployment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class JsonRpcTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->project = Project::factory()->create();
    }

    private function rpc(array|string $body, ?string $token = null)
    {
        $headers = ['Accept' => 'application/json-rpc', 'Content-Type' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = "Bearer $token";
        }

        return $this->call('POST', '/api/v1/jsonrpc', [], [], [], $this->transformHeadersToServerVars($headers), is_string($body) ? $body : json_encode($body));
    }

    public function test_requires_a_valid_token(): void
    {
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'deploy', 'params' => ['project_id' => $this->project->id]])
            ->assertUnauthorized();

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'deploy', 'params' => ['project_id' => $this->project->id]], 'wrong')
            ->assertUnauthorized();

        Bus::assertNothingDispatched();
    }

    public function test_deploy_rollback_and_unlock(): void
    {
        $user = User::factory()->moderator()->create();
        $token = $user->regenerateApiToken();

        foreach (['deploy', 'jsonrpc@rollback', 'jsonrpc.unlock'] as $i => $method) {
            $this->rpc(['jsonrpc' => '2.0', 'id' => $i, 'method' => $method, 'params' => ['project_id' => $this->project->id]], $token)
                ->assertOk()
                ->assertJsonPath('id', $i)
                ->assertJsonPath('result.number', $i + 1)
                ->assertJsonPath('result.user_id', $user->id)
                ->assertJsonMissingPath('result.process_id');
        }

        $this->assertSame(['deploy', 'rollback', 'unlock'], $this->project->deployments()->orderBy('number')->pluck('task')->all());
        Bus::assertDispatchedTimes(RunDeployment::class, 3);
    }

    public function test_tokens_from_previous_version_keep_working_after_upgrade(): void
    {
        $user = User::factory()->developer()->create();
        $legacyPlainToken = str_repeat('a', 60);
        $user->forceFill(['api_token' => hash('sha256', $legacyPlainToken)])->save();

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'deploy', 'params' => [$this->project->id]], $legacyPlainToken)
            ->assertOk()
            ->assertJsonPath('result.task', 'deploy');
    }

    public function test_users_without_role_are_forbidden(): void
    {
        $token = User::factory()->create()->regenerateApiToken();

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'deploy', 'params' => ['project_id' => $this->project->id]], $token)
            ->assertOk()
            ->assertJsonPath('error.code', -32003);

        Bus::assertNothingDispatched();
    }

    public function test_reports_json_rpc_errors(): void
    {
        $token = User::factory()->administrator()->create()->regenerateApiToken();

        $this->rpc('{not json', $token)->assertJsonPath('error.code', -32700);
        $this->rpc(['id' => 1, 'method' => 'deploy'], $token)->assertJsonPath('error.code', -32600);
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'drop_database'], $token)->assertJsonPath('error.code', -32601);
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'deploy', 'params' => ['project_id' => 999]], $token)->assertJsonPath('error.code', -32602);
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'deploy', 'params' => ['project_id' => 'x']], $token)->assertJsonPath('error.code', -32602);

        $this->rpc([
            ['jsonrpc' => '2.0', 'id' => 'a', 'method' => 'deploy', 'params' => ['project_id' => $this->project->id]],
            ['jsonrpc' => '2.0', 'method' => 'deploy', 'params' => ['project_id' => $this->project->id]],
            ['jsonrpc' => '2.0', 'id' => 'c', 'method' => 'nope'],
        ], $token)
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', 'a')
            ->assertJsonPath('1.error.code', -32601);

        $this->assertSame(2, $this->project->deployments()->count());
    }
}
