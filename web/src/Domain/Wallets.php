<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Cuentas de dinero que maneja un jugador: la personal y, si tiene empresa, la de la empresa.
 * Las dos son la cuenta 'cash' de su titular en el libro contable: ('player', id) y ('company', id). Todo lo que haga la empresa
 * va con el reloj de juego de su dueño.
 *
 * Una cuenta es: scope ('personal' o 'company'), owner_type y owner_id (el titular), name, slug (null en la personal) y account
 * (id en ledger_accounts).
 */
final class Wallets
{
    public const SCOPES = ['personal', 'company'];

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Empresa del jugador; null si no tiene. */
    public function company(int $playerId): ?array
    {
        $q = $this->db->prepare('SELECT * FROM companies WHERE owner_player_id = ?');
        $q->execute([$playerId]);
        return $q->fetch() ?: null;
    }

    /**
     * Una cuenta del jugador.
     *
     * @return array{scope:string, owner_type:string, owner_id:int, name:string, slug:?string, account:int}
     * @throws GameError si no tiene esa cuenta
     */
    public function get(int $playerId, string $scope): array
    {
        if ($scope === 'personal') {
            $q = $this->db->prepare('SELECT u.display_name FROM players p JOIN users u ON u.id = p.user_id WHERE p.id = ?');
            $q->execute([$playerId]);
            return $this->wallet($scope, 'player', $playerId, (string) $q->fetchColumn(), null);
        }
        $company = $scope === 'company' ? $this->company($playerId) : null;
        if (!$company) {
            throw new GameError('err.no_company');
        }
        return $this->wallet($scope, 'company', (int) $company['id'], $company['name'], $company['slug']);
    }

    /** La que cobra los portes y paga los gastos del negocio: la de la empresa si la hay; si no, la personal. */
    public function business(int $playerId): array
    {
        return $this->get($playerId, $this->company($playerId) ? 'company' : 'personal');
    }

    /**
     * Cuenta con la que se paga un gasto del negocio, bloqueada hasta el fin de la transacción.
     *
     * @throws GameError si no le llega el dinero
     */
    public function payer(int $playerId, int $cents): int
    {
        $wallet = $this->business($playerId);
        if ($this->ledger->balanceForUpdate($wallet['account']) < $cents) {
            throw new GameError($wallet['scope'] === 'company' ? 'err.no_money_company' : 'err.no_money');
        }
        return $wallet['account'];
    }

    /** Como payer(), pero con la tarjeta de crédito si el titular la usa para los gastos y cabe en su límite. @throws GameError */
    public function cardPayer(int $playerId, int $cents): int
    {
        $wallet = $this->business($playerId);
        $account = (new Banking($this->db, $this->ledger))->payer($wallet['owner_type'], $wallet['owner_id'], $cents);
        return $account === $wallet['account'] ? $this->payer($playerId, $cents) : $account;
    }

    /** Todas las del jugador con su saldo, la personal primero. @return list<array> */
    public function all(int $playerId): array
    {
        $wallets = [$this->get($playerId, 'personal')];
        if ($this->company($playerId)) {
            $wallets[] = $this->get($playerId, 'company');
        }
        return array_map(fn (array $w): array => $w + ['balance' => $this->ledger->balance($w['account'])], $wallets);
    }

    /** Pasa dinero de una cuenta a la otra. No es un ingreso ni un gasto. @throws GameError */
    public function transfer(int $playerId, string $from, string $to, int $cents): void
    {
        if ($cents <= 0) {
            throw new GameError('err.transfer_amount');
        }
        $source = $this->get($playerId, $from);
        $target = $this->get($playerId, $to);
        if ($source['account'] === $target['account']) {
            throw new GameError('err.transfer_same');
        }
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            if ($this->ledger->balanceForUpdate($source['account']) < $cents) {
                throw new GameError('err.transfer_funds');
            }
            $q = $this->db->prepare('SELECT game_time_min FROM players WHERE id = ?');
            $q->execute([$playerId]);
            $company = $source['owner_type'] === 'company' ? $source : $target;
            $this->ledger->post($company['name'], [$source['account'] => -$cents, $target['account'] => $cents], 'company_transfer', $company['owner_id'], (int) $q->fetchColumn());
            if ($own) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function wallet(string $scope, string $type, int $id, string $name, ?string $slug): array
    {
        return ['scope' => $scope, 'owner_type' => $type, 'owner_id' => $id, 'name' => $name, 'slug' => $slug, 'account' => $this->ledger->account($type, $id, 'cash')];
    }
}
