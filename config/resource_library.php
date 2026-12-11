<?php

return [
    // Independently disabled until collection-specific privacy and HTTP gates pass.
    'collections_enabled' => env('APP_ENV')==='testing' && getenv('GITHUB_ACTIONS')==='true'
        && getenv('RMARCHIV_TEST_ISOLATED')==='1' && env('RMARCHIV_RESOURCE_COLLECTIONS_BROWSER_ENABLED',false)===true,
    // Candidate only. Even true cannot enable outside the disposable test DB.
    'enabled' => env('APP_ENV')==='testing' && getenv('GITHUB_ACTIONS')==='true'
        && getenv('RMARCHIV_TEST_ISOLATED')==='1' && env('RMARCHIV_RESOURCE_LIBRARY_BROWSER_ENABLED',false)===true,
];
