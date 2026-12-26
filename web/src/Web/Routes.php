<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

/**
 * Rutas de la web, con la URL traducida a cada idioma (/es/ciudades y /en/cities).
 * 'sitemap' => true: página pública indexable que va al sitemap.
 * 'cat': sección del mapa web (/es/mapa-web) donde aparece la página; su nombre visible es la clave
 *        de traducción sitemap.route.<ruta> y el de la sección sitemap.cat.<cat>. Toda ruta nueva debe
 *        llevar 'cat' (salvo acciones solo POST) y esas claves en es y en: los tests lo comprueban.
 */
final class Routes
{
    public const LANGS = ['es', 'en'];

    /** Orden de las secciones del mapa web. */
    public const CATEGORIES = ['explore', 'world', 'economy', 'vehicles', 'account', 'panel'];

    public const ALL = [
        'home'          => ['es' => '',                 'en' => '',                  'sitemap' => true, 'cat' => 'explore'],
        'map'           => ['es' => 'mapa',             'en' => 'map',               'sitemap' => true, 'cat' => 'explore'],
        'guide'         => ['es' => 'guia',             'en' => 'guide',             'sitemap' => true, 'cat' => 'explore'],
        'manual'        => ['es' => 'manual',           'en' => 'manual',            'sitemap' => true, 'cat' => 'explore'],
        'sitemap'       => ['es' => 'mapa-web',         'en' => 'site-map',          'sitemap' => true, 'cat' => 'explore'],
        'cities'        => ['es' => 'ciudades',         'en' => 'cities',            'sitemap' => true, 'cat' => 'world'],
        'city'          => ['es' => 'ciudades/{slug}',  'en' => 'cities/{slug}', 'cat' => 'world'],
        'companies'     => ['es' => 'empresas',         'en' => 'companies',         'sitemap' => true, 'cat' => 'economy'],
        'company'       => ['es' => 'empresas/{slug}',  'en' => 'companies/{slug}', 'cat' => 'economy'],
        'market'        => ['es' => 'mercado',          'en' => 'market',            'sitemap' => true, 'cat' => 'economy'],
        // Antes que 'listing', que también casa con mercado/algo
        'market.brand'  => ['es' => 'mercado/marcas/{slug}', 'en' => 'market/brands/{slug}', 'cat' => 'economy'],
        'market.dealer' => ['es' => 'mercado/concesionarios/{slug}', 'en' => 'market/dealers/{slug}', 'cat' => 'economy'],
        'market.used'   => ['es' => 'mercado/segunda-mano', 'en' => 'market/second-hand', 'sitemap' => true, 'cat' => 'economy'],
        'market.shop'   => ['es' => 'mercado/segunda-mano/{slug}', 'en' => 'market/second-hand/{slug}', 'cat' => 'economy'],
        'market.players' => ['es' => 'mercado/jugadores', 'en' => 'market/players', 'sitemap' => true, 'cat' => 'economy'],
        'market.garages' => ['es' => 'mercado/garajes', 'en' => 'market/garages', 'sitemap' => true, 'cat' => 'economy'],
        'listing'       => ['es' => 'mercado/{slug}',   'en' => 'market/{slug}', 'cat' => 'economy'],
        'lenders'       => ['es' => 'financieras',      'en' => 'leasing-companies', 'sitemap' => true, 'cat' => 'economy'],
        'lender'        => ['es' => 'financieras/{slug}', 'en' => 'leasing-companies/{slug}', 'cat' => 'economy'],
        'vehicles'      => ['es' => 'vehiculos',        'en' => 'vehicles',          'sitemap' => true, 'cat' => 'vehicles'],
        'vehicle'       => ['es' => 'vehiculos/{slug}', 'en' => 'vehicles/{slug}', 'cat' => 'vehicles'],
        'register'      => ['es' => 'registro',         'en' => 'sign-up', 'cat' => 'account'],
        'login'         => ['es' => 'entrar',           'en' => 'log-in', 'cat' => 'account'],
        'password.forgot' => ['es' => 'entrar/recuperar', 'en' => 'log-in/recover', 'cat' => 'account'],
        'password.reset'  => ['es' => 'entrar/recuperar/{slug}', 'en' => 'log-in/recover/{slug}', 'cat' => 'account'],
        'email.verify'  => ['es' => 'cuenta/verificar/{slug}', 'en' => 'account/verify/{slug}', 'cat' => 'account'],
        'logout'        => ['es' => 'salir',            'en' => 'log-out'],
        'panel'         => ['es' => 'panel',            'en' => 'dashboard', 'cat' => 'panel'],
        // Mismo orden que PANEL_MENU: el mapa web lista las páginas en el orden de esta tabla
        'panel.ledger'  => ['es' => 'panel/economia',   'en' => 'dashboard/economy', 'cat' => 'panel'],
        'panel.bank'    => ['es' => 'panel/banco',      'en' => 'dashboard/bank', 'cat' => 'panel'],
        'panel.loan'    => ['es' => 'panel/banco/{slug}', 'en' => 'dashboard/bank/{slug}', 'cat' => 'panel'],
        'panel.fleet'   => ['es' => 'panel/flota',      'en' => 'dashboard/fleet', 'cat' => 'panel'],
        'panel.vehicle' => ['es' => 'panel/flota/{slug}', 'en' => 'dashboard/fleet/{slug}', 'cat' => 'panel'],
        'panel.leasing' => ['es' => 'panel/alquilar',   'en' => 'dashboard/rent', 'cat' => 'panel'],
        'panel.store'   => ['es' => 'panel/tienda',     'en' => 'dashboard/store', 'cat' => 'panel'],
        'panel.store.vehicle' => ['es' => 'panel/tienda/{slug}', 'en' => 'dashboard/store/{slug}', 'cat' => 'panel'],
        'panel.garages' => ['es' => 'panel/garajes',    'en' => 'dashboard/garages', 'cat' => 'panel'],
        'panel.workshop'=> ['es' => 'panel/taller',     'en' => 'dashboard/workshop', 'cat' => 'panel'],
        'panel.insurance' => ['es' => 'panel/seguros', 'en' => 'dashboard/insurance', 'cat' => 'panel'],
        'panel.licenses'=> ['es' => 'panel/autoescuela', 'en' => 'dashboard/driving-school', 'cat' => 'panel'],
        'panel.jobs'    => ['es' => 'panel/trabajos',   'en' => 'dashboard/jobs', 'cat' => 'panel'],
        'panel.trips'   => ['es' => 'panel/viajes',     'en' => 'dashboard/trips', 'cat' => 'panel'],
        'panel.trip'    => ['es' => 'panel/viajes/{slug}', 'en' => 'dashboard/trips/{slug}', 'cat' => 'panel'],
        'panel.travel'  => ['es' => 'panel/viajar',     'en' => 'dashboard/travel', 'cat' => 'panel'],
        // Configuración: Perfil, Seguridad, API - Tracker y DLC
        'panel.settings'=> ['es' => 'panel/configuracion', 'en' => 'dashboard/settings', 'cat' => 'panel'],
        'panel.security'=> ['es' => 'panel/configuracion/seguridad', 'en' => 'dashboard/settings/security', 'cat' => 'panel'],
        'panel.client'  => ['es' => 'panel/configuracion/api-tracker', 'en' => 'dashboard/settings/api-tracker', 'cat' => 'panel'],
        'panel.dlc'     => ['es' => 'panel/configuracion/dlc', 'en' => 'dashboard/settings/dlc', 'cat' => 'panel'],
    ];

