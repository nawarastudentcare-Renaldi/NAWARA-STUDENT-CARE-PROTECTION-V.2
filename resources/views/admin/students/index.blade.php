<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Data Murid | NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}header{background:#102855;color:#fff;padding:22px 28px;border-bottom:4px solid #D9B64F}header strong{font-size:22px;letter-spacing:2px}header small{display:block;margin-top:5px;color:#e7dfc7}main{max-width:1200px;margin:30px auto;padding:0 20px}.heading{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap}h1{color:#102855;font-size:25px;margin:0}.button{display:inline-block;background:#102855;color:#fff;text-decoration:none;border:0;border-radius:8px;padding:12px 16px;font-weight:bold}.back{color:#102855;text-decoration:none;font-size:14px}.notice{padding:13px 16px;background:#edf7ef;border:1px solid #b9dfc0;color:#205b2b;border-radius:8px;margin:20px 0}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;margin-top:22px;overflow:hidden}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{text-align:left;padding:14px 16px;border-bottom:1px solid #edf0f3;font-size:14px}th{background:#f3f5f8;color:#102855;font-size:12px;text-transform:uppercase;letter-spacing:.5px}.muted{color:#697386}.pill{display:inline-block;padding:5px 9px;border-radius:20px;background:#edf7ef;color:#205b2b;font-size:12px}.pagination{padding:15px}.empty{padding:30px;text-align:center;color:#697386}
@media(max-width:600px){main{padding:0 14px;margin:22px auto}header{padding:18px}}
</style></head><body>
<header><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></header>
<main><a class="back" href="{{ auth()->user()->role === 'guru_bk' ? route('guru-bk.dashboard') : route('admin.dashboard') }}">← Kembali ke Dashboard</a>
<div class="heading" style="margin-top:20px"><h1>Manajemen Data Murid</h1>@if(in_array(auth()->user()->role, ['admin', 'guru_bk'], true))<div style="display:flex;gap:9px;flex-wrap:wrap">@if(auth()->user()->role === 'admin')<a class="button" href="{{ route('admin.students.pending-registrations') }}">Pendaftaran Menunggu</a>@endif<a class="button" href="{{ route('admin.students.import') }}">Impor Excel</a><a class="button" href="{{ route('admin.students.create') }}">+ Tambah Murid</a></div>@endif</div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($retentionExpiredCount > 0 || $retentionExpiringCount > 0)
<div class="notice" role="alert" style="background:#fff8e6;border-color:#e6c66d;color:#6b4d12">
<strong>Pengingat Retensi Alumni</strong>
@if($retentionExpiredCount > 0)<div>{{ $retentionExpiredCount }} alumni telah melewati masa retensi dan menunggu proses pengarsipan otomatis.</div>@endif
@if($retentionExpiringCount > 0)<div>{{ $retentionExpiringCount }} alumni akan memasuki akhir masa retensi dalam 30 hari.</div>@endif
<small>Data kasus, riwayat kelas, dan catatan pembinaan tetap dipertahankan saat pengarsipan.</small>
</div>
@endif
<nav aria-label="Filter status murid" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:18px">
<a class="button" style="background:{{ $status === 'all' ? '#102855' : '#697386' }}" href="{{ route('admin.students.index') }}">Semua</a>
<a class="button" style="background:{{ $status === 'active' ? '#102855' : '#697386' }}" href="{{ route('admin.students.index', ['status' => 'active']) }}">Murid Aktif</a>
<a class="button" style="background:{{ $status === 'alumni' ? '#102855' : '#697386' }}" href="{{ route('admin.students.index', ['status' => 'alumni']) }}">Alumni</a>
<a class="button" style="background:{{ $status === 'archived' ? '#102855' : '#697386' }}" href="{{ route('admin.students.index', ['status' => 'archived']) }}">Arsip Alumni</a>
</nav>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Nama</th><th>NIS</th><th>Username</th><th>Program</th><th>Kelas Aktif</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($students as $student)
<tr><td>{{ $student->user?->name ?? '—' }}</td><td>{{ $student->nis }}</td><td>{{ $student->user?->username ?? '—' }}</td><td>{{ $student->program === 'bilingual' ? 'Bilingual' : 'Reguler' }}</td><td>{{ $student->classHistories->first()?->schoolClass?->name ?? 'Belum ditempatkan' }}</td><td><span class="pill">{{ $student->enrollment_status === 'active' ? 'Aktif' : ($student->enrollment_status === 'alumni' ? 'Alumni' : ucfirst($student->enrollment_status)) }}</span></td><td><a href="{{ route('admin.students.edit', $student) }}" style="color:#102855;font-weight:bold">Edit Data</a><div style="height:6px"></div>
@if(auth()->user()->role === 'guru_bk')
<a href="{{ route('admin.students.placement', $student) }}" style="color:#102855;font-weight:bold">Tempatkan / Mutasi</a>
@else
<a href="{{ route('admin.students.placement', $student) }}" style="color:#697386;font-weight:bold">Lihat Pemetaan</a>
@endif
@if(auth()->user()->role === 'guru_bk' && $student->enrollment_status === 'active')
<form method="POST" action="{{ route('admin.students.alumni', $student) }}" style="margin-top:8px" onsubmit="return confirm('Jadikan murid ini alumni? Akunnya akan dinonaktifkan dan masa retensi satu tahun dimulai.');">
@csrf
<button type="submit" style="background:#6b7280;color:#fff;border:0;border-radius:6px;padding:7px 9px;cursor:pointer">Tandai Alumni</button>
</form>
@endif
@if($student->enrollment_status === 'alumni' || $student->alumni_archived_at)
<div class="muted" style="margin-top:6px">{{ $student->alumni_archived_at ? 'Diarsipkan pada ' . $student->alumni_archived_at->format('d-m-Y') : 'Retensi hingga ' . ($student->alumni_retention_expires_at?->format('d-m-Y') ?? '—') }}</div>
@endif
</td></tr>
@empty<tr><td colspan="7" class="empty">Belum ada data murid.</td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $students->links() }}</div></section></main></body></html>
