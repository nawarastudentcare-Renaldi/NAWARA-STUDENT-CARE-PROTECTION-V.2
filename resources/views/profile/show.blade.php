<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Profil Akun | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e6e9ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Arial,sans-serif}
header{background:var(--navy);color:#fff;padding:22px max(20px,calc((100% - 1050px)/2));border-bottom:4px solid var(--gold)}
.brand{font-weight:800;letter-spacing:2px;font-size:22px}header p{margin:5px 0 0;color:#e7dfc7;font-size:12px}
main{max-width:1050px;margin:28px auto;padding:0 18px}.back{color:var(--navy);font-weight:bold;text-decoration:none}
.card{background:#fff;margin-top:18px;padding:26px;border:1px solid var(--line);border-radius:12px;max-width:680px}
h1{color:var(--navy);margin:0 0 8px}.muted{color:var(--muted);line-height:1.5}
dl{display:grid;grid-template-columns:180px 1fr;gap:14px;margin:24px 0 0}
dt{font-size:13px;color:var(--muted)}dd{margin:0;font-weight:600;overflow-wrap:anywhere}
.pill{display:inline-block;background:#f3f0e4;color:var(--navy);padding:6px 10px;border-radius:20px;font-size:12px}
footer{text-align:center;color:var(--muted);font-size:12px;margin:38px 0 20px}
@media(max-width:560px){dl{grid-template-columns:1fr;gap:5px}dd{margin-bottom:12px}}
</style></head>
<body>
<header><div class="brand">NAWARA</div><p>STUDENT CARE & PROTECTION</p></header>
<main>
<a class="back" href="{{ route('dashboard') }}">← Kembali ke Dashboard</a>
<section class="card">
<h1>Profil Akun</h1>
<p class="muted">Informasi akun yang sedang digunakan. Data ini hanya menampilkan informasi milik Anda sendiri.</p>
<dl>
<dt>Nama lengkap</dt><dd>{{ $user->name }}</dd>
<dt>Nama pengguna</dt><dd>{{ $user->username }}</dd>
<dt>Email</dt><dd>{{ $user->email ?: 'Belum diisi' }}</dd>
<dt>Peran</dt><dd><span class="pill">{{ $roleLabel }}</span></dd>
<dt>Status akun</dt><dd>Aktif</dd>
</dl>
</section>
<footer>NAWARA — SMP Islam Al Azhar 52 Bengkulu</footer>
</main></body></html>
