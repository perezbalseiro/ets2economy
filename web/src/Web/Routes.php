<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

/**
 * Rutas de la web, con la URL traducida a cada idioma (/es/ciudades y /en/cities).
 * 'sitemap' => true: página pública indexable que va al sitemap.
 */
final class Routes
{
    public const LANGS = ['es', 'en'];

    public const ALL = [
        'home'          => ['es' => '',                 'en' => '',                  'sitemap' => true],
        'map'           => ['es' => 'mapa',             'en' => 'map',               'sitemap' => true],
        'guide'         => ['es' => 'guia',             'en' => 'guide',             'sitemap' => true],
        'cities'        => ['es' => 'ciudades',         'en' => 'cities',            'sitemap' => true],
        'city'          => ['es' => 'ciudades/{slug}',  'en' => 'cities/{slug}'],
        'companies'     => ['es' => 'empresas',         'en' => 'companies',         'sitemap' => true],
        'company'       => ['es' => 'empresas/{slug}',  'en' => 'companies/{slug}'],
        'market'        => ['es' => 'mercado',          'en' => 'market',            'sitemap' => true],
        'vehicles'      => ['es' => 'vehiculos',        'en' => 'vehicles',          'sitemap' => true],
        'vehicle'       => ['es' => 'vehiculos/{slug}', 'en' => 'vehicles/{slug}'],
        'register'      => ['es' => 'registro',         'en' => 'sign-up'],
        'login'         => ['es' => 'entrar',           'en' => 'log-in'],
        'logout'        => ['es' => 'salir',            'en' => 'log-out'],
        'panel'         => ['es' => 'panel',            'en' => 'dashboard'],
        'panel.jobs'    => ['es' => 'panel/trabajos',   'en' => 'dashboard/jobs'],
        'panel.travel'  => ['es' => 'panel/viajar',     'en' => 'dashboard/travel'],
        'panel.fleet'   => ['es' => 'panel/flota',      'en' => 'dashboard/fleet'],
        'panel.vehicle' => ['es' => 'panel/flota/{slug}', 'en' => 'dashboard/fleet/{slug}'],
        'panel.licenses'=> ['es' => 'panel/autoescuela', 'en' => 'dashboard/driving-school'],
        'panel.ledger'  => ['es' => 'panel/cuentas',    'en' => 'dashboard/accounts'],
        'panel.client'  => ['es' => 'panel/cliente',    'en' => 'dashboard/client'],
        'panel.settings'=> ['es' => 'panel/ajustes',    'en' => 'dashboard/settings'],
    ];

    /** @return array{0:string, 1:array<string,string>}|null [nombre, parámetros] */
    public static function match(string $lang, string $path): ?array
    {
        $path = trim($path, '/');
        foreach (self::ALL as $name => $r) {
            $re = '#^' . preg_replace('#\\\\\{(\w+)\\\\\}#', '(?P<$1>[a-z0-9-]+)', preg_quote($r[$lang], '#')) . '$#';
            if (preg_match($re, $path, $m)) {
                return [$name, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }
        return null;
    }

    public static function path(string $name, string $lang, array $params = []): string
    {
        $p = self::ALL[$name][$lang] ?? throw new \InvalidArgumentException("Ruta {$name}");
        foreach ($params as $k => $v) {
            $p = str_replace('{' . $k . '}', rawurlencode((string) $v), $p);
        }
        return '/' . $lang . '/' . $p;
    }
}
