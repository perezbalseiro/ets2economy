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
        $this->db->prepare('INSERT IGNORE INTO ledger_accounts (owner_type, owner_id, kind) VALUES (?, ?, ?)')
            ->execute([$ownerType, $ownerId, $kind]);
        $q = $this->db->prepare('SELECT id FROM ledger_accounts WHERE owner_type = ? AND owner_id <=> ? AND kind = ?');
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
}
