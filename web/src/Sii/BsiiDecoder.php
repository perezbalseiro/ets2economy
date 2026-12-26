<?php
declare(strict_types=1);

namespace Ets2Economy\Sii;

/**
 * Convierte un SII binario ("BSII", versiones 1 a 3) al formato de texto "SiiNunit".
 *
 * El juego carga ese texto sin problemas, así que el cliente solo necesita leer binario
 * y escribir texto.
 */
final class BsiiDecoder
{
    private const CHARS = '0123456789abcdefghijklmnopqrstuvwxyz_';

    private string $d;
    private int $p = 0;
    private int $version = 0;
    /** @var array<int, array{name:string, segments:list<array{type:int,name:string,ordinals:?array<int,string>}>}> */
    private array $structs = [];
    /** @var array<string, string> nombres ya descifrados: una partida repite los mismos miles de veces */
    private array $tokens = [];

    public static function isBinary(string $data): bool
    {
        return strncmp($data, 'BSII', 4) === 0;
    }

    public function toText(string $data): string
    {
        $out = ['SiiNunit', '{'];
        foreach ($this->units($data) as $unit) {
            $out[] = $unit['class'] . ' : ' . $unit['id'] . ' {';
            foreach ($unit['attributes'] as $name => $value) {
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

    /**
     * @return \Generator<array{class:string, id:string, attributes:array<string, string|list<string>>}>
     */
    public function units(string $data): \Generator
    {
        if (!self::isBinary($data)) {
            throw new SiiException('No es un fichero BSII');
        }
        $this->d = $data;
        $this->p = 4;
        $version = $this->version = $this->u32();
        if ($version < 1 || $version > 3) {
            throw new SiiException("Versión BSII no soportada: {$version}");
        }
        $this->structs = [];
        $len = strlen($data);
        while ($this->p < $len) {
            $blockType = $this->u32();
            if ($blockType === 0) {
                if ($this->u8() === 0) {
                    return; // fin de datos
                }
                $this->readStructure();
                continue;
            }
            if (!isset($this->structs[$blockType])) {
                throw new SiiException("Estructura {$blockType} desconocida en byte {$this->p}");
            }
            yield $this->readUnit($this->structs[$blockType]);
        }
    }

    private function readStructure(): void
    {
        $id = $this->u32();
        $name = $this->str();
        $segments = [];
        while (true) {
            $type = $this->u32();
            if ($type === 0) {
                break;
            }
            $segName = $this->str();
            $ordinals = null;
            if ($type === 0x37) {
                $ordinals = [];
                $n = $this->u32();
                for ($i = 0; $i < $n; $i++) {
                    $k = $this->u32();
                    $ordinals[$k] = $this->str();
                }
            }
            $segments[] = ['type' => $type, 'name' => $segName, 'ordinals' => $ordinals];
        }
        $this->structs[$id] = ['name' => $name, 'segments' => $segments];
    }

    /** @param array{name:string, segments:list<array{type:int,name:string,ordinals:?array<int,string>}>} $s */
    private function readUnit(array $s): array
    {
        $unit = ['class' => $s['name'], 'id' => $this->id(), 'attributes' => []];
        foreach ($s['segments'] as $seg) {
            $t = $seg['type'];
            if ($t === 0x37) {
                $k = $this->u32();
                $value = $seg['ordinals'][$k] ?? (string) $k;
            } elseif ($t % 2 === 0) {
                $n = $this->u32();
                $value = [];
                for ($i = 0; $i < $n; $i++) {
                    $value[] = $this->scalar($t - 1);
                }
            } else {
                $value = $this->scalar($t);
            }
            $unit['attributes'][$seg['name']] = $value;
        }
        return $unit;
    }

    private function scalar(int $t): string
    {
        switch ($t) {
            case 0x01: return $this->quote($this->str());
            case 0x03: return $this->token();
            case 0x05: return self::f($this->unpack('g', 4));
            case 0x07: return '(' . implode(', ', array_map([self::class, 'f'], $this->unpackN('g', 2))) . ')';
            case 0x09: return '(' . implode(', ', array_map([self::class, 'f'], $this->unpackN('g', 3))) . ')';
            case 0x11: return '(' . implode(', ', $this->unpackN('l', 3)) . ')';
            case 0x17: return vsprintf('(%s; %s, %s, %s)', array_map([self::class, 'f'], $this->unpackN('g', 4)));
            case 0x19:
                return $this->placement();
            case 0x25: return (string) $this->unpack('l', 4);
            case 0x27:
            case 0x2F: return self::orNil($this->u32(), 0xFFFFFFFF);
            case 0x29: return self::orNil($this->unpack('s', 2), 0x7FFF);
            case 0x2B: return self::orNil($this->unpack('v', 2), 0xFFFF);
            case 0x31: return (string) $this->unpack('q', 8);
            case 0x33:
                $v = $this->unpack('P', 8);
                return $v === -1 ? 'nil' : sprintf('%u', $v); // PHP lo lee con signo y ETS2 no admite uno negativo
            case 0x35: return $this->u8() ? 'true' : 'false';
            case 0x39:
            case 0x3B:
            case 0x3D: return $this->id();
        }
        throw new SiiException(sprintf('Tipo de valor 0x%02X no soportado en byte %d', $t, $this->p));
    }

    /**
     * Posición + rotación: "(x, y, z) (w; x, y, z)".
     * En BSII v2+ el cuarto valor es un float con un entero dentro: los bloques de 512 m de X (12 bits bajos) y de Z (los 12
     * siguientes), los dos sumados a 2048.
     */
    private function placement(): string
    {
        $at = $this->take(32);
        [$x, $y, $z] = array_values(unpack('g3', $this->d, $at));
        if ($this->version >= 2) {
            $bias = (int) unpack('g', $this->d, $at + 12)[1];
            $x += (($bias & 0xFFF) - 2048) * 512;
            $z += ((($bias >> 12) & 0xFFF) - 2048) * 512;
        }
        $q = array_map([self::class, 'f'], array_values(unpack('g4', $this->d, $at + 16)));
        return sprintf('(%s, %s, %s) (%s; %s, %s, %s)', self::f($x), self::f($y), self::f($z), $q[0], $q[1], $q[2], $q[3]);
    }

    private function id(): string
    {
        $n = $this->u8();
        if ($n === 0xFF) {
            // Formato del juego: grupos de 4 cifras hex separados por puntos, sin los ceros de delante.
            $hex = ltrim(implode('.', str_split(bin2hex(strrev(substr($this->d, $this->take(8), 8))), 4)), '0.');
            return '_nameless.' . ($hex !== '' ? $hex : '0');
        }
        if ($n === 0) {
            return 'null';
        }
        $parts = [];
        for ($i = 0; $i < $n; $i++) {
            $parts[] = $this->token();
        }
        return implode('.', $parts);
    }

    /** Cadena codificada en base 38 dentro de un uint64 (sin GMP: división larga en dos mitades de 32 bits). */
    private function token(): string
    {
        $raw = substr($this->d, $this->take(8), 8);
        if (isset($this->tokens[$raw])) {
            return $this->tokens[$raw];
        }
        [, $lo, $hi] = unpack('V2', $raw);
        $out = '';
        while ($hi > 0 || $lo > 0) {
            $r = $hi % 38;
            $hi = intdiv($hi, 38);
            $cur = ($r << 32) | $lo;
            $lo = intdiv($cur, 38);
            $i = $cur % 38;
            $out .= $i > 0 ? self::CHARS[$i - 1] : '';
        }
        return $this->tokens[$raw] = $out === '' ? '""' : $out;
    }

    private function quote(string $s): string
    {
        return '"' . addcslashes($s, "\"\\") . '"';
    }

    /** Al valor vacío de cada tipo de entero el juego lo llama nil. */
    private static function orNil(int $v, int $empty): string
    {
        return $v === $empty ? 'nil' : (string) $v;
    }

    /** Enteros exactos en decimal; el resto en la notación hexadecimal del juego (&xxxxxxxx), sin pérdida. */
    private static function f(float $v): string
    {
        if (is_finite($v) && floor($v) === $v && abs($v) < 1e7) {
            return (string) (int) $v;
        }
        return '&' . bin2hex(strrev(pack('g', $v)));
    }

    private function take(int $n): int
    {
        if ($this->p + $n > strlen($this->d)) {
            throw new SiiException('Fin de fichero inesperado');
        }
        $at = $this->p;
        $this->p += $n;
        return $at;
    }

    private function u8(): int
    {
        return ord($this->d[$this->take(1)]);
    }

    private function u32(): int
    {
        return unpack('V', $this->d, $this->take(4))[1];
    }

    private function str(): string
    {
        $n = $this->u32();
        return substr($this->d, $this->take($n), $n);
    }

    private function unpack(string $f, int $size): int|float
    {
        return unpack($f, $this->d, $this->take($size))[1];
    }

    /** @return list<int|float> */
    private function unpackN(string $f, int $count): array
    {
        $size = in_array($f, ['g', 'l', 'V'], true) ? 4 : 8;
        return array_values(unpack($f . $count, $this->d, $this->take($size * $count)));
    }
}
