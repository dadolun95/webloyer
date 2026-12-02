<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('webloyer:discard-old-deployments')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('webloyer:run-pending-deployments')
    ->everyMinute()
    ->withoutOverlapping();
