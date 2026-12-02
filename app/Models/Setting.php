<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Key/value application settings stored as JSON (e.g. type "mail").
 */
class Setting extends Model
{
    protected $table = 'settings';

    protected $fillable = [
        'type',
        'attributes',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function valuesFor(string $type): array
    {
        $setting = static::query()->where('type', $type)->first();
        $values = $setting?->getAttribute('attributes');

        return is_array($values) ? $values : [];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function store(string $type, array $values): self
    {
        return static::query()->updateOrCreate(['type' => $type], ['attributes' => $values]);
    }
}
