<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Edit Petugas | NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}
header{background:#102855;color:#fff;padding:22px 28px;border-bottom:4px solid #D9B64F}header strong{font-size:22px;letter-spacing:2px}
header small{display:block;margin-top:5px;color:#e7dfc7}main{max-width:760px;margin:28px auto;padding:0 18px}
a{color:#102855;text-decoration:none}.card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:25px;margin-top:18px}
h1{margin:0 0 8px;color:#102855;font-size:24px}.intro{margin:0 0 22px;color:#697386;font-size:14px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{margin-bottom:16px}label{display:block;margin-bottom:7px;font-size:13px;font-weight:bold;color:#102855}
input{width:100%;padding:12px;border:1px solid #d9dee7;border-radius:8px;font-size:14px}
button{background:#102855;color:#fff;border:0;border-radius:8px;padding:13px 18px;font-weight:bold;cursor:pointer}
.alert{padding:12px;background:#fff1f0;border:1px solid #f5c2c0;color:#a32119;border-radius:8px;margin-bottom:18px}
.actions{display:flex;gap:14px;align-items:center;margin-top:8px}@media(max-width:600px){.grid{grid-template-columns:1fr}.card{padding:19px}header{padding:18px}}
</style></head><body>
<header><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></header>
<main><a href="{{ route('admin.staff-accounts.index') }}">← Kembali ke Manajemen Akun</a>
<section class="card"><h1>Edit Data Petugas</h1><p class="intro">Perubahan data dicatat dalam riwayat audit. Peran petugas tidak diubah dari halaman ini.</p>
@if ($errors->any())<div class="alert" role="alert"><strong>Periksa kembali data:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('admin.staff-accounts.update', $user) }}">@csrf @method('PUT')
<div class="field"><label for="name">Nama lengkap *</label><input id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="255" required></div>
<div class="grid"><div class="field"><label for="username">Username *</label><input id="username" name="username" value="{{ old('username', $user->username) }}" maxlength="50" pattern="[A-Za-z0-9_-]+" required></div>
<div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255"></div></div>
<div class="grid"><div class="field"><label for="employee_number">Nomor pegawai</label><input id="employee_number" name="employee_number" value="{{ old('employee_number', $user->staffProfile?->employee_number) }}" maxlength="30"></div>
<div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" value="{{ old('phone', $user->staffProfile?->phone) }}" maxlength="25"></div></div>
<div class="grid"><div class="field"><label for="gender">Jenis kelamin</label><select id="gender" name="gender"><option value="">Belum diisi</option><option value="L" @selected(old('gender', $user->staffProfile?->gender) === 'L')>Laki-laki</option><option value="P" @selected(old('gender', $user->staffProfile?->gender) === 'P')>Perempuan</option></select></div>
<div class="field"><label for="join_date">Tanggal bergabung</label><input id="join_date" type="date" name="join_date" value="{{ old('join_date', $user->staffProfile?->join_date?->format('Y-m-d')) }}"></div></div>
<div class="actions"><button type="submit">Simpan Perubahan</button><a href="{{ route('admin.staff-accounts.index') }}">Batal</a></div>
</form></section></main></body></html>
