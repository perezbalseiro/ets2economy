<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

use Ets2Economy\Sii\SiiDocument;

/** Deja en la partida solo los garajes que el jugador puede usar según la web, con sus plazas. */
final class OwnedGarages
{
    /** Plazas => status del garaje. El 6 y el 3 están vistos en guardados reales; el 2 está por comprobar en el juego. */
    private const STATUS = [1 => '6', 3 => '2', 5 => '3'];

    public function __construct(private readonly SiiDocument $doc)
    {
    }

    /** @param array<string, int> $garages código de la ciudad en el juego => plazas */
    public function apply(array $garages): void
    {
        $hq = $this->doc->first('player')['attributes']['hq_city'] ?? '';
        $garages += [$hq => 1]; // ETS2 no puede cargar una partida con la sede sin garaje
        foreach ($this->doc->unitsOf('garage') as $g) {
            $places = $garages[substr($g['id'], strlen('garage.'))] ?? 0;
            $inside = fn (string $list): array => is_array($g['attributes'][$list] ?? null)
                ? array_values(array_filter($g['attributes'][$list], static fn (string $v): bool => $v !== 'null')) : [];
            $vehicles = $inside('vehicles');
            $drivers = $inside('drivers');
            // Lo que haya dentro no se puede perder: si no cabe, el garaje se queda del tamaño justo hasta que se vacíe
            foreach (array_keys(self::STATUS) as $size) {
                if ($size >= max($places, count($vehicles), count($drivers)) && ($places > 0 || $vehicles || $drivers || $inside('trailers'))) {
                    $places = $size;
                    break;
                }
            }
            $status = self::STATUS[$places] ?? '0';
            if (($g['attributes']['status'] ?? '0') === $status) {
                continue;
            }
            $this->doc->set($g['id'], 'status', $status);
            foreach (['vehicles' => $vehicles, 'drivers' => $drivers] as $list => $ids) {
                $this->doc->set($g['id'], $list, $places === 0 ? '0' : array_pad($ids, $places, 'null'));
            }
        }
    }
}
