<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cetak Laporan NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#687386}
*{box-sizing:border-box}body{margin:0;background:#eef0f4;color:var(--ink);font:14px Arial,sans-serif}.toolbar{max-width:900px;margin:18px auto;display:flex;justify-content:space-between;gap:10px}.toolbar a,.toolbar button{border:0;border-radius:6px;background:var(--navy);color:#fff;padding:10px 15px;text-decoration:none;cursor:pointer}.paper{max-width:900px;margin:0 auto 28px;background:#fff;padding:38px 42px;box-shadow:0 3px 18px #0001}.masthead{border-bottom:4px solid var(--gold);padding-bottom:18px;display:flex;justify-content:space-between;align-items:center}.brand{font-size:25px;font-weight:800;letter-spacing:2px;color:var(--navy)}.subtitle{font-size:11px;letter-spacing:1px;color:var(--muted);margin-top:4px}.school{font-size:12px;text-align:right;color:var(--muted)}h1{font-size:21px;color:var(--navy);margin:24px 0 6px}.period{color:var(--muted);font-size:12px;margin-bottom:22px}.metrics{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.metric{border:1px solid #e2e6ec;padding:12px;border-radius:7px}.metric span{display:block;color:var(--muted);font-size:11px}.metric strong{display:block;color:var(--navy);font-size:22px;margin-top:7px}h2{font-size:14px;color:var(--navy);margin:24px 0 8px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #dfe3e9;padding:8px;text-align:left;font-size:12px}th{background:var(--ivory);color:var(--navy)}.note{margin-top:24px;padding:12px;background:var(--ivory);font-size:11px;color:#4b5563}.foot{border-top:1px solid #dfe3e9;margin-top:28px;padding-top:10px;color:var(--muted);font-size:10px;display:flex;justify-content:space-between}
@media print{@page{size:A4;margin:14mm}body{background:#fff}.toolbar{display:none}.paper{max-width:none;margin:0;padding:0;box-shadow:none}.metric,table{break-inside:avoid}.note{print-color-adjust:exact;-webkit-print-color-adjust:exact}}
@media(max-width:600px){.paper{padding:22px 16px}.metrics{grid-template-columns:repeat(2,1fr)}.masthead{gap:10px}.brand{font-size:20px}}
</style>
</head>
<body>
<div class="toolbar"><a href="{{ route('admin.reports.index', request()->query()) }}">Kembali ke laporan</a><button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button></div>
<main class="paper">
<header class="masthead"><div><div class="brand">NAWARA</div><div class="subtitle">STUDENT CARE &amp; PROTECTION</div></div><div class="school">SMP ISLAM AL AZHAR 52 BENGKULU<br>Dokumen laporan internal</div></header>
<h1>Laporan &amp; Rekapitulasi</h1>
<div class="period">Periode: {{ $filters['date_from'] ?? 'Semua tanggal' }} s.d. {{ $filters['date_to'] ?? 'Semua tanggal' }}<br>Dicetak: {{ now()->format('d-m-Y H:i') }}</div>
<section class="metrics">
<div class="metric"><span>Pengaduan formal</span><strong>{{ $summary['complaint_total'] }}</strong></div>
<div class="metric"><span>Konsultasi BK</span><strong>{{ $summary['consultation_total'] }}</strong></div>
<div class="metric"><span>Ruang Cerita</span><strong>{{ $summary['story_total'] }}</strong></div>
<div class="metric"><span>Percobaan kuis edukasi</span><strong>{{ $summary['quiz_attempts'] }}</strong></div>
<div class="metric"><span>Rata-rata skor kuis</span><strong>{{ $summary['quiz_average'] }}</strong></div>
<div class="metric"><span>Skorsing berlangsung</span><strong>{{ $summary['active_suspensions'] }}</strong></div>
<div class="metric"><span>Catatan pelanggaran aktif</span><strong>{{ $summary['violation_records'] }}</strong></div>
<div class="metric"><span>Total poin pelanggaran aktif</span><strong>{{ $summary['active_violation_points'] }}</strong></div>
</section>
<h2>Rincian status pengaduan formal</h2><table><thead><tr><th>Status</th><th>Jumlah</th></tr></thead><tbody>@forelse($summary['complaint_statuses'] as $status=>$total)<tr><td>{{ str_replace('_',' ',ucfirst($status)) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</tbody></table>
<h2>Rincian status konsultasi BK</h2><table><thead><tr><th>Status</th><th>Jumlah</th></tr></thead><tbody>@forelse($summary['consultation_statuses'] as $status=>$total)<tr><td>{{ ucfirst($status) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</tbody></table>
<h2>Rincian status Ruang Cerita</h2><table><thead><tr><th>Status</th><th>Jumlah</th></tr></thead><tbody>@forelse($summary['story_statuses'] as $status=>$total)<tr><td>{{ str_replace('_',' ',ucfirst($status)) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</tbody></table>
<div class="note"><strong>Perlindungan privasi:</strong> Laporan ini hanya memuat data agregat. Isi Ruang Cerita, identitas anonim, uraian pengaduan, identitas murid, dan catatan internal penanganan tidak ditampilkan.</div>
<footer class="foot"><span>NAWARA — Dokumen internal sekolah</span><span>Dicetak melalui sistem NAWARA</span></footer>
</main>
</body></html>
