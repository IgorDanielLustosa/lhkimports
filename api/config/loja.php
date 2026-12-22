<?php

return [
    // "mercadopago" ou, somente fora de produção, "simulado".
    'gateway' => env('PAYMENT_GATEWAY'),

    'mercadopago' => [
        'token' => env('MERCADOPAGO_ACCESS_TOKEN', ''),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET', ''),
    ],
];
