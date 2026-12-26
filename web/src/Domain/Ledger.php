<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Libro contable de doble entrada: todo movimiento de dinero es una transacción que suma 0. */
final class Ledger
{
    public function __construct(private readonly \PDO $db)
    {
    }

    public function account(string $ownerType, ?int $ownerId, string $kind): int
    {
        // Primero se busca: con owner_id NULL (cuentas del sistema) la clave única no evita duplicados.
        $q = $this->db->prepare('SELECT MIN(id) FROM ledger_accounts WHERE owner_type = ? AND owner_id <=> ? AND kind = ?');
        $q->execute([$ownerType, $ownerId, $kind]);
        if ($id = $q->fetchColumn()) {
            return (int) $id;
        }
        $this->db->prepare('INSERT IGNORE INTO ledger_accounts (owner_type, owner_id, kind) VALUES (?, ?, ?)')
            ->execute([$ownerType, $ownerId, $kind]);
        $q->execute([$ownerType, $ownerId, $kind]);
        return (int) $q->fetchColumn();
    }

    /**
     * @param array<int,int> $postings account_id => céntimos (positivo entra, negativo sale)
     */
    public function post(string $description, array $postings, ?string $refType = null, ?int $refId = null, ?int $gameTime = null): int
    {
        if (array_sum($postings) !== 0) {
            throw new \LogicException('Asiento descuadrado');
        }
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $this->db->prepare('INSERT INTO ledger_transactions (description, reference_type, reference_id, game_time_min) VALUES (?, ?, ?, ?)')
                ->execute([$description, $refType, $refId, $gameTime]);
            $tx = (int) $this->db->lastInsertId();
            $ins = $this->db->prepare('INSERT INTO ledger_postings (transaction_id, account_id, amount_cents) VALUES (?, ?, ?)');
            foreach ($postings as $account => $cents) {
                if ($cents !== 0) {
                    $ins->execute([$tx, $account, $cents]);
                }
            }
            if ($own) {
                $this->db->commit();
            }
            return $tx;
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function balance(int $accountId): int
    {
        $q = $this->db->prepare('SELECT COALESCE(SUM(amount_cents), 0) FROM ledger_postings WHERE account_id = ?');
        $q->execute([$accountId]);
        return (int) $q->fetchColumn();
    }

    /** Saldo con la cuenta bloqueada hasta el fin de la transacción (evita gastar dos veces el mismo dinero). */
    public function balanceForUpdate(int $accountId): int
    {
        $this->db->prepare('SELECT id FROM ledger_accounts WHERE id = ? FOR UPDATE')->execute([$accountId]);
        return $this->balance($accountId);
    }

    /** @return list<array{id:int, description:string, reference_type:?string, game_time_min:?int, created_at:string, amount_cents:int}> */
    public function statement(int $accountId, int $limit = 50): array
    {
        return self::rows($this->db, 'a.id = ?', [$accountId], $limit);
    }

    /** Apuntes de las cuentas que cumplan una condición sobre la cuenta (a) o la transacción (t), del último al primero. */
    public static function rows(\PDO $db, string $where, array $args, int $limit, int $offset = 0): array
    {
        $q = $db->prepare(
            "SELECT t.id, t.description, t.reference_type, t.reference_id, t.game_time_min, t.created_at, p.amount_cents, a.owner_type, a.kind,
                    COALESCE(jf.name, tf.name) AS from_name, COALESCE(jf.name_en, tf.name_en) AS from_name_en,
                    COALESCE(jt.name, tt.name) AS to_name, COALESCE(jt.name_en, tt.name_en) AS to_name_en, tr.mode AS trip_mode
             FROM ledger_accounts a JOIN ledger_postings p ON p.account_id = a.id JOIN ledger_transactions t ON t.id = p.transaction_id
             LEFT JOIN job_legs jl ON t.reference_type IN ('job', 'fuel', 'toll', 'company_wage') AND jl.job_id = t.reference_id AND jl.seq = 1
             LEFT JOIN cities jf ON jf.code = jl.from_city LEFT JOIN cities jt ON jt.code = jl.to_city
             LEFT JOIN player_trips tr ON t.reference_type = 'trip' AND tr.id = t.reference_id
             LEFT JOIN cities tf ON tf.code = tr.from_city LEFT JOIN cities tt ON tt.code = tr.to_city
             WHERE {$where} ORDER BY t.id DESC, p.id DESC LIMIT " . max(1, min(5000, $limit)) . ' OFFSET ' . max(0, $offset)
        );
        $q->execute($args);
        return $q->fetchAll();
    }
}
