<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Laporan NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--m:#687386}*{box-sizing:border-box}body{margin:0;padding:18px;background:var(--i);font-family:Arial;color:#263247}main{max-width:1100px;margin:auto}header,.panel,.metric{background:white;border-radius:10px;padding:18px;margin:12px 0}header{background:var(--n);color:white;border-bottom:4px solid var(--g)}h1{margin:0;color:white}h2{color:var(--n)}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}.metric strong{font-size:28px;color:var(--n);display:block;margin-top:8px}.muted{font-size:12px;color:var(--m)}input{padding:9px;border:1px solid #ccd2dc;border-radius:6px}button,.export{display:inline-block;background:var(--n);color:white;padding:10px 14px;border:0;border-radius:6px;text-decoration:none;margin:6px 5px 6px 0}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid #e5e7eb;font-size:13px}
</style></head><body><main>
<header><h1>Laporan & Rekapitulasi NAWARA</h1><p>Ringkasan agregat seluruh modul untuk pemantauan Admin dan Guru BK. Tidak menampilkan isi cerita, identitas anonim, deskripsi kasus, atau catatan internal.</p></header>
<p><a href="{{ auth()->user()->role === 'guru_bk' ? route('guru-bk.dashboard') : (auth()->user()->role === 'principal' ? route('principal.dashboard') : route('admin.dashboard')) }}">← Kembali ke Dashboard</a></p>
<section class="panel"><h2>Filter Periode</h2><form method="GET" action="{{ route('admin.reports.index') }}"><label>Dari <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></label> <label>Sampai <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></label><button type="submit">Terapkan</button><a class="export" href="{{ route('admin.reports.print', request()->query()) }}" target="_blank" rel="noopener">Cetak / Simpan PDF</a></form></section>
<section class="grid">
<div class="metric">Pengaduan formal<strong>{{ $summary['complaint_total'] }}</strong><span class="muted">Semua status</span></div>
<div class="metric">Konsultasi BK<strong>{{ $summary['consultation_total'] }}</strong><span class="muted">Semua status</span></div>
<div class="metric">Ruang Cerita<strong>{{ $summary['story_total'] }}</strong><span class="muted">Jumlah percakapan, tanpa isi cerita</span></div>
<div class="metric">Deklarasi Anti-Bullying<strong>{{ $summary['declaration_participants'] }}</strong><span class="muted">Murid yang telah menyatakan komitmen</span></div>
<div class="metric">Pelanggaran terverifikasi<strong>{{ $summary['violation_records'] }}</strong><span class="muted">Total poin terverifikasi {{ $summary['verified_violation_points'] }}</span></div>
<div class="metric">Skorsing berlangsung<strong>{{ $summary['active_suspensions'] }}</strong><span class="muted">Berdasarkan tanggal hari ini</span></div>
</section>
<section class="panel"><h2>Status Pengaduan Formal</h2><table><tr><th>Status</th><th>Jumlah</th></tr>@forelse($summary['complaint_statuses'] as $status=>$total)<tr><td>{{ str_replace('_',' ',ucfirst($status)) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</table></section>
<section class="panel"><h2>Status Konsultasi BK</h2><table><tr><th>Status</th><th>Jumlah</th></tr>@forelse($summary['consultation_statuses'] as $status=>$total)<tr><td>{{ ucfirst($status) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</table></section>
<section class="panel"><h2>Status Ruang Cerita</h2><table><tr><th>Status</th><th>Jumlah</th></tr>@forelse($summary['story_statuses'] as $status=>$total)<tr><td>{{ str_replace('_',' ',ucfirst($status)) }}</td><td>{{ $total }}</td></tr>@empty<tr><td colspan="2">Tidak ada data.</td></tr>@endforelse</table></section>

<section class="panel">
<h2>Dokumen Resmi &amp; Pengesahan Digital</h2>
<p class="muted">Setiap PDF resmi menyimpan snapshot data, hash SHA-256, riwayat persetujuan, dan QR Code verifikasi. Persetujuan menggunakan akun pejabat, bukan gambar tanda tangan.</p>
<table>
<thead><tr><th>Nomor dokumen</th><th>Diterbitkan</th><th>Status</th><th>Persetujuan</th><th>Aksi</th></tr></thead>
<tbody>
@forelse($officialReports as $officialReport)
<tr>
<td><strong>{{ $officialReport->report_number }}</strong></td>
<td>{{ $officialReport->issued_at?->format('d-m-Y H:i') }}</td>
<td>{{ $officialReport->status === 'approved' ? 'Disetujui lengkap' : ($officialReport->status === 'awaiting_principal' ? 'Menunggu Kepala Sekolah' : 'Menunggu Guru BK') }}</td>
<td>
@forelse($officialReport->approvals as $approval)
<div>{{ $approval->signer_role === 'guru_bk' ? 'Guru BK' : 'Kepala Sekolah' }}: {{ $approval->signer?->name ?? 'Akun tidak tersedia' }}</div>
<div class="muted">{{ $approval->signed_at?->format('d-m-Y H:i') }}</div>
@empty
<span class="muted">Belum ada persetujuan.</span>
@endforelse
</td>
<td>
@if($officialReport->status === 'approved')
<a class="export" href="{{ route('admin.reports.download', $officialReport) }}">Unduh PDF resmi</a>
@else
<span class="muted">PDF final tersedia setelah persetujuan lengkap.</span>
@endif
@if(auth()->user()->role === 'guru_bk' && $officialReport->status === 'pending_approval')
<form method="POST" action="{{ route('reports.approvals.store', $officialReport) }}">@csrf<button type="submit">Setujui sebagai Guru BK</button></form>
@elseif(auth()->user()->role === 'principal' && $officialReport->status === 'awaiting_principal')
<form method="POST" action="{{ route('reports.approvals.store', $officialReport) }}">@csrf<button type="submit">Setujui sebagai Kepala Sekolah</button></form>
@endif
</td>
</tr>
@empty
<tr><td colspan="5">Belum ada dokumen resmi yang diterbitkan.</td></tr>
@endforelse
</tbody>
</table>
{{ $officialReports->links() }}
</section>
</main></body></html>
