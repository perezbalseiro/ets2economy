<?php
declare(strict_types=1);

// Autocarga PSR-4 mínima para no depender de Composer en el hosting.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Ets2Economy\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
