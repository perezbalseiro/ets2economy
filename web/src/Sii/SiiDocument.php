<?php
declare(strict_types=1);

namespace Ets2Economy\Sii;

/**
 * Documento SII de texto ("SiiNunit") editable que conserva el orden de unidades y atributos.
 *
 * Los arrays se guardan como lista de valores y se serializan con el formato del juego
 * ("nombre: N" seguido de "nombre[i]: valor").
 */
final class SiiDocument
{
    /** @var array<int, array{class:string, id:string, attributes:array<string, string|list<string>>}> con huecos si se quitan unidades */
    private array $units = [];
    /** @var array<string, int> id => posición */
    private array $index = [];

    public static function fromAny(string $data): self
    {
        $data = SiiCrypto::decrypt($data);
        if (BsiiDecoder::isBinary($data)) {
            $doc = new self();
            foreach ((new BsiiDecoder())->units($data) as $u) {
                $doc->add($u);
            }
            return $doc;
        }
        return self::parse($data);
    }

    public static function parse(string $text): self
    {
        $doc = new self();
        $current = null;
        foreach (preg_split('/\r?\n/', $text) as $raw) {
            $line = trim($raw);
            if ($line === '' || $line === 'SiiNunit' || $line === '{' || str_starts_with($line, '#') || str_starts_with($line, '//')) {
                continue;
            }
            if ($current === null) {
                if (preg_match('/^([\w.]+)\s*:\s*([\w.]+)\s*\{$/', $line, $m)) {
                    $current = ['class' => $m[1], 'id' => $m[2], 'attributes' => []];
                }
                continue; // incluye la llave final del fichero
            }
            if ($line === '}') {
                $doc->add($current);
                $current = null;
                continue;
            }
            if (!preg_match('/^(\w+)(?:\[(\d*)\])?\s*:\s*(.*)$/', $line, $m)) {
                throw new SiiException("Línea no reconocida en {$current['id']}: {$line}");
            }
            [, $name, $idx, $value] = $m;
            $value = self::repair($name, $value);
            if ($m[2] !== '' || str_contains($line, '[]')) {
                // "nombre: N" ya se leyó como escalar; al llegar el primer elemento pasa a array
                if (!is_array($current['attributes'][$name] ?? null)) {
                    $current['attributes'][$name] = [];
                }
                $current['attributes'][$name][] = $value;
            } else {
                // "nombre: 0" de un array vacío se guarda como "0": se serializa igual
                $current['attributes'][$name] = $value;
            }
        }
        return $doc;
    }

    /**
     * Las partidas que la web preparó hasta el 2026-12-26 llevan negativos en campos sin signo («Expecting unsigned value, found '-'»),
     * los valores vacíos como número y los giros con coma. Se corrigen al leerlas para poder seguir con ellas.
     */
    private static function repair(string $name, string $value): string
    {
        if ($value === '4294967295' || ($value === '65535' && $name === 'urgency') || ($value === '-1' && $name === 'online_job_id')) {
            return 'nil';
        }
        if ($name === 'company_check_hash' && $value[0] === '-') {
            return sprintf('%u', (int) $value);
        }
        return $value !== '' && $value[0] === '(' ? preg_replace('/^\(([^,;()]+), ([^,;()]+, [^,;()]+, [^,;()]+)\)$/', '($1; $2)', $value) : $value;
    }

    /** @param array{class:string, id:string, attributes:array<string, string|list<string>>} $unit */
    public function add(array $unit): void
    {
        $this->units[] = $unit;
        $this->index[$unit['id']] = array_key_last($this->units);
    }

    public function remove(string $id): void
    {
        if (isset($this->index[$id])) {
            unset($this->units[$this->index[$id]], $this->index[$id]);
        }
    }

    /** @return list<array{class:string, id:string, attributes:array<string, string|list<string>>}> */
    public function unitsOf(string $class): array
    {
        return array_values(array_filter($this->units, static fn ($u) => $u['class'] === $class));
    }

    public function first(string $class): ?array
    {
        foreach ($this->units as $u) {
            if ($u['class'] === $class) {
                return $u;
            }
        }
        return null;
    }

    public function byId(string $id): ?array
    {
        return isset($this->index[$id]) ? $this->units[$this->index[$id]] : null;
    }

    /** @return string|list<string>|null */
    public function get(string $id, string $attr): string|array|null
    {
        return $this->byId($id)['attributes'][$attr] ?? null;
    }

    /** @param string|list<string> $value */
    public function set(string $id, string $attr, string|array $value): void
    {
        if (!isset($this->index[$id])) {
            throw new SiiException("Unidad {$id} no encontrada");
        }
        $u = &$this->units[$this->index[$id]];
        if (!array_key_exists($attr, $u['attributes'])) {
            throw new SiiException("Atributo {$attr} no existe en {$id}");
        }
        $u['attributes'][$attr] = $value;
    }

    public function toText(): string
    {
        $out = ['SiiNunit', '{'];
        foreach ($this->units as $u) {
            $out[] = $u['class'] . ' : ' . $u['id'] . ' {';
            foreach ($u['attributes'] as $name => $value) {
                if (is_array($value)) {
                    $out[] = ' ' . $name . ': ' . count($value);
                    foreach ($value as $i => $v) {
                        $out[] = ' ' . $name . '[' . $i . ']: ' . $v;
                    }
                } else {
                    $out[] = ' ' . $name . ': ' . $value;
                }
            }
            $out[] = '}';
            $out[] = '';
        }
        $out[] = '}';
        return implode("\n", $out) . "\n";
    }
}
