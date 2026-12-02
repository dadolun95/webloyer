<?php

declare(strict_types=1);

namespace App\Services\Deployment;

use App\Models\Project;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Temporary directory holding the files Deployer needs for one run:
 * the project's recipes, the host list and the entry deploy.php file.
 *
 * All values coming from the database are exported with var_export() so
 * they can never break out of the generated PHP code, and SSH passwords are
 * never written to disk (they are passed to the process environment).
 */
final class DeployerWorkspace
{
    private string $directory;

    private ?string $sshPassword = null;

    private bool $built = false;

    public function __construct(
        private readonly Filesystem $files,
        private readonly Project $project,
        ?string $baseDirectory = null,
    ) {
        $baseDirectory ??= storage_path('app/private/deployer');
        $this->directory = rtrim($baseDirectory, '/').'/'.Str::uuid()->toString();
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function deployFile(): string
    {
        return $this->directory.'/deploy.php';
    }

    public function sshPassword(): ?string
    {
        return $this->sshPassword;
    }

    public function build(): self
    {
        $server = $this->project->server;
        if ($server === null) {
            throw new RuntimeException("Project #{$this->project->id} has no server.");
        }

        $this->files->ensureDirectoryExists($this->directory, 0700);

        $lines = ['<?php', '', 'namespace Deployer;', ''];

        foreach ($this->project->recipes()->get() as $i => $recipe) {
            $recipeFile = sprintf('%s/recipe_%d.php', $this->directory, $i + 1);
            $this->put($recipeFile, (string) $recipe->body);
            $lines[] = 'require '.var_export($recipeFile, true).';';
        }

        $lines[] = 'set(\'repository\', '.var_export((string) $this->project->repository, true).');';

        $hostsFile = $this->directory.'/hosts.yaml';
        $this->put($hostsFile, Yaml::dump(['hosts' => $this->hosts($server->hosts())], 10, 2));
        $lines[] = 'import('.var_export($hostsFile, true).');';

        $this->put($this->deployFile(), implode(PHP_EOL, $lines).PHP_EOL);
        $this->built = true;

        return $this;
    }

    /**
     * Environment variables for the dep process. When a password is defined
     * for the project's stage host, the deploy/ssh wrapper (sshpass) is put
     * first in PATH so Deployer's ssh calls can use it.
     *
     * @return array<string, string>
     */
    public function environment(): array
    {
        if ($this->sshPassword === null) {
            return [];
        }

        return [
            'SSH_PASSWORD' => $this->sshPassword,
            'PATH' => base_path('deploy').PATH_SEPARATOR.(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
        ];
    }

    public function cleanup(): void
    {
        if ($this->files->isDirectory($this->directory)) {
            $this->files->deleteDirectory($this->directory);
        }
        $this->built = false;
    }

    public function isBuilt(): bool
    {
        return $this->built;
    }

    /**
     * @param  array<string, array<string, mixed>>  $hosts
     * @return array<string, array<string, mixed>>
     */
    private function hosts(array $hosts): array
    {
        $deployPath = $this->project->deploy_path;

        foreach ($hosts as $alias => $host) {
            if ($alias === $this->project->stage && isset($host['password']) && $host['password'] !== '') {
                $this->sshPassword = (string) $host['password'];
            }
            unset($host['password']);

            if ($deployPath !== null && $deployPath !== '') {
                $host['deploy_path'] = $deployPath;
            }
            $hosts[$alias] = $host;
        }

        return $hosts;
    }

    private function put(string $path, string $contents): void
    {
        $this->files->put($path, $contents);
        @chmod($path, 0600);
    }
}
