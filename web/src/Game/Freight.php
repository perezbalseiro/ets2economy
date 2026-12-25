<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

/** Cargas, remolques y empresas de ETS2 (data/freight.php). Las ciudades van con el código del juego. */
final class Freight
{
    private static ?array $data = null;

    private static function data(): array
    {
        return self::$data ??= require __DIR__ . '/data/freight.php';
    }

    /** @return list<string> empresas de una ciudad; vacía si no se conocen */
    public static function companies(string $city): array
    {
        $list = self::data()['cities'][$city] ?? '';
        return $list === '' ? [] : explode(' ', $list);
    }

    /** Nombre visible de la empresa, o null si no se conoce (las de los DLC). */
    public static function companyName(string $company): ?string
    {
        return (self::data()['companies'][$company][0] ?? '') ?: null;
    }

    /** @return list<string> cargas que salen de la empresa */
    public static function sends(string $company): array
    {
        return self::cargoList($company, 1);
    }

    /** @return list<string> cargas que recibe la empresa */
    public static function receives(string $company): array
    {
        return self::cargoList($company, 2);
    }

    private static function cargoList(string $company, int $field): array
    {
        $list = self::data()['companies'][$company][$field] ?? '';
        return $list === '' ? [] : explode(' ', $list);
    }

    /** @return ?array{units:int, trailers:list<array{0:string, 1:string}>} [variante, definición] */
    public static function cargo(string $code): ?array
    {
        $c = self::data()['cargos'][$code] ?? null;
        return $c === null ? null : ['units' => $c[0], 'trailers' => $c[1]];
    }

    /** @return list<string> */
    public static function cargos(): array
    {
        return array_keys(self::data()['cargos']);
    }
}
