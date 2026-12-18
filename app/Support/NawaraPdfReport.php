<?php

namespace App\Support;

class NawaraPdfReport
{
    public static function render(array $lines, bool $confidential = false, string $documentTitle = 'LAPORAN RUANG CERITA', string $documentSubtitle = 'IDENTITAS MURID TIDAK DICANTUMKAN', ?string $verificationUrl = null, bool $customConfidentialTitle = false): string
    {
        $wrapped = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            // Split on Unicode characters so long messages cannot be cut in the
            // middle of a multibyte UTF-8 sequence before PDF encoding.
            $words = preg_split('/(\\s+)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$line];
            $current = '';
            foreach ($words as $word) {
                preg_match_all('/./us', $word, $characters);
                $wordLength = count($characters[0]);
                preg_match_all('/./us', $current, $currentCharacters);
                $currentLength = count($currentCharacters[0]);
                if ($current !== '' && $currentLength + $wordLength > 92) {
                    $wrapped[] = $current;
                    $current = '';
                }
                if ($wordLength > 92) {
                    $parts = array_chunk($characters[0], 92);
                    foreach ($parts as $partIndex => $part) {
                        $piece = implode('', $part);
                        if ($partIndex < count($parts) - 1) {
                            if ($current !== '') {
                                $wrapped[] = $current;
                                $current = '';
                            }
                            $wrapped[] = $piece;
                        } else {
                            $current .= $piece;
                        }
                    }
                } else {
                    $current .= $word;
                }
            }
            if ($current !== '' || $line === '') {
                $wrapped[] = $current;
            }
        }

        $maxLines = $verificationUrl !== null ? 36 : 42;
        $chunks = array_chunk($wrapped ?: ['Tidak ada data untuk ditampilkan.'], $maxLines);
        $qrMatrix = $verificationUrl !== null ? NawaraQrCode::matrix($verificationUrl) : null;
        $brandImages = self::loadBrandImages();
        $hasBrandImages = isset($brandImages['nawara'], $brandImages['school']);
        $objects = [];
        $pageIds = [];
        $fontId = 3 + (count($chunks) * 2);
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        foreach ($chunks as $index => $chunk) {
            $pageId = 3 + ($index * 2);
            $streamId = $pageId + 1;
            $pageIds[] = $pageId . ' 0 R';
            $watermark = $confidential ? 'RAHASIA - DOKUMEN INVESTIGASI KASUS' : 'NAWARA - INTERNAL';
            $watermark = iconv('UTF-8', 'Windows-1252//TRANSLIT', $watermark) ?: '';
            $watermark = str_replace(["\\\\", '(', ')'], ["\\\\\\\\", '\\(', '\\)'], $watermark);
            $commands = ["q", "0.97 0.96 0.92 rg", "0 0 595 842 re f", "Q",
                "q", "BT /F1 " . ($confidential ? "27" : "38") . " Tf 0.86 0.84 0.78 rg 0.819 0.574 -0.574 0.819 72 355 Tm (" . $watermark . ") Tj ET Q",
                "q", "0.06 0.15 0.31 rg", "0 780 595 62 re f", "Q",
                "q", "0.85 0.70 0.27 rg", "38 774 519 3 re f", "Q"];
            $title = $confidential && ! $customConfidentialTitle ? 'LAPORAN INVESTIGASI' : $documentTitle;
            $subtitle = $confidential && ! $customConfidentialTitle
                ? 'RAHASIA - DOKUMEN INVESTIGASI KASUS'
                : $documentSubtitle;
            if ($hasBrandImages) {
                $commands[] = 'q 0.96 0.95 0.90 rg 34 782 86 58 re f Q';
                $commands[] = 'q 0.96 0.95 0.90 rg 506 787 46 46 re f Q';
                $commands[] = 'q 78 0 0 55 38 783 cm /LogoNawara Do Q';
                $commands[] = 'q 41 0 0 42 508.5 789 cm /LogoSchool Do Q';
                $commands[] = self::text('STUDENT CARE & PROTECTION', 125, 812, 8, '0.91 0.92 0.95');
            } else {
                $commands[] = self::text('NAWARA', 38, 814, 19, '1 1 1');
                $commands[] = self::text('STUDENT CARE & PROTECTION', 38, 798, 7, '0.91 0.92 0.95');
            }
            $commands[] = self::text('SMP ISLAM AL AZHAR 52 BENGKULU', 320, 812, 8, '1 1 1');
            $commands[] = self::text('Dokumen laporan internal', 395, 798, 7, '0.91 0.92 0.95');
            $commands[] = self::text($title, 38, 744, 14, '0.06 0.15 0.31');
            $commands[] = self::text($subtitle, 38, 727, 8, '0.45 0.32 0.08');

            $y = 704;
            foreach ($chunk as $line) {
                if (preg_match('/^(INVESTIGASI PERCAKAPAN #|Percakapan #)/u', $line)) {
                    $commands[] = "q 0.06 0.15 0.31 rg 38 " . ($y - 3) . " 519 14 re f Q";
                    $commands[] = self::text($line, 45, $y + 1, 8, '1 1 1');
                } elseif (preg_match('/^[-=]{8,}$/', $line)) {
                    $commands[] = "q 0.85 0.70 0.27 rg 38 " . ($y + 5) . " 519 1 re f Q";
                } elseif (str_starts_with($line, 'CATATAN PRIVASI:') || str_starts_with($line, 'Berisi identitas murid')) {
                    $commands[] = "q 0.91 0.87 0.74 rg 38 " . ($y - 4) . " 519 16 re f Q";
                    $commands[] = self::text($line, 43, $y + 1, 7.5, '0.06 0.15 0.31');
                } else {
                    $commands[] = self::text($line, 38, $y, 8.5, '0.12 0.17 0.25');
                }
                $y -= 15;
            }
            if ($qrMatrix !== null) {
                $qrSize = count($qrMatrix);
                $module = 1.6;
                $qrX = 475;
                $qrY = 35;
                $qrExtent = ($qrSize + 8) * $module;

                // A four-module quiet zone keeps the code readable by scanners.
                $commands[] = "q 1 1 1 rg {$qrX} {$qrY} {$qrExtent} {$qrExtent} re f Q";
                $commands[] = 'q 0 0 0 rg';

                foreach ($qrMatrix as $rowIndex => $row) {
                    foreach ($row as $columnIndex => $dark) {
                        if (! $dark) {
                            continue;
                        }

                        $x = $qrX + (($columnIndex + 4) * $module);
                        $y = $qrY + (($qrSize - 1 - $rowIndex + 4) * $module);
                        $commands[] = "{$x} {$y} {$module} {$module} re";
                    }
                }

                $commands[] = 'f Q';
                $commands[] = self::text('SCAN UNTUK VERIFIKASI', 466, 119, 6, '0.06 0.15 0.31');
            }

            $commands[] = 'q 0.85 0.70 0.27 rg 38 57 519 1.5 re f Q';
            $commands[] = self::text('NAWARA - Dokumen ' . ($confidential ? 'rahasia' : 'internal') . ' sekolah', 38, 43, 7, '0.35 0.39 0.45');
            $commands[] = self::text('© ' . date('Y') . ' NAWARA. All Rights Reserved.', 38, 31, 7, '0.35 0.39 0.45');
            $commands[] = self::text('Developed by M. Renaldi A.S.', 38, 19, 7, '0.35 0.39 0.45');
            $commands[] = self::text('Halaman ' . ($index + 1) . ' dari ' . count($chunks), 420, 19, 7, '0.35 0.39 0.45');
            $stream = implode("\n", $commands) . "\n";
            $resources = '<< /Font << /F1 ' . $fontId . ' 0 R >>';
            if ($hasBrandImages) {
                $resources .= ' /XObject << /LogoNawara ' . ($fontId + 1) . ' 0 R /LogoSchool ' . ($fontId + 2) . ' 0 R >>';
            }
            $resources .= ' >>';
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources ' . $resources . ' /Contents ' . $streamId . ' 0 R >>';
            $objects[$streamId] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageIds) . '] /Count ' . count($chunks) . ' >>';
        $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        if ($hasBrandImages) {
            $objects[$fontId + 1] = self::jpegImageObject($brandImages['nawara']);
            $objects[$fontId + 2] = self::jpegImageObject($brandImages['school']);
        }
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 " . $count . "\n0000000000 65535 f \n";
        for ($id = 1; $id < $count; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }

    private static function loadBrandImages(): array
    {
        $assets = [];

        foreach ([
            'nawara' => [
                'png' => 'public/images/brand/nawara-logo.png',
                'jpg' => 'public/images/brand/nawara-logo.jpg',
            ],
            'school' => [
                'png' => 'public/images/brand/school-logo.png',
                'jpg' => 'public/images/brand/school-logo.jpg',
            ],
        ] as $key => $formats) {
            // Prefer the approved transparent PNG brand assets. The legacy JPEG
            // copies remain a safe fallback on servers without PHP GD support.
            $pngPath = base_path($formats['png']);
            $jpegPath = base_path($formats['jpg']);
            $data = null;

            if (is_file($pngPath) && function_exists('imagecreatefrompng')) {
                $source = @imagecreatefrompng($pngPath);

                if ($source !== false) {
                    $width = imagesx($source);
                    $height = imagesy($source);
                    $canvas = imagecreatetruecolor($width, $height);
                    $background = imagecolorallocate($canvas, 255, 255, 255);
                    imagefill($canvas, 0, 0, $background);
                    imagealphablending($canvas, true);
                    imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
                    ob_start();
                    imagejpeg($canvas, null, 92);
                    $converted = ob_get_clean();
                    imagedestroy($source);
                    imagedestroy($canvas);

                    if (is_string($converted) && $converted !== '') {
                        $data = $converted;
                    }
                }
            }

            if ($data === null && is_file($jpegPath)) {
                $loaded = file_get_contents($jpegPath);
                $data = is_string($loaded) ? $loaded : null;
            }

            if (! is_string($data)) {
                continue;
            }

            $dimensions = self::jpegDimensions($data);
            if ($dimensions === null) {
                continue;
            }

            $assets[$key] = [
                'data' => $data,
                'width' => $dimensions[0],
                'height' => $dimensions[1],
            ];
        }

        return $assets;
    }

    private static function jpegDimensions(string $data): ?array
    {
        if (substr($data, 0, 2) !== "\xFF\xD8") {
            return null;
        }

        $length = strlen($data);
        $offset = 2;

        while ($offset + 9 < $length) {
            if (ord($data[$offset]) !== 0xFF) {
                $offset++;
                continue;
            }

            $marker = ord($data[$offset + 1]);
            $offset += 2;

            if ($marker === 0xD8 || $marker === 0xD9 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;
            }

            $segmentLength = unpack('n', substr($data, $offset, 2))[1] ?? 0;
            if ($segmentLength < 2 || $offset + $segmentLength > $length) {
                return null;
            }

            if (in_array($marker, [0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF], true)) {
                $height = unpack('n', substr($data, $offset + 3, 2))[1] ?? 0;
                $width = unpack('n', substr($data, $offset + 5, 2))[1] ?? 0;

                return $width > 0 && $height > 0 ? [$width, $height] : null;
            }

            $offset += $segmentLength;
        }

        return null;
    }

    private static function jpegImageObject(array $image): string
    {
        $data = $image['data'];

        return '<< /Type /XObject /Subtype /Image /Width ' . $image['width']
            . ' /Height ' . $image['height']
            . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($data)
            . " >>\nstream\n" . $data . "\nendstream";
    }

    private static function text(string $value, float $x, float $y, float $size, string $color): string
    {
        $value = iconv('UTF-8', 'Windows-1252//TRANSLIT', $value) ?: '';
        // Strip control bytes before inserting user-authored text into the PDF stream.
        $value = preg_replace('/[\\x00-\\x1F\\x7F]/', ' ', $value) ?? '';
        $value = str_replace(["\\", '(', ')', "\r", "\n"], ["\\\\", '\(', '\)', '', ' '], $value);
        return "BT /F1 {$size} Tf {$color} rg {$x} {$y} Td ({$value}) Tj ET";
    }
}
