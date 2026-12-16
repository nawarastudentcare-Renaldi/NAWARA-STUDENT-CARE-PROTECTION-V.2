<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Riwayat Audit | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386}
*{box-sizing:border-box}body{margin:0;padding:22px;background:var(--ivory);color:var(--ink);font-family:Arial,sans-serif;line-height:1.5}
main{max-width:1180px;margin:auto}.top,.panel{background:#fff;border-radius:10px;padding:22px;margin:14px 0}
.top{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold)}h1,h2{color:var(--navy)}.top h1{color:#fff;margin:0}
a{color:var(--navy)}label{display:block;font-size:13px;font-weight:bold;margin-bottom:6px}
input{width:100%;padding:10px;border:1px solid #ccd2dc;border-radius:6px}
.filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;align-items:end}
button{padding:10px 14px;border:0;border-radius:6px;background:var(--navy);color:white;cursor:pointer}
.muted{font-size:12px;color:var(--muted)}.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:900px}th,td{text-align:left;padding:12px;border-bottom:1px solid #e5e7eb;vertical-align:top;font-size:13px}th{background:#f1f3f7;color:var(--navy)}
pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f7f8fa;padding:10px;border-radius:6px;max-width:420px;max-height:220px;overflow:auto;font-size:11px}
details summary{cursor:pointer;color:var(--navy);font-weight:bold}
@media(max-width:600px){body{padding:12px}.top,.panel{padding:16px}}
</style>
</head>
<body><main>
<header class="top"><h1>Riwayat Audit NAWARA</h1><p>Catatan aktivitas penting, perubahan data, dan akses terhadap informasi yang dilindungi.</p></header>
<p><a href="{{ route('admin.dashboard') }}">← Kembali ke Dashboard Admin</a></p>
<section class="panel">
<h2>Filter Audit</h2>
<form method="GET" action="{{ route('admin.audit-logs.index') }}" class="filters">
<div><label for="event">Jenis aktivitas</label><input id="event" name="event" value="{{ $filters['event'] ?? '' }}" placeholder="contoh: student.created"></div>
<div><label for="actor_user_id">ID pengguna pelaku</label><input id="actor_user_id" name="actor_user_id" type="number" min="1" value="{{ $filters['actor_user_id'] ?? '' }}"></div>
<div><label for="date_from">Dari tanggal</label><input id="date_from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}"></div>
<div><label for="date_to">Sampai tanggal</label><input id="date_to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}"></div>
<div><button type="submit">Terapkan Filter</button> <a href="{{ route('admin.audit-logs.index') }}">Reset</a></div>
</form>
<p class="muted">Ditampilkan {{ $logs->count() }} dari {{ $logs->total() }} catatan audit. Data terbaru muncul lebih dahulu.</p>
</section>
<section class="panel">
<div class="table-wrap"><table>
<thead><tr><th>Waktu</th><th>Pelaku</th><th>Aktivitas</th><th>Objek</th><th>Rincian perubahan</th><th>Alamat IP</th></tr></thead>
<tbody>
@forelse($logs as $log)
<tr>
<td>{{ $log->created_at?->format('d/m/Y H:i:s') ?? '—' }}</td>
<td>{{ $log->actor?->name ?? 'Akun dihapus / tidak tersedia' }}<br><span class="muted">ID: {{ $log->actor_user_id ?? '—' }}</span></td>
<td><strong>{{ $log->event }}</strong></td>
<td>{{ class_basename($log->subject_type ?? '—') }}<br><span class="muted">ID: {{ $log->subject_id ?? '—' }}</span></td>
<td>
<details><summary>Lihat nilai sebelum / sesudah</summary>
<strong>Sebelum</strong><pre>{{ json_encode($log->old_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
<strong>Sesudah</strong><pre>{{ json_encode($log->new_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
</details>
</td>
<td>{{ $log->ip_address ?? '—' }}</td>
</tr>
@empty
<tr><td colspan="6">Belum ada catatan audit yang sesuai filter.</td></tr>
@endforelse
</tbody></table></div>
{{ $logs->links() }}
</section>
</main></body></html>
