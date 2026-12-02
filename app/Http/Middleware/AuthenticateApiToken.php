<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticate Web API requests with the user's API token.
 *
 * Only "Authorization: Bearer <token>" is accepted: tokens in the query string
 * or body would end up in access and proxy logs.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $user = $token === ''
            ? null
            : User::query()->where('api_token', hash('sha256', $token))->first();

        if ($user === null) {
            return response()->json([
                'jsonrpc' => '2.0',
                'error' => ['code' => -32001, 'message' => 'Unauthenticated.'],
                'id' => null,
            ], 401);
        }

        Auth::guard('api')->setUser($user);
        Auth::shouldUse('api');

        return $next($request);
    }
}
