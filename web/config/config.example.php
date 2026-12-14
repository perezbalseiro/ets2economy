<?php
// Copia este fichero a config.php y ajusta los valores. config.php no se sube al repositorio.
return [
    'db' => [
        'dsn' => 'mysql:host=127.0.0.1;dbname=ets2e;charset=utf8mb4',
        'user' => 'ets2e',
        'password' => 'cambia-esto',
        // TLS hacia MySQL con verificación del certificado (solo si el servidor de base de datos lo admite).
        'ssl' => false,
        'ssl_ca' => '',
    ],
    // Clave de la aplicación (mínimo 32 caracteres, p. ej. `openssl rand -hex 32`). Cifra los secretos de la
    // verificación en dos pasos y firma tokens. No la cambies una vez en uso: se perderían los 2FA activados.
    'app_key' => 'cambia-esto-por-64-caracteres-hexadecimales-aleatorios-0000000000',
    // Comprobar contraseñas nuevas contra filtraciones conocidas (Have I Been Pwned, k-anonimato).
    'pwned_check' => false,
    // Correo: 'mail' usa mail() del servidor; 'log' solo lo escribe en el registro de errores (desarrollo).
    'mail_mode' => 'log',
    'mail_from' => 'no-reply@ets2economy.perezbalseiro.com',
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
