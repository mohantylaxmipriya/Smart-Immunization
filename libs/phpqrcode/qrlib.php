<?php
/**
 * Pure-PHP QR Code Library (ISO/IEC 18004 Compliant)
 * Supports Versions 1-10, Byte Mode, Error Correction Level M,
 * Reed-Solomon GF(256), Optimal Masking, PNG (via GD) & Vector SVG output.
 */

if (!defined('QR_ECLEVEL_M')) {
    define('QR_ECLEVEL_M', 'M');
}

class QRcode
{
    // Level M specs for Versions 1..10:
    // [totalDataCodewords, ecPerBlock, [[numBlocks, dataPerBlock], ...], alignmentCoords, remainderBits]
    private const SPECS = [
        1  => [16,  10, [[1, 16]],           [],           0],
        2  => [28,  16, [[1, 28]],           [6, 18],      7],
        3  => [44,  26, [[1, 44]],           [6, 22],      7],
        4  => [64,  18, [[2, 32]],           [6, 26],      7],
        5  => [86,  24, [[2, 43]],           [6, 30],      7],
        6  => [108, 16, [[4, 27]],           [6, 34],      7],
        7  => [124, 18, [[4, 31]],           [6, 22, 38],  0],
        8  => [154, 22, [[2, 38], [2, 39]],  [6, 24, 42],  0],
        9  => [182, 22, [[3, 36], [2, 37]],  [6, 26, 46],  0],
        10 => [216, 26, [[4, 43], [1, 44]],  [6, 28, 50],  0],
    ];

    private static array $gfExp = [];
    private static array $gfLog = [];
    private static bool $gfInitialized = false;

    private static function initGF(): void
    {
        if (self::$gfInitialized) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$gfExp[$i] = $x;
            self::$gfLog[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$gfExp[$i] = self::$gfExp[$i - 255];
        }
        self::$gfInitialized = true;
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    private static function rsGeneratorPoly(int $degree): array
    {
        self::initGF();
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $factor = self::$gfExp[$i];
            foreach ($poly as $j => $coef) {
                $next[$j] ^= $coef;
                $next[$j + 1] ^= self::gfMul($coef, $factor);
            }
            $poly = $next;
        }
        return $poly;
    }

