<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin | NAWARA</title>

    <style>
        :root {
            --navy: #102855;
            --navy-light: #1b3b70;
            --gold: #D9B64F;
            --ivory: #F8F7F1;
            --white: #ffffff;
            --text: #263247;
            --muted: #697386;
            --border: #e7e9ef;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: var(--ivory);
            color: var(--text);
        }

        .topbar {
            background: var(--navy);
            color: var(--white);
            padding: 20px 28px;
            border-bottom: 4px solid var(--gold);
        }

        .brand {
            font-size: 24px;
            font-weight: bold;
            letter-spacing: 2px;
        }

        .tagline {
            margin-top: 5px;
            font-size: 12px;
            color: #e7dfc7;
        }

        .layout {
            display: flex;
            min-height: calc(100vh - 80px);
        }

        .sidebar {
            width: 245px;
            flex-shrink: 0;
            background: var(--white);
            padding: 25px 16px;
            border-right: 1px solid var(--border);
        }

        .sidebar-title {
            padding: 0 12px;
            color: var(--muted);
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 1px;
            margin-bottom: 14px;
        }

        .nav-link {
            display: block;
            padding: 12px;
            margin-bottom: 6px;
            border-radius: 7px;
            color: var(--navy);
            text-decoration: none;
            font-size: 14px;
        }

        .nav-link:hover,
        .nav-link.active {
            background: #eef1f7;
            font-weight: bold;
        }

        .content {
            flex: 1;
            min-width: 0;
            padding: 30px;
        }

        .welcome {
            background: var(--navy);
            color: var(--white);
            padding: 28px;
            border-radius: 12px;
            border-bottom: 4px solid var(--gold);
        }

        .welcome h1 {
            margin: 0 0 10px;
            font-size: 25px;
        }

        .welcome p {
            margin: 0;
            color: #e7dfc7;
            line-height: 1.6;
        }

        .section-title {
            margin: 30px 0 16px;
            color: var(--navy);
            font-size: 19px;
        }

        .modules {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
        }

        .module {
            display: block;
            background: var(--white);
            padding: 22px;
            border: 1px solid var(--border);
            border-radius: 10px;
            border-top: 3px solid var(--gold);
        }

        .module h3 {
            margin: 0 0 10px;
            color: var(--navy);
            font-size: 16px;
        }

        .module p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .status {
            display: inline-block;
            margin-top: 15px;
            padding: 5px 9px;
            border-radius: 20px;
            background: #f1f2f5;
            color: #697386;
            font-size: 11px;
        }

        .logout-form {
            margin-top: 25px;
        }

        .logout-button {
            width: 100%;
            padding: 12px;
            border: 0;
            border-radius: 7px;
            background: var(--navy);
            color: white;
            font-size: 14px;
            cursor: pointer;
        }

        .logout-button:hover {
            background: var(--navy-light);
        }

        footer {
            margin-top: 35px;
            padding: 20px 0;
            border-top: 1px solid var(--border);
            color: var(--muted);
            text-align: center;
            font-size: 12px;
        }

        @media (max-width: 700px) {
            .layout {
                display: block;
            }

            .sidebar {
                width: 100%;
                border-right: 0;
                border-bottom: 1px solid var(--border);
                padding: 15px;
            }

            .sidebar nav {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 5px;
            }

            .nav-link {
                margin: 0;
                font-size: 12px;
            }

            .content {
                padding: 18px;
            }

            .welcome {
                padding: 22px;
            }
        }
    </style>
</head>

