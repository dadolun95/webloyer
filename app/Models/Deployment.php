<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use SensioLabs\AnsiConverter\AnsiToHtmlConverter;

/**
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property string $task
 * @property int|null $status
 * @property string|null $message
 * @property int $user_id
 * @property string|null $process_id
 */
class Deployment extends Model
{
    protected $table = 'deployments';

    protected $fillable = [
        'project_id',
        'number',
        'task',
        'status',
        'message',
        'user_id',
        'process_id',
    ];

    protected $hidden = [
        'process_id',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getStatus(): DeploymentStatus
    {
        return DeploymentStatus::fromRaw($this->status);
    }

    public function statusText(): string
    {
        return $this->getStatus()->value;
    }

    public function isActive(): bool
    {
        return $this->getStatus()->isActive();
    }

    /**
     * Deployer output converted from ANSI escape sequences to (escaped) HTML.
     */
    public function messageHtml(): string
    {
        $message = (string) $this->message;

        try {
            return (new AnsiToHtmlConverter)->convert($message);
        } catch (\Throwable) {
            return e(preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $message));
        }
    }

    /**
     * Deployer output as plain text, without ANSI escape sequences.
     */
    public function messageText(): string
    {
        return html_entity_decode(strip_tags($this->messageHtml()), ENT_QUOTES | ENT_HTML5);
    }
}
