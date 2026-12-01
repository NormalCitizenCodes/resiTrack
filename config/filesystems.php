<?php

use App\Support\SiteUrl;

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
            // No web address for these files: uploaded IDs are opened only through their own checked route.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => SiteUrl::resolve(env('APP_URL'), env('RENDER_EXTERNAL_URL')).'/storage',
            'visibility' => 'public',
            'throw' => false,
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

        // IDs and certificates residents upload with their registration. Private either way:
        // files are only ever streamed through RegistrationSubmissionController, never linked.
        // Render's free disk is wiped on every deploy, so production keeps them in a private
        // Supabase Storage bucket (its S3-compatible endpoint); everywhere else, a local folder.
        'documents' => env('DOCUMENTS_DISK', 'local') === 'supabase'
            ? [
                'driver' => 's3',
                'key' => env('SUPABASE_S3_KEY'),
                'secret' => env('SUPABASE_S3_SECRET'),
                'region' => env('SUPABASE_S3_REGION', 'ap-southeast-1'),
                'bucket' => env('SUPABASE_S3_BUCKET', 'resident-documents'),
                'endpoint' => env('SUPABASE_S3_ENDPOINT'),
                'use_path_style_endpoint' => true,
                'visibility' => 'private',
                'throw' => true,
                'report' => false,
            ]
            : [
                'driver' => 'local',
                'root' => storage_path('app/private/documents'),
                'visibility' => 'private',
                'serve' => false,
                'throw' => true,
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
