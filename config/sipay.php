<?php

return [
    'admin_initial_password' => trim((string) env('SIPAY_ADMIN_INITIAL_PASSWORD', '')) ?: 'abdira',
    'erapor' => [
        'url' => env('ERAPOR_API_URL', 'https://km.smkan.sch.id/api/v1'),
        'api_key' => env('ERAPOR_API_KEY', ''),
        'timeout' => (int) env('ERAPOR_TIMEOUT', 20),
        'retry_times' => (int) env('ERAPOR_RETRY_TIMES', 3),
        'retry_sleep_ms' => (int) env('ERAPOR_RETRY_SLEEP_MS', 500),
    ],
    'backup' => [
        'mysql_binary_dir' => env('MYSQL_BINARY_DIR', ''),
        'path' => storage_path('app/private/backups'),
    ],
    'defaults' => [
        'spp_due_day' => 10,
        'auto_deduct_saldo' => false,
        'allow_partial_payment' => true,
        'kuitansi_format' => 'KWT/{TAHUN}/{BULAN}/{URUT}',
        'kuitansi_paper' => 'A5_LANDSCAPE',
    ],
];
