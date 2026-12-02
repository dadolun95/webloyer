<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\DeploymentTask;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use App\Services\Deployment\DeploymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * JSON-RPC 2.0 endpoint (see WEBAPIS.md).
 *
 * Methods: deploy, rollback, unlock. Each takes a "project_id" parameter.
 * For compatibility the "jsonrpc@" / "jsonrpc." prefixes are accepted too.
 */
class JsonRpcController extends Controller
{
    private const int PARSE_ERROR = -32700;

    private const int INVALID_REQUEST = -32600;

    private const int METHOD_NOT_FOUND = -32601;

    private const int INVALID_PARAMS = -32602;

    private const int INTERNAL_ERROR = -32603;

    private const int FORBIDDEN = -32003;

    private const int MAX_BATCH_SIZE = 30;

    public function __construct(private readonly DeploymentManager $manager) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        $payload = json_decode($request->getContent(), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->respond($this->error(null, self::PARSE_ERROR, 'Parse error'));
        }

        if (is_array($payload) && array_is_list($payload)) {
            if ($payload === [] || count($payload) > self::MAX_BATCH_SIZE) {
                return $this->respond($this->error(null, self::INVALID_REQUEST, 'Invalid Request'));
            }

            $responses = array_values(array_filter(array_map(fn ($call) => $this->handleCall($call, $request), $payload)));

            return $responses === [] ? response()->noContent() : $this->respond($responses);
        }

        $response = $this->handleCall($payload, $request);

        return $response === null ? response()->noContent() : $this->respond($response);
    }

    /**
     * @return array<string, mixed>|null Null for notifications.
     */
    private function handleCall(mixed $call, Request $request): ?array
    {
        if (! is_array($call) || ($call['jsonrpc'] ?? null) !== '2.0' || ! is_string($call['method'] ?? null)) {
            return $this->error(null, self::INVALID_REQUEST, 'Invalid Request');
        }

        $id = $call['id'] ?? null;
        $isNotification = ! array_key_exists('id', $call);
        if ($id !== null && ! is_string($id) && ! is_int($id)) {
            return $this->error(null, self::INVALID_REQUEST, 'Invalid Request');
        }

        $method = preg_replace('/^jsonrpc[@.]/', '', $call['method']);
        $task = DeploymentTask::tryFrom((string) $method);
        if ($task === null) {
            return $isNotification ? null : $this->error($id, self::METHOD_NOT_FOUND, 'Method not found');
        }

        $params = $call['params'] ?? [];
        $projectId = is_array($params) ? ($params['project_id'] ?? $params[0] ?? null) : null;
        if (! is_int($projectId) && ! (is_string($projectId) && ctype_digit($projectId))) {
            return $isNotification ? null : $this->error($id, self::INVALID_PARAMS, 'Invalid params', ['project_id' => ['The project_id field is required and must be an integer.']]);
        }

        $project = Project::query()->find((int) $projectId);
        if ($project === null) {
            return $isNotification ? null : $this->error($id, self::INVALID_PARAMS, 'Invalid params', ['project_id' => ['The selected project_id is invalid.']]);
        }

        $user = $request->user('api');
        if (Gate::forUser($user)->denies('create', [Deployment::class, $project])) {
            return $isNotification ? null : $this->error($id, self::FORBIDDEN, 'Forbidden');
        }

        try {
            $deployment = $this->manager->queue($project, $task, $user);
        } catch (Throwable $e) {
            report($e);

            return $isNotification ? null : $this->error($id, self::INTERNAL_ERROR, 'Internal error');
        }

        if ($isNotification) {
            return null;
        }

        return [
            'jsonrpc' => '2.0',
            'result' => $deployment->fresh()->toArray(),
            'id' => $id,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $data
     * @return array<string, mixed>
     */
    private function error(string|int|null $id, int $code, string $message, ?array $data = null): array
    {
        $error = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $error['data'] = $data;
        }

        return ['jsonrpc' => '2.0', 'error' => $error, 'id' => $id];
    }

    private function respond(array $body): JsonResponse
    {
        return response()->json($body);
    }
}
