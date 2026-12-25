<?php
declare(strict_types=1);

// Genera config/config.php a partir de variables de entorno (lo usa el despliegue con los secretos de GitHub).
// Uso: DB_HOST=... DB_NAME=... DB_USER=... DB_PASSWORD=... MIGRATE_TOKEN=... php bin/make-config.php

$need = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'MIGRATE_TOKEN', 'APP_KEY'];
$env = [];
foreach ($need as $k) {
    $v = getenv($k);
    if ($v === false || $v === '') {
        fwrite(STDERR, "Falta la variable {$k}\n");
        exit(1);
    }
    $env[$k] = $v;
}
foreach (['MIGRATE_TOKEN', 'APP_KEY'] as $k) {
    if (strlen($env[$k]) < 32) {
        fwrite(STDERR, "{$k} debe tener al menos 32 caracteres\n");
        exit(1);
    }
}
if (hash_equals($env['MIGRATE_TOKEN'], $env['APP_KEY'])) {
    fwrite(STDERR, "APP_KEY y MIGRATE_TOKEN deben ser distintos\n");
    exit(1);
}
$config = [
    'db' => [
        'dsn' => 'mysql:host=' . $env['DB_HOST'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
        'user' => $env['DB_USER'],
        'password' => $env['DB_PASSWORD'],
        // TLS hacia MySQL: el MySQL compartido de OVH solo es accesible desde la red interna del hosting.
        'ssl' => getenv('DB_SSL') === '1',
        'ssl_ca' => getenv('DB_SSL_CA') ?: '',
    ],
    'app_key' => $env['APP_KEY'],
    'pwned_check' => (getenv('PWNED_CHECK') ?: '1') === '1',
    'mail_mode' => getenv('MAIL_MODE') ?: 'mail',
    'mail_from' => getenv('MAIL_FROM') ?: 'no-reply@ets2economy.perezbalseiro.com',
    'starting_cash_cents' => 500000,
    'exam_km' => [80, 250],
    'max_save_bytes' => 16 * 1024 * 1024,
    'migrate_token' => $env['MIGRATE_TOKEN'],
    'base_url' => getenv('BASE_URL') ?: 'https://ets2economy.perezbalseiro.com',
    // Alpha abierta: mientras no exista el cliente de escritorio se pueden simular entregas desde la web.
    'alpha_simulation' => (getenv('ALPHA_SIMULATION') ?: '1') === '1',
];
$file = __DIR__ . '/../config/config.php';
file_put_contents($file, "<?php\n// Generado por el despliegue. No editar a mano.\nreturn " . var_export($config, true) . ";\n");
chmod($file, 0600);
echo "config.php generado\n";
