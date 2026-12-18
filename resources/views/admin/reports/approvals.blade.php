<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Persetujuan Laporan Resmi | NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--m:#687386}*{box-sizing:border-box}body{margin:0;padding:18px;background:var(--i);font-family:Arial;color:#263247}main{max-width:1050px;margin:auto}header,.panel{background:#fff;border-radius:10px;padding:18px;margin:12px 0}header{background:var(--n);color:#fff;border-bottom:4px solid var(--g)}h1{margin:0;color:#fff}h2{color:var(--n)}.muted{font-size:12px;color:var(--m)}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:11px;border-bottom:1px solid #e5e7eb;font-size:13px;vertical-align:top}th{background:#f1f3f7;color:var(--n)}a,button{display:inline-block;background:var(--n);color:#fff;padding:9px 12px;border:0;border-radius:6px;text-decoration:none;margin:4px 0;cursor:pointer}.status{font-weight:bold;color:#805800}
</style>
</head>
<body><main>
<header><h1>Persetujuan Laporan Resmi</h1><p>Daftar laporan agregat yang menunggu atau telah menerima persetujuan Kepala Sekolah. PDF final memuat identitas pejabat dan waktu persetujuan.</p></header>
<p><a href="{{ route('principal.dashboard') }}">← Kembali ke Dashboard</a></p>
<section class="panel">
<table>
<thead><tr><th>Nomor laporan</th><th>Diterbitkan</th><th>Penerbit</th><th>Persetujuan Guru BK</th><th>Status</th><th>Aksi</th></tr></thead>
<tbody>
@forelse($officialReports as $report)
<tr>
<td><strong>{{ $report->report_number }}</strong></td>
<td>{{ $report->issued_at?->format('d-m-Y H:i') }}</td>
<td>{{ $report->issuer?->name ?? 'Akun tidak tersedia' }}</td>
<td>
@php($counselorApproval = $report->approvals->firstWhere('signer_role','guru_bk'))
@if($counselorApproval)
{{ $counselorApproval->signer?->name ?? 'Guru BK' }}<div class="muted">{{ $counselorApproval->signed_at?->format('d-m-Y H:i') }}</div>
@else
Belum disetujui
@endif
</td>
<td class="status">{{ $report->status === 'approved' ? 'Disetujui lengkap' : 'Menunggu persetujuan Kepala Sekolah' }}</td>
<td>
@if($report->status === 'awaiting_principal')
<form method="POST" action="{{ route('reports.approvals.store',$report) }}">@csrf<button type="submit">Setujui Laporan</button></form>
@endif
<a href="{{ route('admin.reports.download',$report) }}">Unduh PDF</a>
</td>
</tr>
@empty
<tr><td colspan="6">Belum ada laporan yang menunggu persetujuan Kepala Sekolah.</td></tr>
@endforelse
</tbody>
</table>
{{ $officialReports->links() }}
</section>
</main></body></html>
