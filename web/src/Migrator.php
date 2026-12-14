<?php
declare(strict_types=1);

namespace Ets2Economy;

/**
 * Aplica en orden los ficheros migrations/NNNN_nombre.sql que aún no se han aplicado.
 * Cada migración se registra en schema_migrations. Una migración ya aplicada no se vuelve a ejecutar:
 * para cambiar el esquema se añade un fichero nuevo, nunca se edita uno existente.
 */
final class Migrator
{
    public function __construct(private readonly \PDO $db, private readonly string $dir)
    {
    }

    /** @return list<string> migraciones aplicadas en esta llamada */
    public function migrate(): array
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version    VARCHAR(100) PRIMARY KEY,
                checksum   CHAR(64) NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $done = $this->db->query('SELECT version, checksum FROM schema_migrations')->fetchAll(\PDO::FETCH_KEY_PAIR);

        $files = glob(rtrim($this->dir, '/') . '/[0-9][0-9][0-9][0-9]_*.sql') ?: [];
        sort($files, SORT_STRING);
        $applied = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            $sql = (string) file_get_contents($file);
            $checksum = hash('sha256', $sql);
            if (isset($done[$version])) {
                if ($done[$version] !== $checksum) {
                    throw new \RuntimeException("La migración {$version} cambió después de aplicarse; crea una nueva en su lugar");
                }
                continue;
            }
            foreach (self::statements($sql) as $stmt) {
                $this->db->exec($stmt);
            }
            $this->db->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (?, ?)')->execute([$version, $checksum]);
            $applied[] = $version;
        }
        return $applied;
    }

    /** Divide un fichero SQL en sentencias (sin comentarios de línea; ';' al final de línea separa). */
    public static function statements(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\r?\n/', $sql),
            static fn (string $l) => !preg_match('/^\s*(--|#)/', $l)
        );
        $parts = preg_split('/;\s*(?:\r?\n|$)/', implode("\n", $lines));
        return array_values(array_filter(array_map('trim', $parts), static fn (string $s) => $s !== ''));
    }
}
