<?php

namespace App\Support;

use App\Models\OfficialReport;

class StudentDisciplinePdfReport
{
    public static function render(OfficialReport $report, string $verificationUrl): string
    {
        $summary = $report->summary;
        $student = $summary['student'] ?? [];
        $lines = [
            'Nomor dokumen: ' . $report->report_number,
            'Tanggal diterbitkan: ' . $report->issued_at?->format('d-m-Y H:i:s'),
            'Dibuat oleh: ' . ($summary['issued_by']['name'] ?? 'Akun petugas'),
            'Jabatan akun: ' . ($summary['issued_by']['role_label'] ?? 'Petugas NAWARA'),
            '',
            'IDENTITAS MURID',
            'Nama: ' . ($student['name'] ?? 'Tidak tersedia'),
            'NIS: ' . ($student['nis'] ?? 'Tidak tersedia'),
            'Kelas aktif: ' . ($student['class'] ?? 'Belum ditempatkan'),
            'Program: ' . ($student['program'] ?? 'Tidak tersedia'),
            '',
            'RINGKASAN KATEGORI PEMBINAAN',
            'Kategori: MERAH',
            'Total poin pelanggaran terverifikasi: ' . (int) ($summary['total_points'] ?? 0),
            'Batas kategori merah: 50 poin atau lebih',
            '',
            'RINCIAN PELANGGARAN TERVERIFIKASI',
        ];

        $violations = $summary['violations'] ?? [];

        if ($violations === []) {
            $lines[] = 'Tidak ada catatan pelanggaran aktif.';
        } else {
            foreach ($violations as $index => $violation) {
                $lines[] = ($index + 1) . '. ' . ($violation['category'] ?? 'Kategori tidak tersedia');
                $lines[] = 'Tanggal kejadian: ' . ($violation['incident_date'] ?? '-');
                $lines[] = 'Poin: ' . (int) ($violation['points'] ?? 0);
                $lines[] = 'Dicatat oleh: ' . ($violation['recorder'] ?? 'Petugas NAWARA');
                $lines[] = 'Uraian: ' . ($violation['description'] ?? '-');
                $lines[] = '';
            }
        }

        $lines[] = 'CATATAN PEMANGGILAN ORANG TUA / WALI';
        $summons = $summary['parent_summons'] ?? [];

        if ($summons === []) {
            $lines[] = 'Belum ada catatan pemanggilan orang tua/wali.';
        } else {
            foreach ($summons as $index => $item) {
                $lines[] = 'Pemanggilan ke-' . ($index + 1);
                $lines[] = 'Tanggal: ' . ($item['summons_date'] ?? '-');
                $lines[] = 'Tujuan pemanggilan: ' . ($item['purpose'] ?? '-');
                $lines[] = 'Hasil pertemuan: ' . ($item['meeting_outcome'] ?? 'Belum dicatat');
                $lines[] = 'Tindak lanjut: ' . ($item['follow_up'] ?? 'Belum dicatat');
                $lines[] = 'Dicatat oleh: ' . ($item['recorder'] ?? 'Petugas NAWARA');
                $lines[] = '';
            }
        }

        $lines[] = 'CATATAN PRIVASI: Dokumen rahasia ini hanya untuk Admin dan Guru BK yang berwenang. Dilarang membagikan rincian pelanggaran kepada pihak yang tidak memiliki kewenangan.';
        $lines[] = '';
        $lines[] = 'VERIFIKASI DOKUMEN';
        $lines[] = 'Pindai QR Code untuk memeriksa catatan penerbitan dokumen.';
        $lines[] = $verificationUrl;
        $lines[] = 'Hash SHA-256 data laporan: ' . $report->report_hash;
        $lines[] = 'Hash ini memverifikasi snapshot data laporan, bukan byte PDF setelah diunduh.';

        return NawaraPdfReport::render(
            $lines,
            true,
            'LAPORAN PEMBINAAN MURID - KATEGORI MERAH',
            'RAHASIA - DATA PELANGGARAN DAN PEMANGGILAN ORANG TUA',
            $verificationUrl,
            true
        );
    }
}
