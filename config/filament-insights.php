<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Excluded Models
    |--------------------------------------------------------------------------
    |
    | Eloquent model classes or wildcard patterns (e.g. "App\Models\Kafka*",
    | "*Staging", "*Setting") that should be unlisted from StandaloneInsightsPage
    | auto-discovery and blocked from dashboard widget queries.
    |
    | Tip: Run `php artisan insights:exclude-models` to interactively pick
    | models to exclude and update this file automatically.
    |
    */
    'excluded_models' => [
        // \App\Models\KafkaLivePersonnel::class,
        // 'App\\Models\\Kafka*',
    ],
];
