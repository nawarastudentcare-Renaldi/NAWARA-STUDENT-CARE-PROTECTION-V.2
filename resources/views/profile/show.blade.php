<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#102855">
<meta name="description" content="Profil akun NAWARA — SMP Islam Al Azhar 52 Bengkulu.">
<title>Profil Akun | NAWARA — SMP Islam Al Azhar 52 Bengkulu</title>
<style>
:root{--navy:#102855;--navy2:#193b72;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e6e9ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Arial,Helvetica,sans-serif}
header{background:var(--navy);color:#fff;padding:19px max(20px,calc((100% - 1050px)/2));border-bottom:4px solid var(--gold);display:flex;align-items:center;justify-content:space-between;gap:16px}.head-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.head-actions a{color:#f3dfa0;border:1px solid #ffffff45;border-radius:7px;padding:9px 11px;font-size:11px;font-weight:700;text-decoration:none}.head-actions a:hover{background:#ffffff14}
.brand{font-weight:800;letter-spacing:2px;font-size:22px}.brand-sub{margin-top:4px;color:#e7dfc7;font-size:10px;letter-spacing:.7px}
.school{text-align:right;color:#f0d77f;font-size:11px;font-weight:700}
main{max-width:1050px;margin:30px auto;padding:0 18px}.back{display:inline-block;color:var(--navy);font-size:13px;font-weight:700;text-decoration:none;margin-bottom:17px}.back:hover{text-decoration:underline}
.card{background:#fff;padding:28px;border:1px solid var(--line);border-radius:13px;max-width:720px;box-shadow:0 8px 28px rgba(16,40,85,.04)}
.eyebrow{color:#987b28;font-size:10px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase}
h1{color:var(--navy);margin:9px 0 8px;font-size:25px}.muted{color:var(--muted);line-height:1.65;font-size:13px;margin:0}
dl{display:grid;grid-template-columns:180px minmax(0,1fr);gap:0;margin:24px 0 0}
dt,dd{padding:13px 0;border-bottom:1px solid #edf0f3}dt{font-size:12px;color:var(--muted)}dd{margin:0;font-size:13px;font-weight:700;overflow-wrap:anywhere}
.pill{display:inline-block;background:#f3f0e4;color:var(--navy);padding:6px 11px;border-radius:20px;font-size:11px}
.motto{margin-top:22px;padding:15px 17px;background:var(--ivory);border-left:3px solid var(--gold);color:var(--navy);font-size:12px;font-weight:700}
footer{text-align:center;color:var(--muted);font-size:10px;line-height:1.8;margin:38px 0 20px;padding-top:17px;border-top:1px solid var(--line)}footer strong{color:var(--navy)}
@media(max-width:600px){header{align-items:flex-start;flex-direction:column;padding:17px 18px}.head-actions{justify-content:flex-start}main{margin:22px auto}.card{padding:21px}dl{grid-template-columns:1fr;gap:0}dt{padding-bottom:4px;border-bottom:0}dd{padding-top:0;margin-bottom:8px}}
</style></head>
<body>
<header>
    <div><div class="brand">NAWARA</div><div class="brand-sub">STUDENT CARE &amp; PROTECTION · SMP ISLAM AL AZHAR 52 BENGKULU</div></div>
    <nav class="head-actions" aria-label="Navigasi akun"><a href="{{ route('dashboard') }}">Dashboard</a><a href="{{ route('notifications.index') }}">Notifikasi</a></nav>
</header>
<main>
<a class="back" href="{{ route('dashboard') }}">← Kembali ke Dashboard</a>
<section class="card">
    <div class="eyebrow">Informasi pengguna</div>
    <h1>Profil Akun</h1>
    <p class="muted">Informasi akun yang sedang digunakan. Halaman ini hanya menampilkan data milik Anda sendiri.</p>
    <dl>
        <dt>Nama lengkap</dt><dd>{{ $user->name }}</dd>
        <dt>Nama pengguna</dt><dd>{{ $user->username }}</dd>
        <dt>Email</dt><dd>{{ $user->email ?: 'Belum diisi' }}</dd>
        <dt>Peran</dt><dd><span class="pill">{{ $roleLabel }}</span></dd>
        <dt>Status akun</dt><dd><span class="pill">Disetujui</span></dd>
    </dl>
    <div class="motto">“Setiap Anak Berharga, Setiap Suara Bermakna.”</div>
</section>
<footer>© {{ date('Y') }} NAWARA. All Rights Reserved.<br><strong>Developed by M. Renaldi A.S.</strong><br>SMP Islam Al Azhar 52 Bengkulu</footer>
</main>
</body></html>
