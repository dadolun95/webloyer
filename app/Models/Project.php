<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $name
 * @property string|null $stage
 * @property string $repository
 * @property int $server_id
 * @property string|null $deploy_path
 * @property string|null $email_notification_recipient
 * @property int|null $days_to_keep_deployments
 * @property int|null $max_number_of_deployments_to_keep
 * @property bool $keep_last_deployment
 * @property string|null $github_webhook_secret
 * @property int|null $github_webhook_user_id
 * @property string|null $bitbucket_webhook_secret
 * @property int|null $bitbucket_webhook_user_id
 */
class Project extends Model
{
    use HasFactory;

    /**
     * JSON column holding extra project settings (currently only deploy_path).
     * Older versions stored it through JMS Serializer, which produces the same
     * snake_case JSON, so existing data is read transparently.
     */
    public const string SETTINGS_COLUMN = 'attributes';

    protected $table = 'projects';

    protected $fillable = [
        'name',
        'stage',
        'repository',
        'server_id',
        'deploy_path',
        'email_notification_recipient',
        'days_to_keep_deployments',
        'max_number_of_deployments_to_keep',
        'keep_last_deployment',
        'github_webhook_secret',
        'github_webhook_user_id',
        'bitbucket_webhook_secret',
        'bitbucket_webhook_user_id',
    ];

    protected $hidden = [
        'github_webhook_secret',
        'bitbucket_webhook_secret',
    ];

    protected $attributes = [
        self::SETTINGS_COLUMN => '{}',
        'keep_last_deployment' => false,
    ];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'days_to_keep_deployments' => 'integer',
            'max_number_of_deployments_to_keep' => 'integer',
            'keep_last_deployment' => 'boolean',
            'github_webhook_user_id' => 'integer',
            'bitbucket_webhook_user_id' => 'integer',
        ];
    }

    protected function deployPath(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $settings = $this->settings();

                return $settings['deploy_path'] ?? $settings['deployPath'] ?? null;
            },
            set: function (?string $value): array {
                $settings = $this->settings();
                unset($settings['deployPath']);
                $settings['deploy_path'] = ($value === null || trim($value) === '') ? null : trim($value);

                return [self::SETTINGS_COLUMN => json_encode(array_filter($settings, fn ($v) => $v !== null), JSON_FORCE_OBJECT | JSON_UNESCAPED_SLASHES)];
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function settings(): array
    {
        $raw = $this->attributes[self::SETTINGS_COLUMN] ?? null;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function maxDeployment(): HasOne
    {
        return $this->hasOne(MaxDeployment::class);
    }

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    public function recipes(): BelongsToMany
    {
        return $this->belongsToMany(Recipe::class)
            ->withPivot('recipe_order')
            ->orderByPivot('recipe_order');
    }

    public function githubWebhookUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'github_webhook_user_id');
    }

    public function bitbucketWebhookUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bitbucket_webhook_user_id');
    }

    public function lastDeployment(): HasOne
    {
        return $this->hasOne(Deployment::class)->ofMany('number', 'max');
    }

    public function getLastDeployment(): ?Deployment
    {
        return $this->deployments()->orderByDesc('number')->first();
    }

    public function getDeploymentByNumber(int $number): ?Deployment
    {
        return $this->deployments()->where('number', $number)->first();
    }

    /**
     * The oldest deployment waiting to be executed.
     */
    public function nextPendingDeployment(): ?Deployment
    {
        return $this->deployments()->whereNull('status')->orderBy('number')->first();
    }

    public function hasRunningDeployment(): bool
    {
        return $this->deployments()->where('status', DeploymentStatus::RAW_RUNNING)->exists();
    }

    /**
     * @return Collection<int, Deployment>
     */
    public function getDeployments(): Collection
    {
        return $this->deployments()->orderByDesc('number')->get();
    }

    /**
     * @return Collection<int, Deployment>
     */
    public function getDeploymentsWhereCreatedAtBefore(\DateTimeInterface $date): Collection
    {
        return $this->deployments()
            ->orderByDesc('number')
            ->where('created_at', '<', $date)
            ->get();
    }

    /**
     * @return Collection<int, Deployment>
     */
    public function getDeploymentsWhereNumberBefore(int $number): Collection
    {
        return $this->deployments()
            ->orderByDesc('number')
            ->where('number', '<', $number)
            ->get();
    }

    /**
     * @param  iterable<Deployment>  $deployments
     */
    public function deleteDeployments(iterable $deployments): int
    {
        $ids = collect($deployments)->pluck('id')->all();

        return $this->deployments()->whereIn('id', $ids)->delete();
    }

    /**
     * Attach recipes keeping the given order.
     *
     * @param  array<int, int|string>  $recipeIds
     */
    public function syncRecipes(array $recipeIds): void
    {
        $sync = [];
        foreach (array_values(array_unique(array_filter($recipeIds))) as $i => $recipeId) {
            $sync[(int) $recipeId] = ['recipe_order' => $i + 1];
        }
        $this->recipes()->sync($sync);
    }
}
