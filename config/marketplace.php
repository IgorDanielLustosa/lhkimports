<?php

return [
    // Comissão padrão de novas lojas, em pontos-base (1000 = 10%).
    'commission_bps' => (int) env('MARKETPLACE_COMMISSION_BPS', 1000),

    // "mercadopago" ou, somente fora de produção, "simulado".
    'gateway' => env('PAYMENT_GATEWAY'),

    'mercadopago' => [
        'token' => env('MERCADOPAGO_ACCESS_TOKEN', ''),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET', ''),
    ],
];
