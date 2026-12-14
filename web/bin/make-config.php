<?php
declare(strict_types=1);

// Genera config/config.php a partir de variables de entorno (lo usa el despliegue con los secretos de GitHub).
// Uso: DB_HOST=... DB_NAME=... DB_USER=... DB_PASSWORD=... MIGRATE_TOKEN=... php bin/make-config.php

$need = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'MIGRATE_TOKEN'];
$env = [];
foreach ($need as $k) {
    $v = getenv($k);
    if ($v === false || $v === '') {
        fwrite(STDERR, "Falta la variable {$k}\n");
        exit(1);
    }
    $env[$k] = $v;
}
if (strlen($env['MIGRATE_TOKEN']) < 32) {
    fwrite(STDERR, "MIGRATE_TOKEN debe tener al menos 32 caracteres\n");
    exit(1);
}
$config = [
    'db' => [
        'dsn' => 'mysql:host=' . $env['DB_HOST'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
        'user' => $env['DB_USER'],
        'password' => $env['DB_PASSWORD'],
    ],
    'starting_cash_cents' => 400000,
    'exam_km' => [80, 250],
    'max_save_bytes' => 16 * 1024 * 1024,
    'migrate_token' => $env['MIGRATE_TOKEN'],
    'base_url' => getenv('BASE_URL') ?: 'https://ets2economy.perezbalseiro.com',
    // Alpha abierta: mientras no exista el cliente de escritorio se pueden simular entregas desde la web.
    'alpha_simulation' => (getenv('ALPHA_SIMULATION') ?: '1') === '1',
];
file_put_contents(__DIR__ . '/../config/config.php', "<?php\n// Generado por el despliegue. No editar a mano.\nreturn " . var_export($config, true) . ";\n");
echo "config.php generado\n";