    private static function rsEncode(array $data, int $ecCount): array
    {
        $gen = self::rsGeneratorPoly($ecCount);
        $buffer = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $buffer[$i];
            if ($coef !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $buffer[$i + $j] ^= self::gfMul($gen[$j], $coef);
                }
            }
        }
        return array_slice($buffer, $dataLen);
    }

    private static function chooseVersion(int $byteLen): int
    {
        foreach (self::SPECS as $ver => $spec) {
            $totalBits = $spec[0] * 8;
            $ccBits = ($ver <= 9) ? 8 : 16;
            $maxBytes = intdiv($totalBits - 4 - $ccBits, 8);
            if ($byteLen <= $maxBytes) {
                return $ver;
            }
        }
        throw new RuntimeException('QR payload exceeds supported length (max 213 bytes).');
    }

    private static function buildCodewords(string $text, int $version): array
    {
        [$totalDataCw, $ecPerBlock, $blockGroups] = self::SPECS[$version];
        $bytes = array_values(unpack('C*', $text));
        $len = count($bytes);
        $ccBits = ($version <= 9) ? 8 : 16;

        $bits = [];
        $pushBits = static function (int $val, int $count) use (&$bits): void {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        // Mode 0100 (Byte)
        $pushBits(0b0100, 4);
        $pushBits($len, $ccBits);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $capacityBits = $totalDataCw * 8;
        $termLen = min(4, $capacityBits - count($bits));
        $pushBits(0, $termLen);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $dataCodewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $cw = 0;
            for ($j = 0; $j < 8; $j++) {
                $cw = ($cw << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $cw;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $totalDataCw) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // Split into blocks & compute Reed-Solomon EC
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        foreach ($blockGroups as [$numBlocks, $dataLen]) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $blk = array_slice($dataCodewords, $offset, $dataLen);
                $offset += $dataLen;
                $dataBlocks[] = $blk;
                $ecBlocks[] = self::rsEncode($blk, $ecPerBlock);
            }
        }

        // Interleave data codewords, then EC codewords
        $result = [];
        $maxDataLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $blk) {
                if (isset($blk[$i])) {
                    $result[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ec) {
                $result[] = $ec[$i];
            }
        }

        return $result;
    }

    private static function placeFinder(array &$matrix, array &$reserved, int $row, int $col, int $size): void
    {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $rr = $row + $r;
                $cc = $col + $c;
                if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) {
                    continue;
                }
                $isBorder = ($r === -1 || $r === 7 || $c === -1 || $c === 7);
                $isOuter = ($r === 0 || $r === 6 || $c === 0 || $c === 6);
                $isInner = ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4);
                $matrix[$rr][$cc] = (!$isBorder && ($isOuter || $isInner)) ? 1 : 0;
                $reserved[$rr][$cc] = true;
            }
        }
    }

    private static function placeAlignment(array &$matrix, array &$reserved, int $row, int $col): void
    {
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $val = (abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0)) ? 1 : 0;
                $matrix[$row + $r][$col + $c] = $val;
                $reserved[$row + $r][$col + $c] = true;
            }
        }
    }

    private static function formatBits(int $mask): int
    {
        // Level M = 00
        $data = (0b00 << 3) | $mask;
        $d = $data << 10;
        $gen = 0x537;
        for ($i = 14; $i >= 10; $i--) {
            if (($d >> $i) & 1) {
                $d ^= ($gen << ($i - 10));
            }
        }
        return (($data << 10) | $d) ^ 0x5412;
    }

    private static function versionBits(int $version): int
    {
        $d = $version << 12;
        $gen = 0x1F25;
        for ($i = 17; $i >= 12; $i--) {
            if (($d >> $i) & 1) {
                $d ^= ($gen << ($i - 12));
            }
        }
        return ($version << 12) | $d;
    }

    private static function applyFormatAndVersion(array &$matrix, int $version, int $mask, int $size): void
    {
        $fmt = self::formatBits($mask);
        for ($i = 0; $i < 15; $i++) {
            $bit = ($fmt >> $i) & 1;
            // Around top-left
            if ($i < 6) {
                $matrix[8][$i] = $bit;
            } elseif ($i === 6) {
                $matrix[8][7] = $bit;
            } elseif ($i === 7) {
                $matrix[8][8] = $bit;
            } elseif ($i === 8) {
                $matrix[7][8] = $bit;
            } else {
                $matrix[14 - $i][8] = $bit;
            }

            // Bottom-left & top-right
            if ($i < 8) {
                $matrix[$size - 1 - $i][8] = $bit;
            } else {
                $matrix[8][$size - 15 + $i] = $bit;
            }
        }
        $matrix[$size - 8][8] = 1; // Dark module

        if ($version >= 7) {
            $vbits = self::versionBits($version);
            for ($i = 0; $i < 18; $i++) {
                $bit = ($vbits >> $i) & 1;
                $r = intdiv($i, 3);
                $c = $size - 11 + ($i % 3);
                $matrix[$r][$c] = $bit;
                $matrix[$c][$r] = $bit;
            }
        }
    }

    private static function maskCondition(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
            5 => (($r * $c) % 2 + ($r * $c) % 3) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    private static function penaltyScore(array $m, int $size): int
    {
        $penalty = 0;
        // N1: consecutive modules in row/col
        for ($r = 0; $r < $size; $r++) {
            $run = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($m[$r][$c] === $m[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $penalty += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $penalty += 3 + ($run - 5);
            }
        }
        for ($c = 0; $c < $size; $c++) {
            $run = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($m[$r][$c] === $m[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $penalty += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $penalty += 3 + ($run - 5);
            }
        }
        // N2: 2x2 blocks
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $m[$r][$c];
                if ($v === $m[$r][$c + 1] && $v === $m[$r + 1][$c] && $v === $m[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }
        return $penalty;
    }

    /**
     * Generate 2D binary QR matrix (1 = dark module, 0 = light module).
     */
    public static function matrix(string $text): array
    {
        $version = self::chooseVersion(strlen($text));
        $size = 17 + 4 * $version;
        [, , , $alignCoords, $remainderBits] = self::SPECS[$version];

        $matrix = array_fill(0, $size, array_fill(0, $size, 0));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // 1. Finder patterns
        self::placeFinder($matrix, $reserved, 0, 0, $size);
        self::placeFinder($matrix, $reserved, 0, $size - 7, $size);
        self::placeFinder($matrix, $reserved, $size - 7, 0, $size);

        // 2. Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            $matrix[6][$i] = $bit;
            $reserved[6][$i] = true;
            $matrix[$i][6] = $bit;
            $reserved[$i][6] = true;
        }

        // 3. Alignment patterns
        foreach ($alignCoords as $r) {
            foreach ($alignCoords as $c) {
                if ($reserved[$r][$c]) {
                    continue;
                }
                self::placeAlignment($matrix, $reserved, $r, $c);
            }
        }

        // 4. Reserve format & version areas
        for ($i = 0; $i < 9; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        if ($version >= 7) {
            for ($r = 0; $r < 6; $r++) {
                for ($c = $size - 11; $c < $size - 8; $c++) {
                    $reserved[$r][$c] = true;
                    $reserved[$c][$r] = true;
                }
            }
        }

        // 5. Build bit stream
        $codewords = self::buildCodewords($text, $version);
        $bitStream = [];
        foreach ($codewords as $cw) {
            for ($b = 7; $b >= 0; $b--) {
                $bitStream[] = ($cw >> $b) & 1;
            }
        }
        for ($i = 0; $i < $remainderBits; $i++) {
            $bitStream[] = 0;
        }

        // 6. Place data bits in zig-zag pattern
        $bitIdx = 0;
        $totalBits = count($bitStream);
        $up = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $up ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if (!$reserved[$row][$c]) {
                        $matrix[$row][$c] = ($bitIdx < $totalBits) ? $bitStream[$bitIdx++] : 0;
                    }
                }
            }
            $up = !$up;
        }

        // 7. Pick best mask (0..7)
        $bestMatrix = $matrix;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $matrix;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (!$reserved[$r][$c] && self::maskCondition($mask, $r, $c)) {
                        $cand[$r][$c] ^= 1;
                    }
                }
            }
            self::applyFormatAndVersion($cand, $version, $mask, $size);
            $score = self::penaltyScore($cand, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMatrix = $cand;
            }
        }

        return $bestMatrix;
    }

    /**
     * Render crisp SVG string (and optionally save to file).
     */
    public static function svg(string $text, ?string $outfile = null, int $moduleSize = 5, int $margin = 2): string
    {
        $matrix = self::matrix($text);
        $count = count($matrix);
        $dim = ($count + $margin * 2) * $moduleSize;

        $paths = [];
        for ($r = 0; $r < $count; $r++) {
            for ($c = 0; $c < $count; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = ($c + $margin) * $moduleSize;
                    $y = ($r + $margin) * $moduleSize;
                    $paths[] = "M{$x},{$y}h{$moduleSize}v{$moduleSize}h-{$moduleSize}z";
                }
            }
        }

        $svg = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" width="' . $dim . '" height="' . $dim . '" shape-rendering="crispEdges">'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<path d="' . implode('', $paths) . '" fill="#0f172a"/>'
            . '</svg>';

        if ($outfile !== null) {
            $dir = dirname($outfile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            file_put_contents($outfile, $svg);
        }

        return $svg;
    }

    /**
     * Render PNG image via GD (or output SVG if GD is unavailable).
     */
    public static function png(string $text, ?string $outfile = null, string $level = QR_ECLEVEL_M, int $pixelSize = 6, int $margin = 2): bool
    {
        if (!function_exists('imagecreate')) {
            if ($outfile !== null) {
                $svgPath = preg_replace('/\.png$/i', '.svg', $outfile);
                self::svg($text, $svgPath, $pixelSize, $margin);
            }
            return false;
        }

        $matrix = self::matrix($text);
        $count = count($matrix);
        $dim = ($count + $margin * 2) * $pixelSize;

        $img = imagecreate($dim, $dim);
        $white = imagecolorallocate($img, 255, 255, 255);
        $dark = imagecolorallocate($img, 15, 23, 42);
        imagefill($img, 0, 0, $white);

        for ($r = 0; $r < $count; $r++) {
            for ($c = 0; $c < $count; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x1 = ($c + $margin) * $pixelSize;
                    $y1 = ($r + $margin) * $pixelSize;
                    imagefilledrectangle($img, $x1, $y1, $x1 + $pixelSize - 1, $y1 + $pixelSize - 1, $dark);
                }
            }
        }

        if ($outfile !== null) {
            $dir = dirname($outfile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            imagepng($img, $outfile);
        } else {
            header('Content-Type: image/png');
            imagepng($img);
        }
        imagedestroy($img);
        return true;
    }
}
