<?php

use App\Http\Controllers\Api\JsonRpcController;
use App\Http\Controllers\Webhook\BitbucketWebhookController;
use App\Http\Controllers\Webhook\GithubWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('v1/jsonrpc', JsonRpcController::class)
    ->middleware(['auth.api_token', 'throttle:api'])
    ->name('api.jsonrpc');

Route::middleware('throttle:webhooks')->group(function () {
    Route::post('webhook/github/v1/projects/{project}/deployments', GithubWebhookController::class)
        ->whereNumber('project')
        ->name('webhook.github.deployments');

    Route::post('webhook/bitbucket/v1/projects/{project}/deployments', BitbucketWebhookController::class)
        ->whereNumber('project')
        ->name('webhook.bitbucket.deployments');
});
