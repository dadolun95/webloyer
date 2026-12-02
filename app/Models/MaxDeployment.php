<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Holds the last deployment number used for a project.
 */
class MaxDeployment extends Model
{
    protected $table = 'max_deployments';

    protected $fillable = ['project_id', 'number'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
        ];
    }
}
