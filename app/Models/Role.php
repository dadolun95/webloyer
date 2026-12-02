<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * User role. Webloyer ships with three roles:
 *
 * - administrator: full access, including users and settings
 * - developer:     manage projects, deployments, recipes and servers
 * - moderator:     run deployments, read-only access to projects, recipes and servers
 */
class Role extends Model
{
    public const string ADMINISTRATOR = 'administrator';

    public const string DEVELOPER = 'developer';

    public const string MODERATOR = 'moderator';

    protected $table = 'roles';

    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
