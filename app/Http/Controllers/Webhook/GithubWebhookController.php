<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhook;

use App\Enums\DeploymentTask;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;
use App\Services\Deployment\DeploymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * GitHub push webhook: deploys the project when its stage branch is pushed.
 *
 * The project must have a webhook secret; the request is authenticated with
 * the X-Hub-Signature-256 (or legacy X-Hub-Signature) HMAC header.
 */
class GithubWebhookController extends Controller
{
    public function __invoke(Request $request, Project $project, DeploymentManager $manager): JsonResponse
    {
        $secret = (string) $project->github_webhook_secret;
        if ($secret === '') {
            return response()->json(['message' => 'The GitHub webhook is not enabled for this project.'], 403);
        }

        if (! $this->hasValidSignature($request, $secret)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        if ($request->header('X-GitHub-Event') === 'ping') {
            return response()->json(['message' => 'pong']);
        }

        $payload = $this->payload($request);
        if (! is_array($payload) || ! isset($payload['ref']) || ! is_string($payload['ref'])) {
            return response()->json(['message' => 'Wrong GitHub webhook request format.'], 400);
        }

        if ($payload['ref'] !== 'refs/heads/'.$project->stage) {
            return response()->json(['message' => 'Ignored: the pushed branch is not the project stage.']);
        }

        if ($project->github_webhook_user_id === null) {
            return response()->json(['message' => 'No "Execute by" user configured for the GitHub webhook.'], 422);
        }

        $user = User::query()->find($project->github_webhook_user_id);
        if ($user === null || Gate::forUser($user)->denies('create', [Deployment::class, $project])) {
            return response()->json(['message' => 'The "Execute by" user is not allowed to deploy this project.'], 403);
        }

        $deployment = $manager->queue($project, DeploymentTask::Deploy, $user);

        return response()->json($deployment->fresh());
    }

    private function hasValidSignature(Request $request, string $secret): bool
    {
        $body = $request->getContent();

        if ($signature = $request->header('X-Hub-Signature-256')) {
            return hash_equals('sha256='.hash_hmac('sha256', $body, $secret), (string) $signature);
        }

        if ($signature = $request->header('X-Hub-Signature')) {
            return hash_equals('sha1='.hash_hmac('sha1', $body, $secret), (string) $signature);
        }

        return false;
    }

    /**
     * GitHub sends either a JSON body or a form with a "payload" field.
     *
     * @return array<string, mixed>|null
     */
    private function payload(Request $request): ?array
    {
        $content = $request->isJson() ? $request->getContent() : (string) $request->input('payload', $request->getContent());
        $decoded = json_decode($content, true);

        return is_array($decoded) ? $decoded : null;
    }
}
