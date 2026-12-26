<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

use Ets2Economy\Domain\Banks;
use Ets2Economy\Domain\Economy;

/**
 * Renderiza plantillas PHP dentro del layout. Las plantillas usan $this->e(), $this->t(), $this->url()...
 * Cada página fija su SEO con $meta: title, description, robots, jsonld, alternates (por idioma), canonical.
 */
final class View
{
    public array $meta = [];

    public function __construct(
        public readonly I18n $i18n,
        public readonly string $baseUrl,
        public readonly string $route,
        public readonly array $routeParams,
        public readonly ?array $player,
        public readonly array $flash = [],
        public readonly array $old = [],
        /** Parámetros de ruta por idioma si cambian (p. ej. slug traducido). */
        public readonly array $altParams = [],
    ) {
    }

    public function render(string $template, array $vars = []): string
    {
        $content = $this->include('pages/' . $template, $vars);
        return $this->include('layout', ['content' => $content]);
    }

    public function include(string $template, array $vars = []): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require __DIR__ . '/../../templates/' . $template . '.php';
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    public function e(mixed $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function t(string $key, array $params = []): string
    {
        return $this->i18n->t($key, $params);
    }

    /** Traducción escapada (lo normal en plantillas). */
    public function te(string $key, array $params = []): string
    {
        return $this->e($this->i18n->t($key, $params));
    }

    public function url(string $route, array $params = [], ?string $lang = null): string
    {
        return Routes::path($route, $lang ?? $this->i18n->lang, $params);
    }

    /** Fichero de public/assets con su versión: al cambiarlo cambia la dirección y el navegador no usa el que tenía guardado un año. */
    public function asset(string $file): string
    {
        return "/assets/{$file}?v=" . filemtime(dirname(__DIR__, 2) . "/public/assets/{$file}");
    }

    public function abs(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }

    /** Nombre localizado de una fila con name / name_en (o prefijo dado). */
    /** Foto o logo del jugador, o la inicial de su nombre si no tiene. */
    /** Iconos de línea de toda la web (24 x 24, heredan el color del texto). Los del menú se llaman como su ruta. */
    public const ICONS = [
        'panel' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'panel.jobs' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/>',
        'panel.trips' => '<circle cx="5" cy="19" r="2"/><circle cx="19" cy="5" r="2"/><path d="M7 19h8a3.5 3.5 0 0 0 0-7H9a3.5 3.5 0 0 1 0-7h8"/>',
        'panel.travel' => '<path d="M12 21s-6-5.3-6-10a6 6 0 0 1 12 0c0 4.7-6 10-6 10z"/><circle cx="12" cy="11" r="2.2"/>',
        'panel.fleet' => '<path d="M2 6h11v10H2zM13 9h4l4 4v3h-8z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'panel.store' => '<path d="M5 8h14l1 13H4z"/><path d="M8.5 10.5V7a3.5 3.5 0 0 1 7 0v3.5"/>',
        'panel.garages' => '<path d="M3 21V9l9-5 9 5v12"/><path d="M7 21v-8h10v8M7 17h10"/>',
        'panel.workshop' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5l-6 6a1.9 1.9 0 0 0 2.7 2.7l6-6a4 4 0 0 0 5-5.4l-2.6 2.6-2.3-.6-.6-2.3z"/>',
        'panel.insurance' => '<path d="M12 3l8 3v5c0 5-3.4 8.6-8 10-4.6-1.4-8-5-8-10V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
        'panel.licenses' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="11" r="2"/><path d="M5.5 16c.7-1.6 1.8-2.3 3-2.3s2.3.7 3 2.3M14 10h4M14 13h3"/>',
        'panel.ledger' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'panel.bank' => '<path d="M3 9l9-5 9 5v1H3zM5 10v8M10 10v8M14 10v8M19 10v8M3 20h18"/>',
        'market' => '<path d="M4 10v10h16V10M3 10l2-6h14l2 6a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z"/><path d="M10 20v-5h4v5"/>',
        'panel.company' => '<path d="M4 21V4h10v17M14 9h6v12M2 21h20"/><path d="M8 8h2M8 12h2M8 16h2M17 13h.01M17 17h.01"/>',
        // Iconos sueltos para botones, pestañas y títulos de bloque
        'wallet' => '<path d="M19 7V5a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V6"/><path d="M21 12h-4a2 2 0 0 0 0 4h4"/>',
        'truck' => '<path d="M2 6h11v10H2zM13 9h4l4 4v3h-8z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'trailer' => '<path d="M2 5h17v10H2zM19 15h3M6 5v10M10.5 5v10M15 5v10"/><circle cx="7" cy="18" r="2"/><circle cx="12" cy="18" r="2"/>',
        'bus' => '<rect x="3" y="5" width="18" height="12" rx="2"/><path d="M3 11h18M9 5v6M15 5v6"/><circle cx="7.5" cy="18" r="2"/><circle cx="16.5" cy="18" r="2"/>',
        'crane' => '<path d="M4 21V6l14-3v3L4 9M18 6v5"/><path d="M18 11a2 2 0 1 1-2 2M2 21h10M8 21v-9H4"/>',
        'new' => '<path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2zM19 16v5M16.5 18.5h5"/>',
        'used' => '<path d="M4 12a8 8 0 0 1 14-5.3L20 9M20 4v5h-5M20 12a8 8 0 0 1-14 5.3L4 15M4 20v-5h5"/>',
        'tag' => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="8" cy="8" r="1.5"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4.5 4-7 8-7s7.2 2.5 8 7"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-4 3.2-6 6.5-6s5.9 2 6.5 6M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.5c2 .8 3.2 2.7 3.5 5.5"/>',
        'world' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3.5 6 3.5 9s-.5 6-3.5 9c-3-3-3.5-6-3.5-9S9 6 12 3z"/>',
        'pin' => '<path d="M12 21s-6-5.3-6-10a6 6 0 0 1 12 0c0 4.7-6 10-6 10z"/><circle cx="12" cy="11" r="2.2"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
        'transfer' => '<path d="M4 8h15l-4-4M20 16H5l4 4"/>',
        'deposit' => '<path d="M12 3v11M7.5 9.5L12 14l4.5-4.5M4 16v4h16v-4"/>',
        'withdraw' => '<path d="M12 14V3M7.5 7.5L12 3l4.5 4.5M4 16v4h16v-4"/>',
        'card' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>',
        'coins' => '<ellipse cx="9" cy="6.5" rx="6" ry="3"/><path d="M3 6.5v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5"/><path d="M9 14.5V17c0 1.7 2.7 3 6 3s6-1.3 6-3v-5c0-1.5-2.5-2.8-6-3"/>',
        'percent' => '<path d="M19 5L5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
        'trend' => '<path d="M3 17l6-6 4 4 8-8M15 7h6v6"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
        'document' => '<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 13h6M9 17h6"/>',
        'calculator' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 7h7M8.5 12h.01M12 12h.01M15.5 12h.01M8.5 16h.01M12 16h.01M15.5 16h.01"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5M4 20h16"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'check' => '<path d="M4 12.5l5 5L20 6.5"/>',
        'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'alert' => '<path d="M12 4l9.5 16h-19zM12 10v4M12 17h.01"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'unlock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 7.5-2"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3"/>',
        'plug' => '<path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0zM12 17v4"/>',
        'puzzle' => '<path d="M4 8h4a2.5 2.5 0 1 1 5 0h4v4a2.5 2.5 0 1 1 0 5v4H4z"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l5 5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
        'star' => '<path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.1 5.9-.8z"/>',
        'fuel' => '<path d="M4 21V4h10v17M3 21h12M7 8h4M14 11h2.5a1.5 1.5 0 0 1 1.5 1.5V16a1.5 1.5 0 0 0 3 0V8l-3-3"/>',
        'handshake' => '<path d="M2 7l4-2 6 2 6-2 4 2v8l-3 1-6 4-7-5-4-1z"/><path d="M12 7l-3 4c1.5 1.5 3 1 4-.5l5 5"/>',
        'panel.settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'guide' => '<path d="M4 4.5A1.5 1.5 0 0 1 5.5 3H20v15H5.5A1.5 1.5 0 0 0 4 19.5z"/><path d="M4 19.5A1.5 1.5 0 0 0 5.5 21H20v-3M8 7h8M8 11h6"/>',
        'logout' => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H3"/>',
    ];

    /** Nombre de una entrada de Routes::PANEL_MENU. */
    public function menuLabel(string $route): string
    {
        return $this->te(match (true) {
            $route === 'panel' => 'panel.home',
            str_starts_with($route, 'panel.') => $route,
            default => 'nav.' . $route,
        });
    }

    public function icon(string $name): string
    {
        $paths = self::ICONS[$name] ?? '';
        return '<svg class="icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
    }

    /** Foto de un modelo del catálogo (public/assets/vehicles/<slug>.webp) o, si aún no la hay, su hueco. */
    public function vehiclePhoto(?string $slug, string $name, bool $lazy = true): string
    {
        $file = $slug !== null && preg_match('/^[a-z0-9-]+$/', $slug) ? "vehicles/{$slug}.webp" : null;
        if ($file === null || !is_file(dirname(__DIR__, 2) . "/public/assets/{$file}")) {
            return '<span class="vphoto vphoto--none">' . $this->icon('panel.fleet') . '<span class="small">' . $this->te('catalog.photo_soon') . '</span></span>';
        }
        return '<span class="vphoto"><img src="' . $this->asset($file) . '" alt="' . $this->e($name) . '"' . ($lazy ? ' loading="lazy"' : '') . ' width="960" height="540"></span>';
    }

    public function avatar(array $user, string $class = 'avatar'): string
    {
        if (!empty($user['avatar']) && preg_match('/^[a-f0-9]{24}\.png$/', $user['avatar'])) {
            return '<img class="' . $class . '" src="/uploads/avatars/' . $user['avatar'] . '" alt="" width="64" height="64">';
        }
        return '<span class="' . $class . '" aria-hidden="true">' . $this->e(mb_strtoupper(mb_substr((string) $user['display_name'], 0, 1))) . '</span>';
    }

    public function name(array $row, string $prefix = 'name'): string
    {
        return $this->i18n->lang === 'en' && !empty($row[$prefix . '_en']) ? $row[$prefix . '_en'] : (string) $row[$prefix];
    }

    /** Ciudad de un viaje de ETS2 (from o to); si la web no la conoce, su código en el juego. */
    public function tripCity(array $trip, string $end): string
    {
        return $trip[$end . '_name'] ? $this->name($trip, $end . '_name') : ucfirst(str_replace('_', ' ', $trip[$end . '_city']));
    }

    /** Lo que ha durado un viaje; null si sigue en curso o no se sabe cuándo empezó. */
    public function tripDuration(array $trip): ?string
    {
        return $trip['finished_game_min'] === null || (int) $trip['started_game_min'] === 0 ? null
            : $this->i18n->duration((int) $trip['finished_game_min'] - (int) $trip['started_game_min']);
    }

    public function tripCargo(array $trip): string
    {
        return $trip['cargo_name'] ?: ucfirst(str_replace('_', ' ', $trip['cargo_id']));
    }

    /** Un aviso del registro de un viaje, en una frase. */
    public function tripEvent(string $type, array $d, ?int $charged = null): string
    {
        $text = static fn (string $k): string => is_scalar($d[$k] ?? null) ? mb_substr((string) $d[$k], 0, 200) : '';
        $num = static fn (string $k): float => is_numeric($d[$k] ?? null) ? (float) $d[$k] : 0.0;
        $offence = 'trips.fine.' . $text('fine.offence');
        return match ($type) {
            'fine' => $this->t($this->i18n->has($offence) ? $offence : 'trips.fine.generic') . ' · ' . $this->money($charged ?? Economy::fine($text('fine.offence'))),
            'tollgate' => $this->num($num('pay.amount')) . ' €',
            'ferry', 'train' => $text('source.name') . ' → ' . $text('target.name') . ' · ' . $this->num($num('pay.amount')) . ' €',
            'refuel' => $num('litres') > 0 ? $this->num($num('litres')) . ' l' : '',
            'cargo_damage' => $this->t('trips.damage_from_to', ['from' => $this->num($num('from') * 100, 1), 'to' => $this->num($num('to') * 100, 1)]),
            'truck_damage', 'trailer_damage' => implode(', ', array_map(
                fn (string $part, mixed $rise): string => $this->t('trips.part.' . $part) . ' +' . $this->num(is_numeric($rise) ? $rise * 100 : 0, 1) . ' %',
                array_keys((array) ($d['parts'] ?? [])), array_values((array) ($d['parts'] ?? []))
            )),
            'rest' => $this->i18n->duration((int) $num('minutes')),
            'tacho_infringement' => $text('text_' . $this->i18n->lang) ?: $text('code'),
            default => '',
        };
    }

    /** Un apunte del historial de un vehículo, en una frase. */
    public function vehicleLog(array $l): string
    {
        $parts = [];
        foreach ((array) ($l['data']['parts'] ?? []) as $part => $w) {
            $parts[] = $this->t('part.' . $part) . (is_numeric($w) ? ' ' . ($l['kind'] === 'damage' ? '+' : '−') . $this->num($w * 100, 1) . ' %' : '');
        }
        $offence = 'trips.fine.' . (is_string($l['data']['offence'] ?? null) ? $l['data']['offence'] : '');
        return match (true) {
            $parts !== [] => implode(', ', $parts),
            $l['kind'] === 'fine' => $this->t($this->i18n->has($offence) ? $offence : 'trips.fine.generic'),
            is_string($l['data']['name'] ?? null) => (is_string($l['data']['slot'] ?? null) ? $this->slotName($l['data']['slot']) . ': ' : '') . $l['data']['name'],
            default => '',
        };
    }

    /** Nombre de un hueco de pieza (engine, accessory/beacon, trailer_wheel/r_tire...). */
    public function slotName(string $slot): string
    {
        $key = 'slot.' . preg_replace('#^(accessory|wheel|trailer_wheel|paint_job)/#', '', $slot);
        $name = $this->i18n->has($key) ? $this->i18n->t($key) : ucfirst(str_replace('_', ' ', basename($slot)));
        return str_starts_with($slot, 'trailer_wheel/') ? $name . ' (' . $this->i18n->t('vehicle.trailer') . ')' : $name;
    }

    public function money(int|string $cents): string
    {
        return $this->i18n->money((int) $cents);
    }

    /** Importe corto para los ejes de un gráfico: 12.500, 25 mil, 1,5 M. */
    public function compact(int $cents): string
    {
        $v = $cents / 100;
        $dec = static fn (float $x): int => fmod(abs($x), 1.0) < 0.05 ? 0 : 1;
        return match (true) {
            abs($v) >= 1e6 => $this->num($v / 1e6, $dec($v / 1e6)) . ' M',
            abs($v) >= 1e4 => $this->num($v / 1e3, $dec($v / 1e3)) . ' ' . $this->t('bk.thousand'),
            default => $this->num($v),
        };
    }

    public function num(int|float|string $n, int $dec = 0): string
    {
        return $this->i18n->number((float) $n, $dec);
    }

    public function csrf(): string
    {
        return '<input type="hidden" name="_csrf" value="' . $this->e(Session::csrf()) . '">';
    }

    public function old(string $key, string $default = ''): string
    {
        return $this->e($this->old[$key] ?? $default);
    }

    public function active(string ...$routes): string
    {
        return in_array($this->route, $routes, true) ? ' aria-current="page"' : '';
    }

    public function jsonLd(array $data): string
    {
        return '<script type="application/ld+json">'
            . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
    }

    public function breadcrumbs(array $items): array
    {
        $list = [];
        foreach (array_values($items) as $i => [$name, $url]) {
            $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $this->abs($url)];
        }
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
    }

