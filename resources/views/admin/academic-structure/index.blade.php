<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelas & Tahun Ajaran | NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}header{background:#102855;color:#fff;padding:20px 26px;border-bottom:4px solid #D9B64F}main{max-width:1200px;margin:28px auto;padding:0 18px}.back{color:#102855;text-decoration:none}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:22px;margin-top:18px}h1,h2{color:#102855}h2{font-size:19px}label{display:block;font-weight:bold;margin:12px 0 6px}input,select{width:100%;padding:11px;border:1px solid #cbd2dc;border-radius:7px;font:inherit}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}.btn{background:#102855;color:white;padding:10px 14px;border:0;border-radius:7px;cursor:pointer;text-decoration:none;display:inline-block;margin-top:14px}.btn.gold{background:#D9B64F;color:#102855}.muted{color:#697386;font-size:13px}.success{background:#edf7ef;padding:12px;border-radius:8px;margin-top:14px}.errors{background:#fff0f0;color:#9b2424;padding:12px;border-radius:8px;margin-top:14px}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{text-align:left;padding:12px;border-bottom:1px solid #e5e7eb;font-size:13px}th{color:#102855;background:#f4f5f8}.pill{display:inline-block;padding:4px 8px;border-radius:15px;background:#eef1f7;font-size:11px}.inline{display:flex;gap:7px;align-items:center}.inline input{min-width:75px}.inline .name{min-width:120px}.count{font-weight:bold;color:#102855}@media(max-width:600px){main{padding:0 12px}.panel{padding:16px}}
</style></head><body>
<header><strong>NAWARA — STUDENT CARE &amp; PROTECTION</strong></header><main>
<a class="back" href="{{ route('admin.dashboard') }}">← Kembali ke Dashboard</a>
<h1>Kelas & Tahun Ajaran</h1>
<p class="muted">Kelola tahun ajaran dan struktur kelas VII–IX. Standar sekolah: setiap tingkat memiliki 3 kelas Bilingual dan 1 kelas Reguler. Kapasitas maksimum 40 murid per kelas.</p>
@if(session('success'))<div class="success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="errors">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<section class="panel"><h2>Tambah Tahun Ajaran</h2>
<form method="POST" action="{{ route('admin.academic-years.store') }}">@csrf
<div class="grid"><div><label>Nama tahun ajaran</label><input name="name" placeholder="2026/2027" value="{{ old('name') }}" required></div>
<div><label>Tanggal mulai</label><input type="date" name="start_date" value="{{ old('start_date') }}" required></div>
<div><label>Tanggal selesai</label><input type="date" name="end_date" value="{{ old('end_date') }}" required></div></div>
<button class="btn">Simpan Tahun Ajaran</button></form>
<div class="table-wrap"><table><thead><tr><th>Tahun Ajaran</th><th>Periode</th><th>Jumlah Kelas</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($years as $year)<tr><td>{{ $year->name }}</td><td>{{ $year->start_date->format('d/m/Y') }} – {{ $year->end_date->format('d/m/Y') }}</td><td>{{ $year->school_classes_count }}</td><td><span class="pill">{{ ucfirst($year->status) }}</span></td><td>@if($year->status !== 'active' && $year->status !== 'closed')<form method="POST" action="{{ route('admin.academic-years.activate', $year) }}">@csrf @method('PATCH')<button class="btn gold" style="margin:0">Jadikan Aktif</button></form>@elseif($year->status === 'active')<span class="muted">Tahun ajaran berjalan</span>@endif</td></tr>
@empty<tr><td colspan="5">Belum ada tahun ajaran.</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel"><h2>Tambah Kelas</h2>
<form method="POST" action="{{ route('admin.classes.store') }}">@csrf
<div class="grid"><div><label>Tahun ajaran</label><select name="academic_year_id" required><option value="">Pilih tahun ajaran</option>@foreach($years->where('status','!=','closed') as $year)<option value="{{ $year->id }}">{{ $year->name }} ({{ $year->status }})</option>@endforeach</select></div>
<div><label>Nama kelas</label><input name="name" placeholder="VII Bilingual 1" required></div>
<div><label>Tingkat</label><select name="grade_level" required><option value="VII">VII</option><option value="VIII">VIII</option><option value="IX">IX</option></select></div>
<div><label>Program</label><select name="program" required><option value="bilingual">Bilingual</option><option value="regular">Reguler</option></select></div>
<div><label>Kapasitas (maks. 40)</label><input type="number" name="capacity" min="1" max="40" value="40" required></div></div>
<button class="btn">Tambah Kelas</button></form></section>
<section class="panel"><h2>Struktur Kelas Tahun Ajaran Aktif: {{ $activeYear?->name ?? 'Belum ditetapkan' }}</h2><div class="grid">
@foreach($structure as $grade => $counts)<div class="panel" style="margin:0;background:#f8f9fb"><strong>Kelas {{ $grade }}</strong><p>Bilingual: <span class="count">{{ $counts['bilingual'] }}/3</span></p><p>Reguler: <span class="count">{{ $counts['regular'] }}/1</span></p></div>@endforeach
</div><p class="muted">Target struktur: 3 kelas Bilingual dan 1 kelas Reguler pada setiap tingkat. Lengkapi kelas yang belum tersedia pada tahun ajaran aktif.</p></section>
<section class="panel"><h2>Daftar Kelas</h2><div class="table-wrap"><table><thead><tr><th>Tahun Ajaran</th><th>Nama</th><th>Tingkat</th><th>Program</th><th>Murid</th><th>Kapasitas</th><th>Status</th><th>Kelola</th></tr></thead><tbody>
@forelse($classes as $class)<tr><td>{{ $class->academicYear?->name }}</td><td>{{ $class->name }}</td><td>{{ $class->grade_level }}</td><td>{{ $class->program === 'bilingual' ? 'Bilingual' : 'Reguler' }}</td><td>{{ $class->active_students_count }}</td><td><form class="inline" method="POST" action="{{ route('admin.classes.update', $class) }}">@csrf @method('PUT')<input class="name" name="name" value="{{ $class->name }}" aria-label="Nama kelas"><input type="number" name="capacity" min="1" max="40" value="{{ $class->capacity }}" aria-label="Kapasitas"><button class="btn" style="margin:0">Simpan</button></form></td><td><span class="pill">{{ ucfirst($class->status) }}</span></td><td><form method="POST" action="{{ route('admin.classes.status', $class) }}">@csrf @method('PATCH')<button class="btn gold" style="margin:0">{{ $class->status === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}</button></form></td></tr>
@empty<tr><td colspan="8">Belum ada kelas.</td></tr>@endforelse
</tbody></table></div></section>
</main></body></html>