    /** Direcciones antiguas que redirigen (301) a la ruta actual. */
    public const MOVED = [
        'es' => ['panel/cuentas' => 'panel.ledger', 'panel/ajustes' => 'panel.settings', 'panel/seguridad' => 'panel.security', 'panel/cliente' => 'panel.client', 'panel/dlc' => 'panel.dlc'],
        'en' => ['dashboard/accounts' => 'panel.ledger', 'dashboard/security' => 'panel.security', 'dashboard/client' => 'panel.client', 'dashboard/dlc' => 'panel.dlc'],
    ];

    /** Pestañas de la página de configuración, en orden. */
    public const SETTINGS_TABS = ['panel.settings', 'panel.security', 'panel.client', 'panel.dlc'];

    /** Menú del panel (lateral y desplegable del perfil), en orden: ruta => rutas que la marcan como activa. */
    public const PANEL_MENU = [
        'panel'          => ['panel'],
        'panel.ledger'   => ['panel.ledger'],
        'panel.bank'     => ['panel.bank', 'panel.loan'],
        'panel.fleet'    => ['panel.fleet', 'panel.vehicle', 'panel.leasing'],
        'market'         => ['market', 'market.brand', 'market.dealer', 'market.used', 'market.shop', 'market.players', 'market.garages', 'listing', 'vehicles', 'vehicle', 'lenders', 'lender'],
        'panel.store'    => ['panel.store', 'panel.store.vehicle'],
        'panel.garages'  => ['panel.garages'],
        'panel.workshop' => ['panel.workshop'],
        'panel.insurance' => ['panel.insurance'],
        'panel.licenses' => ['panel.licenses'],
        'panel.jobs'     => ['panel.jobs'],
        'panel.trips'    => ['panel.trips', 'panel.trip'],
        'panel.travel'   => ['panel.travel'],
        'companies'      => ['companies', 'company'],
        'panel.settings' => self::SETTINGS_TABS,
    ];

    /** Secciones del mapa web cuyas páginas llevan el menú lateral si el jugador ha entrado. Lo pone layout.php, no cada página. */
    public const WITH_SIDE_MENU = ['world', 'economy', 'vehicles', 'panel'];

    public static function hasSideMenu(string $route): bool
    {
        return in_array(self::ALL[$route]['cat'] ?? null, self::WITH_SIDE_MENU, true);
    }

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
