<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verifikasi Laporan NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f8f7f1;color:#252525;font:14px Arial,Helvetica,sans-serif;line-height:1.6}.wrap{max-width:620px;margin:8vh auto;padding:0 18px}.card{background:#fff;border:1px solid #e1dfd5;border-top:5px solid #102855;padding:28px;box-shadow:0 5px 24px #10285510}.brand{font-size:23px;font-weight:700;letter-spacing:2px;color:#102855}.sub{font-size:10px;letter-spacing:1px;color:#666}.status{margin:24px 0 18px;padding:12px;border:1px solid #b7d7c1;background:#f1f8f2;color:#205b35;font-weight:700}.label{font-size:11px;color:#666;margin-top:14px}.value{font-weight:700;overflow-wrap:anywhere}.fingerprint{font:10px monospace;overflow-wrap:anywhere;background:#f5f5f5;padding:10px}.foot{margin-top:24px;border-top:1px solid #ddd;padding-top:12px;text-align:center;color:#666;font-size:10px}
</style>
</head>
<body><main class="wrap"><section class="card">
<div class="brand">NAWARA</div><div class="sub">STUDENT CARE &amp; PROTECTION · SMP ISLAM AL AZHAR 52 BENGKULU</div>
<div class="status">✓ TANDA TANGAN TAUTAN VALID</div>
<p>Tanda tangan digital pada tautan ini valid dan tautan diterbitkan oleh sistem NAWARA. Cocokkan nomor laporan serta sidik digital data rekapitulasi di bawah dengan dokumen yang Anda pegang. Validasi ini tidak memeriksa apakah berkas PDF telah diubah setelah diunduh.</p>
<div class="label">Nomor laporan</div><div class="value">{{ $reportNumber }}</div>
<div class="label">Tanggal penerbitan</div><div class="value">{{ $issuedAt?->format('d-m-Y H:i:s') ?? 'Tidak tersedia' }}</div>
<div class="label">Periode laporan</div><div class="value">{{ $dateFrom ?: 'Semua tanggal' }} s.d. {{ $dateTo ?: 'Semua tanggal' }}</div>
<div class="label">Sidik digital data laporan (SHA-256)</div><div class="fingerprint">{{ $fingerprint }}</div>
<p style="font-size:11px;color:#555;margin-top:18px">Halaman ini memverifikasi tanda tangan tautan dan menampilkan sidik digital dari data rekapitulasi saat diterbitkan; halaman ini bukan pemeriksaan integritas byte berkas PDF. Pastikan sidik digital pada dokumen sama persis. Tidak ada identitas murid, isi pengaduan, maupun catatan internal yang ditampilkan.</p>
</section><footer class="foot">© {{ now()->format('Y') }} SMP Islam Al Azhar 52 Bengkulu · System Developer: M. Renaldi A.S.</footer></main></body></html>