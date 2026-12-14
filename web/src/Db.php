<?php
declare(strict_types=1);

namespace Ets2Economy;

final class Db
{
    public static function connect(array $cfg): \PDO
    {
        return new \PDO($cfg['dsn'], $cfg['user'], $cfg['password'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
