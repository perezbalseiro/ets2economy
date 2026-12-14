<?php
// Copia este fichero a config.php y ajusta los valores. config.php no se sube al repositorio.
return [
    'db' => [
        'dsn' => 'mysql:host=127.0.0.1;dbname=ets2e;charset=utf8mb4',
        'user' => 'ets2e',
        'password' => 'cambia-esto',
    ],
    // Dinero inicial del jugador en céntimos (1.500 €).
    'starting_cash_cents' => 400000,
    'exam_km' => [80, 250],
    // Tamaño máximo de un game.sii subido por el cliente.
    'max_save_bytes' => 16 * 1024 * 1024,
    // URL pública sin barra final (canonical, hreflang, sitemap).
    'base_url' => 'http://127.0.0.1:8080',
    // Alpha sin cliente de escritorio: permite simular la entrega de un trabajo desde la web.
    'alpha_simulation' => true,
    // Token para POST /api/v1/admin/migrate (mínimo 32 caracteres). Vacío = desactivado.
    'migrate_token' => '',
];
