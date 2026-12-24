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

