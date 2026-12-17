<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Edukasi Anti-Bullying | NAWARA</title>
    <style>
        :root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386}
        *{box-sizing:border-box}body{font-family:Arial,sans-serif;background:var(--ivory);color:var(--ink);margin:0;padding:22px;line-height:1.6}
        header,.panel{max-width:1050px;margin:14px auto;background:#fff;padding:22px;border-radius:10px}
        header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold)}header h1{margin:0 0 8px}
        a{color:var(--navy)}.btn{display:inline-block;padding:10px 14px;background:var(--navy);color:#fff;text-decoration:none;border-radius:6px}
        .item{border-top:1px solid #e4e6eb;padding:16px 0}.muted{color:var(--muted);font-size:13px}
        button{border:0;background:var(--gold);padding:9px 12px;border-radius:5px;cursor:pointer}
        .reference{background:#fffdf7;border:1px solid #e8e5d9;border-left:5px solid var(--gold);border-radius:8px;padding:18px;margin:18px 0}
    </style>
</head>
<body>
<header>
    <h1>Edukasi Anti-Bullying</h1>
    <p>Kelola materi pencegahan, dampak perundungan, peran saksi, dan cara mencari bantuan.</p>
</header>
<main class="panel">
    @if(session('success'))<p>{{ session('success') }}</p>@endif
    <p>
        <a class="btn" href="{{ route($isAdmin ? 'admin.anti-bullying-education.create' : 'guru-bk.anti-bullying-education.create') }}">+ Tambah Materi</a>
        <a href="{{ $isAdmin ? route('admin.dashboard') : route('guru-bk.dashboard') }}">← Dashboard</a>
    </p>
    <section class="reference">
        <h2>Referensi Edukasi: Kasus Perundungan di Malang</h2>
        <p>Ringkasan studi kasus ini tersedia pada halaman edukasi murid. Gunakan sebagai bahan diskusi yang berfokus pada dampak, empati, pencegahan, dan keberanian mencari bantuan. Hindari menampilkan identitas anak, foto, atau detail kekerasan.</p>
        <p class="muted">Referensi pemberitaan: CNN Indonesia (29 November 2026) dan Pusiknas Polri.</p>
        <p><a href="https://www.cnnindonesia.com/nasional/20261129083710-12-1432820/fakta-fakta-kasus-bully-berujung-maut-siswi-di-malang" target="_blank" rel="noopener noreferrer">CNN Indonesia ↗</a> · <a href="https://pusiknas.polri.go.id/detail_artikel/bullying_di_sekolah%3A_dari_perundungan_hingga_jerat_pembunuhan_berencana" target="_blank" rel="noopener noreferrer">Pusiknas Polri ↗</a></p>
    </section>
    <section class="reference">
        <h2>Rekap Deklarasi Sahabat Anti-Bullying</h2>
        <p><strong>{{ $declarationStudentCount }}</strong> murid telah menyatakan komitmen pada versi deklarasi saat ini.</p>
        <p class="muted">Total catatan deklarasi: {{ $declarationCount }}. Data digunakan untuk pemantauan partisipasi, bukan pemeringkatan murid.</p>
        <p><a class="btn" href="{{ route($isAdmin ? 'admin.anti-bullying-education.declaration-results' : 'guru-bk.anti-bullying-education.declaration-results') }}">Lihat Rekap Deklarasi</a></p>
    </section>
    <h2>Materi Pendukung Sekolah</h2>
    @forelse($lessons as $lesson)
        <article class="item">
            <h3>{{ $lesson->title }}</h3>
            <p>{{ $categories[$lesson->category] ?? $lesson->category }} · Sasaran: {{ $lesson->target_grade === 'all' ? 'Semua tingkat' : 'Kelas '.$lesson->target_grade }} · <strong>{{ $lesson->status === 'published' ? 'Terbit' : 'Draf' }}</strong></p>
            <p class="muted">Dibuat oleh {{ $lesson->creator->name }} · {{ $lesson->updated_at->format('d/m/Y H:i') }}</p>
            <a href="{{ route($isAdmin ? 'admin.anti-bullying-education.edit' : 'guru-bk.anti-bullying-education.edit',$lesson) }}">Edit materi</a>
                <form style="display:inline" method="POST" action="{{ route($isAdmin ? 'admin.anti-bullying-education.status' : 'guru-bk.anti-bullying-education.status',$lesson) }}">
                    @csrf @method('PATCH')
                    <button>{{ $lesson->status === 'published' ? 'Tarik dari publikasi' : 'Terbitkan' }}</button>
                </form>
        </article>
    @empty
        <p>Belum ada materi. Tambahkan materi pertama untuk murid.</p>
    @endforelse
    {{ $lessons->links() }}
</main>
</body>
</html>
