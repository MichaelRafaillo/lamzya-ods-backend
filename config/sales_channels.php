<?php

declare(strict_types=1);

return [
    'currency' => env('SALES_CHANNELS_CURRENCY', 'EGP'),
    'storefront_url' => env('STOREFRONT_URL', env('APP_URL')),
    'oauth_redirect_base' => env('SALES_CHANNELS_OAUTH_REDIRECT_BASE', env('APP_URL')),
    'meta' => [
        'graph_version' => env('META_GRAPH_VERSION', 'v21.0'),
        'scopes' => [
            'pages_show_list',
            'pages_read_engagement',
            'business_management',
            'catalog_management',
            'ads_management',
            'ads_read',
        ],
    ],
    'google' => [
        'content_language' => env('GOOGLE_CONTENT_LANGUAGE', 'en'),
        'target_country' => env('GOOGLE_TARGET_COUNTRY', 'EG'),
        'scopes' => [
            'openid',
            'email',
            'profile',
            'https://www.googleapis.com/auth/content',
        ],
    ],
    'tiktok' => [
        'api_version' => env('TIKTOK_API_VERSION', 'v1.3'),
    ],
];
