<?php

namespace App\Support;

class NawaraPdfReport
{
    public static function render(array $lines, bool $confidential = false): string
    {
        $wrapped = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            foreach (explode("\n", wordwrap($line, 92, "\n", true)) as $part) {
                $wrapped[] = $part;
            }
        }

        $chunks = array_chunk($wrapped ?: ['Tidak ada data untuk ditampilkan.'], 42);
        $objects = [];
        $pageIds = [];
        $fontId = 3 + (count($chunks) * 2);
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        foreach ($chunks as $index => $chunk) {
            $pageId = 3 + ($index * 2);
            $streamId = $pageId + 1;
            $pageIds[] = $pageId . ' 0 R';
            $commands = ["q", "0.97 0.96 0.92 rg", "0 0 595 842 re f", "Q",
                "q", "0.06 0.15 0.31 rg", "0 770 595 72 re f", "Q",
                "q", "0.85 0.70 0.27 rg", "0 766 595 4 re f", "Q"];
            $title = $confidential ? 'LAPORAN INVESTIGASI RAHASIA' : 'LAPORAN RUANG CERITA ANONIM';
            $commands[] = self::text($title, 38, 811, 15, '1 1 1');
            $commands[] = self::text($confidential ? 'RAHASIA - DOKUMEN INVESTIGASI KASUS' : 'IDENTITAS MURID TIDAK DICANTUMKAN', 38, 789, 9, '1 0.86 0.35');

            $y = 740;
            foreach ($chunk as $line) {
                $commands[] = self::text($line, 38, $y, 8.5, '0.12 0.17 0.25');
                $y -= 15;
            }
            $commands[] = self::text('NAWARA - DOKUMEN ' . ($confidential ? 'RAHASIA' : 'INTERNAL') . ' | Halaman ' . ($index + 1) . ' dari ' . count($chunks), 38, 25, 8, '0.35 0.39 0.45');
            $stream = implode("\n", $commands) . "\n";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ' . $fontId . ' 0 R >> >> /Contents ' . $streamId . ' 0 R >>';
            $objects[$streamId] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageIds) . '] /Count ' . count($chunks) . ' >>';
        $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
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

    private static function text(string $value, float $x, float $y, float $size, string $color): string
    {
        $value = iconv('UTF-8', 'Windows-1252//TRANSLIT', $value) ?: '';
        // Strip control bytes before inserting user-authored text into the PDF stream.
        $value = preg_replace('/[\\x00-\\x1F\\x7F]/', ' ', $value) ?? '';
        $value = str_replace(["\\", '(', ')', "\r", "\n"], ["\\\\", '\(', '\)', '', ' '], $value);
        return "BT /F1 {$size} Tf {$color} rg {$x} {$y} Td ({$value}) Tj ET";
    }
}
