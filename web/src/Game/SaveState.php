<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

use Ets2Economy\Sii\SiiDocument;

/**
 * Lee del guardado (game.sii) lo que importa a la web y aplica el estado que decide la web.
 * La web es la fuente de verdad: applyServerState() sobrescribe lo que el juego haya cambiado.
 */
final class SaveState
{
    /** Habilidades del juego que usamos como carnets. adr es una máscara de 6 bits (clases ADR). */
    public const SKILLS = ['adr', 'long_dist', 'heavy', 'fragile', 'urgent', 'mechanical'];

    public function __construct(private readonly SiiDocument $doc)
    {
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $economy = $this->unit('economy');
        $bank = $this->unit('bank');
        $player = $this->unit('player');

        $ownedGarages = [];
        foreach ($this->doc->unitsOf('garage') as $g) {
            $status = (int) ($g['attributes']['status'] ?? 0);
            if ($status !== 0) {
                $ownedGarages[] = ['city' => substr($g['id'], strlen('garage.')), 'status' => $status];
            }
        }

        $skills = [];
        foreach (self::SKILLS as $s) {
            $skills[$s] = (int) $economy['attributes'][$s];
        }

        return [
            'game_time_min' => (int) $economy['attributes']['game_time'],
            'money' => (int) $bank['attributes']['money_account'],
            'loans' => self::count($bank['attributes']['loans'] ?? '0'),
            'experience' => (int) $economy['attributes']['experience_points'],
            'skills' => $skills,
            'hq_city' => $player['attributes']['hq_city'],
            'trucks' => self::count($player['attributes']['trucks'] ?? '0'),
            'trailers' => self::count($player['attributes']['trailers'] ?? '0'),
            'drivers' => self::count($player['attributes']['drivers'] ?? '0'),
            'garages' => $ownedGarages,
            'current_job' => $player['attributes']['current_job'] ?? 'null',
            'tachograph' => [
                'driving_time_min' => (int) ($player['attributes']['driving_time'] ?? 0),
                'last_sleep_time' => (int) ($player['attributes']['last_sleep_time'] ?? 0),
                'time_since_mandatory_break' => (int) ($player['attributes']['time_since_mandatory_break'] ?? 0),
            ],
            'fuel_total_litres' => (int) ($economy['attributes']['total_fuel_litres'] ?? 0),
        ];
    }

    /**
     * Aplica el estado de la web al guardado.
     *
     * @param array{money?:int, skills?:array<string,int>, hq_city?:string} $state
     */
    public function applyServerState(array $state): void
    {
        if (isset($state['money'])) {
            $this->doc->set($this->unit('bank')['id'], 'money_account', (string) (int) $state['money']);
        }
        if (isset($state['skills'])) {
            $economyId = $this->unit('economy')['id'];
            foreach ($state['skills'] as $skill => $level) {
                if (!in_array($skill, self::SKILLS, true)) {
                    throw new \InvalidArgumentException("Habilidad desconocida: {$skill}");
                }
                $max = $skill === 'adr' ? 63 : 6;
                $this->doc->set($economyId, $skill, (string) max(0, min($max, (int) $level)));
            }
        }
        if (isset($state['hq_city'])) {
            if (!preg_match('/^[a-z0-9_]{1,12}$/', $state['hq_city'])) {
                throw new \InvalidArgumentException('Ciudad no válida');
            }
            $this->doc->set($this->unit('player')['id'], 'hq_city', $state['hq_city']);
        }
    }

    private function unit(string $class): array
    {
        $u = $this->doc->first($class);
        if ($u === null) {
            throw new \RuntimeException("El guardado no contiene la unidad {$class}");
        }
        return $u;
    }

    /** @param string|list<string> $v */
    private static function count(string|array $v): int
    {
        return is_array($v) ? count($v) : (int) $v;
    }
}
