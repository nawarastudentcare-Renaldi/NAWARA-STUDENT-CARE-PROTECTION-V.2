<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Deklarasi Anti-Bullying | NAWARA</title>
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
    <h1>Deklarasi Anti-Bullying</h1>
    <p>Kelola deklarasi Sahabat Anti-Bullying, pantau partisipasi murid, dan siapkan materi pendukung.</p>
</header>
<main class="panel">
    @if(session('success'))<p>{{ session('success') }}</p>@endif
    <p>
        <a class="btn" href="{{ route($isAdmin ? 'admin.anti-bullying-education.create' : 'guru-bk.anti-bullying-education.create') }}">+ Tambah Materi</a>
        <a href="{{ $isAdmin ? route('admin.dashboard') : route('guru-bk.dashboard') }}">← Dashboard</a>
    </p>
    <section class="reference">
        <h2>Rekap Deklarasi Sahabat Anti-Bullying</h2>
        <p><strong>{{ $declarationStudentCount }}</strong> murid telah menyatakan komitmen pada versi deklarasi saat ini.</p>
        <p class="muted">Total catatan deklarasi: {{ $declarationCount }}. Data digunakan untuk pemantauan partisipasi, bukan pemeringkatan murid.</p>
        <p><a class="btn" href="{{ route($isAdmin ? 'admin.anti-bullying-education.declaration-results' : 'guru-bk.anti-bullying-education.declaration-results') }}">Lihat Rekap Deklarasi</a></p>
    </section>
    <section class="reference">
        <h2>Versi Deklarasi Aktif</h2>
        @if($activeVersion)
            <p><strong>{{ $activeVersion->title }}</strong> · Versi {{ $activeVersion->version }} · Diterbitkan {{ $activeVersion->published_at?->format('d/m/Y H:i') }}</p>
            <ol>@foreach($activeVersion->items as $item)<li>{{ $item }}</li>@endforeach</ol>
        @else
            <p>Belum ada deklarasi yang diterbitkan. Buat draf lalu terbitkan untuk mulai ditampilkan kepada murid.</p>
        @endif
        <h3>Buat Draf Versi Baru</h3>
        <p class="muted">Versi yang sudah diterbitkan tidak dapat diedit. Penerbitan versi baru akan mengarsipkan versi aktif sebelumnya dan meminta murid menyatakan komitmen kembali.</p>
        <form method="POST" action="{{ route($isAdmin ? 'admin.anti-bullying-education.declaration-version.store' : 'guru-bk.anti-bullying-education.declaration-version.store') }}">
            @csrf
            <p><label>Nomor versi<br><input name="version" required maxlength="30" pattern="[0-9]{4}\.[0-9]+" placeholder="2026.2" style="padding:9px;width:100%;max-width:240px"></label></p>
            <p><label>Judul deklarasi<br><input name="title" required maxlength="180" value="Deklarasi Sahabat Anti-Bullying NAWARA" style="padding:9px;width:100%"></label></p>
            @php($defaultItems = [
                'Menghormati dan menghargai setiap teman tanpa membeda-bedakan.',
                'Tidak melakukan perundungan, baik secara fisik, verbal, sosial, maupun digital.',
                'Tidak ikut menertawakan, mendukung, atau menyebarkan tindakan perundungan.',
                'Berani peduli dan membantu teman yang mengalami perundungan dengan cara yang aman.',
                'Melaporkan tindakan perundungan kepada Guru BK atau pihak sekolah.',
                'Menjaga lingkungan sekolah agar aman, nyaman, dan penuh persaudaraan.'
            ])
            @foreach($defaultItems as $index => $item)
                <p><label>Komitmen {{ $index + 1 }}<br><textarea name="items[]" required minlength="10" maxlength="500" rows="2" style="padding:9px;width:100%">{{ $item }}</textarea></label></p>
            @endforeach
            <button type="submit">Simpan sebagai Draf</button>
        </form>
        @if($draftVersions->isNotEmpty())
            <h3>Draf Menunggu Penerbitan</h3>
            @foreach($draftVersions as $draft)
                <div class="item">
                    <strong>{{ $draft->title }} · {{ $draft->version }}</strong>
                    <ol>@foreach($draft->items as $item)<li>{{ $item }}</li>@endforeach</ol>
                    <form method="POST" action="{{ route($isAdmin ? 'admin.anti-bullying-education.declaration-version.publish' : 'guru-bk.anti-bullying-education.declaration-version.publish', $draft) }}" onsubmit="return confirm('Terbitkan versi ini? Versi aktif sebelumnya akan diarsipkan.');">
                        @csrf @method('PATCH')
                        <button type="submit">Terbitkan Versi Ini</button>
                    </form>
                </div>
            @endforeach
        @endif
        <h3>Riwayat Versi</h3>
        @foreach($versionHistory as $history)
            <p class="muted">{{ $history->version }} · {{ $history->title }} · {{ $history->status === 'published' ? 'Aktif' : ($history->status === 'archived' ? 'Diarsipkan' : 'Draf') }}</p>
        @endforeach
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
