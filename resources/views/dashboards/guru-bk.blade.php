@include('layouts.role-dashboard', [
    'roleLabel' => 'Guru Bimbingan dan Konseling',
    'heading' => 'Dashboard Guru BK',
    'intro' => 'Ruang kerja pendampingan murid, pengelolaan penempatan kelas, dan penanganan pengaduan sesuai penugasan.',
    'navItems' => [
        ['label' => 'Beranda', 'url' => route('guru-bk.dashboard')],
        ['label' => 'Data Murid & Penempatan', 'url' => route('admin.students.index')],
        ['label' => 'Ruang Cerita Masuk', 'url' => route('guru-bk.stories.index')],
        ['label' => 'Konsultasi', 'url' => route('guru-bk.consultations.index')],
        ['label' => 'Pengaduan Ditugaskan', 'url' => route('guru-bk.complaints.index')],
        ['label' => 'Deklarasi Anti-Bullying', 'url' => route('guru-bk.anti-bullying-education.index')],
        ['label' => 'Pelanggaran & Skorsing', 'url' => route('staff.discipline.index')],
    ],
    'modules' => [
        ['title' => 'Data Murid & Penempatan Kelas', 'description' => 'Melihat data murid dan menempatkan atau memindahkan murid dalam jalur program yang sama.', 'url' => route('admin.students.index')],
        ['title' => 'Ruang Cerita', 'description' => 'Membaca dan menanggapi cerita yang ditujukan kepada akun Guru BK ini.', 'url' => route('guru-bk.stories.index')],
        ['title' => 'Konsultasi BK', 'description' => 'Meninjau permohonan konsultasi yang ditujukan kepada Anda dan memberikan tanggapan.', 'url' => route('guru-bk.consultations.index')],
        ['title' => 'Pengaduan Formal', 'description' => 'Menangani pengaduan yang dibagikan sistem kepada Anda dan melakukan eskalasi bila diperlukan.', 'url' => route('guru-bk.complaints.index')],
        ['title' => 'Deklarasi Anti-Bullying', 'description' => 'Mengelola materi, poster, publikasi edukasi, kuis, serta memantau hasil evaluasi murid.', 'url' => route('guru-bk.anti-bullying-education.index')],
        ['title' => 'Pelanggaran & Skorsing', 'description' => 'Mengelola poin pelanggaran, pembinaan, dan tugas online bagi murid yang diskors.', 'url' => route('staff.discipline.index')],
    ],
])