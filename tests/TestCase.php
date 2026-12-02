<?php

namespace Tests;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (class_exists(Filament::class)) {
            Filament::setCurrentPanel('admin');
        }
    }

    protected function fakeDeployer(): void
    {
        config(['webloyer.deployer_binary' => base_path('tests/Fixtures/fake-dep')]);
    }
}
