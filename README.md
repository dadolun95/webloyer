# Webloyer

Webloyer is a Web UI for managing [Deployer](https://github.com/deployphp/deployer) deployments.

It is built with [Laravel 13](https://laravel.com) and a [Filament 5](https://filamentphp.com) admin panel, and runs
deployments with Deployer 7.

## Features

* Project management
  * Deployment settings per project (repository, stage, server, ordered recipes, deploy path)
* Deployment management per project
  * 1-click deploy, rollback and unlock, abort of pending/running deployments
  * Live log of every deployment, retention by age and/or count
  * E-mail notification when a deployment finishes
* Recipe management (Deployer PHP recipes, with code editor)
* Server management (Deployer YAML host lists, with code editor)
* User management
  * Authentication with e-mail address and password, password reset
  * Role-based access control (administrator, developer, moderator)
* [Web APIs](/WEBAPIS.md) (JSON-RPC 2.0)
* [Webhooks](/WEBHOOKS.md) for GitHub and Bitbucket

## Requirements

* PHP 8.3 – 8.5 with the `intl`, `mbstring`, `openssl`, `pdo`, `pcntl`, `posix` and `zip` extensions
* MySQL / MariaDB, PostgreSQL or SQLite
* `git` and `ssh` (and `sshpass` if you use SSH password authentication)

## Local development with Warden

The repository ships a [Warden](https://warden.dev) configuration (`.env.example` and `.warden/warden-env.yml`):
PHP 8.3, MariaDB 10.11, Node 22, plus a `php-worker` container that runs the queue worker and the scheduler.

```bash
cp .env.example .env
warden env up
warden env exec php-fpm composer install
warden env exec php-fpm php artisan key:generate
warden env exec php-fpm php artisan webloyer:install --skip-env
```

Open https://app.webloyer.test (sign in at `/admin`). Run the tests with `warden env exec php-fpm php artisan test`.

## Installation

1. Get the source code and install the dependencies:
   ```bash
   git clone https://github.com/ngmy/webloyer.git && cd webloyer
   composer install --no-dev --optimize-autoloader
   cp .env.example .env   # then review it (APP_ENV=production, APP_DEBUG=false, DB_*, TRUSTED_PROXIES...)
   ```
2. Give write permission on `storage` and `bootstrap/cache` to your web server user (e.g. `www-data`):
   ```bash
   chown -R www-data:www-data storage bootstrap/cache
   ```
3. Run the installer as the web server user. It can write the URL and the database settings to `.env`
   (omit `--skip-env` to be asked for them), runs the migrations, seeds the roles and the default recipes
   and creates the first administrator:
   ```bash
   php artisan webloyer:install --skip-env
   ```
4. Run a queue worker as the web server user (use a process manager such as Supervisor or systemd).
   The timeout must be longer than the longest deployment (30 minutes):
   ```bash
   php artisan queue:work --timeout=1900 --tries=1
   ```
5. Add the scheduler to the web server user crontab:
   ```
   * * * * * php /path/to/webloyer/artisan schedule:run >> /dev/null 2>&1
   ```
6. Generate the Webloyer SSH key (`~/.ssh/id_rsa` of the web server user) and add it to the `authorized_keys`
   of each server, or define a `password` for the stage host in the server configuration (requires `sshpass`).

### Upgrading from the previous version (Laravel 8)

Stop the queue worker, install the new code and dependencies, then run `php artisan migrate --force`.
Existing users, roles, projects, deployments, recipes, servers, mail settings and API tokens are kept:

* API tokens are now stored hashed; existing tokens keep working, but cannot be displayed anymore
  (regenerate one from **Users** to see it).
* The SMTP password is stored encrypted the next time the e-mail settings are saved.
* **Webhooks now require a secret** (see [WEBHOOKS.md](/WEBHOOKS.md)).
* The UI moved to `/admin`; `/` redirects there.

## Basic usage

1. Sign in at `/admin` with the administrator created by the installer.
2. Create a **Server** (Deployer host list, YAML) and the **Recipes** you need (Deployer PHP recipes).
   Webloyer runs the `deploy`, `rollback` and `deploy:unlock` tasks, so your recipes must define them.
3. Create a **Project**: repository, stage (the host alias, also the branch deployed by the webhooks), server and
   the ordered list of recipes.
4. Open the project and click **Deploy** (or **More → Rollback / Unlock**). Deployments of a project run one at a time;
   click a deployment to follow its log.

## Roles

| | Administrator | Developer | Moderator |
|---|---|---|---|
| Projects | manage | manage | view |
| Deployments (deploy, rollback, unlock, abort) | yes | yes | yes |
| Recipes, servers | manage | manage | view (server hosts hidden) |
| Users, e-mail settings | manage | – | – |

## Security notes

* Recipes are PHP code executed by Deployer on the Webloyer host, and server/recipe settings control where code is
  deployed: only give the administrator and developer roles to trusted people.
* Server host lists may contain SSH passwords; they are only visible to users who can edit servers, are passed to
  Deployer through the environment and are never written to disk by Webloyer.
* Set `TRUSTED_PROXIES` only to the proxies actually in front of Webloyer.

## Foundation library

Webloyer uses [Laravel](https://laravel.com/) and [Filament](https://filamentphp.com/).

## License

Webloyer is open-sourced software licensed under the [MIT license](http://opensource.org/licenses/MIT).
