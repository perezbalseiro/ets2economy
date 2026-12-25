<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Programa de escritorio que se descarga de la web: public/downloads/ETS2Economy-<versión>.exe, puesto ahí por el despliegue. */
final class ClientRelease
{
    public function __construct(private readonly string $dir = __DIR__ . '/../../public/downloads')
    {
    }

    /** La más reciente, o null si no hay ninguna (desarrollo). @return array{version:string, file:string, path:string}|null */
    public function latest(): ?array
    {
        $best = null;
        foreach (glob($this->dir . '/ETS2Economy-*.exe') ?: [] as $path) {
            if (preg_match('/^ETS2Economy-(\d+\.\d+\.\d+)\.exe$/', basename($path), $m) && ($best === null || version_compare($m[1], $best['version'], '>'))) {
                $best = ['version' => $m[1], 'file' => basename($path), 'path' => $path];
            }
        }
        return $best;
    }

    /** Sin versión: programas anteriores a la 0.3, que no la envían. Las de prueba, más nuevas que la publicada, valen. */
    public function outdated(?string $version): bool
    {
        $latest = $this->latest();
        return $latest !== null && ($version === null || !preg_match('/^\d+\.\d+\.\d+$/', $version) || version_compare($version, $latest['version'], '<'));
    }
}
