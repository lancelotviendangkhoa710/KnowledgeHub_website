<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        'cv' => [
            // The isolated local benchmark may use private local storage;
            // production keeps the existing private S3-compatible default.
            'driver' => env('CV_STORAGE_DRIVER', 's3'),
            // A local disk needs an absolute root; S3 treats `root` as an object
            // key prefix, so it must stay empty there.
            'root' => env('CV_STORAGE_DRIVER', 's3') === 'local' ? storage_path('app/private/cv') : '',
            'key' => env('CV_STORAGE_KEY'),
            'secret' => env('CV_STORAGE_SECRET'),
            'region' => env('CV_STORAGE_REGION'),
            'bucket' => env('CV_STORAGE_BUCKET'),
            'endpoint' => env('CV_STORAGE_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'http' => ['connect_timeout' => 5, 'timeout' => 30],
            'retries' => 0,
            'options' => ['before_upload' => App\Services\AI\CvStorageUploadOptions::class.'::removeAcl'],
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        'notebook' => [
            'driver' => env('NOTEBOOK_STORAGE_DRIVER', 's3'),
            'root' => env('NOTEBOOK_STORAGE_DRIVER', 's3') === 'local' ? storage_path('app/private/notebooks') : '',
            'key' => env('NOTEBOOK_STORAGE_KEY', env('CV_STORAGE_KEY')),
            'secret' => env('NOTEBOOK_STORAGE_SECRET', env('CV_STORAGE_SECRET')),
            'region' => env('NOTEBOOK_STORAGE_REGION', env('CV_STORAGE_REGION')),
            'bucket' => env('NOTEBOOK_STORAGE_BUCKET', 'notebook-docs'),
            'endpoint' => env('NOTEBOOK_STORAGE_ENDPOINT', env('CV_STORAGE_ENDPOINT')),
            'use_path_style_endpoint' => true,
            'http' => ['connect_timeout' => 5, 'timeout' => 30],
            'retries' => 0,
            'options' => ['before_upload' => App\Services\AI\CvStorageUploadOptions::class.'::removeAcl'],
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
