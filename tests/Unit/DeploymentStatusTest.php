<?php

namespace Tests\Unit;

use App\Enums\DeploymentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeploymentStatusTest extends TestCase
{
    public static function rawStatuses(): array
    {
        return [
            'pending' => [null, DeploymentStatus::Pending],
            'success' => [0, DeploymentStatus::Success],
            'failure' => [1, DeploymentStatus::Failure],
            'canceled' => [2, DeploymentStatus::Canceled],
            'running' => [3, DeploymentStatus::Running],
            'legacy exit code' => [255, DeploymentStatus::Failure],
        ];
    }

    #[DataProvider('rawStatuses')]
    public function test_maps_raw_database_status(?int $raw, DeploymentStatus $expected): void
    {
        $this->assertSame($expected, DeploymentStatus::fromRaw($raw));
    }

    public function test_only_pending_and_running_are_active(): void
    {
        $this->assertTrue(DeploymentStatus::Pending->isActive());
        $this->assertTrue(DeploymentStatus::Running->isActive());
        $this->assertFalse(DeploymentStatus::Success->isActive());
        $this->assertFalse(DeploymentStatus::Failure->isActive());
        $this->assertFalse(DeploymentStatus::Canceled->isActive());
    }
}
