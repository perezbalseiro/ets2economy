<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

use Ets2Economy\Domain\Banking;
use Ets2Economy\Domain\Banks;
use Ets2Economy\Domain\Economy;
use Ets2Economy\Domain\Finance;
use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\Loans;
use Ets2Economy\Domain\Wallets;

/**
 * Pantallas del banco: resumen, cuentas y tarjetas, préstamos, inversiones, ingresos y gastos, y movimientos, y las páginas públicas de
 * cada banco. App las llama para tener los datos de cada plantilla y para hacer lo que pide cada formulario.
 */
final class BankPages
{
    /** Pestañas del banco, en orden: ruta => icono. */
    public const TABS = ['panel.bank' => 'panel', 'panel.bank.accounts' => 'wallet', 'panel.bank.loans' => 'handshake', 'panel.bank.invest' => 'trend',
        'panel.bank.summary' => 'panel.ledger', 'panel.ledger' => 'list', 'banks' => 'panel.bank'];

    /** Icono de cada categoría de Finance::CATEGORIES. */
    public const ICONS = ['jobs' => 'panel.jobs', 'salary' => 'user', 'dividend' => 'coins', 'fuel' => 'fuel', 'toll' => 'panel.trips', 'fines' => 'alert', 'workshop' => 'panel.workshop',
        'damage' => 'close', 'vehicles' => 'truck', 'parts' => 'panel.store', 'garages' => 'panel.garages', 'rent' => 'key', 'insurance' => 'panel.insurance', 'travel' => 'bus',
        'licenses' => 'panel.licenses', 'interest' => 'percent', 'bank' => 'panel.bank', 'transfer' => 'transfer', 'setup' => 'panel.garages', 'grant' => 'star', 'other' => 'document'];

    private const PER_PAGE = 50;
    private const MAX_EXPORT = 5000;

