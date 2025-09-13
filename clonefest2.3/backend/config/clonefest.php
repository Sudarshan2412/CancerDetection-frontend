<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CloneFest Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for CloneFest image processing queues and workers
    |
    */

    'queue' => [
        'connections' => [
            'image-processing' => 'redis',
            'high-priority' => 'redis',
            'low-priority' => 'redis',
        ],

        'workers' => [
            'image-processing' => [
                'count' => env('CLONEFEST_IMAGE_WORKERS', 2),
                'timeout' => env('CLONEFEST_IMAGE_TIMEOUT', 300), // 5 minutes for image processing
                'memory' => env('CLONEFEST_IMAGE_MEMORY', 512),
                'tries' => 3,
                'delay' => 5,
            ],
            'high-priority' => [
                'count' => env('CLONEFEST_HIGH_WORKERS', 1),
                'timeout' => env('CLONEFEST_HIGH_TIMEOUT', 60),
                'memory' => env('CLONEFEST_HIGH_MEMORY', 256),
                'tries' => 3,
                'delay' => 1,
            ],
            'low-priority' => [
                'count' => env('CLONEFEST_LOW_WORKERS', 1),
                'timeout' => env('CLONEFEST_LOW_TIMEOUT', 180),
                'memory' => env('CLONEFEST_LOW_MEMORY', 256),
                'tries' => 2,
                'delay' => 10,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Image Processing Configuration
    |--------------------------------------------------------------------------
    */

    'image' => [
        'thumbnails' => [
            'sizes' => [150, 500, 1200],
            'quality' => env('CLONEFEST_THUMBNAIL_QUALITY', 85),
            'format' => env('CLONEFEST_THUMBNAIL_FORMAT', 'jpeg'),
        ],

        'optimization' => [
            'enabled' => env('CLONEFEST_OPTIMIZE_IMAGES', true),
            'quality' => env('CLONEFEST_OPTIMIZE_QUALITY', 85),
            'max_width' => env('CLONEFEST_MAX_WIDTH', 2400),
            'max_height' => env('CLONEFEST_MAX_HEIGHT', 2400),
            'formats' => ['jpeg', 'webp', 'auto'],
        ],

        'upload' => [
            'max_size' => env('CLONEFEST_MAX_FILE_SIZE', 10485760), // 10MB
            'allowed_types' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            'queue_processing' => env('CLONEFEST_QUEUE_PROCESSING', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring Configuration
    |--------------------------------------------------------------------------
    */

    'monitoring' => [
        'failed_job_retention' => env('CLONEFEST_FAILED_JOB_RETENTION', 7), // days
        'job_timeout_warning' => env('CLONEFEST_JOB_TIMEOUT_WARNING', 120), // seconds
        'queue_size_warning' => env('CLONEFEST_QUEUE_SIZE_WARNING', 100), // number of jobs
        'log_slow_jobs' => env('CLONEFEST_LOG_SLOW_JOBS', true),
        'slow_job_threshold' => env('CLONEFEST_SLOW_JOB_THRESHOLD', 30), // seconds
    ],

];
