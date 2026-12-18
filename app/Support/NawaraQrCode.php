<?php

namespace App\Support;

use InvalidArgumentException;

class NawaraQrCode
{
    /**
     * Return a Model 2 QR matrix (error correction level L, mask 0).
     * Versions 5 and 6 cover the short verification URLs used by NAWARA.
     *
     * @return array<int, array<int, bool>>
     */
    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = count($bytes) <= 106 ? 5 : (count($bytes) <= 134 ? 6 : 0);

        if ($version === 0) {
            throw new InvalidArgumentException('Verification URL terlalu panjang untuk QR NAWARA.');
        }

        $blockDataLengths = $version === 5 ? [108] : [68, 68];
        $eccLength = $version === 5 ? 26 : 18;
        $dataCapacity = array_sum($blockDataLengths);
        $bits = [];

        self::appendBits($bits, 0b0100, 4);
        self::appendBits($bits, count($bytes), 8);

        foreach ($bytes as $byte) {
            self::appendBits($bits, $byte, 8);
        }

        $capacityBits = $dataCapacity * 8;
        self::appendBits($bits, 0, min(4, $capacityBits - count($bits)));

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $data = [];

        for ($i = 0; $i < count($bits); $i += 8) {
            $value = 0;

            for ($j = 0; $j < 8; $j++) {
                $value = ($value << 1) | $bits[$i + $j];
            }

            $data[] = $value;
        }

        $pad = [0xEC, 0x11];
        $padIndex = 0;

        while (count($data) < $dataCapacity) {
            $data[] = $pad[$padIndex++ % 2];
        }

        [$exp, $log] = self::gfTables();
        $blocks = [];
        $offset = 0;

        foreach ($blockDataLengths as $length) {
            $block = array_slice($data, $offset, $length);
            $offset += $length;
            $blocks[] = [$block, self::reedSolomon($block, $eccLength, $exp, $log)];
        }

        $codewords = [];
        $maxData = max($blockDataLengths);

        for ($i = 0; $i < $maxData; $i++) {
            foreach ($blocks as [$block]) {
                if (isset($block[$i])) {
                    $codewords[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $eccLength; $i++) {
            foreach ($blocks as [, $ecc]) {
                $codewords[] = $ecc[$i];
            }
        }

        $size = 17 + 4 * $version;
        $matrix = array_fill(0, $size, array_fill(0, $size, null));

        self::finder($matrix, 0, 0);
        self::finder($matrix, $size - 7, 0);
        self::finder($matrix, 0, $size - 7);

        $alignment = $version === 5 ? 30 : 34;
        foreach ([6, $alignment] as $centerY) {
            foreach ([6, $alignment] as $centerX) {
                // The three finder corners already occupy (6,6), (6,max), and (max,6).
                if ($centerX === 6 && $centerY === 6) {
                    continue;
                }

                self::alignment($matrix, $centerX, $centerY);
            }
        }

        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2) === 0;

            if ($matrix[6][$i] === null) {
                $matrix[6][$i] = $dark;
            }

            if ($matrix[$i][6] === null) {
                $matrix[$i][6] = $dark;
            }
        }

        self::formatInfo($matrix, 0);
        self::mapData($matrix, $codewords);

        return $matrix;
    }

    private static function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    private static function gfTables(): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $value = 1;

        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $value;
            $log[$value] = $i;
            $value <<= 1;

