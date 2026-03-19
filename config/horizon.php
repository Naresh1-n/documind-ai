<?php

use Laravel\Horizon\Horizon;

/*
|--------------------------------------------------------------------------
| DocuMind AI — Laravel Horizon Configuration
|--------------------------------------------------------------------------
|
| Queue Priority Architecture:
|
|   embeddings  (high)    — Document embedding jobs
|                            Must process quickly so users see "Ready" fast
|
|   default     (normal)  — General application jobs
|                            Notifications, cache warming, etc.
|
|   exports     (low)     — Report generation, bulk exports
|                            Long-running; should never compete with embeddings
|
| Architecture Decision:
|   Without priority separation, a burst of large-document embedding jobs
|   would block notification delivery. Horizon's supervisor configuration
|   ensures each queue has dedicated workers with appropriate concurrency.
|
*/

return [

    'use'              => 'default',
    'prefix'           => env('HORIZON_PREFIX', 'documind_horizon:'),
    'middleware'       => ['web'],
    'waits'            => ['redis:default' => 60],
    'trim'             => [
        'recent'        => 60,
        'pending'       => 60,
        'completed'     => 60,
        'recent_failed' => 10080,
        'failed'        => 10080,
        'monitored'     => 10080,
    ],

    'silenced'         => [],
    'metrics'          => ['trim_snapshots' => ['job' => 24, 'queue' => 24]],
    'fast_termination' => false,
    'memory_limit'     => 64,

    'defaults' => [

        // High-priority: document embedding workers
        'embeddings-supervisor' => [
            'connection'   => 'redis',
            'queue'        => ['embeddings'],
            'balance'      => 'auto',
            'minProcesses' => 1,
            'maxProcesses' => 5,
            'balanceMaxShift'    => 1,
            'balanceCooldown'    => 3,
            'maxTime'      => 0,
            'maxJobs'      => 0,
            'memory'       => 128,
            'tries'        => 3,
            'timeout'      => 300,
            'nice'         => 0,   // highest OS priority
        ],

        // Default: general purpose workers
        'default-supervisor' => [
            'connection'   => 'redis',
            'queue'        => ['default'],
            'balance'      => 'auto',
            'minProcesses' => 1,
            'maxProcesses' => 3,
            'memory'       => 128,
            'tries'        => 3,
            'timeout'      => 90,
            'nice'         => 0,
        ],

        // Low priority: exports and reports
        'exports-supervisor' => [
            'connection'   => 'redis',
            'queue'        => ['exports'],
            'balance'      => 'simple',
            'processes'    => 1,   // one worker — don't compete with embeddings
            'memory'       => 256, // exports can be memory-intensive
            'tries'        => 2,
            'timeout'      => 600,
            'nice'         => 10,  // lower OS priority
        ],

    ],

    'environments' => [

        'production' => [
            'embeddings-supervisor' => ['minProcesses' => 2, 'maxProcesses' => 10],
            'default-supervisor'    => ['minProcesses' => 1, 'maxProcesses' => 5],
            'exports-supervisor'    => ['processes'    => 2],
        ],

        'local' => [
            'embeddings-supervisor' => ['minProcesses' => 1, 'maxProcesses' => 3],
            'default-supervisor'    => ['minProcesses' => 1, 'maxProcesses' => 2],
            'exports-supervisor'    => ['processes'    => 1],
        ],

    ],

];
