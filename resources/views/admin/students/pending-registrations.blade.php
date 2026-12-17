<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Persetujuan Pendaftaran Murid | NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}header{background:#102855;color:#fff;padding:22px 28px;border-bottom:4px solid #D9B64F}header strong{font-size:22px;letter-spacing:2px}header small{display:block;margin-top:5px;color:#e7dfc7}main{max-width:1100px;margin:30px auto;padding:0 20px}.back{color:#102855;text-decoration:none;font-size:13px;font-weight:bold}h1{color:#102855;font-size:25px;margin:20px 0 8px}.lead{font-size:13px;color:#697386;line-height:1.6}.notice{padding:13px 16px;background:#edf7ef;border:1px solid #b9dfc0;color:#205b2b;border-radius:8px;margin:18px 0}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;margin-top:22px;overflow:hidden}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:780px}th,td{text-align:left;padding:14px 16px;border-bottom:1px solid #edf0f3;font-size:13px}th{background:#f3f5f8;color:#102855;font-size:11px;text-transform:uppercase;letter-spacing:.5px}.muted{color:#697386}.pending{display:inline-block;padding:5px 9px;border-radius:20px;background:#fff4d6;color:#805b00;font-size:11px;font-weight:bold}.action{display:inline-block;padding:8px 10px;border:0;border-radius:6px;font-size:11px;font-weight:bold;cursor:pointer}.approve{background:#102855;color:#fff}.reject{background:#f2eeee;color:#8a2525}.empty{padding:30px;text-align:center;color:#697386}.pagination{padding:15px}
@media(max-width:600px){main{padding:0 14px;margin:22px auto}header{padding:18px}}
</style></head><body>
<header><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></header>
<main>
<a class="back" href="{{ route('admin.students.index') }}">← Kembali ke Manajemen Murid</a>
<h1>Persetujuan Pendaftaran Mandiri</h1>
<p class="lead">Halaman khusus Admin untuk memeriksa pendaftaran akun murid. Guru BK tidak memiliki akses untuk menyetujui atau menolak akun.</p>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Nama</th><th>NIS</th><th>Username</th><th>Program</th><th>Tanggal Daftar</th><th>Status</th><th>Tindakan Admin</th></tr></thead><tbody>
@forelse($students as $student)
<tr>
<td>{{ $student->user?->name ?? '—' }}</td><td>{{ $student->nis }}</td><td>{{ $student->user?->username ?? '—' }}</td>
<td>{{ $student->program === 'bilingual' ? 'Bilingual' : 'Reguler' }}</td>
<td>{{ $student->created_at?->format('d-m-Y H:i') ?? '—' }}</td><td><span class="pending">Menunggu</span></td>
<td style="white-space:nowrap">
<form method="POST" action="{{ route('admin.students.registrations.approve', $student) }}" style="display:inline" onsubmit="return confirm('Setujui pendaftaran dan izinkan akun ini masuk ke NAWARA?')">@csrf<button class="action approve" type="submit">Setujui</button></form>
<form method="POST" action="{{ route('admin.students.registrations.reject', $student) }}" style="display:inline;margin-left:5px" onsubmit="return confirm('Tolak pendaftaran ini? Akun tidak akan dapat masuk.')">@csrf<button class="action reject" type="submit">Tolak</button></form>
</td></tr>
@empty<tr><td colspan="7" class="empty">Tidak ada pendaftaran yang menunggu persetujuan.</td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $students->links() }}</div></section>
</main></body></html>