<body>
    <header class="topbar">
        <div class="brand">NAWARA</div>
        <div class="tagline">STUDENT CARE & PROTECTION</div>
    </header>

    <div class="layout">
        <aside class="sidebar">
            <div class="sidebar-title">MENU ADMINISTRATOR</div>

            <nav>
                <a class="nav-link active" href="#beranda">Beranda</a>
                <a class="nav-link" href="{{ route('admin.staff-accounts.index') }}">Manajemen Akun Petugas</a>
                <a class="nav-link" href="{{ route('admin.students.index') }}">Data Murid</a>
                <a class="nav-link" href="{{ route('admin.stories.anonymous.index') }}">Akses Identitas Anonim</a>
                <a class="nav-link" href="{{ route('admin.personnel.index') }}">Personel & Penugasan</a>
                <a class="nav-link" href="{{ route('admin.academic-structure.index') }}">Kelas & Tahun Ajaran</a>
                <a class="nav-link" href="{{ route('admin.complaints.monitoring') }}">Pemantauan Semua Pengaduan</a>
                <a class="nav-link" href="{{ route('admin.complaints.index') }}">Pengaduan yang Ditugaskan</a>
                <a class="nav-link" href="{{ route('admin.consultations.index') }}">Pemantauan Konsultasi</a>
                <a class="nav-link" href="{{ route('admin.anti-bullying-education.index') }}">Edukasi Anti-Bullying</a>
                <a class="nav-link" href="{{ route('admin.audit-logs.index') }}">Riwayat Audit</a>
            </nav>

            <form class="logout-form" method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="logout-button" type="submit">Keluar</button>
            </form>
        </aside>

        <main class="content" id="beranda">
            <section class="welcome">
                <h1>Dashboard Administrator</h1>
                <p>
                    Selamat datang, {{ auth()->user()->name }}.
                    <br>
                    Panel pengelolaan NAWARA SMP Islam Al Azhar 52 Bengkulu.
                </p>
            </section>

            <h2 class="section-title">Modul Administrasi</h2>

            <div class="modules">
                <section class="module" id="akun">
                    <h3>Manajemen Akun</h3>
                    <p>Pengelolaan akun Admin, Guru BK, Murid, Kepala Sekolah, dan Tim Anti-Bullying.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.staff-accounts.index') }}">Buka Manajemen Akun →</a>
                </section>

                <section class="module" id="murid">
                    <h3>Data Murid</h3>
                    <p>Data identitas, impor murid, status akun, dan penempatan kelas.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.students.index') }}">Buka Data Murid →</a>
                </section>

                <section class="module" id="personel">
                    <h3>Manajemen Personel</h3>
                    <p>Pengelolaan Guru BK, Kepala Sekolah, Koordinator, dan Tim Anti-Bullying.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.personnel.index') }}">Buka Manajemen Personel →</a>
                </section>

                <section class="module" id="kelas">
                    <h3>Kelas & Tahun Ajaran</h3>
                    <p>Pengaturan tahun ajaran, program, kapasitas, dan penempatan murid.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.academic-structure.index') }}">Buka Kelas & Tahun Ajaran →</a>
                </section>

                <section class="module" id="pengaduan">
                    <h3>Pengaduan</h3>
                    <p>Pengaturan penugasan petugas dan pemantauan administrasi pengaduan.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.complaints.index') }}">Buka Pengaduan →</a>
                </section>

                <section class="module" id="ruang-cerita">
                    <h3>Ruang Cerita</h3>
                    <p>Pemantauan metadata cerita. Identitas anonim hanya dapat dibuka dengan alasan dan audit; isi pesan tetap privat.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.stories.anonymous.index') }}">Buka Ruang Cerita →</a>
                </section>

                <section class="module" id="konsultasi">
                    <h3>Konsultasi BK</h3>
                    <p>Pemantauan seluruh permohonan konsultasi. Keputusan menerima atau menolak tetap oleh Guru BK penerima.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.consultations.index') }}">Buka Pemantauan Konsultasi →</a>
                </section>

                <section class="module" id="pengaduan-monitoring">
                    <h3>Pemantauan Pengaduan</h3>
                    <p>Pantau seluruh pengaduan dan petugas penanggung jawab tanpa mengubah penugasan kasus.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.complaints.monitoring') }}">Buka Semua Pengaduan →</a>
                </section>

                <section class="module" id="pengaduan-ditugaskan">
                    <h3>Penanganan Pengaduan Ditugaskan</h3>
                    <p>Admin dapat menjalankan fungsi petugas pengganti hanya untuk kasus yang sah ditugaskan kepadanya.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.complaints.index') }}">Buka Kasus Ditugaskan →</a>
                </section>

                <section class="module" id="edukasi-anti-bullying">
                    <h3>Edukasi Anti-Bullying</h3>
                    <p>Kelola materi pencegahan, dampak perundungan, studi pembelajaran, dan edukasi untuk murid.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.anti-bullying-education.index') }}">Buka Edukasi Anti-Bullying →</a>
                </section>

                <section class="module" id="audit">
                    <h3>Riwayat Audit</h3>
                    <p>Pencatatan aktivitas penting dan akses terhadap data yang dilindungi.</p>
                    <a class="status" style="text-decoration:none" href="{{ route('admin.audit-logs.index') }}">Buka Riwayat Audit →</a>
                </section>
            </div>

            <footer>
                System Developer: M. Renaldi A.S.
            </footer>
        </main>
    </div>
</body>
</html>
