<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Los diez bancos, uno por cada una de las mayores economías europeas del mapa, y lo que ofrece cada uno.
 * - Los textos (lema, historia, especialidad) están en lang/{es,en}.banks.php.
 * - Las empresas tienen mejores condiciones que los particulares (COMPANY).
 * - Las condiciones se mueven con la demanda: un banco con más clientes que la media presta más caro y paga menos; uno con pocos
 *   mejora para atraerlos. Lo ya firmado (préstamos, tarjeta, depósitos) no cambia.
 */
final class Banks
{
    /** Tipos anuales en puntos básicos (100 = 1 %) e importes en céntimos. loan se suma al interés que da la puntuación (Loans::RATES). */
    public const ALL = [
        'cervantes' => ['name' => 'Banco Cervantes', 'country' => 'spain', 'city' => 'madrid', 'founded' => 1605, 'colour' => '#d9483b',
            'checking' => 10, 'savings' => 175, 'savings_cap' => 5000000, 'deposits' => [3 => 200, 6 => 225, 12 => 250], 'loan' => 25, 'down' => 0.0, 'debt' => 20000000,
            'max_months' => 72, 'opening' => 0.01, 'early' => 0.01, 'deliveries' => 5, 'card' => 300000, 'card_rate' => 1900, 'fee' => 0, 'funds' => ['bonds', 'freight'], 'fund_fee' => 100],
        'goethe' => ['name' => 'Goethe Bank', 'country' => 'germany', 'city' => 'frankfurt', 'founded' => 1749, 'colour' => '#c99a2e',
            'checking' => 0, 'savings' => 150, 'savings_cap' => 10000000, 'deposits' => [3 => 200, 6 => 225, 12 => 275], 'loan' => -75, 'down' => 0.05, 'debt' => 35000000,
            'max_months' => 84, 'opening' => 0.01, 'early' => 0.015, 'deliveries' => 20, 'card' => 300000, 'card_rate' => 1500, 'fee' => 800, 'funds' => ['bonds'], 'fund_fee' => 75],
        'shakespeare' => ['name' => 'Shakespeare & Sons', 'country' => 'uk', 'city' => 'london', 'founded' => 1599, 'colour' => '#4f7fd6',
            'checking' => 0, 'savings' => 200, 'savings_cap' => 7500000, 'deposits' => [3 => 225, 6 => 250, 12 => 275], 'loan' => 0, 'down' => 0.0, 'debt' => 30000000,
            'max_months' => 72, 'opening' => 0.015, 'early' => 0.01, 'deliveries' => 15, 'card' => 500000, 'card_rate' => 1950, 'fee' => 1000, 'funds' => ['bonds', 'freight', 'electric'], 'fund_fee' => 40],
        'moliere' => ['name' => 'Crédit Molière', 'country' => 'france', 'city' => 'paris', 'founded' => 1658, 'colour' => '#8f7bea',
            'checking' => 0, 'savings' => 175, 'savings_cap' => 7500000, 'deposits' => [3 => 200, 6 => 225, 12 => 250], 'loan' => 0, 'down' => 0.0, 'debt' => 25000000,
            'max_months' => 72, 'opening' => 0.01, 'early' => 0.01, 'deliveries' => 10, 'card' => 800000, 'card_rate' => 1200, 'fee' => 600, 'funds' => ['bonds', 'freight'], 'fund_fee' => 90],
        'azzurra' => ['name' => 'Banca Azzurra', 'country' => 'italy', 'city' => 'milano', 'founded' => 1910, 'colour' => '#2f9be0',
            'checking' => 0, 'savings' => 125, 'savings_cap' => 5000000, 'deposits' => [3 => 175, 6 => 200, 12 => 225], 'loan' => 100, 'down' => -0.08, 'debt' => 30000000,
            'max_months' => 84, 'opening' => 0.015, 'early' => 0.005, 'deliveries' => 8, 'card' => 400000, 'card_rate' => 2100, 'fee' => 400, 'funds' => ['freight', 'electric'], 'fund_fee' => 100],
        'rembrandt' => ['name' => 'Rembrandt Bank', 'country' => 'netherlands', 'city' => 'amsterdam', 'founded' => 1642, 'colour' => '#e8833a',
            'checking' => 0, 'savings' => 150, 'savings_cap' => 5000000, 'deposits' => [3 => 200, 6 => 225, 12 => 250], 'loan' => 15, 'down' => 0.0, 'debt' => 25000000,
            'max_months' => 72, 'opening' => 0.0, 'early' => 0.0, 'deliveries' => 10, 'card' => 300000, 'card_rate' => 1700, 'fee' => 0, 'funds' => ['bonds', 'freight', 'electric'], 'fund_fee' => 80],
        'tell' => ['name' => 'Tell Privatbank', 'country' => 'switzerland', 'city' => 'zurich', 'founded' => 1804, 'colour' => '#c8414f',
            'checking' => 25, 'savings' => 275, 'savings_cap' => 30000000, 'deposits' => [3 => 250, 6 => 275, 12 => 325], 'loan' => -50, 'down' => 0.1, 'debt' => 60000000,
            'max_months' => 84, 'opening' => 0.01, 'early' => 0.02, 'deliveries' => 40, 'card' => 1000000, 'card_rate' => 1400, 'fee' => 2500, 'funds' => ['bonds', 'freight', 'electric'], 'fund_fee' => 60],
        'chopin' => ['name' => 'Bank Chopin', 'country' => 'poland', 'city' => 'warszawa', 'founded' => 1810, 'colour' => '#d95f8c',
            'checking' => 50, 'savings' => 300, 'savings_cap' => 2000000, 'deposits' => [3 => 250, 6 => 275, 12 => 300], 'loan' => 75, 'down' => 0.0, 'debt' => 15000000,
            'max_months' => 60, 'opening' => 0.005, 'early' => 0.01, 'deliveries' => 3, 'card' => 150000, 'card_rate' => 2000, 'fee' => 0, 'funds' => ['bonds'], 'fund_fee' => 110],
        'magritte' => ['name' => 'Banque Magritte', 'country' => 'belgium', 'city' => 'brussel', 'founded' => 1929, 'colour' => '#39a88f',
            'checking' => 0, 'savings' => 125, 'savings_cap' => 5000000, 'deposits' => [3 => 175, 6 => 200, 12 => 225], 'loan' => 25, 'down' => 0.0, 'debt' => 25000000,
            'max_months' => 72, 'opening' => 0.01, 'early' => 0.01, 'deliveries' => 12, 'card' => 300000, 'card_rate' => 1800, 'fee' => 500, 'funds' => ['bonds', 'freight'], 'fund_fee' => 90,
            'company' => ['loan' => -200, 'debt' => 200000000, 'card' => 3500000]],
        'kronor' => ['name' => 'Tre Kronor Bank', 'country' => 'sweden', 'city' => 'stockholm', 'founded' => 1924, 'colour' => '#6ea62f',
            'checking' => 0, 'savings' => 200, 'savings_cap' => 7500000, 'deposits' => [3 => 300, 6 => 350, 12 => 400], 'loan' => 10, 'down' => 0.0, 'debt' => 25000000,
            'max_months' => 72, 'opening' => 0.01, 'early' => 0.01, 'deliveries' => 12, 'card' => 300000, 'card_rate' => 1700, 'fee' => 300, 'funds' => ['electric', 'bonds'], 'fund_fee' => 50],
    ];

