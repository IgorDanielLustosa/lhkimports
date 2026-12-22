<?php

return [
    // Chave das assinaturas, fora do banco. Sem ela, usa uma derivada da APP_KEY.
    'key' => env('AUDIT_KEY', ''),
    // Chaves antigas, separadas por vírgula, para conferir registros anteriores a uma troca.
    'previous_keys' => array_filter(explode(',', (string) env('AUDIT_PREVIOUS_KEYS', ''))),
    // Último selo conhecido, guardado fora do banco: acusa a retirada dos registros mais recentes.
    'anchor' => env('AUDIT_ANCHOR', storage_path('app/private/auditoria/ancora.json')),
    // Envia ao Master, uma vez por dia, a impressão digital da corrente.
    'email' => env('AUDIT_EMAIL', true),
    // Disco externo (config/filesystems.php) para a cópia diária dos eventos. Vazio desliga.
    'external_disk' => env('AUDIT_EXTERNAL_DISK', ''),
];
