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
 * Bitbucket push webhook: deploys the project when its stage branch is pushed.
 *
 * The project must have a webhook secret. Requests are authenticated with the
 * X-Hub-Signature HMAC-SHA256 header Bitbucket sends when a secret is set on
 * the webhook, or, for older setups, with the base64 encoded secret in the
 * "secret" query string parameter.
 */
class BitbucketWebhookController extends Controller
{
    /** Bitbucket may deliver the same push more than once. */
    private const int DUPLICATE_WINDOW_SECONDS = 60;

    public function __invoke(Request $request, Project $project, DeploymentManager $manager): JsonResponse
    {
        $secret = (string) $project->bitbucket_webhook_secret;
        if ($secret === '') {
            return response()->json(['message' => 'The Bitbucket webhook is not enabled for this project.'], 403);
        }

        if (! $this->isAuthentic($request, $secret)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        $branch = $payload['push']['changes'][0]['new']['name'] ?? null;
        if (! is_array($payload) || ! array_key_exists('push', $payload)) {
            return response()->json(['message' => 'Wrong Bitbucket webhook request format.'], 400);
        }

        if ($branch !== $project->stage) {
            return response()->json(['message' => 'Ignored: the pushed branch is not the project stage.']);
        }

        $nickname = $payload['actor']['nickname'] ?? null;
        $userId = (is_string($nickname) && $nickname !== '')
            ? User::query()->where('bitbucket_nickname', $nickname)->value('id')
            : null;
        $userId ??= $project->bitbucket_webhook_user_id;
        if ($userId === null) {
            return response()->json(['message' => 'No "Execute by" user configured for the Bitbucket webhook.'], 422);
        }

        $last = $project->getLastDeployment();
        if ($last !== null && $last->created_at !== null && $last->created_at->gt(now()->subSeconds(self::DUPLICATE_WINDOW_SECONDS))) {
            return response()->json(['message' => 'Ignored: duplicated webhook call.']);
        }

        $user = User::query()->find((int) $userId);
        if ($user === null || Gate::forUser($user)->denies('create', [Deployment::class, $project])) {
            return response()->json(['message' => 'The "Execute by" user is not allowed to deploy this project.'], 403);
        }

        $deployment = $manager->queue($project, DeploymentTask::Deploy, $user);

        return response()->json($deployment->fresh());
    }

    private function isAuthentic(Request $request, string $secret): bool
    {
        if ($signature = $request->header('X-Hub-Signature')) {
            return hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $signature);
        }

        $legacy = $request->query('secret');
        if (is_string($legacy) && $legacy !== '') {
            $decoded = base64_decode($legacy, true);

            return $decoded !== false && hash_equals($secret, $decoded);
        }

        return false;
    }
}
