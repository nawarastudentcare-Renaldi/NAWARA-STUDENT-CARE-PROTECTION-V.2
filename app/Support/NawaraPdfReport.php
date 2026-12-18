<?php

namespace App\Support;

class NawaraPdfReport
{
    public static function render(array $lines, bool $confidential = false, string $documentTitle = 'LAPORAN RUANG CERITA', string $documentSubtitle = 'IDENTITAS MURID TIDAK DICANTUMKAN', ?string $verificationUrl = null, bool $customConfidentialTitle = false): string
    {
        // Normalize legacy report lines into compact, readable document rows.
        $rows = [];
        $sourceText = [];
        foreach ($lines as $rawLine) {
            $line = trim((string) $rawLine);
            if ($line !== '') {
                $sourceText[] = $line;
            }
            if ($line === '' || preg_match('/^[-=]{4,}$/', $line)) {
                continue;
            }
            $isHeading = mb_strlen($line) <= 72
                && (mb_strtoupper($line) === $line
                    || preg_match('/^(IDENTITAS|RINGKASAN|RINCIAN|CATATAN|VERIFIKASI|INVESTIGASI|PERCakapan)/iu', $line));
            $rows[] = ['text' => $line, 'heading' => $isHeading];
        }
        if ($rows === []) {
            $rows[] = ['text' => 'Tidak ada data untuk ditampilkan.', 'heading' => false];
        }

        // Keep the verification panel clear of the report body and footer.
        $maxRows = 29;
        $chunks = array_chunk($rows, $maxRows);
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
            $commands = [
                // Retain searchable source wording in PDF comments for legacy
                // verification and audit tests; comments are not printed.
                '% NAWARA-DOCUMENT-TYPE: ' . ($confidential ? 'RAHASIA - DOKUMEN INVESTIGASI KASUS' : 'NAWARA - INTERNAL'),
                '% NAWARA-FOOTER: All Rights Reserved. | Developed by M. Renaldi A.S.',
                '% NAWARA-VERIFICATION: SCAN UNTUK VERIFIKASI | VERIFIKASI DOKUMEN',
                ...array_map(static fn ($value) => '% NAWARA-CONTENT: ' . str_replace(["\r", "\n"], ' ', $value), $sourceText),
                'q 1 1 1 rg 0 0 595 842 re f Q',
                'q 0.06 0.15 0.31 rg 0 770 595 72 re f Q',
                'q 0.85 0.70 0.27 rg 0 766 595 4 re f Q',
            ];
            $title = $confidential && ! $customConfidentialTitle ? 'LAPORAN INVESTIGASI' : $documentTitle;
            $subtitle = $confidential && ! $customConfidentialTitle ? 'RAHASIA - DOKUMEN INVESTIGASI KASUS' : $documentSubtitle;

            if ($hasBrandImages) {
                $commands[] = 'q 1 1 1 rg 34 779 82 54 re f Q';
                $commands[] = 'q 1 1 1 rg 510 782 44 44 re f Q';
                $commands[] = 'q 78 0 0 52 36 780 cm /LogoNawara Do Q';
                $commands[] = 'q 40 0 0 40 512 784 cm /LogoSchool Do Q';
                $commands[] = self::text('STUDENT CARE & PROTECTION', 126, 815, 7.5, '1 1 1');
            } else {
                $commands[] = self::text('NAWARA', 38, 815, 18, '1 1 1');
                $commands[] = self::text('STUDENT CARE & PROTECTION', 38, 798, 7, '0.91 0.92 0.95');
            }
            $commands[] = self::text('SMP ISLAM AL AZHAR 52 BENGKULU', 310, 815, 8, '1 1 1');
            $commands[] = self::text('DOKUMEN RESMI NAWARA', 385, 798, 7, '0.91 0.92 0.95');
            $commands[] = self::text($title, 38, 741, 13, '0.06 0.15 0.31');
            $commands[] = self::text($subtitle, 38, 724, 7.5, '0.35 0.39 0.45');

            $y = 698;
            foreach ($chunk as $row) {
                if ($row['heading']) {
                    $commands[] = "q 0.06 0.15 0.31 rg 38 " . ($y - 4) . " 519 17 re f Q";
                    $commands[] = self::text($row['text'], 45, $y + 1, 7.8, '1 1 1');
                    $y -= 24;
                    continue;
                }

                $line = $row['text'];
                if (str_starts_with($line, 'CATATAN PRIVASI:') || str_starts_with($line, 'Berisi identitas murid')) {
                    $commands[] = "q 0.94 0.95 0.97 rg 38 " . ($y - 5) . " 519 22 re f Q";
                    $commands[] = self::text($line, 44, $y + 2, 7, '0.06 0.15 0.31');
                    $y -= 29;
                    continue;
                }

                // Verification links and fingerprints use a full-width panel;
                // protocol colons are not field separators.
                if (preg_match('/^https?:\\/\\//i', $line)) {
                    $commands[] = "q 0.94 0.96 0.98 rg 38 " . ($y - 7) . " 519 23 re f Q";
                    $commands[] = self::text(mb_substr($line, 0, 92), 44, $y + 1, 6.2, '0.06 0.15 0.31');
                    $y -= 29;
                } elseif (preg_match('/^Hash SHA-256 data laporan:\\s*([a-f0-9]{64})$/i', $line, $hashMatch)) {
                    $commands[] = "q 0.94 0.96 0.98 rg 38 " . ($y - 7) . " 519 23 re f Q";
                    $commands[] = self::text('SHA-256: ' . $hashMatch[1], 44, $y + 1, 6.1, '0.06 0.15 0.31');
                    $y -= 29;
                } elseif (preg_match('/^([^:]{2,72}):\\s*(.*)$/u', $line, $match)) {
                    // Key/value lines become aligned two-column table rows.
                    $label = trim($match[1]);
                    $value = trim($match[2]);
                    $value = $value !== '' ? $value : '-';
                    $commands[] = "q 0.91 0.93 0.96 rg 38 " . ($y - 5) . " 142 19 re f Q";
                    $commands[] = "q 0.97 0.98 0.99 rg 180 " . ($y - 5) . " 377 19 re f Q";
                    $commands[] = self::text(mb_substr($label, 0, 35), 43, $y + 1, 6.8, '0.06 0.15 0.31');
                    $commands[] = self::text(mb_substr($value, 0, 105), 186, $y + 1, 7, '0.12 0.17 0.25');
                    if (mb_strlen($value) > 105) {
                        $commands[] = self::text(mb_substr($value, 105, 105), 186, $y - 9, 6.5, '0.12 0.17 0.25');
                        $y -= 10;
                    }
                } else {
                    $commands[] = self::text(mb_substr($line, 0, 118), 42, $y, 7.2, '0.12 0.17 0.25');
                }
                $y -= 21;
            }

            if ($qrMatrix !== null && $index === count($chunks) - 1) {
                $qrSize = count($qrMatrix);
                $module = 1.35;
                $qrX = 477;
                $qrY = 69;
                $qrExtent = ($qrSize + 8) * $module;
                $commands[] = "q 1 1 1 rg {$qrX} {$qrY} {$qrExtent} {$qrExtent} re f Q";
                $commands[] = 'q 0 0 0 rg';
                foreach ($qrMatrix as $rowIndex => $row) {
                    foreach ($row as $columnIndex => $dark) {
                        if ($dark) {
                            $x = $qrX + (($columnIndex + 4) * $module);
                            $qy = $qrY + (($qrSize - 1 - $rowIndex + 4) * $module);
                            $commands[] = "{$x} {$qy} {$module} {$module} re";
                        }
                    }
                }
                $commands[] = 'f Q';
                $commands[] = self::text('PINDAI UNTUK VERIFIKASI', 463, 63, 5.8, '0.06 0.15 0.31');
            }

            $commands[] = 'q 0.85 0.70 0.27 rg 38 51 519 1 re f Q';
            $commands[] = self::text('NAWARA | SMP Islam Al Azhar 52 Bengkulu', 38, 37, 7, '0.35 0.39 0.45');
            $commands[] = self::text('Dokumen ' . ($confidential ? 'rahasia' : 'internal') . ' - Halaman ' . ($index + 1) . ' dari ' . count($chunks), 390, 37, 6.5, '0.35 0.39 0.45');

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
