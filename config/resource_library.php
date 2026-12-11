<?php

return [
    // Independently disabled until collection-specific privacy and HTTP gates pass.
    'collections_enabled' => env('APP_ENV')==='testing' && getenv('GITHUB_ACTIONS')==='true'
        && getenv('RMARCHIV_TEST_ISOLATED')==='1' && env('RMARCHIV_RESOURCE_COLLECTIONS_BROWSER_ENABLED',false)===true,
    // Candidate only. Even true cannot enable outside the disposable test DB.
    'enabled' => env('APP_ENV')==='testing' && getenv('GITHUB_ACTIONS')==='true'
        && getenv('RMARCHIV_TEST_ISOLATED')==='1' && env('RMARCHIV_RESOURCE_LIBRARY_BROWSER_ENABLED',false)===true,
    // When explicitly set in a disposable DEV clone, only these QA accounts may use private features.
    'qa_only' => env('RMARCHIV_RESOURCE_LIBRARY_QA_ONLY',false)===true,
    'qa_user_ids' => array_values(array_unique(array_filter(array_map('intval',explode(',',(string)env('RMARCHIV_RESOURCE_LIBRARY_QA_USER_IDS',''))),fn($id)=>$id>0))),
];
