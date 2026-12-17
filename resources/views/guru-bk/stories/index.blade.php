<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#102855">
<title>Ruang Cerita | Guru BK · NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e8ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Inter,Arial,sans-serif;line-height:1.6}
header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:22px max(22px,calc((100% - 1000px)/2))}
.brand{font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#e9d58b;font-weight:700}header h1{font-size:clamp(25px,4vw,34px);margin:7px 0 2px}header p{margin:0;color:#e5eaf3}
main{width:min(100% - 32px,900px);margin:26px auto 42px}.intro h2{color:var(--navy);margin:0 0 5px}.muted{color:var(--muted);font-size:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:13px;padding:19px 21px;margin:14px 0;box-shadow:0 5px 20px rgba(16,40,85,.04)}
.story-head{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.story-head strong{color:var(--navy);font-size:17px}
.status{display:inline-block;padding:4px 10px;border-radius:20px;background:#f1f3f7;color:#46536a;font-size:12px}
.meta{margin:7px 0;color:var(--muted);font-size:13px}.link{color:var(--navy);font-weight:650;text-decoration:none}.link:hover{text-decoration:underline}
.empty{text-align:center;padding:30px 18px}.back{display:inline-block;margin-top:12px;color:var(--navy);font-weight:650;text-decoration:none}
footer{text-align:center;color:var(--muted);font-size:12px;padding:22px 12px;border-top:1px solid var(--line)}footer strong{color:var(--navy)}
@media(max-width:600px){header{padding:18px 20px}main{width:min(100% - 22px,900px);margin-top:18px}.card{padding:16px}.story-head{align-items:flex-start}}
</style>
</head>
<body>
<header><div class="brand">NAWARA · Student Care &amp; Protection</div><h1>Ruang Cerita</h1><p>Panel pendampingan Guru BK · SMP Islam Al Azhar 52 Bengkulu</p></header>
<main>
<section class="intro"><h2>Daftar Cerita Murid</h2><p class="muted">Percakapan yang ditujukan kepada Anda untuk pendampingan terarah.</p></section>
@forelse($conversations as $conversation)
<article class="card">
    <div class="story-head">
        <strong>{{ $conversation->is_anonymous ? 'Murid Anonim' : $conversation->student->user->name }}</strong>
        <span class="status">{{ str_replace('_',' ',$conversation->status) }}</span>
    </div>
    <p class="meta">{{ $conversation->created_at->format('d/m/Y · H:i') }} · {{ $conversation->is_anonymous ? 'Identitas disamarkan' : 'Identitas terlihat' }}</p>
    <a class="link" href="{{ route('guru-bk.stories.show',$conversation) }}">Buka percakapan →</a>
</article>
@empty
<section class="card empty"><strong>Belum ada cerita masuk.</strong><p class="muted">Cerita yang ditujukan kepada Anda akan muncul di halaman ini.</p></section>
@endforelse
{{ $conversations->links() }}
<p><a class="back" href="{{ route('guru-bk.dashboard') }}">← Kembali ke Dashboard</a></p>
</main>
<footer><div><strong>NAWARA · SMP Islam Al Azhar 52 Bengkulu</strong></div><div>Setiap Anak Berharga, Setiap Suara Bermakna.</div><div>© {{ date('Y') }} NAWARA. All Rights Reserved. · Developed by M. Renaldi A.S.</div></footer>
</body></html>