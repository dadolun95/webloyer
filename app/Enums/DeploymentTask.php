<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Deployer tasks Webloyer can run for a project.
 */
enum DeploymentTask: string
{
    case Deploy = 'deploy';
    case Rollback = 'rollback';
    case Unlock = 'unlock';

    /**
     * Arguments passed to the dep binary after the common options.
     *
     * @return list<string>
     */
    public function deployerArguments(): array
    {
        return match ($this) {
            self::Deploy => ['deploy', '-v'],
            self::Rollback => ['rollback'],
            self::Unlock => ['deploy:unlock'],
        };
    }

    public function timeout(): int
    {
        return $this === self::Unlock ? 300 : 1800;
    }
}