    /** Fondos: rentabilidad media anual y cuánto se mueven en un mes (desviación típica), en tanto por uno. */
    public const FUNDS = [
        'bonds' => ['mean' => 0.030, 'risk' => 0.004],
        'freight' => ['mean' => 0.055, 'risk' => 0.018],
        'electric' => ['mean' => 0.080, 'risk' => 0.045],
    ];

    /** Lo que mejora para una empresa. */
    private const COMPANY = ['loan' => -75, 'savings' => 25, 'deposits' => 25, 'debt' => 3, 'card' => 3, 'savings_cap' => 3, 'opening' => 0.75];

    /** Clientes de media imaginarios en cada banco: con pocos jugadores, uno más no lo cambia todo. */
    private const BASE_CLIENTS = 5;
    /** Lo que mueve la demanda como mucho. */
    private const DEMAND = ['loan' => 75, 'savings' => 50, 'deposits' => 50, 'debt' => 0.2];

    /** @var array<string, int>|null */
    private ?array $clients = null;

    public function __construct(private readonly \PDO $db)
    {
    }

    /** @return array<string, int> clientes de cada banco, sin las cuentas dadas de baja */
    public function clients(): array
    {
        if ($this->clients === null) {
            $q = $this->db->query(
                "SELECT b.bank_code, COUNT(*) FROM bank_customers b LEFT JOIN companies c ON b.owner_type = 'company' AND c.id = b.owner_id
                 JOIN players p ON p.id = IF(b.owner_type = 'company', c.owner_player_id, b.owner_id) JOIN users u ON u.id = p.user_id AND u.deleted_at IS NULL
                 GROUP BY b.bank_code"
            );
            $this->clients = array_map('intval', $q->fetchAll(\PDO::FETCH_KEY_PAIR)) + array_fill_keys(array_keys(self::ALL), 0);
        }
        return $this->clients;
    }

