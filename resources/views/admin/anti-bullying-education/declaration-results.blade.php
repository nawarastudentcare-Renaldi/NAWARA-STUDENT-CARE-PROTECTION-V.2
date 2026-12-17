<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rekap Deklarasi | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e8ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font:15px/1.6 Inter,Arial,sans-serif}
header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:24px max(20px,calc((100% - 1080px)/2))}
header h1{margin:0 0 5px;font-size:27px}header p{margin:0;color:#e5eaf3}
main{max-width:1080px;margin:24px auto;padding:0 18px}.panel{background:#fff;border:1px solid var(--line);border-radius:12px;padding:22px;margin:16px 0;box-shadow:0 4px 16px rgba(16,40,85,.04)}
.stat{font-size:30px;font-weight:800;color:var(--navy)}.muted{color:var(--muted);font-size:13px}
table{width:100%;border-collapse:collapse;margin-top:14px}th,td{text-align:left;padding:12px 10px;border-bottom:1px solid var(--line);vertical-align:top}th{background:#f4f6fa;color:var(--navy);font-size:13px}
.btn{display:inline-block;padding:10px 15px;border-radius:7px;background:var(--navy);color:#fff;text-decoration:none;font-weight:700}
footer{text-align:center;color:var(--muted);font-size:12px;padding:24px;border-top:1px solid var(--line)}
@media(max-width:650px){.table-wrap{overflow-x:auto}table{min-width:650px}}
</style></head><body>
<header><h1>Rekap Deklarasi Anti-Bullying</h1><p>NAWARA · SMP Islam Al Azhar 52 Bengkulu</p></header>
<main>
<section class="panel"><div class="muted">Murid yang telah menyatakan komitmen · Versi {{ $summary['version'] }}</div><div class="stat">{{ $summary['total'] }}</div><p class="muted">Daftar ini hanya untuk pemantauan internal oleh Admin dan Guru BK yang berwenang. Tidak digunakan untuk membuat peringkat atau mempermalukan murid.</p><a class="btn" href="{{ route(auth()->user()->role === 'admin' ? 'admin.anti-bullying-education.index' : 'guru-bk.anti-bullying-education.index') }}">← Kembali</a></section>
<section class="panel">
<form method="GET" action="{{ route(auth()->user()->role === 'admin' ? 'admin.anti-bullying-education.declaration-results' : 'guru-bk.anti-bullying-education.declaration-results') }}">
<label for="version">Lihat riwayat versi deklarasi</label>
@if($versions->isNotEmpty())
<select id="version" name="version" style="display:block;margin:8px 0;padding:10px;max-width:260px;width:100%">
@foreach($versions as $version)<option value="{{ $version }}" @selected($summary['version'] === $version)>{{ $version }}</option>@endforeach
</select>
<button class="btn" type="submit">Tampilkan Riwayat</button>
@else
<p class="muted">Belum ada versi deklarasi yang diterbitkan. Rekap akan tersedia setelah deklarasi pertama diterbitkan.</p>
@endif
</form>
</section>
<section class="panel"><h2>Partisipasi per Kelas</h2><div class="table-wrap"><table><thead><tr><th>Kelas</th><th>Jumlah Murid</th></tr></thead><tbody>
@forelse($byClass as $class)<tr><td>{{ $class->class_name }}</td><td>{{ $class->total }}</td></tr>@empty<tr><td colspan="2">Belum ada data partisipasi.</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel"><h2>Riwayat Komitmen</h2><div class="table-wrap"><table><thead><tr><th>Nama Murid</th><th>Kelas saat deklarasi</th><th>Versi</th><th>Waktu Persetujuan</th></tr></thead><tbody>
@forelse($declarations as $item)<tr><td>{{ $item->user->name }}</td><td>{{ $item->class_name ?? 'Belum ditempatkan' }}</td><td>{{ $item->declaration_version }}</td><td>{{ $item->accepted_at->format('d/m/Y H:i') }}</td></tr>
@empty<tr><td colspan="4">Belum ada murid yang menyatakan komitmen.</td></tr>@endforelse
</tbody></table></div>{{ $declarations->links() }}</section>
</main><footer><strong>NAWARA · SMP Islam Al Azhar 52 Bengkulu</strong><br>© {{ date('Y') }} NAWARA. All Rights Reserved. · Developed by M. Renaldi A.S.</footer>
</body></html>