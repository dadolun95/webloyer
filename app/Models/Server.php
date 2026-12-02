<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Symfony\Component\Yaml\Yaml;

/**
 * A Deployer host list (YAML) that can be used by projects.
 */
class Server extends Model
{
    use HasFactory;

    protected $table = 'servers';

    protected $fillable = [
        'name',
        'description',
        'body',
    ];

    protected $attributes = [
        'description' => '',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Parse the YAML body into a list of hosts keyed by alias.
     *
     * Both the legacy format (hosts at the top level) and Deployer's own
     * format (hosts below a "hosts" key) are accepted.
     *
     * @return array<string, array<string, mixed>>
     */
    public function hosts(): array
    {
        $parsed = Yaml::parse((string) $this->body) ?? [];
        if (! is_array($parsed)) {
            return [];
        }
        if (count($parsed) === 1 && isset($parsed['hosts']) && is_array($parsed['hosts'])) {
            $parsed = $parsed['hosts'];
        }

        return array_map(fn ($host) => is_array($host) ? $host : [], $parsed);
    }
}