    /** Demanda de un banco, de -1 (casi nadie) a 1 (el doble de clientes que la media o más). */
    public static function demand(int $clients, int $total): float
    {
        $average = $total / count(self::ALL) + self::BASE_CLIENTS;
        return max(-1.0, min(1.0, ($clients + self::BASE_CLIENTS) / $average - 1));
    }

    /** Condiciones de hoy para un titular ('player' o 'company'). */
    public function conditions(string $code, string $ownerType): array
    {
        $clients = $this->clients();
        return self::terms($code, $ownerType, self::demand($clients[$code], array_sum($clients))) + ['clients' => $clients[$code]];
    }

    public static function terms(string $code, string $ownerType, float $demand = 0.0): array
    {
        $b = self::ALL[$code];
        if ($ownerType === 'company') {
            $c = self::COMPANY;
            $b = array_merge($b, [
                'loan' => $b['loan'] + $c['loan'], 'savings' => $b['savings'] + $c['savings'], 'debt' => $b['debt'] * $c['debt'],
                'deposits' => array_map(static fn (int $bp) => $bp + $c['deposits'], $b['deposits']),
                'card' => $b['card'] * $c['card'], 'savings_cap' => $b['savings_cap'] * $c['savings_cap'], 'opening' => $b['opening'] * $c['opening'],
            ], $b['company'] ?? []);
        }
        unset($b['company']);
        // De cinco en cinco puntos básicos, como los tipos de verdad
        $move = static fn (int $max): int => (int) round($demand * $max / 5) * 5;
        $b['loan'] += $move(self::DEMAND['loan']);
        $b['savings'] = max(0, $b['savings'] - $move(self::DEMAND['savings']));
        $b['deposits'] = array_map(static fn (int $bp) => max(0, $bp - $move(self::DEMAND['deposits'])), $b['deposits']);
        $b['debt'] = (int) round($b['debt'] * (1 - $demand * self::DEMAND['debt']) / 100000) * 100000;
        return ['code' => $code, 'segment' => $ownerType, 'demand' => $demand] + $b;
    }

    /** Interés más bajo y más alto de sus préstamos. @return array{0:int, 1:int} */
    public static function loanRange(array $terms): array
    {
        return [Loans::bankRate(min(Loans::RATES), $terms), Loans::bankRate(max(Loans::RATES), $terms)];
    }

    /** Banco del titular; null si no ha elegido ninguno. */
    public function customer(string $ownerType, int $ownerId): ?array
    {
        $q = $this->db->prepare('SELECT * FROM bank_customers WHERE owner_type = ? AND owner_id = ?');
        $q->execute([$ownerType, $ownerId]);
        return $q->fetch() ?: null;
    }
}