    /** Concepto de un apunte en el idioma de la página (la descripción guardada es para auditoría). */
    public function ledgerLabel(array $r): string
    {
        $route = ($r['from_name'] ?? null) ? $this->name($r, 'from_name') . ' → ' . $this->name($r, 'to_name') : '';
        return match (true) {
            $r['reference_type'] === 'job' => $this->t('ledger.job', ['id' => $r['reference_id'], 'route' => $route]),
            in_array($r['reference_type'], ['fuel', 'toll'], true) => $this->t('ledger.' . $r['reference_type'], ['id' => $r['reference_id'], 'route' => $route]),
            $r['reference_type'] === 'company_wage' => $this->t('ledger.company_wage', ['id' => $r['reference_id'], 'route' => $route]),
            $r['reference_type'] === 'intro_job' => $this->t('ledger.intro_job'),
            $r['reference_type'] === 'fine' => $this->t('ledger.fine'),
            $r['reference_type'] === 'trip' => $this->t('ledger.trip', ['mode' => mb_strtolower($this->t('travel.mode_' . $r['trip_mode'])), 'route' => $route]),
            $r['reference_type'] === 'license' && preg_match('/^Curso (\S+)$/', $r['description'], $m) === 1 => $this->t('ledger.license', ['code' => $m[1]]),
            $r['reference_type'] === 'license_exam' && preg_match('/^Tasa de examen (\S+)$/', $r['description'], $m) === 1 => $this->t('ledger.license_exam', ['code' => $m[1]]),
            $r['reference_type'] === 'license_refund' => $this->t('ledger.license_refund'),
            $r['description'] === 'Fondos iniciales' => $this->t('ledger.grant'),
            $r['reference_type'] === 'grant_topup' => $this->t('ledger.grant_topup'),
            str_starts_with((string) $r['reference_type'], 'insurance_') && preg_match('/^Seguro (\w+)(?: · (.+))?$/u', $r['description'], $m) === 1
                => $this->t('ledger.' . $r['reference_type'], ['product' => mb_strtolower($this->t('ins.product.' . $m[1]))]) . (isset($m[2]) ? ' · ' . $m[2] : ''),
            preg_match('/^(vehicle|garage|company)_/', (string) $r['reference_type']) === 1 && $this->i18n->has('ledger.' . $r['reference_type'])
                => $this->t('ledger.' . $r['reference_type'], ['v' => $r['description']]),
            in_array($r['reference_type'], ['bank_interest', 'bank_fee', 'deposit_interest'], true) => $this->t('ledger.' . $r['reference_type'], ['v' => Banks::ALL[$r['description']]['name'] ?? $r['description']]),
            $r['reference_type'] === 'fund_gain' => $this->t('ledger.fund_gain', ['v' => $this->t('bk.product.' . $r['description'])]),
            preg_match('/^(bank|card|deposit|fund)_/', (string) $r['reference_type']) === 1 => $this->t('ledger.' . $r['reference_type']),
            str_starts_with((string) $r['reference_type'], 'loan_') => $this->t('ledger.' . $r['reference_type'], ['v' => $r['description']]),
            default => $r['description'],
        };
    }
}
