<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Server>
 */
class ServerFactory extends Factory
{
    protected $model = Server::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->domainWord(),
            'description' => fake()->sentence(),
            'body' => "production:\n  hostname: example.com\n  remote_user: deploy\n  deploy_path: /var/www/app\n",
        ];
    }
}
