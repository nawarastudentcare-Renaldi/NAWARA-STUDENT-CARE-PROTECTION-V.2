<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102855">
    <title>Ruang Cerita | NAWARA</title>
    <style>
        :root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e8ef;--white:#fff}
        *{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Inter,Arial,sans-serif;line-height:1.6}
        .top{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:22px max(22px,calc((100% - 1040px)/2))}
        .brand{font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#e9d58b;font-weight:700}.top h1{margin:7px 0 2px;font-size:clamp(25px,4vw,34px)}.top p{margin:0;color:#e5eaf3}
        main{width:min(100% - 32px,920px);margin:28px auto 44px}.intro{margin-bottom:20px}.intro h2{color:var(--navy);margin:0 0 5px}.intro p{margin:0;color:var(--muted)}
        .card{background:var(--white);border:1px solid var(--line);border-radius:14px;padding:clamp(18px,3vw,26px);margin:18px 0;box-shadow:0 5px 20px rgba(16,40,85,.045)}
        .card h2{margin:0 0 7px;color:var(--navy);font-size:21px}.muted{color:var(--muted);font-size:14px}
        label{display:block;margin:17px 0 7px;font-weight:650;color:#263247}input,select,textarea{display:block;width:100%;padding:12px 13px;border:1px solid #cbd2de;border-radius:8px;background:#fff;color:var(--ink);font:inherit}
        input:focus,select:focus,textarea:focus{outline:3px solid rgba(217,182,79,.3);border-color:var(--navy)}textarea{resize:vertical;min-height:130px}
        .privacy{margin:12px 0;padding:13px 15px;background:#f5f7fb;border-left:3px solid var(--gold);border-radius:7px;font-size:13px;color:#46536a}
        .button{display:inline-flex;align-items:center;justify-content:center;margin-top:16px;padding:11px 19px;background:var(--navy);color:#fff;text-decoration:none;border:0;border-radius:8px;font:inherit;font-weight:650;cursor:pointer}.button:hover{background:#18396f}
        .alert{padding:12px 15px;border-radius:8px;background:#edf6ee;color:#245b35;border:1px solid #cfe5d3}
        .error{color:#a52a2a;font-size:13px;margin:5px 0}.story{padding:16px 0;border-bottom:1px solid var(--line)}.story:last-child{border-bottom:0;padding-bottom:0}.story strong{color:var(--navy)}.story p{margin:5px 0}.story a,.back{color:var(--navy);font-weight:650;text-decoration:none}.story a:hover,.back:hover{text-decoration:underline}
        .status{display:inline-block;padding:3px 9px;border-radius:20px;background:#f2f4f8;color:#46536a;font-size:12px;margin-left:5px}
        footer{text-align:center;color:var(--muted);font-size:12px;padding:22px 12px;border-top:1px solid var(--line)}footer strong{color:var(--navy)}
        @media(max-width:600px){.top{padding:18px 20px}main{width:min(100% - 22px,920px);margin-top:18px}.card{border-radius:11px}.button{width:100%}}
    </style>
</head>
<body>
<header class="top">
    <div class="brand">NAWARA · Student Care &amp; Protection</div>
    <h1>Ruang Cerita</h1>
    <p>SMP Islam Al Azhar 52 Bengkulu</p>
</header>
<main>
    <section class="intro">
        <h2>Setiap Anak Berharga, Setiap Suara Bermakna.</h2>
        <p>Ruang aman untuk bercerita dan berdialog secara terarah bersama Guru BK.</p>
    </section>

    @if(session('success'))<div class="alert" role="status">{{ session('success') }}</div>@endif

    <section class="card">
        <h2>Mulai Ceritamu</h2>
        <p class="muted">Pilih Guru BK yang ingin kamu ajak berbicara. Ruang Cerita merupakan pendampingan pribadi dan berbeda dari Pengaduan Formal.</p>
        <form method="POST" action="{{ route('student.stories.store') }}">
            @csrf
            <label for="counselor">Guru BK penerima</label>
            <select id="counselor" name="counselor_staff_profile_id" required>
                <option value="">Pilih Guru BK</option>
                @foreach($counselors as $counselor)
                    <option value="{{ $counselor->staffProfile->id }}" @selected(old('counselor_staff_profile_id') == $counselor->staffProfile->id)>{{ $counselor->name }}</option>
                @endforeach
            </select>
            @error('counselor_staff_profile_id')<p class="error">{{ $message }}</p>@enderror

            <label for="identity">Pilihan identitas</label>
            <select id="identity" name="is_anonymous" required>
                <option value="0" @selected(old('is_anonymous', '0') === '0')>Identitas terlihat oleh Guru BK</option>
                <option value="1" @selected(old('is_anonymous') === '1')>Kirim secara anonim</option>
            </select>
            <div class="privacy"><strong>Privasi cerita:</strong> Jika memilih anonim, Guru BK menerima cerita tanpa nama murid. Identitas tetap tersimpan secara privat. Admin berwenang dapat membuka identitas hanya melalui prosedur khusus dengan alasan dan pencatatan audit. Cerita tidak ditampilkan kepada pengguna lain.</div>

            <label for="message">Apa yang ingin kamu ceritakan?</label>
            <textarea id="message" name="message" rows="6" required minlength="5" maxlength="10000" placeholder="Tuliskan ceritamu dengan nyaman. Kamu boleh mulai dari hal yang paling ingin disampaikan.">{{ old('message') }}</textarea>
            @error('message')<p class="error">{{ $message }}</p>@enderror
            <button class="button" type="submit">Kirim Cerita</button>
        </form>
    </section>

    <section class="card">
        <h2>Riwayat Ceritaku</h2>
        <p class="muted">Lihat kembali percakapan dan perkembangan pendampinganmu.</p>
        @forelse($conversations as $conversation)
            <div class="story">
                <strong>{{ $conversation->is_anonymous ? 'Cerita Anonim' : 'Cerita dengan Identitas' }}</strong>
                <span class="status">{{ str_replace('_',' ', $conversation->status) }}</span>
                <p class="muted">{{ $conversation->created_at->format('d/m/Y H:i') }}</p>
                <a href="{{ route('student.stories.show',$conversation) }}">Buka percakapan →</a>
            </div>
        @empty
            <p class="muted">Belum ada cerita. Kamu dapat memulai percakapan melalui formulir di atas.</p>
        @endforelse
        {{ $conversations->links() }}
    </section>
    <p><a class="back" href="{{ route('student.dashboard') }}">← Kembali ke Dashboard</a></p>
</main>
<footer>
    <div><strong>NAWARA · SMP Islam Al Azhar 52 Bengkulu</strong></div>
    <div>Setiap Anak Berharga, Setiap Suara Bermakna.</div>
    <div>© {{ date('Y') }} NAWARA. All Rights Reserved. · Developed by M. Renaldi A.S.</div>
</footer>
</body>
</html>
