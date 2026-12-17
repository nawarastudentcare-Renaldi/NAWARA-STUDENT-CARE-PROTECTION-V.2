<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cetak Laporan NAWARA</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f1f2f4;color:#222;font:13px Arial,Helvetica,sans-serif;line-height:1.45}
.toolbar{max-width:820px;margin:16px auto;display:flex;justify-content:space-between;gap:10px}
.toolbar a,.toolbar button{border:1px solid #102855;background:#fff;color:#102855;padding:8px 13px;text-decoration:none;font-size:12px;cursor:pointer}
.paper{position:relative;isolation:isolate;max-width:820px;margin:0 auto 24px;background:#f8f6eb;padding:34px 42px;box-shadow:0 1px 8px #00000012}.paper::before{content:'NAWARA - INTERNAL';position:fixed;top:46%;left:10%;transform:rotate(-35deg);font-size:42px;font-weight:700;letter-spacing:3px;color:rgba(16,40,85,.065);white-space:nowrap;pointer-events:none;z-index:0}.paper>*{position:relative;z-index:1}
.masthead{display:flex;justify-content:space-between;align-items:center;background:#102855;border-bottom:4px solid #d9b247;padding:16px 18px;color:#fff}
.brand{font-size:22px;font-weight:700;letter-spacing:1.5px;color:#fff}
.subtitle{font-size:9px;letter-spacing:1px;color:#e7e9ef;margin-top:2px}
.school{font-size:11px;text-align:right;color:#fff}
h1{font-size:18px;text-align:center;margin:24px 0 5px;color:#102855}
.period{text-align:center;font-size:11px;color:#555;margin-bottom:20px}
.metrics{display:grid;grid-template-columns:repeat(4,1fr);gap:0;border:1px solid #bbb;margin:15px 0 22px}
.metric{padding:9px 10px;border-right:1px solid #ddd;border-bottom:1px solid #ddd;min-height:58px}
.metric:nth-child(4n){border-right:0}
.metric span{display:block;font-size:10px;color:#555}
.metric strong{display:block;font-size:18px;font-weight:700;color:#102855;margin-top:4px}
h2{font-size:12px;color:#102855;margin:18px 0 7px}
table{width:100%;border-collapse:collapse}
th,td{border:1px solid #bbb;padding:7px 9px;text-align:left;font-size:11px}
th{font-weight:700;background:#f5f6f8;color:#222}
.note{margin-top:18px;padding-top:8px;border-top:1px solid #bbb;font-size:10px;color:#444}
.signatures{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;margin:30px 4px 10px;break-inside:avoid;page-break-inside:avoid}
.signature{text-align:center;font-size:11px}
.signature .role{min-height:18px}
.signature .space{height:68px}
.signature .name{font-weight:700;text-decoration:underline}
.signature .identity{font-size:10px;margin-top:2px}
.document-closing{break-inside:avoid;page-break-inside:avoid;margin-top:22px}.verification{display:flex;align-items:center;justify-content:center;gap:14px;margin:18px auto 8px;padding:10px;border:1px solid #ddd;max-width:430px;break-inside:avoid}.verification #report-qr{width:112px;height:112px;flex:0 0 112px}.verification #report-qr img,.verification #report-qr canvas,.verification #report-qr svg{max-width:112px;max-height:112px}.verification-copy{font-size:9px;color:#333}.verification-copy strong{display:block;color:#102855;font-size:11px}.verification-copy code{font-size:8px;overflow-wrap:anywhere}.foot{border-top:2px solid #d9b247;margin-top:20px;padding-top:9px;color:#39445a;font-size:9px;display:flex;justify-content:space-between;gap:12px}
@media print{@page{size:A4 portrait;margin:12mm 13mm}html,body{width:100%;background:#f8f6eb!important;color:#000;-webkit-print-color-adjust:exact;print-color-adjust:exact}.toolbar{display:none!important}.paper{width:100%;max-width:none;margin:0;padding:0;box-shadow:none}.masthead{break-inside:avoid;page-break-inside:avoid}.metric,table tr,.signatures,.document-closing{break-inside:avoid;page-break-inside:avoid}.verification{border-color:#aaa}.verification #report-qr{width:30mm;height:30mm;flex-basis:30mm}.verification #report-qr img,.verification #report-qr canvas,.verification #report-qr svg{width:30mm!important;height:30mm!important}.foot{display:block!important}}
@media(max-width:600px){.paper{padding:20px 14px}.metrics{grid-template-columns:repeat(2,1fr)}.metric:nth-child(2n){border-right:0}.signatures{gap:8px}.signature{font-size:9px}.signature .name{font-size:9px}.foot{flex-wrap:wrap}}
</style>
</head>
<body>
<div class="toolbar"><a href="{{ route('admin.reports.index', request()->query()) }}">Kembali ke laporan</a><button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button></div>
<main class="paper">
<header class="masthead"><div><div class="brand">NAWARA</div><div class="subtitle">STUDENT CARE &amp; PROTECTION</div></div><div class="school"><strong>SMP ISLAM AL AZHAR 52 BENGKULU</strong><br>Dokumen laporan internal</div></header>
<h1>Laporan &amp; Rekapitulasi</h1>
<div class="period">Periode: {{ $filters['date_from'] ?? 'Semua tanggal' }} s.d. {{ $filters['date_to'] ?? 'Semua tanggal' }}<br>Dicetak: {{ $issuedAt->format('d-m-Y H:i') }}</div>
<section class="metrics">
<div class="metric"><span>Pengaduan formal</span><strong>{{ $summary['complaint_total'] }}</strong></div>
<div class="metric"><span>Konsultasi BK</span><strong>{{ $summary['consultation_total'] }}</strong></div>
<div class="metric"><span>Ruang Cerita</span><strong>{{ $summary['story_total'] }}</strong></div>
<div class="metric"><span>Murid yang menyatakan Deklarasi Anti-Bullying</span><strong>{{ $summary['declaration_participants'] }}</strong></div>
<div class="metric"><span>Skorsing berlangsung</span><strong>{{ $summary['active_suspensions'] }}</strong></div>
<div class="metric"><span>Catatan pelanggaran aktif</span><strong>{{ $summary['violation_records'] }}</strong></div>
<div class="metric"><span>Total poin pelanggaran aktif</span><strong>{{ $summary['active_violation_points'] }}</strong></div>
</section>
<h2>Rincian status pengaduan formal</h2><table><thead><tr><th>Status</th><th>Jumlah</th></tr></thead><tbody>@forelse($summary['complaint_statuses'] as $status=>$total)<tr><td>{{ str_replace('_',' ',ucfirst($status)) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</tbody></table>
<h2>Rincian status konsultasi BK</h2><table><thead><tr><th>Status</th><th>Jumlah</th></tr></thead><tbody>@forelse($summary['consultation_statuses'] as $status=>$total)<tr><td>{{ ucfirst($status) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</tbody></table>
<h2>Rincian status Ruang Cerita</h2><table><thead><tr><th>Status</th><th>Jumlah</th></tr></thead><tbody>@forelse($summary['story_statuses'] as $status=>$total)<tr><td>{{ str_replace('_',' ',ucfirst($status)) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</tbody></table>
<div class="note"><strong>Catatan:</strong> Rekapitulasi ini tidak memuat identitas murid maupun isi penanganan.</div>
<section class="document-closing">
<section class="signatures">
<div class="signature"><div class="role">Guru Bimbingan dan Konseling I</div><div class="space"></div><div class="name">( ................................ )</div><div class="identity">NIP. ............................</div></div>
<div class="signature"><div class="role">Guru Bimbingan dan Konseling II</div><div class="space"></div><div class="name">( ................................ )</div><div class="identity">NIP. ............................</div></div>
<div class="signature"><div class="role">Kepala Sekolah</div><div class="space"></div><div class="name">( ................................ )</div><div class="identity">NIP. ............................</div></div>
</section>
<section class="verification"><div id="report-qr" aria-label="QR Code verifikasi laporan"></div><div class="verification-copy"><strong>VERIFIKASI DOKUMEN</strong><div>Nomor: {{ $reportNumber }}</div><div>Pindai QR untuk memeriksa keaslian laporan.</div><div><code>{{ $reportNumber }}</code></div></div></section>
<footer class="foot" style="display:block;text-align:center;line-height:1.6"><div>NAWARA — Dokumen internal sekolah</div><div>© {{ now()->format('Y') }} NAWARA. All Rights Reserved.</div><div>Developed by M. Renaldi A.S.</div><div>Dicetak melalui sistem NAWARA</div></footer>
</section>
</main>
<script src="{{ asset('vendor/qrcode/qrcode.min.js') }}"></script>
<script>new QRCode(document.getElementById('report-qr'), {text: @json($verificationUrl), width: 112, height: 112, correctLevel: QRCode.CorrectLevel.M});</script>
</body></html>
