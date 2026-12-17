<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Edit Data Murid | NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}header{background:#102855;color:#fff;padding:22px 28px;border-bottom:4px solid #D9B64F}header strong{font-size:22px;letter-spacing:2px}header small{display:block;margin-top:5px;color:#e7dfc7}main{max-width:850px;margin:30px auto;padding:0 20px}.back{color:#102855;text-decoration:none;font-size:14px}h1{color:#102855;font-size:25px;margin:20px 0}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{margin-bottom:16px}.field.full{grid-column:1/-1}label{display:block;color:#102855;font-size:13px;font-weight:bold;margin-bottom:7px}input,select{width:100%;padding:12px;border:1px solid #cfd5df;border-radius:7px;font-size:14px;background:white}input:focus,select:focus{outline:2px solid #D9B64F;border-color:#102855}.error{color:#a32119;font-size:12px;margin-top:5px}.notice{background:#f4f6fa;border-left:3px solid #D9B64F;padding:13px;margin-bottom:20px;font-size:13px;line-height:1.6}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:8px}.button{display:inline-block;background:#102855;color:#fff;text-decoration:none;border:0;border-radius:8px;padding:12px 17px;font-weight:bold;cursor:pointer}.secondary{background:#edf0f5;color:#102855}
@media(max-width:600px){main{padding:0 14px;margin:22px auto}.panel{padding:17px}.grid{grid-template-columns:1fr}.field.full{grid-column:auto}header{padding:18px}}
</style></head>
<body><header><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></header>
<main><a class="back" href="{{ route('admin.students.index') }}">← Kembali ke Data Murid</a>
<h1>Edit Data Pribadi Murid</h1>
<div class="panel">
<div class="notice"><strong>Batas perubahan:</strong> halaman ini hanya untuk memperbarui nama, NIS, jenis kelamin, dan tanggal lahir. Username, jalur program, penempatan kelas, serta status akun tidak dapat diubah dari sini. Setiap perubahan dicatat dalam audit.</div>
@if($errors->any())<div class="error" style="margin-bottom:15px">Periksa kembali data yang dimasukkan.</div>@endif
<form method="POST" action="{{ route('admin.students.update', $student) }}">@csrf @method('PUT')
<div class="grid">
<div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" value="{{ old('name', $student->user?->name) }}" required maxlength="255">@error('name')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="nis">NIS</label><input id="nis" name="nis" value="{{ old('nis', $student->nis) }}" required maxlength="30">@error('nis')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="gender">Jenis kelamin</label><select id="gender" name="gender" required><option value="">Pilih</option><option value="L" @selected(old('gender', $student->gender)==='L')>Laki-laki</option><option value="P" @selected(old('gender', $student->gender)==='P')>Perempuan</option></select>@error('gender')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="date_of_birth">Tanggal lahir (opsional)</label><input type="date" id="date_of_birth" name="date_of_birth" value="{{ old('date_of_birth', $student->date_of_birth?->format('Y-m-d')) }}" max="{{ now()->subDay()->toDateString() }}">@error('date_of_birth')<div class="error">{{ $message }}</div>@enderror</div>
</div>
<div class="actions"><button class="button" type="submit">Simpan Perubahan</button><a class="button secondary" href="{{ route('admin.students.index') }}">Batal</a></div>
</form></div></main></body></html>
