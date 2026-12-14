<?php
declare(strict_types=1);

namespace Ets2Economy\Security;

/**
 * Generador de códigos QR (ISO/IEC 18004) en SVG, sin dependencias, para enseñar el secreto de la verificación
 * en dos pasos. Se hace en el servidor a propósito: mandar el secreto a un servicio externo de QR lo filtraría.
 * Modo byte, corrección de errores M, versiones 1 a 20 (hasta 666 bytes, de sobra para una URI otpauth).
 */
final class QrCode
{
    /** Por versión (nivel M): [ecc por bloque, bloques grupo 1, datos grupo 1, bloques grupo 2, datos grupo 2]. */
    private const EC_M = [
        1 => [10, 1, 16, 0, 0], 2 => [16, 1, 28, 0, 0], 3 => [26, 1, 44, 0, 0], 4 => [18, 2, 32, 0, 0],
        5 => [24, 2, 43, 0, 0], 6 => [16, 4, 27, 0, 0], 7 => [18, 4, 31, 0, 0], 8 => [22, 2, 38, 2, 39],
        9 => [22, 3, 36, 2, 37], 10 => [26, 4, 43, 1, 44], 11 => [30, 1, 50, 4, 51], 12 => [22, 6, 36, 2, 37],
        13 => [22, 8, 37, 1, 38], 14 => [24, 4, 40, 5, 41], 15 => [24, 5, 41, 5, 42], 16 => [28, 7, 45, 3, 46],
        17 => [28, 10, 46, 1, 47], 18 => [26, 9, 43, 4, 44], 19 => [26, 3, 44, 11, 45], 20 => [26, 3, 41, 13, 42],
    ];
    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38],
        8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50], 11 => [6, 30, 54], 12 => [6, 32, 58],
        13 => [6, 34, 62], 14 => [6, 26, 46, 66], 15 => [6, 26, 48, 70], 16 => [6, 26, 50, 74],
        17 => [6, 30, 54, 78], 18 => [6, 30, 56, 82], 19 => [6, 30, 58, 86], 20 => [6, 34, 62, 90],
    ];

    private int $size;
    /** @var list<list<bool>> [y][x] */
    private array $mod = [];
    /** @var list<list<bool>> */
    private array $fn = [];

    private function __construct(public readonly int $version)
    {
        $this->size = $version * 4 + 17;
        $this->mod = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fn = $this->mod;
    }

    public static function encode(string $data): self
    {
        $len = strlen($data);
        foreach (self::EC_M as $v => [$ecc, $b1, $d1, $b2, $d2]) {
            $capacityBits = ($b1 * $d1 + $b2 * $d2) * 8;
            if (4 + ($v < 10 ? 8 : 16) + $len * 8 <= $capacityBits) {
                $qr = new self($v);
                $qr->build($data);
                return $qr;
            }
        }
        throw new \InvalidArgumentException('Texto demasiado largo para un QR');
    }

    /** @return list<list<bool>> matriz [fila][columna], true = módulo oscuro */
    public function matrix(): array
    {
        return $this->mod;
    }

    public function svg(int $px = 240, string $label = ''): string
    {
        $q = 4; // zona tranquila
        $n = $this->size + 2 * $q;
        $d = '';
        foreach ($this->mod as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $d .= 'M' . ($x + $q) . ' ' . ($y + $q) . 'h1v1h-1z';
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" width="' . $px . '" height="' . $px
            . '" shape-rendering="crispEdges" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '">'
            . '<rect width="' . $n . '" height="' . $n . '" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
    }

    // ------------------------------------------------------------------

    private function build(string $data): void
    {
        [$ecc, $b1, $d1, $b2, $d2] = self::EC_M[$this->version];
        $capacity = $b1 * $d1 + $b2 * $d2;

        // flujo de bits: modo byte, longitud, datos, terminador y relleno
        $bits = '0100' . str_pad(decbin(strlen($data)), $this->version < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($data) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $cw = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($cw) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $cw[] = $pad;
        }

        // bloques con su corrección Reed-Solomon, intercalados
        $div = self::rsDivisor($ecc);
        $blocks = [];
        $pos = 0;
        foreach ([[$b1, $d1], [$b2, $d2]] as [$count, $size]) {
            for ($i = 0; $i < $count; $i++) {
                $chunk = array_slice($cw, $pos, $size);
                $pos += $size;
                $blocks[] = [$chunk, self::rsRemainder($chunk, $div)];
            }
        }
        $final = [];
        for ($i = 0, $max = max($d1, $d2); $i < $max; $i++) {
            foreach ($blocks as [$dat]) {
                if ($i < count($dat)) {
                    $final[] = $dat[$i];
                }
            }
        }
        for ($i = 0; $i < $ecc; $i++) {
            foreach ($blocks as [, $ec]) {
                $final[] = $ec[$i];
            }
        }

        $this->drawFunctionPatterns();
        $this->drawCodewords($final);
        $best = 0;
        $bestScore = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->applyMask($m);
            $this->drawFormat($m);
            $score = $this->penalty();
            if ($score < $bestScore) {
                [$best, $bestScore] = [$m, $score];
            }
            $this->applyMask($m); // deshacer (XOR)
        }
        $this->applyMask($best);
        $this->drawFormat($best);
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->mod[$y][$x] = $dark;
        $this->fn[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $s && $y >= 0 && $y < $s) {
                        $dist = max(abs($dx), abs($dy));
                        $this->set($x, $y, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }
        $al = self::ALIGN[$this->version];
        $n = count($al);
        foreach ($al as $i => $ax) {
            foreach ($al as $j => $ay) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormat(0); // reserva las zonas; se reescribe al elegir máscara
        if ($this->version >= 7) {
            $rem = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($this->version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $s - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $bit);
                $this->set($b, $a, $bit);
            }
        }
    }

    private function drawFormat(int $mask): void
    {
        $data = (0b00 << 3) | $mask; // nivel M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = static fn (int $i) => (($bits >> $i) & 1) === 1;
        $s = $this->size;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($s - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $s - 15 + $i, $bit($i));
        }
        $this->set(8, $s - 8, true);
    }

    private function drawCodewords(array $data): void
    {
        $s = $this->size;
        $i = 0;
        $total = count($data) * 8;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $s; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = (($right + 1) & 2) === 0 ? $s - 1 - $vert : $vert;
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $m): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->fn[$y][$x]) {
                    continue;
                }
                $flip = match ($m) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($flip) {
                    $this->mod[$y][$x] = !$this->mod[$y][$x];
                }
            }
        }
    }

    /** Penalización simplificada (rachas, bloques 2x2 y equilibrio de oscuros) para elegir la máscara. */
    private function penalty(): int
    {
        $s = $this->size;
        $p = 0;
        $dark = 0;
        for ($a = 0; $a < $s; $a++) {
            $runH = $runV = 1;
            for ($b = 1; $b < $s; $b++) {
                foreach ([[$this->mod[$a][$b], $this->mod[$a][$b - 1], &$runH], [$this->mod[$b][$a], $this->mod[$b - 1][$a], &$runV]] as [$cur, $prev, &$run]) {
                    if ($cur === $prev) {
                        $run++;
                        if ($run === 5) {
                            $p += 3;
                        } elseif ($run > 5) {
                            $p++;
                        }
                    } else {
                        $run = 1;
                    }
                }
                unset($run);
            }
        }
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                $c = $this->mod[$y][$x];
                $dark += $c ? 1 : 0;
                if ($x < $s - 1 && $y < $s - 1 && $c === $this->mod[$y][$x + 1] && $c === $this->mod[$y + 1][$x] && $c === $this->mod[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        return $p + intdiv(abs($dark * 20 - $s * $s * 10), $s * $s) * 10;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function rsDivisor(int $degree): array
    {
        $r = array_fill(0, $degree, 0);
        $r[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $r[$j] = self::gfMul($r[$j], $root);
                if ($j + 1 < $degree) {
                    $r[$j] ^= $r[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $r;
    }

    private static function rsRemainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($div as $i => $coef) {
                $r[$i] ^= self::gfMul($coef, $factor);
            }
        }
        return $r;
    }
}
