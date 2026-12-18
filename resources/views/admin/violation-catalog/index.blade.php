<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Katalog Pelanggaran | NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--ink:#263247;--m:#687386;--line:#e5e7eb}*{box-sizing:border-box}body{margin:0;padding:18px;background:var(--i);font-family:Arial;color:var(--ink)}main{max-width:1050px;margin:auto}header,.panel{background:#fff;border-radius:10px;padding:18px;margin:12px 0}header{background:var(--n);color:#fff;border-bottom:4px solid var(--g)}h1{margin:0;color:#fff}h2{color:var(--n)}label{display:block;font-weight:bold;font-size:12px;margin:10px 0 5px}input,textarea{width:100%;padding:10px;border:1px solid #ccd3df;border-radius:6px;font:inherit}textarea{min-height:70px}button,a.btn{display:inline-block;background:var(--n);color:#fff;padding:9px 12px;border:0;border-radius:6px;text-decoration:none;cursor:pointer;margin:4px 0}.muted{color:var(--m);font-size:12px;line-height:1.5}.success{background:#e5f4e9;padding:10px;border-radius:6px}.grid{display:grid;grid-template-columns:1fr 1fr 110px;gap:12px}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid var(--line);vertical-align:top;font-size:13px}th{background:#f1f3f7;color:var(--n)}.inactive{color:#9b2020;font-weight:bold}@media(max-width:700px){.grid{grid-template-columns:1fr}}
</style></head><body><main>
<header><h1>Katalog Pelanggaran Resmi</h1><p>Jenis pelanggaran dan bobot poin ditetapkan terpusat berdasarkan ketentuan resmi sekolah. Petugas hanya memilih katalog saat mencatat kejadian.</p></header>
<p><a href="{{ route('admin.dashboard') }}">← Kembali ke Dashboard</a></p>
@if(session('status'))<p class="success">{{ session('status') }}</p>@endif
@if($errors->any())<div class="success" style="background:#fde7e7;color:#9b2020">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<section class="panel">
<h2>Tambah Jenis Pelanggaran</h2>
<p class="muted">Masukkan nama dan bobot sesuai dokumen tata tertib resmi sekolah. Katalog yang dinonaktifkan tidak dapat dipilih untuk laporan baru.</p>
<form method="POST" action="{{ route('admin.violation-catalog.store') }}">@csrf
<div class="grid">
<div><label>Jenis pelanggaran</label><input name="category" minlength="3" maxlength="120" required value="{{ old('category') }}"></div>
<div><label>Dasar / keterangan resmi</label><input name="description" minlength="10" maxlength="2000" required value="{{ old('description') }}"></div>
<div><label>Bobot poin</label><input type="number" name="points" min="1" max="50" required value="{{ old('points') }}"></div>
</div><button type="submit">Tambah Katalog</button>
</form>
</section>
<section class="panel">
<h2>Daftar Katalog</h2>
<table><thead><tr><th>Jenis &amp; dasar</th><th>Poin</th><th>Status</th><th>Perbarui</th></tr></thead><tbody>
@forelse($catalog as $item)
<tr>
<td><strong>{{ $item->category }}</strong><div class="muted">{{ $item->description }}</div><div class="muted">Dibuat oleh {{ $item->creator?->name ?? 'Admin' }}</div></td>
<td><strong>{{ $item->points }}</strong></td>
<td class="{{ $item->is_active ? '' : 'inactive' }}">{{ $item->is_active ? 'Aktif' : 'Nonaktif' }}</td>
<td>
<form method="POST" action="{{ route('admin.violation-catalog.update',$item) }}">@csrf @method('PATCH')
<label>Jenis</label><input name="category" required maxlength="120" value="{{ $item->category }}">
<label>Dasar / keterangan</label><textarea name="description" required minlength="10" maxlength="2000">{{ $item->description }}</textarea>
<label>Poin</label><input type="number" name="points" min="1" max="50" required value="{{ $item->points }}">
<button type="submit">Simpan Perubahan</button>
</form>
<form method="POST" action="{{ route('admin.violation-catalog.toggle',$item) }}">@csrf @method('PATCH')
<button type="submit">{{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
</form>
</td>
</tr>
@empty
<tr><td colspan="4">Katalog masih kosong. Tambahkan jenis pelanggaran berdasarkan dokumen resmi sekolah sebelum petugas membuat catatan baru.</td></tr>
@endforelse
</tbody></table>
{{ $catalog->links() }}
</section>
</main></body></html>
