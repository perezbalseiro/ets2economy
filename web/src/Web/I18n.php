<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

/** Textos de la interfaz en lang/{es,en}.php. Clave ausente: se devuelve la clave (fácil de detectar en pruebas). */
final class I18n
{
    private static array $cache = [];
    private array $strings;

    public function __construct(public readonly string $lang)
    {
        $this->strings = self::$cache[$lang] ??= require __DIR__ . '/../../lang/' . $lang . '.php';
    }

    public function t(string $key, array $params = []): string
    {
        $s = $this->strings[$key] ?? $key;
        foreach ($params as $k => $v) {
            $s = str_replace('{' . $k . '}', (string) $v, $s);
        }
        return $s;
    }

    public function has(string $key): bool
    {
        return isset($this->strings[$key]);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->strings);
    }

    /** Idioma preferido según Accept-Language (es por defecto). */
    public static function negotiate(string $header): string
    {
        $best = ['es', 0.0];
        foreach (explode(',', strtolower($header)) as $part) {
            $bits = explode(';q=', trim($part));
            $code = substr(trim($bits[0]), 0, 2);
            $q = isset($bits[1]) ? (float) $bits[1] : 1.0;
            if (in_array($code, Routes::LANGS, true) && $q > $best[1]) {
                $best = [$code, $q];
            }
        }
        return $best[0];
    }

    public function money(int $cents): string
    {
        $v = $cents / 100;
        $abs = abs($v);
        $dec = fmod($abs, 1.0) < 0.005 ? 0 : 2;
        $sign = $v < 0 ? '−' : '';
        return $this->lang === 'es'
            ? $sign . number_format($abs, $dec, ',', '.') . ' €'
            : $sign . '€' . number_format($abs, $dec, '.', ',');
    }

    public function number(int|float $n, int $dec = 0): string
    {
        return $this->lang === 'es' ? number_format($n, $dec, ',', '.') : number_format($n, $dec, '.', ',');
    }

    /** Reloj de juego: minutos desde el inicio → "Día 3 · 14:05". */
    public function gameTime(int $min): string
    {
        return $this->t('time.day', ['n' => intdiv($min, 1440) + 1]) . ' · ' . sprintf('%02d:%02d', intdiv($min % 1440, 60), $min % 60);
    }

    public function duration(int $min): string
    {
        $h = intdiv($min, 60);
        $m = $min % 60;
        return $h > 0 ? sprintf('%d h %02d min', $h, $m) : sprintf('%d min', $m);
    }
}
