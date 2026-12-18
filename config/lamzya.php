<?php

declare(strict_types=1);

return [
    'storefront_url' => rtrim((string) env('STOREFRONT_URL', env('APP_URL', 'http://localhost:3000')), '/'),

    'abandoned_checkout' => [
        'recovery_mail_enabled' => (bool) env('ABANDONED_CHECKOUT_RECOVERY_MAIL', false),
    ],
];
