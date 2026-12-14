<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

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

    public function abs(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }

    /** Nombre localizado de una fila con name / name_en (o prefijo dado). */
    /** Foto o logo del jugador, o la inicial de su nombre si no tiene. */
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
            $r['reference_type'] === 'trip' => $this->t('ledger.trip', ['mode' => mb_strtolower($this->t('travel.mode_' . $r['trip_mode'])), 'route' => $route]),
            $r['reference_type'] === 'license' && preg_match('/^Curso (\S+)$/', $r['description'], $m) === 1 => $this->t('ledger.license', ['code' => $m[1]]),
            $r['reference_type'] === 'license_exam' && preg_match('/^Tasa de examen (\S+)$/', $r['description'], $m) === 1 => $this->t('ledger.license_exam', ['code' => $m[1]]),
            $r['description'] === 'Fondos iniciales' => $this->t('ledger.grant'),
            $r['reference_type'] === 'grant_topup' => $this->t('ledger.grant_topup'),
            str_starts_with((string) $r['reference_type'], 'vehicle_') && $this->i18n->has('ledger.' . $r['reference_type'])
                => $this->t('ledger.' . $r['reference_type'], ['v' => $r['description']]),
            default => $r['description'],
        };
    }
}
