<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#102855"><title>Pendaftaran Murid | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#d9b64f;--ivory:#f8f7f1;--ink:#243149;--muted:#667085;--line:#e5e7eb}
*{box-sizing:border-box}body{margin:0;padding:28px;background:var(--ivory);font-family:Arial,Helvetica,sans-serif;color:var(--ink)}
main{max-width:760px;margin:25px auto;background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:0 15px 45px #10285512;overflow:hidden}
header{padding:27px 34px;background:var(--navy);color:#fff;border-bottom:4px solid var(--gold)}
.brand{font-size:20px;font-weight:800;letter-spacing:2px}.brand small{display:block;margin-top:4px;font-size:10px;letter-spacing:1px;color:#dce4f0}
.content{padding:30px 34px}h1{margin:0 0 8px;color:var(--navy);font-size:25px}.lead{margin:0 0 22px;color:var(--muted);font-size:13px;line-height:1.7}
.notice{padding:13px 15px;margin-bottom:22px;border-radius:9px;background:#fbf7e9;border:1px solid #eadba8;color:#66531c;font-size:12px;line-height:1.65}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{margin-bottom:16px}label{display:block;margin-bottom:7px;font-size:12px;font-weight:700;color:#344054}
input,select{width:100%;height:44px;padding:0 12px;border:1px solid #d0d5dd;border-radius:8px;background:#fff;font:inherit;font-size:13px;color:var(--ink)}
input:focus,select:focus{outline:2px solid #d9b64f;outline-offset:1px}.error{margin-top:6px;color:#b42318;font-size:11px}
button{width:100%;height:47px;margin-top:7px;border:0;border-radius:8px;background:var(--navy);color:#fff;font-size:13px;font-weight:800;cursor:pointer}
.links{display:flex;justify-content:space-between;gap:12px;margin-top:20px;font-size:12px;color:var(--navy);font-weight:700}.links a{text-decoration:none}
footer{padding:17px 34px;border-top:1px solid var(--line);font-size:10px;color:#858b95}
@media(max-width:600px){body{padding:12px}.content{padding:24px 20px}header{padding:23px 20px}.grid{grid-template-columns:1fr}.links{flex-direction:column}}
</style>
</head>
<body>
<main>
<header><div class="brand">NAWARA<small>STUDENT CARE &amp; PROTECTION · SMP ISLAM AL AZHAR 52 BENGKULU</small></div></header>
<section class="content">
<h1>Pendaftaran Akun Murid</h1>
<p class="lead">Isi data dengan benar. Pendaftaran mandiri hanya untuk murid dan akan diperiksa oleh petugas sekolah.</p>
<div class="notice"><strong>Perlu diketahui:</strong> Setelah dikirim, akun berstatus <strong>Menunggu Persetujuan</strong>. Anda belum dapat masuk ke NAWARA sampai akun disetujui petugas sekolah. Pendaftaran ini tidak otomatis menempatkan murid ke kelas.</div>
@if ($errors->any())<div class="notice" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('student.register.store') }}">
@csrf
<div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" value="{{ old('name') }}" maxlength="255" autocomplete="name" required>@error('name')<div class="error">{{ $message }}</div>@enderror</div>
<div class="grid">
<div class="field"><label for="username">Username</label><input id="username" name="username" value="{{ old('username') }}" maxlength="50" autocomplete="username" required>@error('username')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="nis">NIS</label><input id="nis" name="nis" value="{{ old('nis') }}" maxlength="30" required>@error('nis')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="gender">Jenis kelamin</label><select id="gender" name="gender" required><option value="">Pilih</option><option value="L" @selected(old('gender') === 'L')>Laki-laki</option><option value="P" @selected(old('gender') === 'P')>Perempuan</option></select>@error('gender')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="date_of_birth">Tanggal lahir (opsional)</label><input id="date_of_birth" type="date" name="date_of_birth" value="{{ old('date_of_birth') }}" max="{{ now()->subDay()->toDateString() }}">@error('date_of_birth')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="program">Jalur program</label><select id="program" name="program" required><option value="">Pilih program</option><option value="regular" @selected(old('program') === 'regular')>Reguler</option><option value="bilingual" @selected(old('program') === 'bilingual')>Bilingual</option></select>@error('program')<div class="error">{{ $message }}</div>@enderror</div>
</div>
<div class="grid">
<div class="field"><label for="password">Buat password</label><input id="password" type="password" name="password" minlength="8" maxlength="100" autocomplete="new-password" required>@error('password')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label for="password_confirmation">Ulangi password</label><input id="password_confirmation" type="password" name="password_confirmation" minlength="8" maxlength="100" autocomplete="new-password" required></div>
</div>
<button type="submit">Kirim Pendaftaran</button>
</form>
<div class="links"><a href="{{ route('login') }}">Sudah punya akun? Masuk</a><a href="{{ route('home') }}">Kembali ke halaman utama</a></div>
</section>
<footer>© {{ date('Y') }} NAWARA · Setiap Anak Berharga, Setiap Suara Bermakna.</footer>
</main>
</body>
</html>
