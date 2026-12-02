<?php

declare(strict_types=1);

namespace App\Console\Commands\Webloyer;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RecipeTableSeeder;
use Database\Seeders\RoleTableSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Install Webloyer: optionally write the app/database settings to .env,
 * run the migrations, seed roles and default recipes and create the first
 * administrator. It never drops existing data.
 */
class Install extends Command
{
    protected $signature = 'webloyer:install
        {--url= : Webloyer URL (APP_URL)}
        {--skip-env : Do not ask for and write the URL/database settings in .env}
        {--admin-name= : Administrator name}
        {--admin-email= : Administrator e-mail}
        {--admin-password= : Administrator password (asked interactively when omitted)}';

    protected $description = 'Install Webloyer';

    public function handle(): int
    {
        if (! $this->option('skip-env')) {
            $this->configureEnvironment();
        }

        if (empty(config('app.key'))) {
            $this->call('key:generate', ['--force' => true]);
        }

        $this->call('migrate', ['--force' => true]);
        $this->call('db:seed', ['--class' => RoleTableSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => RecipeTableSeeder::class, '--force' => true]);

        return $this->createAdministrator();
    }

    private function configureEnvironment(): void
    {
        $values['APP_URL'] = $this->option('url') ?: $this->ask(trans('webloyer.enter_webloyer_url'), config('app.url'));

        $driver = $this->choice(trans('webloyer.enter_db_system'), [
            'mysql' => 'MySQL',
            'mariadb' => 'MariaDB',
            'pgsql' => 'Postgres',
            'sqlite' => 'SQLite',
            'sqlsrv' => 'SQL Server',
        ], config('database.default'));
        $values['DB_CONNECTION'] = $driver;

        if ($driver === 'sqlite') {
            $values['DB_DATABASE'] = $this->ask(trans('webloyer.enter_db_name_sqlite'), database_path('database.sqlite'));
            if (! file_exists($values['DB_DATABASE'])) {
                touch($values['DB_DATABASE']);
            }
        } else {
            $values['DB_HOST'] = $this->ask(trans('webloyer.enter_db_host'), config("database.connections.$driver.host", 'localhost'));
            $values['DB_DATABASE'] = $this->ask(trans('webloyer.enter_db_name'), config("database.connections.$driver.database", 'webloyer'));
            $values['DB_USERNAME'] = $this->ask(trans('webloyer.enter_db_username'), config("database.connections.$driver.username", 'webloyer'));
            $values['DB_PASSWORD'] = (string) $this->secret(trans('webloyer.enter_db_password'));
        }

        $this->writeEnv($values);

        config(['app.url' => $values['APP_URL'], 'database.default' => $driver]);
        foreach (['DB_HOST' => 'host', 'DB_DATABASE' => 'database', 'DB_USERNAME' => 'username', 'DB_PASSWORD' => 'password'] as $env => $key) {
            if (array_key_exists($env, $values)) {
                config(["database.connections.$driver.$key" => $values[$env]]);
            }
        }
        DB::purge($driver);
    }

    private function createAdministrator(): int
    {
        $data = [
            'name' => $this->option('admin-name') ?: $this->ask(trans('webloyer.enter_admin_name')),
            'email' => $this->option('admin-email') ?: $this->ask(trans('webloyer.enter_admin_email')),
            'password' => $this->option('admin-password') ?: $this->secret(trans('webloyer.enter_admin_password')),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create($data);
        $user->assignRole(Role::ADMINISTRATOR);

        $this->info("Administrator {$user->email} created. Sign in at ".rtrim((string) config('app.url'), '/').'/admin');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function writeEnv(array $values): void
    {
        $path = base_path('.env');
        $contents = file_exists($path) ? (string) file_get_contents($path) : '';

        foreach ($values as $name => $value) {
            if (preg_match('/[\r\n\0]/', (string) $value)) {
                throw new InvalidArgumentException("Invalid value for $name.");
            }
            $line = $name.'='.$this->quote((string) $value);
            $pattern = '/^'.preg_quote($name, '/').'=.*$/m';

            $contents = preg_match($pattern, $contents)
                ? preg_replace_callback($pattern, fn () => $line, $contents)
                : rtrim($contents, PHP_EOL).PHP_EOL.$line.PHP_EOL;
        }

        file_put_contents($path, $contents);
    }

    private function quote(string $value): string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@-]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }
}
