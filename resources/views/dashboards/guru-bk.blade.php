<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Guru BK | NAWARA</title>
    <style>
        body {
            margin: 0;
            padding: 30px;
            font-family: Arial, sans-serif;
            background: #F8F7F1;
            color: #102855;
        }
        header {
            background: #102855;
            color: white;
            padding: 25px;
            border-bottom: 4px solid #D9B64F;
            border-radius: 10px;
        }
        main {
            background: white;
            margin-top: 25px;
            padding: 25px;
            border-radius: 10px;
        }
        button {
            background: #102855;
            color: white;
            padding: 12px 22px;
            border: 0;
            border-radius: 6px;
        }
        footer {
            margin-top: 35px;
            text-align: center;
            color: #697386;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <header>
        <h1>NAWARA</h1>
        <p>Student Care & Protection</p>
    </header>

    <main>
        <h2>Dashboard Guru BK</h2>
        <p>Selamat datang, {{ auth()->user()->name }}.</p>
        <p>Panel layanan Bimbingan dan Konseling SMP Islam Al Azhar 52 Bengkulu.</p>
        <p><a href="{{ route('guru-bk.consultations.index') }}" style="display:inline-block;background:#102855;color:#fff;padding:12px 18px;border-radius:7px;text-decoration:none">Permohonan Konsultasi</a></p>
        <p><a href="{{ route('guru-bk.stories.index') }}" style="display:inline-block;background:#D9B64F;color:#102855;padding:12px 18px;border-radius:7px;text-decoration:none">Ruang Cerita Masuk</a></p>
        <p><a href="{{ route('guru-bk.complaints.index') }}" style="display:inline-block;background:#D9B64F;color:#102855;padding:12px 18px;border-radius:7px;text-decoration:none">Pengaduan Formal Ditugaskan</a></p>
        <p><a href="{{ route('guru-bk.anti-bullying-education.index') }}" style="display:inline-block;background:#102855;color:#fff;padding:12px 18px;border-radius:7px;text-decoration:none">Lihat Materi Edukasi Anti-Bullying</a></p>
        <p><a href="{{ route('admin.students.index') }}" style="display:inline-block;background:#102855;color:#fff;padding:12px 18px;border-radius:7px;text-decoration:none">Data Murid & Penempatan Kelas</a></p>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Keluar</button>
        </form>
    </main>

    <footer>
        System Developer: M. Renaldi A.S.
    </footer>
</body>
</html>
