<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Notifikasi | NAWARA</title>
<style>
:root{--navy:#102855;--navy2:#1b3b70;--gold:#D9B64F;--ivory:#F8F7F1;--white:#fff;--ink:#263247;--muted:#697386;--line:#e7e9ef}
*{box-sizing:border-box}
body{margin:0;background:var(--ivory);color:var(--ink);font-family:Arial,sans-serif}
.topbar{background:var(--navy);color:#fff;padding:18px 26px;border-bottom:4px solid var(--gold)}
.brand{font-size:22px;font-weight:800;letter-spacing:2px}.tagline{font-size:11px;color:#e7dfc7;margin-top:4px;letter-spacing:.5px}
main{width:min(900px,calc(100% - 36px));margin:28px auto}
.hero{background:var(--navy);color:#fff;padding:24px 26px;border-radius:12px;border-bottom:4px solid var(--gold)}
.hero h1{font-size:23px;margin:0 0 8px}.hero p{margin:0;color:#e7dfc7;font-size:14px;line-height:1.6}
.toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:18px 0}
a{color:var(--navy);font-weight:700;text-decoration:none}a:hover{text-decoration:underline}
button{border:0;border-radius:7px;background:var(--navy);color:#fff;padding:11px 15px;font-weight:700;cursor:pointer}
button:hover{background:var(--navy2)}
.notice{background:#fff;border:1px solid var(--line);border-left:4px solid var(--gold);padding:12px 15px;border-radius:8px;margin:12px 0}
.item{background:#fff;border:1px solid var(--line);border-radius:10px;padding:18px;margin:12px 0}
.item.unread{border-left:4px solid var(--gold);background:#fffefa}
.item-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}
.item strong{color:var(--navy);font-size:15px}.state{font-size:11px;color:var(--muted);white-space:nowrap}
.item p{font-size:13px;line-height:1.6;margin:10px 0;color:var(--ink)}
.meta{font-size:11px!important;color:var(--muted)!important}
.item form{margin-top:12px}
.empty{background:#fff;border:1px dashed #cbd1dc;border-radius:10px;text-align:center;padding:30px 18px;color:var(--muted)}
footer{border-top:1px solid var(--line);margin-top:32px;padding:18px 0;color:var(--muted);font-size:11px;text-align:center}
@media(max-width:560px){.topbar{padding:16px 18px}.brand{font-size:19px}main{margin:18px auto}.hero{padding:20px}.item{padding:15px}.item-head{display:block}.state{display:inline-block;margin-top:7px}}
</style>
</head>
<body>
<header class="topbar">
<div class="brand">NAWARA</div>
<div class="tagline">STUDENT CARE & PROTECTION · SMP ISLAM AL AZHAR 52 BENGKULU</div>
</header>
<main>
<section class="hero">
<h1>Pusat Notifikasi</h1>
<p>Informasi dan pembaruan aktivitas akun Anda. Setiap notifikasi hanya dapat diakses oleh pemilik akun.</p>
<p style="margin-top:10px;font-weight:700;color:#f3dfa0">“Setiap Anak Berharga, Setiap Suara Bermakna.”</p>
</section>
<div class="toolbar">
<a href="{{ route('dashboard') }}">← Kembali ke Dashboard</a>
@if($unreadCount)
<form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button type="submit">Tandai semua dibaca ({{ $unreadCount }})</button></form>
@endif
</div>
@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
@forelse($notifications as $notification)
<article class="item {{ $notification->read_at ? '' : 'unread' }}">
<div class="item-head">
<strong>{{ $notification->data['title'] ?? 'Pemberitahuan NAWARA' }}</strong>
<span class="state">{{ $notification->read_at ? 'Sudah dibaca' : 'Belum dibaca' }}</span>
</div>
<p>{{ $notification->data['message'] ?? '' }}</p>
<p class="meta">{{ $notification->created_at?->format('d/m/Y H:i') }}</p>
@if(!$notification->read_at)
<form method="POST" action="{{ route('notifications.read', $notification->id) }}">@csrf<button type="submit">Buka dan tandai dibaca</button></form>
@elseif(\\App\\Support\\InAppNotification::isSafeInternalUrl($notification->data['url'] ?? null))
<a href="{{ $notification->data['url'] }}">Buka terkait →</a>
@endif
</article>
@empty
<div class="empty"><strong>Belum ada notifikasi</strong><p>Notifikasi baru akan tampil di halaman ini.</p></div>
@endforelse
{{ $notifications->links() }}
<footer>© {{ date('Y') }} NAWARA. All Rights Reserved.<br>Developed by M. Renaldi A.S.</footer>
</main>
</body>
</html>
