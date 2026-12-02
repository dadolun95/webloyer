<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Deployment status as shown in the UI.
 *
 * The database stores a nullable tinyint in deployments.status:
 * NULL = pending, 0 = success, 1 = failure, 2 = canceled, 3 = running.
 */
enum DeploymentStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'pending';
    case Running = 'running';
    case Success = 'success';
    case Failure = 'failure';
    case Canceled = 'canceled';

    public const int RAW_SUCCESS = 0;

    public const int RAW_FAILURE = 1;

    public const int RAW_CANCELED = 2;

    public const int RAW_RUNNING = 3;

    public static function fromRaw(?int $status): self
    {
        return match ($status) {
            null => self::Pending,
            self::RAW_SUCCESS => self::Success,
            self::RAW_CANCELED => self::Canceled,
            self::RAW_RUNNING => self::Running,
            // Legacy rows may contain the raw process exit code.
            default => self::Failure,
        };
    }

    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Running;
    }

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Running => 'warning',
            self::Success => 'success',
            self::Failure => 'danger',
            self::Canceled => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Pending => 'heroicon-o-clock',
            self::Running => 'heroicon-o-play-circle',
            self::Success => 'heroicon-o-check-circle',
            self::Failure => 'heroicon-o-x-circle',
            self::Canceled => 'heroicon-o-no-symbol',
        };
    }
}
