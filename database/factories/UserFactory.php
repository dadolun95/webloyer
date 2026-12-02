<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function withRole(string $slug): static
    {
        return $this->afterCreating(function (User $user) use ($slug) {
            Role::query()->firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
            $user->assignRole($slug);
        });
    }

    public function administrator(): static
    {
        return $this->withRole(Role::ADMINISTRATOR);
    }

    public function developer(): static
    {
        return $this->withRole(Role::DEVELOPER);
    }

    public function moderator(): static
    {
        return $this->withRole(Role::MODERATOR);
    }
}