            if (($value & 0x100) !== 0) {
                $value ^= 0x11D;
            }
        }

        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        return [$exp, $log];
    }

    private static function gfMultiply(int $a, int $b, array $exp, array $log): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return $exp[$log[$a] + $log[$b]];
    }

    private static function polynomialMultiply(array $a, array $b, array $exp, array $log): array
    {
        $result = array_fill(0, count($a) + count($b) - 1, 0);

        foreach ($a as $i => $av) {
            foreach ($b as $j => $bv) {
                $result[$i + $j] ^= self::gfMultiply($av, $bv, $exp, $log);
            }
        }

        return $result;
    }

    private static function reedSolomon(array $data, int $degree, array $exp, array $log): array
    {
        $generator = [1];

        for ($i = 0; $i < $degree; $i++) {
            $generator = self::polynomialMultiply($generator, [1, $exp[$i]], $exp, $log);
        }

        $message = array_merge($data, array_fill(0, $degree, 0));

        for ($i = 0; $i < count($data); $i++) {
            $coefficient = $message[$i];

            if ($coefficient === 0) {
                continue;
            }

            foreach ($generator as $j => $factor) {
                $message[$i + $j] ^= self::gfMultiply($factor, $coefficient, $exp, $log);
            }
        }

        return array_slice($message, count($data));
    }

    private static function finder(array &$matrix, int $x, int $y): void
    {
        $size = count($matrix);

        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $xx = $x + $dx;
                $yy = $y + $dy;

                if ($xx < 0 || $yy < 0 || $xx >= $size || $yy >= $size) {
                    continue;
                }

                if ($dx === -1 || $dx === 7 || $dy === -1 || $dy === 7) {
                    $matrix[$yy][$xx] = false;
                } else {
                    $matrix[$yy][$xx] = (
                        $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                        || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                    );
                }
            }
        }
    }

    private static function alignment(array &$matrix, int $centerX, int $centerY): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $matrix[$centerY + $dy][$centerX + $dx] = max(abs($dx), abs($dy)) !== 1;
            }
        }
    }

    private static function formatInfo(array &$matrix, int $mask): void
    {
        $size = count($matrix);
        $data = (1 << 3) | $mask; // Error correction level L.
        $value = $data << 10;
        $generator = 0x537;

        for ($i = 14; $i >= 10; $i--) {
            if ((($value >> $i) & 1) !== 0) {
                $value ^= $generator << ($i - 10);
            }
        }

        $bits = (($data << 10) | $value) ^ 0x5412;

        for ($i = 0; $i < 15; $i++) {
            $dark = (($bits >> $i) & 1) !== 0;

            if ($i < 6) {
                $matrix[$i][8] = $dark;
            } elseif ($i < 8) {
                $matrix[$i + 1][8] = $dark;
            } else {
                $matrix[$size - 15 + $i][8] = $dark;
            }

            if ($i < 8) {
                $matrix[8][$size - $i - 1] = $dark;
            } elseif ($i < 9) {
                $matrix[8][15 - $i] = $dark;
            } else {
                $matrix[8][15 - $i - 1] = $dark;
            }
        }

        $matrix[$size - 8][8] = true;
    }

    private static function mapData(array &$matrix, array $codewords): void
    {
        $size = count($matrix);
        $row = $size - 1;
        $direction = -1;
        $bitIndex = 7;
        $byteIndex = 0;

        for ($column = $size - 1; $column > 0; $column -= 2) {
            $pairColumn = $column <= 6 ? $column - 1 : $column;

            while (true) {
                for ($x = $pairColumn; $x >= $pairColumn - 1; $x--) {
                    if ($matrix[$row][$x] !== null) {
                        continue;
                    }

                    $dark = false;

                    if ($byteIndex < count($codewords)) {
                        $dark = (($codewords[$byteIndex] >> $bitIndex) & 1) === 1;
                    }

                    // Mask pattern 0: (row + column) mod 2 = 0.
                    if ((($row + $x) % 2) === 0) {
                        $dark = !$dark;
                    }

                    $matrix[$row][$x] = $dark;
                    $bitIndex--;

                    if ($bitIndex < 0) {
                        $byteIndex++;
                        $bitIndex = 7;
                    }
                }

                $row += $direction;

                if ($row < 0 || $row >= $size) {
                    $row -= $direction;
                    $direction = -$direction;
                    break;
                }
            }
        }
    }
}
