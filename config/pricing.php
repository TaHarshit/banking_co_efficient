<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Pricing Phase
    |--------------------------------------------------------------------------
    | Supported values: 'launch', 'post_launch'
    */
    'phase' => env('PRICING_PHASE', 'post_launch'),

    'launch_start_date' => env('LAUNCH_START_DATE'),
    'launch_end_date' => env('LAUNCH_END_DATE'),
    'launch_duration_days' => (int) env('LAUNCH_DURATION_DAYS', 21),

    'currency' => env('PRICING_CURRENCY', 'CHF'),

    /*
    |--------------------------------------------------------------------------
    | Low-Quota Alert Ratio (minimum 1)
    |--------------------------------------------------------------------------
    | Launch (10/50) -> 1/5
    | Trial (3/20)   -> 1/2
    | Monthly (8/42) -> 1/4
    | Yearly (100/500) -> 10/50
    */
    'alert_ratio' => (float) env('PRICING_ALERT_RATIO', 0.10),

    /*
    |--------------------------------------------------------------------------
    | Launch Period
    |--------------------------------------------------------------------------
    | During 'launch' phase there are NO limitations (unlimited analyses,
    | AI questions, and PDF exports for all users without requiring a plan).
    | After launch ('post_launch'), users need Free Trial, Pro, or Business.
    */
    'launch_quotas' => [
        'analyses' => null,
        'questions' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Launch Overflow & AI Cost Protection (Backup System)
    |--------------------------------------------------------------------------
    | Stays inactive when enabled = false (unless auto-trigger threshold is hit).
    | Paid Pro and Business users always bypass these free Launch caps.
    */
    'launch_safeguard' => [
        'enabled' => (bool) env('LAUNCH_SAFEGUARD_ENABLED', false),
        'auto_trigger_daily_analyses' => (int) env('LAUNCH_AUTO_TRIGGER_DAILY_ANALYSES', 500),
        'per_user_daily_analyses' => (int) env('LAUNCH_DAILY_ANALYSES_LIMIT', 5),
        'per_user_total_analyses' => (int) env('LAUNCH_TOTAL_ANALYSES_LIMIT', 20),
        'per_user_daily_questions' => (int) env('LAUNCH_DAILY_QUESTIONS_LIMIT', 25),
        'per_user_total_questions' => (int) env('LAUNCH_TOTAL_QUESTIONS_LIMIT', 100),
        'global_daily_analyses' => (int) env('LAUNCH_GLOBAL_DAILY_ANALYSES_LIMIT', 500),
        'global_daily_questions' => (int) env('LAUNCH_GLOBAL_DAILY_QUESTIONS_LIMIT', 2500),
        'rate_limit_per_minute' => (int) env('LAUNCH_AI_RATE_LIMIT_PER_MIN', 10),
    ],

    'trial_quotas' => [
        'analyses' => 3,
        'questions' => 20,
    ],

    'recharge_pack' => [
        'analyses' => 10,
        'questions' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Store Product IDs (exact store identifiers)
    |--------------------------------------------------------------------------
    */
    'product_ids' => [
        'monthly' => env('IAP_PRODUCT_MONTHLY', 'com.negomaster.monthly'),
        'yearly' => env('IAP_PRODUCT_YEARLY', 'com.negomaster.yearly'),
        'recharge' => env('IAP_PRODUCT_RECHARGE', 'com.negomaster.singleanaysis'),
    ],
];

