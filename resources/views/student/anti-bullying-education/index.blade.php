<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#102855">
<title>Deklarasi Anti-Bullying | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e8ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Inter,Arial,sans-serif;line-height:1.7}
header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:25px max(22px,calc((100% - 1020px)/2))}
.brand{font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#e9d58b;font-weight:700}header h1{font-size:clamp(27px,4vw,38px);margin:8px 0}header p{max-width:760px;margin:0;color:#e5eaf3}
main{width:min(100% - 32px,960px);margin:25px auto 40px}.motto{color:var(--navy);font-weight:700;margin:0 0 18px}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:clamp(18px,3vw,28px);margin:17px 0;box-shadow:0 5px 20px rgba(16,40,85,.045)}
.hero{text-align:center;background:linear-gradient(145deg,#102855,#1b3d72);color:#fff;border-bottom:5px solid var(--gold)}
.hero .eyebrow{color:#ead58c;letter-spacing:.15em;font-size:12px;font-weight:800}.hero h2{font-size:clamp(24px,4vw,34px);color:#fff;margin:8px 0}.hero p{color:#e8edf5;max-width:680px;margin:0 auto}
h2,h3{color:var(--navy);line-height:1.35}h2{margin:0 0 12px;font-size:22px}h3{margin:18px 0 8px;font-size:17px}
.commitments{counter-reset:pledge;list-style:none;padding:0;margin:18px 0}.commitments li{counter-increment:pledge;display:flex;gap:13px;align-items:flex-start;padding:13px 0;border-bottom:1px solid var(--line)}.commitments li:before{content:counter(pledge,decimal-leading-zero);color:#8a7023;font-weight:800;font-size:13px;background:#f5f0df;border-radius:8px;padding:5px 8px}
.muted{color:var(--muted);font-size:13px}.notice{background:#f3f6fb;border:1px solid #e1e7f1;border-radius:9px;padding:13px 15px}
.success{background:#edf7ef;border:1px solid #cfe8d3;color:#245b31;padding:13px 16px;border-radius:9px}.accepted{border-left:5px solid #39834c}
label.check{display:flex;gap:11px;align-items:flex-start;margin:18px 0;padding:14px;background:#f8f7f1;border-radius:9px}input[type=checkbox]{width:19px;height:19px;accent-color:var(--navy);margin-top:4px;flex-shrink:0}
.button{display:inline-flex;align-items:center;justify-content:center;padding:12px 20px;background:var(--gold);color:#17294a;border:0;border-radius:8px;text-decoration:none;font-weight:800;cursor:pointer}.button:disabled{opacity:.5;cursor:not-allowed}
.lesson{padding:20px 0;border-top:1px solid var(--line)}.lesson:first-child{border-top:0}.lesson h3{margin:0 0 4px}.category{display:inline-block;background:#f4f1e5;color:#69551b;border-radius:20px;padding:4px 10px;font-size:12px;font-weight:650;margin:7px 0}
.poster{display:block;max-width:100%;max-height:360px;width:auto;height:auto;object-fit:contain;border-radius:10px;margin:13px 0}
.empty{padding:18px;background:#f7f8fb;border-radius:9px;color:var(--muted)}.back{display:inline-block;margin:12px 0;color:var(--navy);text-decoration:none;font-weight:650}
footer{text-align:center;color:var(--muted);font-size:12px;padding:22px 12px;border-top:1px solid var(--line)}footer strong{color:var(--navy)}
@media(max-width:620px){header{padding:20px}main{width:min(100% - 22px,960px);margin-top:17px}.button{width:100%}}
</style>
</head>
<body>
<header><div class="brand">NAWARA · Student Care &amp; Protection</div><h1>Deklarasi Anti-Bullying</h1><p>Komitmen bersama untuk menjadikan sekolah tempat yang aman, nyaman, dan saling menghargai.</p></header>
<main>
<p class="motto">Setiap Anak Berharga, Setiap Suara Bermakna.</p>
@if(session('success'))<div class="success" role="status">{{ session('success') }}</div>@endif
<section class="card hero"><div class="eyebrow">DEKLARASI SAHABAT</div><h2>SAHABAT ANTI-BULLYING NAWARA</h2><p>Berani peduli, berani melindungi. Setiap dari kita punya peran untuk menghentikan perundungan dan menjaga martabat sesama.</p></section>
<section class="card">
<h2>{{ $activeVersion?->title ?? 'Deklarasi belum tersedia' }}</h2>
@if($activeVersion)<p class="muted">Versi {{ $activeVersion->version }}</p>@endif
<ol class="commitments">
@foreach($declarationItems as $item)<li>{{ $item }}</li>@endforeach
</ol>
@if(!$activeVersion)
<div class="empty">Deklarasi sedang disiapkan oleh sekolah. Silakan kembali lagi nanti.</div>
@elseif($declaration)
<div class="notice accepted"><strong><span aria-hidden="true">✓</span> Komitmen telah tercatat</strong><br><span class="muted">Versi deklarasi {{ $declaration->declaration_version }} · {{ $declaration->accepted_at->format('d/m/Y H:i') }}</span><p>Terima kasih telah menjadi bagian dari Sahabat Anti-Bullying NAWARA. Mari wujudkan komitmen ini dalam tindakan sehari-hari.</p></div>
@else
<p class="notice">Bacalah setiap poin dengan saksama. Deklarasi ini merupakan komitmen pribadi, bukan perlombaan atau penilaian. Tidak ada peringkat bagi murid yang telah menyatakan komitmen.</p>
<form method="POST" action="{{ route('student.anti-bullying-education.declaration.accept') }}">
@csrf
<label class="check"><input type="checkbox" name="commitment" value="1" required><span>Saya telah membaca dan memahami deklarasi ini serta bersedia menjalankannya dengan sungguh-sungguh.</span></label>
@error('commitment')<p role="alert" style="color:#a12b2b">{{ $message }}</p>@enderror
<button class="button" type="submit">Saya Berkomitmen</button>
</form>
@endif
</section>
<section class="card">
<h2>Materi Pendukung</h2><p class="muted">Materi singkat yang disiapkan sekolah untuk membantu kita memahami perundungan dan cara bertindak dengan aman.</p>
@forelse($lessons as $lesson)
<article class="lesson"><h3>{{ $lesson->title }}</h3><span class="category">{{ $categories[$lesson->category] ?? $lesson->category }}</span>
@if($lesson->image_path)<img class="poster" src="{{ asset('storage/'.$lesson->image_path) }}" alt="Poster {{ $lesson->title }}" loading="lazy" decoding="async">@endif
<p>{{ $lesson->content }}</p></article>
@empty<div class="empty">Materi pendukung sedang disiapkan oleh sekolah.</div>@endforelse
</section>
<a class="back" href="{{ route('student.dashboard') }}">← Kembali ke Dashboard</a>
</main>
<footer><div><strong>NAWARA · SMP Islam Al Azhar 52 Bengkulu</strong></div><div>Setiap Anak Berharga, Setiap Suara Bermakna.</div><div>© {{ date('Y') }} NAWARA. All Rights Reserved. · Developed by M. Renaldi A.S.</div></footer>
</body></html>