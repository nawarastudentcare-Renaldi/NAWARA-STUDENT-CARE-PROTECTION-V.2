<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $roleLabel }} | NAWARA</title>
<style>
:root{--navy:#102855;--navy2:#1b3b70;--gold:#D9B64F;--ivory:#F8F7F1;--white:#fff;--ink:#263247;--muted:#697386;--line:#e7e9ef}
*{box-sizing:border-box}body{margin:0;font-family:Arial,sans-serif;background:var(--ivory);color:var(--ink)}
.topbar{background:var(--navy);color:#fff;padding:18px 26px;border-bottom:4px solid var(--gold);display:flex;justify-content:space-between;align-items:center;gap:18px}
.brand{font-size:22px;font-weight:800;letter-spacing:2px}.tagline{font-size:11px;color:#e7dfc7;margin-top:4px;letter-spacing:.5px}
.userbox{text-align:right;font-size:13px}.userbox a{color:#f3dfa0;text-decoration:none;display:inline-block;margin-top:5px}
.layout{display:flex;min-height:calc(100vh - 75px)}aside{width:250px;flex-shrink:0;background:#fff;border-right:1px solid var(--line);padding:22px 15px}
.navtitle{font-size:10px;font-weight:bold;color:var(--muted);letter-spacing:1.2px;padding:0 10px 12px}
nav a{display:block;text-decoration:none;color:var(--navy);font-size:13px;padding:11px 10px;border-radius:7px;margin-bottom:4px}
nav a:hover,nav a.active{background:#eef1f7;font-weight:bold}
.notification-count{display:inline-block;min-width:19px;padding:2px 6px;margin-left:5px;border-radius:20px;background:var(--gold);color:var(--navy);font-size:10px;font-weight:800;text-align:center;vertical-align:middle}
.userbox .notification-count{background:var(--gold);color:var(--navy)}
.logout{margin-top:18px}.logout button{width:100%;border:0;background:var(--navy);color:#fff;border-radius:7px;padding:11px;cursor:pointer}
main{flex:1;min-width:0;padding:28px}
.welcome{background:var(--navy);color:#fff;padding:25px 27px;border-radius:12px;border-bottom:4px solid var(--gold)}
.welcome h1{font-size:23px;margin:0 0 8px}.welcome p{margin:0;color:#e7dfc7;line-height:1.6;font-size:14px}
h2{color:var(--navy);font-size:18px;margin:27px 0 14px}
.modules{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.module{background:#fff;border:1px solid var(--line);border-top:3px solid var(--gold);border-radius:10px;padding:19px;display:flex;flex-direction:column;min-height:150px}
.module h3{font-size:15px;color:var(--navy);margin:0 0 9px}.module p{font-size:12px;line-height:1.55;color:var(--muted);margin:0;flex:1}
.module a{display:inline-block;align-self:flex-start;margin-top:14px;color:var(--navy);font-size:12px;font-weight:bold;text-decoration:none}
.module a:hover{text-decoration:underline}
footer{border-top:1px solid var(--line);margin-top:30px;padding:18px 0;color:var(--muted);font-size:11px;text-align:center}
@media(max-width:760px){.layout{display:block}aside{width:100%;padding:12px;border-right:0;border-bottom:1px solid var(--line)}nav{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3px}nav a{font-size:12px;margin:0}.navtitle{padding-bottom:8px}main{padding:17px}.topbar{padding:15px 17px}.brand{font-size:19px}.userbox{font-size:11px}}
@media(max-width:420px){.topbar{align-items:flex-start;flex-direction:column}.userbox{text-align:left}}
</style></head>
<body>
@php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
<header class="topbar">
<div><div class="brand">NAWARA</div><div class="tagline">STUDENT CARE & PROTECTION · SMP ISLAM AL AZHAR 52 BENGKULU</div></div>
<div class="userbox"><strong>{{ auth()->user()->name }}</strong><br>{{ $roleLabel }}<br><a href="{{ route('profile.show') }}">Profil Akun</a>
<a href="{{ route('notifications.index') }}">Notifikasi @if($unreadNotificationCount > 0)<span class="notification-count">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>@endif</a>
@if(in_array(auth()->user()->role, ['admin', 'guru_bk'], true))
<a href="{{ route('admin.reports.index') }}">Laporan & Rekapitulasi</a>
@endif</div>
</header>
<div class="layout">
<aside><div class="navtitle">NAVIGASI {{ strtoupper($roleLabel) }}</div>
<nav>
@foreach($navItems as $item)
<a href="{{ $item['url'] }}" @if(request()->url() === $item['url']) aria-current="page" class="active" @endif>{{ $item['label'] }}</a>
@endforeach
<a href="{{ route('profile.show') }}">Profil Akun</a>
<a href="{{ route('notifications.index') }}">Notifikasi</a>
@if(in_array(auth()->user()?->role, ['admin', 'guru_bk'], true))
<a href="{{ route('admin.reports.index') }}">Laporan & Rekapitulasi</a>
@endif
</nav>
<form class="logout" method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Keluar</button></form>
</aside>
<main>
<section class="welcome"><h1>{{ $heading }}</h1><p>Selamat datang, {{ auth()->user()->name }}.<br>{{ $intro }}</p><p style="margin-top:12px;font-weight:700;color:#f3dfa0">“Setiap Anak Berharga, Setiap Suara Bermakna.”</p></section>
<h2>Modul Layanan</h2>
<div class="modules">
@foreach($modules as $module)
<section class="module"><h3>{{ $module['title'] }}</h3><p>{{ $module['description'] }}</p><a href="{{ $module['url'] }}">Buka Modul →</a></section>
@endforeach
</div>
<footer>© {{ date('Y') }} NAWARA. All Rights Reserved.<br>Developed by M. Renaldi A.S.</footer>
</main></div>
</body></html>
