<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#102855">
<title>Permohonan Konsultasi | Guru BK · NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e8ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Inter,Arial,sans-serif;line-height:1.6}
header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:22px max(22px,calc((100% - 1040px)/2))}
.brand{font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#e9d58b;font-weight:700}header h1{font-size:clamp(25px,4vw,34px);margin:7px 0 2px}header p{margin:0;color:#e5eaf3}
main{width:min(100% - 32px,950px);margin:26px auto 42px}.intro h2{color:var(--navy);margin:0 0 5px}.muted{color:var(--muted);font-size:14px}
.alert{padding:12px 15px;border-radius:8px;background:#edf6ee;color:#245b35;border:1px solid #cfe5d3}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:clamp(18px,3vw,25px);margin:16px 0;box-shadow:0 5px 20px rgba(16,40,85,.045)}
.item{padding:18px 0;border-bottom:1px solid var(--line)}.item:last-child{border-bottom:0;padding-bottom:0}.item h3{margin:0;color:var(--navy);font-size:18px}
.meta{color:var(--muted);font-size:13px;margin:5px 0 12px}.status{display:inline-block;padding:4px 10px;border-radius:20px;background:#f1f3f7;color:#46536a;font-size:12px}
.detail{white-space:pre-wrap;overflow-wrap:anywhere;margin:12px 0}
.preference{padding:10px 13px;background:#f5f7fb;border-radius:8px;font-size:13px;color:#46536a}
.response{padding:12px 14px;background:#f7f8fb;border-left:3px solid var(--gold);border-radius:7px;margin-top:12px}.response strong{color:var(--navy)}
label{display:block;margin:15px 0 7px;font-weight:650}textarea{display:block;width:100%;min-height:100px;resize:vertical;padding:12px 13px;border:1px solid #cbd2de;border-radius:8px;font:inherit;color:var(--ink)}
textarea:focus{outline:3px solid rgba(217,182,79,.3);border-color:var(--navy)}.error{color:#a52a2a;font-size:13px;margin:5px 0}
.actions{display:flex;gap:10px;flex-wrap:wrap}.button{display:inline-flex;justify-content:center;margin-top:12px;padding:10px 18px;background:var(--navy);color:#fff;border:0;border-radius:8px;font:inherit;font-weight:650;cursor:pointer}.button:hover{background:#18396f}.button.reject{background:#6b3940}.button.reject:hover{background:#512a30}
.empty{text-align:center;padding:30px 18px}.back{display:inline-block;margin-top:12px;color:var(--navy);font-weight:650;text-decoration:none}.back:hover{text-decoration:underline}
footer{text-align:center;color:var(--muted);font-size:12px;padding:22px 12px;border-top:1px solid var(--line)}footer strong{color:var(--navy)}
@media(max-width:600px){header{padding:18px 20px}main{width:min(100% - 22px,950px);margin-top:18px}.actions{display:grid}.button{width:100%}}
</style>
</head>
<body>
<header><div class="brand">NAWARA · Student Care &amp; Protection</div><h1>Permohonan Konsultasi BK</h1><p>Panel pendampingan Guru BK · SMP Islam Al Azhar 52 Bengkulu</p></header>
<main>
<section class="intro"><h2>Daftar Permohonan</h2><p class="muted">Halaman ini hanya memuat permohonan konsultasi yang ditujukan kepada akun Guru BK Anda.</p><p><strong>Setiap Anak Berharga, Setiap Suara Bermakna.</strong></p></section>
@if(session('success'))<div class="alert" role="status">{{ session('success') }}</div>@endif
<section class="card">
@forelse($requests as $item)
<article class="item">
    <h3>{{ $item->topic }}</h3>
    <div class="meta">Murid: {{ $item->student->user->name }} · Diajukan {{ $item->created_at->format('d/m/Y · H:i') }}</div>
    <span class="status">{{ ucfirst(str_replace('_',' ',$item->status)) }}</span>
    <p class="detail">{{ $item->details }}</p>
    @if($item->preferred_at)
        <div class="preference">Waktu yang diharapkan murid: <strong>{{ $item->preferred_at->format('d/m/Y · H:i') }}</strong><br><span>Waktu ini merupakan preferensi dan perlu dikonfirmasi melalui tanggapan Guru BK.</span></div>
    @endif

    @if($item->status === 'pending')
        <form method="POST" action="{{ route('guru-bk.consultations.respond',$item) }}">
            @csrf
            <label for="response_note_{{ $item->id }}">Tanggapan Guru BK</label>
            <textarea id="response_note_{{ $item->id }}" name="response_note" rows="4" required minlength="5" maxlength="2000" placeholder="Tuliskan tanggapan atau arahan untuk murid...">{{ old('response_note') }}</textarea>
            @error('response_note')<p class="error">{{ $message }}</p>@enderror
            <div class="actions">
                <button class="button" type="submit" name="decision" value="accepted">Terima Permohonan</button>
                <button class="button reject" type="submit" name="decision" value="rejected" onclick="return confirm('Tolak permohonan konsultasi ini?')">Tolak Permohonan</button>
            </div>
        </form>
    @elseif($item->response_note)
        <div class="response"><strong>Tanggapan Guru BK</strong><p>{{ $item->response_note }}</p></div>
    @endif
</article>
@empty
<div class="empty"><strong>Belum ada permohonan konsultasi.</strong><p class="muted">Permohonan yang ditujukan kepada Anda akan ditampilkan di sini.</p></div>
@endforelse
{{ $requests->links() }}
</section>
<a class="back" href="{{ route('guru-bk.dashboard') }}">← Kembali ke Dashboard</a>
</main>
<footer><div><strong>NAWARA · SMP Islam Al Azhar 52 Bengkulu</strong></div><div>Setiap Anak Berharga, Setiap Suara Bermakna.</div><div>© {{ date('Y') }} NAWARA. All Rights Reserved. · Developed by M. Renaldi A.S.</div></footer>
</body></html>