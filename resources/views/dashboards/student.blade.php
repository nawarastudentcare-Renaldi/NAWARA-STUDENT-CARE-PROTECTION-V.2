@include('layouts.role-dashboard', [
    'roleLabel' => 'Murid',
    'heading' => 'Dashboard Murid',
    'intro' => 'Ruang aman untuk belajar, bercerita, meminta pendampingan, dan menyampaikan pengaduan di sekolah.',
    'navItems' => [
        ['label' => 'Beranda', 'url' => route('student.dashboard')],
        ['label' => 'Ruang Cerita', 'url' => route('student.stories.index')],
        ['label' => 'Konsultasi BK', 'url' => route('student.consultations.index')],
        ['label' => 'Pengaduan Formal', 'url' => route('student.complaints.index')],
        ['label' => 'Deklarasi Anti-Bullying', 'url' => route('student.anti-bullying-education.index')],
        ['label' => 'Tugas Pembelajaran', 'url' => route('student.suspension-tasks.index')],
        ['label' => 'Poin Kedisiplinan', 'url' => route('student.discipline.summary')],
    ],
    'modules' => [
        ['title' => 'Ruang Cerita', 'description' => 'Sampaikan cerita kepada Guru BK pilihan Anda, dengan identitas terlihat atau secara anonim.', 'url' => route('student.stories.index')],
        ['title' => 'Konsultasi BK', 'description' => 'Ajukan permohonan konsultasi kepada Guru BK dan pantau tanggapannya.', 'url' => route('student.consultations.index')],
        ['title' => 'Pengaduan Formal', 'description' => 'Laporkan peristiwa dan pantau status serta ringkasan tindak lanjutnya.', 'url' => route('student.complaints.index')],
        ['title' => 'Deklarasi Anti-Bullying', 'description' => 'Nyatakan komitmen menjadi Sahabat Anti-Bullying dan bangun lingkungan sekolah yang aman.', 'url' => route('student.anti-bullying-education.index')],
        ['title' => 'Tugas Pembelajaran', 'description' => 'Akses dan kumpulkan tugas online yang diberikan selama masa skorsing.', 'url' => route('student.suspension-tasks.index')],
        ['title' => 'Poin Kedisiplinan', 'description' => 'Lihat total poin terverifikasi, indikator status, dan sampaikan tanggapan atas laporan yang menunggu verifikasi.', 'url' => route('student.discipline.summary')],
    ],
])