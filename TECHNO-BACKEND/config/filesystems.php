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

        // Uploaded documents live here. On Railway this MUST resolve to
        // durable storage (Supabase Storage, S3-compatible) rather than the
        // 'local' driver -- Railway containers are ephemeral, so anything
        // written to the container's own disk is deleted on every redeploy.
        // Driver switches to 's3' automatically once DOCUMENTS_S3_BUCKET is
        // set; local dev without it falls back to the real local disk.
        // Kept under the same 'local' name (not renamed to e.g.
        // 'documents') so Storage::fake('local') in tests keeps working
        // unchanged regardless of which driver this resolves to for real.
        // 'root' only means something for the 'local' driver -- kept in the
        // SAME array as the s3 settings before, Flysystem's S3 adapter also
        // reads it as a key prefix, so every object got stored/looked up
        // under a path containing this container's own absolute local
        // filesystem path (storage_path('app/private') = "/app/storage/app
        // /private"), producing a malformed S3 key and a 403 on every
        // read/write. These must be two fully separate config arrays.
        'local' => env('DOCUMENTS_S3_BUCKET') ? [
            'driver' => 's3',
            'key' => env('DOCUMENTS_S3_KEY'),
            'secret' => env('DOCUMENTS_S3_SECRET'),
            'region' => env('DOCUMENTS_S3_REGION', 'ap-southeast-1'),
            'bucket' => env('DOCUMENTS_S3_BUCKET'),
            'endpoint' => env('DOCUMENTS_S3_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'throw' => false,
            'report' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        // Backups (spatie/laravel-backup). Same Supabase bucket as the
        // documents in production, but every key is prefixed with "backups/",
        // so backup:clean can only ever list and delete inside that folder and
        // never touches uploaded documents (which live under "documents/").
        // Here 'root' is a deliberate relative key prefix, not a local path.
        'backups' => env('DOCUMENTS_S3_BUCKET') ? [
            'driver' => 's3',
            'key' => env('DOCUMENTS_S3_KEY'),
            'secret' => env('DOCUMENTS_S3_SECRET'),
            'region' => env('DOCUMENTS_S3_REGION', 'ap-southeast-1'),
            'bucket' => env('DOCUMENTS_S3_BUCKET'),
            'endpoint' => env('DOCUMENTS_S3_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'root' => 'backups',
            'throw' => false,
            'report' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/backups'),
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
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
