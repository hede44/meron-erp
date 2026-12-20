<?php

return [
    'currency' => [
        'code' => 'IQD',
        'symbol_ckb' => 'د.ع',
        'symbol_ar' => 'د.ع',
        'symbol_en' => 'IQD',
        'decimals' => 0,
    ],

    'exchange_rates' => [
        'provider' => 'dinarlive',
        'endpoint' => env('DINARLIVE_ENDPOINT', 'https://dinarlive.com/api/v2/get-price'),
        'currency_id' => 5, // USD in DinarLive API
        'default_location' => env('DINARLIVE_LOCATION', 'erbil'),
        'allowed_locations' => ['erbil', 'sulaymaniah', 'duhok', 'baghdad', 'kirkuk'],
        'quoted_amount' => 100,
        'cache_ttl_minutes' => (int) env('EXCHANGE_RATE_CACHE_MINUTES', 60),
        'stale_after_hours' => (int) env('EXCHANGE_RATE_STALE_HOURS', 24),
        'max_age_hours_for_transactions' => (int) env('EXCHANGE_RATE_MAX_AGE_HOURS', 72),
        'refresh_cooldown_seconds' => (int) env('EXCHANGE_RATE_REFRESH_COOLDOWN', 60),
        'http_timeout_seconds' => 8,
        'http_retries' => 2,
    ],

    'locales' => [
        'ckb' => [
            'name' => 'کوردی',
            'direction' => 'rtl',
        ],
        'en' => [
            'name' => 'English',
            'direction' => 'ltr',
        ],
        'ar' => [
            'name' => 'العربية',
            'direction' => 'rtl',
        ],
    ],

    'rtl_locales' => ['ckb', 'ar'],

    'date_format' => 'd-m-Y',
    'datetime_format' => 'd-m-Y H:i',

    'numeral_system' => 'western',
];
