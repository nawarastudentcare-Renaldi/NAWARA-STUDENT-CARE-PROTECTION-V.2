<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Belajar Anti-Bullying | NAWARA</title>
    <style>
        :root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386}
        *{box-sizing:border-box}body{font-family:Arial,sans-serif;background:var(--ivory);color:var(--ink);margin:0;padding:20px;line-height:1.65}
        header,.card{max-width:960px;margin:14px auto;background:#fff;padding:24px;border-radius:12px}
        header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold)}header h1{margin:0 0 8px}
        .case{border:1px solid #e8e5d9;border-left:5px solid var(--gold);background:#fffdf7;padding:18px;margin:18px 0;border-radius:8px}
        h2,h3{color:var(--navy)}p{white-space:pre-line}.muted{font-size:12px;color:var(--muted)}
        .notice{background:#f2f5fa;border-radius:8px;padding:14px}.links a,a{color:var(--navy)}
        li{margin:7px 0}.lesson{border-top:1px solid #e7e9ef;padding:15px 0}
    </style>
</head>
<body>
<header>
    <h1>Edukasi Anti-Bullying</h1>
    <p>Kenali perundungan, pahami dampaknya, dan ikut menjaga sekolah sebagai tempat yang aman, nyaman, serta saling menghargai.</p>
</header>
<main class="card">
    <section class="case" aria-labelledby="malang-title">
        <p class="muted"><strong>STUDI KASUS · BAHAN REFLEKSI</strong></p>
        <h2 id="malang-title">Belajar dari Kasus Perundungan di Malang</h2>
        <p>Pada November 2026, media memberitakan kasus kekerasan terhadap seorang siswi di Kota Malang yang berujung pada meninggalnya korban. Peristiwa ini menjadi pengingat bahwa tindakan merendahkan, mengintimidasi, mengucilkan, maupun kekerasan yang dilakukan bersama-sama bukan candaan dan tidak boleh dianggap sepele.</p>
        <p>Ringkasan ini sengaja tidak memuat kronologi kekerasan, foto, atau identitas anak. Tujuannya bukan membuat kita takut atau menyalahkan siapa pun, melainkan mengajak kita memahami bahwa setiap tindakan memiliki konsekuensi dan setiap anak berhak merasa aman.</p>

        <h3>Dampak perundungan yang perlu dipahami</h3>
        <ul>
            <li><strong>Psikologis:</strong> korban dapat merasa takut, cemas, malu, kehilangan rasa percaya diri, atau mengalami trauma.</li>
            <li><strong>Fisik:</strong> kekerasan dapat menyebabkan luka dan gangguan kesehatan.</li>
            <li><strong>Pendidikan:</strong> korban dapat sulit berkonsentrasi, kehilangan semangat belajar, atau takut datang ke sekolah.</li>
            <li><strong>Sosial:</strong> korban dapat menarik diri, sulit percaya kepada orang lain, dan merasa sendirian.</li>
            <li><strong>Keselamatan:</strong> kekerasan yang dibiarkan dapat meningkat dan mengancam keselamatan seseorang.</li>
        </ul>
        <p class="notice"><strong>Catatan penting:</strong> dampak setiap anak bisa berbeda. Daftar di atas menjelaskan kemungkinan dampak umum, bukan diagnosis atau klaim bahwa seluruh dampak tersebut dialami korban dalam kasus Malang.</p>

        <h3>Apa yang dapat kita pelajari?</h3>
        <ul>
            <li>Jangan memulai, ikut-ikutan, mendukung, atau menertawakan perundungan.</li>
            <li>Jangan menyebarkan foto, video, rumor, atau komentar yang mempermalukan korban.</li>
            <li>Jika aman, bantu korban menjauh dari situasi berbahaya dan temani mencari orang dewasa tepercaya.</li>
            <li>Laporkan kepada Guru BK, wali kelas, orang tua, atau pihak sekolah. Jangan menghadapi kekerasan sendirian.</li>
            <li>Dengarkan korban tanpa menyalahkan. Korban tidak pernah pantas dirundung.</li>
        </ul>
        <h3>Pertanyaan refleksi</h3>
        <ol>
            <li>Bagaimana perasaan seseorang ketika terus-menerus diejek atau dikucilkan?</li>
            <li>Apa tindakan aman yang dapat kamu lakukan ketika melihat teman dirundung?</li>
            <li>Kepada siapa kamu akan meminta bantuan jika mengalami atau menyaksikan perundungan?</li>
        </ol>
        <p class="muted">Sumber pemberitaan: CNN Indonesia, 29 November 2026. Ringkasan disusun untuk tujuan edukasi dengan menjaga privasi dan martabat anak.</p>
        <p class="links"><a href="https://www.cnnindonesia.com/nasional/20261129083710-12-1432820/fakta-fakta-kasus-bully-berujung-maut-siswi-di-malang" target="_blank" rel="noopener noreferrer">Baca ringkasan pemberitaan CNN Indonesia ↗</a></p>
        <p class="links"><a href="https://pusiknas.polri.go.id/detail_artikel/bullying_di_sekolah%3A_dari_perundungan_hingga_jerat_pembunuhan_berencana" target="_blank" rel="noopener noreferrer">Baca edukasi Pusiknas Polri tentang perundungan ↗</a></p>
    </section>

    <p><a href="{{ route('student.anti-bullying-education.quiz') }}">Ikuti Kuis Pemahaman Anti-Bullying →</a></p>
    <h2>Materi untuk Dipelajari</h2>
    @forelse($lessons as $lesson)
        <article class="lesson">
            <h3>{{ $lesson->title }}</h3>
            @if($lesson->image_path)
                <img src="{{ asset('storage/'.$lesson->image_path) }}" alt="Poster {{ $lesson->title }}" loading="lazy" decoding="async" style="display:block;max-width:100%;max-height:320px;width:auto;height:auto;object-fit:contain;border-radius:8px">
            @endif
            <p class="muted">{{ $categories[$lesson->category] ?? $lesson->category }}</p>
            <p>{{ $lesson->content }}</p>
        </article>
    @empty
        <p>Materi tambahan sedang disiapkan oleh sekolah.</p>
    @endforelse
    <p><a href="{{ route('student.dashboard') }}">← Kembali ke dashboard</a></p>
</main>
</body>
</html>
