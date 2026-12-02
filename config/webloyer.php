<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Deployer binary
    |--------------------------------------------------------------------------
    |
    | Path of the "dep" executable used to run deployments.
    |
    */

    'deployer_binary' => env('WEBLOYER_DEPLOYER_BINARY', base_path('vendor/bin/dep')),

];
