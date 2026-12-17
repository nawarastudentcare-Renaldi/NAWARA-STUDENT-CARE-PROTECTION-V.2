<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#102855">
<title>Detail Ruang Cerita | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e8ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Inter,Arial,sans-serif;line-height:1.6}
header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:22px max(22px,calc((100% - 920px)/2))}
.brand{font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#e9d58b;font-weight:700}header h1{font-size:clamp(25px,4vw,34px);margin:7px 0 2px}header p{margin:0;color:#e5eaf3}
main{width:min(100% - 32px,850px);margin:26px auto 42px}.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:clamp(18px,3vw,26px);box-shadow:0 5px 20px rgba(16,40,85,.045)}
h2{margin:0 0 5px;color:var(--navy);font-size:21px}.muted{color:var(--muted);font-size:14px}
.identity{margin:15px 0;padding:12px 15px;background:#f5f7fb;border-left:3px solid var(--gold);border-radius:7px;font-size:13px;color:#46536a}
.thread{margin:22px 0}.message{max-width:88%;padding:13px 16px;border-radius:12px;background:#f0f2f6;margin:13px 0;overflow-wrap:anywhere}.message.mine{margin-left:auto;background:#edf3fc;border:1px solid #dce6f5}
.sender{font-size:13px;font-weight:700;color:var(--navy)}.message p{white-space:pre-wrap;margin:6px 0 8px}.message time{font-size:11px;color:var(--muted)}
label{display:block;margin:16px 0 7px;font-weight:650}textarea{width:100%;min-height:110px;resize:vertical;padding:12px 13px;border:1px solid #cbd2de;border-radius:8px;font:inherit;color:var(--ink)}textarea:focus{outline:3px solid rgba(217,182,79,.3);border-color:var(--navy)}
.button{display:inline-flex;justify-content:center;margin-top:13px;padding:11px 19px;background:var(--navy);color:#fff;border:0;border-radius:8px;font:inherit;font-weight:650;cursor:pointer}.button:hover{background:#18396f}
.close-form{margin-top:24px;padding-top:20px;border-top:1px solid var(--line)}.close-button{background:#6b5520}.close-button:hover{background:#514017}
.error{color:#a52a2a;font-size:13px;margin:6px 0}.closed{padding:14px 16px;border-radius:8px;background:#f5f3e9;border:1px solid #e9dfb9;color:#625322}
.back{display:inline-block;margin-top:18px;color:var(--navy);font-weight:650;text-decoration:none}.back:hover{text-decoration:underline}
footer{text-align:center;color:var(--muted);font-size:12px;padding:22px 12px;border-top:1px solid var(--line)}footer strong{color:var(--navy)}
@media(max-width:600px){header{padding:18px 20px}main{width:min(100% - 22px,850px);margin-top:18px}.message{max-width:96%}.button{width:100%}}
</style>
</head>
<body>
<header><div class="brand">NAWARA · Student Care &amp; Protection</div><h1>Ruang Cerita</h1><p>Pendampingan Guru BK · SMP Islam Al Azhar 52 Bengkulu</p></header>
<main>
<section class="card">
    <h2>Riwayat Percakapan</h2>
    <p class="muted">Setiap Anak Berharga, Setiap Suara Bermakna.</p>
    <div class="identity">
        <strong>{{ $conversation->is_anonymous ? 'Murid Anonim' : $conversation->student->user->name }}</strong>
        <br>{{ $conversation->is_anonymous ? 'Identitas murid disamarkan pada tampilan Guru BK.' : 'Identitas murid ditampilkan sesuai pilihan saat memulai cerita.' }}
        <br>Status: {{ str_replace('_',' ',$conversation->status) }}
    </div>
    <div class="thread" aria-label="Riwayat percakapan">
        @forelse($conversation->messages as $message)
            <article class="message {{ $message->sender_user_id === auth()->id() ? 'mine' : '' }}">
                <div class="sender">{{ $message->sender_user_id === auth()->id() ? 'Anda · Guru BK' : ($conversation->is_anonymous ? 'Murid' : $conversation->student->user->name) }}</div>
                <p>{{ $message->message }}</p>
                <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('d/m/Y · H:i') }}</time>
            </article>
        @empty
            <p class="muted">Belum ada pesan dalam percakapan ini.</p>
        @endforelse
    </div>

    @if(!$conversation->closed_at)
        <form method="POST" action="{{ route('guru-bk.stories.reply',$conversation) }}">
            @csrf
            <label for="message">Balasan Guru BK</label>
            <textarea id="message" name="message" rows="4" required minlength="1" maxlength="10000" placeholder="Tuliskan tanggapan atau arahan pendampingan...">{{ old('message') }}</textarea>
            @error('message')<p class="error">{{ $message }}</p>@enderror
            <button class="button" type="submit">Kirim Balasan</button>
        </form>
        <form class="close-form" method="POST" action="{{ route('guru-bk.stories.close',$conversation) }}">
            @csrf
            <label for="closing_note">Catatan penutupan (opsional, internal)</label>
            <textarea id="closing_note" name="closing_note" rows="3" maxlength="2000" placeholder="Catatan internal untuk dokumentasi pendampingan...">{{ old('closing_note') }}</textarea>
            @error('closing_note')<p class="error">{{ $message }}</p>@enderror
            <button class="button close-button" type="submit" onclick="return confirm('Tutup percakapan ini? Murid tidak dapat mengirim pesan lagi.')">Tutup Percakapan</button>
        </form>
    @else
        <div class="closed" role="status"><strong>Percakapan telah ditutup.</strong><br>Riwayat tetap dapat dibaca, tetapi pesan baru tidak dapat dikirim.</div>
    @endif
</section>
<a class="back" href="{{ route('guru-bk.stories.index') }}">← Kembali ke Daftar Cerita</a>
</main>
<footer><div><strong>NAWARA · SMP Islam Al Azhar 52 Bengkulu</strong></div><div>Setiap Anak Berharga, Setiap Suara Bermakna.</div><div>© {{ date('Y') }} NAWARA. All Rights Reserved. · Developed by M. Renaldi A.S.</div></footer>
</body></html>