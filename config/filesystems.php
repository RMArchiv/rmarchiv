<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => 'local',

    /*
    |--------------------------------------------------------------------------
    | Default Cloud Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Many applications store files both locally and in the cloud. For this
    | reason, you may specify a default "cloud" driver here. This driver
    | will be bound as the Cloud disk implementation in the container.
    |
    */

    'cloud' => 's3',

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "s3", "rackspace"
    |
    */

    'disks' => [

        'missing_archive_reports' => [
            'driver' => 'local',
            'root' => storage_path('app/private/missing-archive-reports'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'rar_candidates' => [
            'driver' => 'local',
            'root' => storage_path('app/private/rar-candidates'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'player_read_locks' => [
            'driver' => 'local',
            'root' => storage_path('app/private/player-read-locks'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'content_attachments' => [
            'driver' => 'local',
            'root' => storage_path('app/private/content-media'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'message_attachments' => [
            'driver' => 'local',
            'root' => storage_path('app/private/message-media'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'staged_uploads' => [
            'driver' => 'local',
            'root' => storage_path('app/private/staged-uploads'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'staged_retention_receipts' => [
            'driver' => 'local',
            'root' => storage_path('app/private/staged-retention-receipts'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'legacy_uploads' => [
            'driver' => 'local',
            'root' => storage_path('app/private/legacy-uploads'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'historical_media_policy' => [
            'driver' => 'local',
            'root' => storage_path('app/private/historical-media-policy'),
            'visibility' => 'private',
        ],

        'qa_resource_fixtures' => [
            'driver' => 'local',
            'root' => storage_path('app/private/qa-resource-fixtures'),
            'visibility' => 'private',
            'throw' => true,
        ],

        'local' => [
            'driver'     => 'local',
            'root'       => storage_path('app/public'),
            'visibility' => 'public',
        ],

    ],

];
