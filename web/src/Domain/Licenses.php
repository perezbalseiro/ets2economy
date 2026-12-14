<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Carnets y certificados: se compran pagando el curso si se cumple el requisito previo y los km mínimos. */
final class Licenses
{
    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Catálogo con el estado para un jugador (o sin jugador, para la parte pública). */
    public function catalog(?array $player = null): array
    {
        $rows = $this->db->query(
            "SELECT * FROM license_types
             ORDER BY FIELD(code, 'C', 'CE', 'CAP', 'ADR_BASIC', 'ADR_TANK', 'HEAVY', 'LONG_DIST') = 0,
                      FIELD(code, 'C', 'CE', 'CAP', 'ADR_BASIC', 'ADR_TANK', 'HEAVY', 'LONG_DIST'), min_km"
        )->fetchAll();
        $owned = $player ? (new Players($this->db))->licenses((int) $player['id']) : [];
        foreach ($rows as &$r) {
            $r['owned'] = in_array($r['code'], $owned, true);
            $r['blocked_by'] = null;
            if ($player && !$r['owned']) {
                if ($r['requires'] && !in_array($r['requires'], $owned, true)) {
                    $r['blocked_by'] = 'requires';
                } elseif ((int) $player['driven_km'] < (int) $r['min_km']) {
                    $r['blocked_by'] = 'km';
                }
            }
        }
        return $rows;
    }

    public function buy(array $player, string $code): void
    {
        $lic = null;
        foreach ($this->catalog($player) as $r) {
            if ($r['code'] === $code) {
                $lic = $r;
            }
        }
        if (!$lic) {
            throw new GameError('err.license_unknown');
        }
        if ($lic['owned']) {
            throw new GameError('err.license_owned');
        }
        if ($lic['blocked_by'] === 'requires') {
            throw new GameError('err.license_requires', ['code' => $lic['requires']]);
        }
        if ($lic['blocked_by'] === 'km') {
            throw new GameError('err.license_km', ['km' => (int) $lic['min_km']]);
        }
        $price = (int) round((float) $lic['price_eur'] * 100);
        $this->db->beginTransaction();
        try {
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            if ($this->ledger->balanceForUpdate($cash) < $price) {
                throw new GameError('err.no_money');
            }
            $this->db->prepare('INSERT INTO player_licenses (player_id, license_code) VALUES (?, ?)')->execute([$player['id'], $code]);
            if ($price > 0) {
                $this->ledger->post("Curso {$code}", [$cash => -$price, $this->ledger->account('system', null, 'training') => $price],
                    'license', null, (int) $player['game_time_min']);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