    private readonly Banking $banking;
    private readonly Banks $banks;
    private readonly Finance $finance;
    private readonly Loans $loans;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger, private readonly ?array $player, private readonly I18n $i18n)
    {
        $this->banking = new Banking($db, $ledger);
        $this->banks = new Banks($db);
        $this->finance = new Finance($db);
        $this->loans = new Loans($db, $ledger);
    }

    // ------------------------------------------------------------------ páginas privadas

    /** Titulares con su banco, saldos y tarjeta. */
    private function owners(): array
    {
        return array_map(fn (array $o) => $o + ['terms' => $this->banking->terms($o), 'balances' => $this->banking->balances($o), 'card' => $this->banking->card($o)],
            $this->banking->owners($this->player));
    }

    public function overview(): array
    {
        $owners = $this->owners();
        $now = (int) $this->player['game_time_min'];
        $month = intdiv($now, Economy::MONTH_MIN) * Economy::MONTH_MIN;
        $investments = [];
        foreach ($owners as $scope => $o) {
            foreach ($this->banking->investments($o) as $i) {
                if ($i['closed_game_min'] === null) {
                    $investments[] = $i + ['scope' => $scope];
                }
            }
        }
        return ['owners' => $owners, 'assets' => $this->finance->assets($owners), 'evolution' => $this->finance->evolution($owners, $now),
            'summary' => $this->finance->summary($owners, $month), 'moves' => $this->finance->movements($owners, null, 8), 'investments' => $investments,
            'loans' => array_filter($this->loans->all((int) $this->player['id']), static fn (array $l) => $l['status'] !== 'paid')];
    }

    public function accounts(): array
    {
        $owners = $this->owners();
        foreach ($owners as &$o) {
            $o['card_offer'] = $o['terms'] ? Banking::cardLimit($o['terms'], $this->loans->history($this->player, $o)) : 0;
        }
        return ['owners' => $owners];
    }

    /**
     * Préstamos y su simulador: ?config= o ?listing= estudian la compra de un vehículo; ?asset=, un préstamo con esa garantía.
     */
    public function loans(array $get): array
    {
        $get = array_filter($get, 'is_string');
        $all = $this->loans->all((int) $this->player['id']);
        $owners = $this->owners();
        $buy = isset($get['config']) ? 'config' : (isset($get['listing']) ? 'listing' : null);
        $who = $buy === null && isset($owners[$get['who'] ?? '']) ? $get['who'] : 'personal';
        $o = $owners[$who];
        $history = $this->loans->history($this->player, $o);
        $collateral = $this->loans->collateral($o);
        $offer = null;
        $asset = null;
        if ($buy !== null) {
            try {
                $asset = $this->loans->asset($buy, (int) $get[$buy]);
            } catch (GameError) {
                throw new NotFound();
            }
        } elseif ($collateral) {
            $asset = $collateral[$get['asset'] ?? ''] ?? reset($collateral);
        }
        if ($asset) {
            $min = Loans::minDown($asset, $o['terms']);
            $down = $buy !== null ? (($get['down'] ?? '') !== '' ? App::cents($get['down']) : $min)
                : $asset['price'] - (($get['amount'] ?? '') !== '' ? App::cents($get['amount']) : intdiv($asset['price'] - $min, 10000) * 10000);
            $studies = Loans::studies($asset, $history, $down, $o['terms']);
            // Si no se elige plazo, el más corto que se aprueba; si no hay ninguno, el más largo
            $approved = array_keys(array_filter($studies, static fn (array $s) => !$s['reasons']));
            $study = $studies[(int) ($get['term'] ?? 0)] ?? $studies[$approved[0] ?? array_key_last($studies)];
            $offer = ['buy' => $buy !== null, 'asset' => $asset, 'studies' => $studies, 'study' => $study, 'delivery' => ($get['delivery'] ?? '') === 'tow' ? 'tow' : 'pickup',
                'others' => $this->compare($asset, $history, $down, $study['months'], $o)];
        }
        return ['loans' => $all, 'owners' => $owners, 'who' => $who, 'history' => $history, 'collateral' => $collateral, 'offer' => $offer, 'terms' => $o['terms']];
    }

    /** Lo que ofrecería cada banco por la misma operación, de menos a más interés; los que la deniegan, al final. */
    private function compare(array $asset, array $history, int $down, int $months, array $o): array
    {
        $out = [];
        foreach (array_keys(Banks::ALL) as $code) {
            $terms = $this->banks->conditions($code, $o['owner_type']);
            $available = Loans::terms($asset['used'], $terms, $asset['type'] === 'garage');
            // Si ese banco no llega a ese plazo, el más largo que tenga
            $out[] = ['code' => $code, 'mine' => $code === ($o['terms']['code'] ?? null),
                'study' => Loans::study($asset, $history, $down, in_array($months, $available, true) ? $months : max($available), $terms)];
        }
        usort($out, static fn (array $a, array $b) => [$a['study']['reasons'] !== [], $a['study']['apr']] <=> [$b['study']['reasons'] !== [], $b['study']['apr']]);
        return $out;
    }

    public function invest(): array
    {
        $owners = $this->owners();
        foreach ($owners as &$o) {
            $o['investments'] = $this->banking->investments($o);
        }
        return ['owners' => $owners];
    }

    public function summary(array $get): array
    {
        [$owners, $who, $filter] = $this->filter($get);
        $period = isset($get['period']) && is_string($get['period']) && array_key_exists($get['period'], Finance::PERIODS) ? $get['period'] : 'month';
        $now = (int) $this->player['game_time_min'];
        $months = Finance::PERIODS[$period];
        // Meses de calendario de juego: el actual y los anteriores que hagan falta
        $since = $months === null ? 0 : max(0, (intdiv($now, Economy::MONTH_MIN) - $months + 1) * Economy::MONTH_MIN);
        return ['owners' => $owners, 'who' => $who, 'period' => $period, 'since' => $since, 'summary' => $this->finance->summary($filter, $since),
            'evolution' => $this->finance->evolution($filter, $now)];
    }

    public function movements(array $get): array
    {
        [$owners, $who, $filter] = $this->filter($get);
        $cat = is_string($get['cat'] ?? null) && isset(self::ICONS[$get['cat']]) ? $get['cat'] : null;
        $page = max(1, min(10000, (int) (is_string($get['page'] ?? null) ? $get['page'] : 1)));
        $rows = $this->finance->movements($filter, $cat, self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE);
        return ['owners' => $owners, 'who' => $who, 'cat' => $cat, 'page' => $page, 'more' => count($rows) > self::PER_PAGE, 'rows' => array_slice($rows, 0, self::PER_PAGE)];
    }

    /** Los mismos movimientos en CSV, para abrir en una hoja de cálculo. */
    public function export(array $get, View $v): string
    {
        [, , $filter] = $this->filter($get);
        $cat = is_string($get['cat'] ?? null) && isset(self::ICONS[$get['cat']]) ? $get['cat'] : null;
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}"); // Excel necesita la marca para leer los acentos
        $sep = $this->i18n->lang === 'es' ? ';' : ',';
        fputcsv($out, [$v->t('ledger.date'), $v->t('bk.account'), $v->t('bk.category'), $v->t('ledger.concept'), $v->t('ledger.amount')], $sep, '"', '');
        foreach ($this->finance->movements($filter, $cat, self::MAX_EXPORT) as $r) {
            $label = $v->ledgerLabel($r);
            fputcsv($out, [
                $r['game_time_min'] === null ? '' : $this->i18n->gameTime((int) $r['game_time_min']),
                $v->t('wallet.' . ($r['owner_type'] === 'company' ? 'company' : 'personal')) . ' · ' . $v->t('bk.kind.' . $r['kind']),
                $v->t('bk.cat.' . Finance::category($r['reference_type'])),
                // Un nombre de empresa que empiece como una fórmula no debe ejecutarse al abrir la hoja
                preg_match('/^[=+\-@\t\r]/', $label) ? "'" . $label : $label,
                number_format($r['amount_cents'] / 100, 2, $this->i18n->lang === 'es' ? ',' : '.', ''),
            ], $sep, '"', '');
        }
        rewind($out);
        return (string) stream_get_contents($out);
    }

    /** ?who=: una de las cuentas o, sin nada, todas. */
    private function filter(array $get): array
    {
        $owners = $this->banking->owners($this->player);
        $who = is_string($get['who'] ?? null) && isset($owners[$get['who']]) ? $get['who'] : 'all';
        return [$owners, $who, $who === 'all' ? array_values($owners) : [$owners[$who]]];
    }

    // ------------------------------------------------------------------ páginas públicas

    public function banks(): array
    {
        $rows = [];
        foreach (array_keys(Banks::ALL) as $code) {
            $rows[$code] = ['player' => $this->banks->conditions($code, 'player'), 'company' => $this->banks->conditions($code, 'company')];
        }
        return ['banks' => $rows, 'cities' => $this->cities(), 'mine' => $this->mine()];
    }

    public function bank(string $code): array
    {
        if (!isset(Banks::ALL[$code])) {
            throw new NotFound();
        }
        return ['code' => $code, 'terms' => ['player' => $this->banks->conditions($code, 'player'), 'company' => $this->banks->conditions($code, 'company')],
            'base' => ['player' => Banks::terms($code, 'player'), 'company' => Banks::terms($code, 'company')], 'city' => $this->cities()[$code], 'mine' => $this->mine(),
            'owners' => $this->player ? $this->banking->owners($this->player) : []];
    }

    /** Banco de cada titular del jugador. @return array<string, string> scope => código */
    private function mine(): array
    {
        $out = [];
        foreach ($this->player ? $this->banking->owners($this->player) : [] as $scope => $o) {
            if ($c = $this->banks->customer($o['owner_type'], $o['owner_id'])) {
                $out[$scope] = $c['bank_code'];
            }
        }
        return $out;
    }

    /** Ciudad y país de cada banco, con el nombre en los dos idiomas. */
    private function cities(): array
    {
        $codes = array_column(Banks::ALL, 'city');
        $q = $this->db->prepare('SELECT c.code, c.name, c.name_en, c.slug, co.name AS country, co.name_en AS country_en FROM cities c JOIN countries co ON co.code = c.country_code
                                 WHERE c.code IN (' . implode(',', array_fill(0, count($codes), '?')) . ')');
        $q->execute($codes);
        $rows = array_column($q->fetchAll(), null, 'code');
        return array_map(static fn (array $b) => $rows[$b['city']], Banks::ALL);
    }

    // ------------------------------------------------------------------ formularios

    /**
     * Hace lo que pide un formulario del banco.
     *
     * @return array{0:string, 1:array, 2:string, 3:array} aviso, sus datos, ruta a la que volver y sus parámetros
     * @throws GameError
     */
    public function post(string $route, array $in): array
    {
        $in = array_filter($in, 'is_string');
        $o = $this->banking->owner($this->player, ($in['who'] ?? '') === 'company' ? 'company' : 'personal');
        $cents = App::cents($in['amount'] ?? '');
        $money = ['amount' => $this->i18n->money($cents)];
        switch ($in['action'] ?? '') {
            case 'join':
                $this->banking->join($o, $in['bank'] ?? '');
                return ['flash.bank_joined', ['bank' => Banks::ALL[$in['bank']]['name']], 'panel.bank.accounts', []];
            case 'save':
            case 'unsave':
                $this->banking->save($o, $cents, $in['action'] === 'save');
                return ['flash.bank_' . $in['action'], $money, $route, []];
            case 'transfer':
                $to = ($in['to'] ?? '') === 'company' ? 'company' : 'personal';
                (new Wallets($this->db, $this->ledger))->transfer((int) $this->player['id'], $to === 'company' ? 'personal' : 'company', $to, $cents);
                return ['flash.bank_transfer', $money, $route, []];
            case 'card_request':
                $this->banking->requestCard($o, $this->loans->history($this->player, $o));
                return ['flash.card_ready', [], $route, []];
            case 'card_config':
                $this->banking->configureCard($o, ($in['pay'] ?? '') !== 'min', isset($in['expenses']));
                return ['flash.saved', [], $route, []];
            case 'card_pay':
                $this->banking->payCard($o, $cents);
                return ['flash.card_paid', [], $route, []];
            case 'card_cash':
                $this->banking->cashAdvance($o, $cents);
                return ['flash.card_cash', $money, $route, []];
            case 'card_cancel':
                $this->banking->cancelCard($o);
                return ['flash.card_cancelled', [], $route, []];
            case 'invest':
                $this->banking->invest($o, $in['product'] ?? '', $cents, (int) ($in['months'] ?? 0));
                return ['flash.invested', $money, $route, []];
            case 'withdraw':
                return ['flash.withdrawn', ['amount' => $this->i18n->money($this->banking->withdraw($o, (int) ($in['id'] ?? 0)))], $route, []];
            case 'pledge':
                $loan = $this->loans->pledge($this->player, $o, $in['asset'] ?? '', $cents, (int) ($in['term'] ?? 0));
                return ['flash.loan_pledged', $money, 'panel.loan', ['slug' => $loan]];
            case 'buy':
                $type = isset($in['config']) ? 'config' : 'listing';
                $loan = $this->loans->buy($this->player, $type, (int) ($in[$type] ?? 0), App::cents($in['down'] ?? ''), (int) ($in['term'] ?? 0), ($in['delivery'] ?? '') === 'tow' ? 'tow' : 'pickup');
                return ['flash.loan_signed', [], 'panel.loan', ['slug' => $loan]];
        }
        throw new NotFound();
    }

    /** Parámetros del simulador para volver a él si algo falla al firmar. */
    public static function simulator(array $in): string
    {
        $keep = array_intersect_key(array_filter($in, 'is_string'), array_flip(['who', 'asset', 'amount', 'term', 'config', 'listing', 'down', 'delivery']));
        return in_array($in['action'] ?? '', ['pledge', 'buy'], true) ? '?' . http_build_query($keep) : '';
    }
}
