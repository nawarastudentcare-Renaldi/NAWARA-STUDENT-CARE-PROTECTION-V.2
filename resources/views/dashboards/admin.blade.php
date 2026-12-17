@include('layouts.role-dashboard', [
    'roleLabel' => 'Administrator',
    'heading' => 'Dashboard Administrator',
    'intro' => 'Pusat administrasi dan pemantauan seluruh modul NAWARA. Hak pengelolaan tetap mengikuti batas kewenangan dan perlindungan privasi.',
    'navItems' => [
        ['label' => 'Beranda', 'url' => route('admin.dashboard')],
        ['label' => 'Manajemen Akun', 'url' => route('admin.staff-accounts.index')],
        ['label' => 'Data Murid', 'url' => route('admin.students.index')],
        ['label' => 'Pendaftaran Menunggu ('.($pendingRegistrationCount ?? 0).')', 'url' => route('admin.students.pending-registrations')],
        ['label' => 'Personel', 'url' => route('admin.personnel.index')],
        ['label' => 'Kelas & Tahun Ajaran', 'url' => route('admin.academic-structure.index')],
        ['label' => 'Pemantauan Pengaduan & Tim Anti-Bullying', 'url' => route('admin.complaints.monitoring')],
        ['label' => 'Pengaduan Ditugaskan', 'url' => route('admin.complaints.index')],
        ['label' => 'Pemantauan Konsultasi', 'url' => route('admin.consultations.index')],
        ['label' => 'Deklarasi Anti-Bullying', 'url' => route('admin.anti-bullying-education.index')],
        ['label' => 'Pemantauan Ruang Cerita', 'url' => route('admin.stories.anonymous.index')],
        @if($canViewAuditLogs)
        ['label' => 'Riwayat Audit', 'url' => route('admin.audit-logs.index')],
        @endif
        ['label' => 'Pelanggaran & Skorsing', 'url' => route('staff.discipline.index')],
    ],
    'modules' => [
        ['title' => 'Pendaftaran Murid Menunggu: '.($pendingRegistrationCount ?? 0), 'description' => 'Periksa data pendaftar mandiri, lalu setujui atau tolak sesuai hasil verifikasi sekolah.', 'url' => route('admin.students.pending-registrations')],
        ['title' => 'Manajemen Akun Petugas', 'description' => 'Membuat, memperbarui, dan menonaktifkan akun petugas sesuai peran.', 'url' => route('admin.staff-accounts.index')],
        ['title' => 'Data Murid & Impor', 'description' => 'Melihat data murid, mengimpor data, dan membuka penempatan kelas.', 'url' => route('admin.students.index')],
        ['title' => 'Personel & Penugasan', 'description' => 'Mengelola profil personel, jabatan, dan penugasan.', 'url' => route('admin.personnel.index')],
        ['title' => 'Kelas & Tahun Ajaran', 'description' => 'Mengelola struktur kelas, program, dan kapasitas maksimal 40 murid.', 'url' => route('admin.academic-structure.index')],
        ['title' => 'Pemantauan Pengaduan & Tim Anti-Bullying', 'description' => 'Memantau status seluruh pengaduan, penanggung jawab, dan perkembangan Tim Anti-Bullying tanpa mengambil alih penugasan.', 'url' => route('admin.complaints.monitoring')],
        ['title' => 'Pengaduan yang Ditugaskan', 'description' => 'Menangani pengaduan hanya jika Admin menjadi petugas pengganti yang ditugaskan sistem.', 'url' => route('admin.complaints.index')],
        ['title' => 'Pemantauan Konsultasi', 'description' => 'Melihat permohonan konsultasi; keputusan menerima atau menolak tetap milik Guru BK.', 'url' => route('admin.consultations.index')],
        ['title' => 'Pemantauan Ruang Cerita', 'description' => 'Memantau seluruh percakapan. Admin dapat menjadi petugas pengganti saat Guru BK yang ditugaskan tidak tersedia; pembukaan identitas anonim tetap melalui prosedur khusus dan audit.', 'url' => route('admin.stories.anonymous.index')],
        ['title' => 'Deklarasi Anti-Bullying', 'description' => 'Mengelola materi pendukung dan memantau rekap komitmen murid.', 'url' => route('admin.anti-bullying-education.index')],
        @if($canViewAuditLogs)
        ['title' => 'Riwayat Audit', 'description' => 'Menelusuri aktivitas dan perubahan data beserta nilai sebelum dan sesudahnya.', 'url' => route('admin.audit-logs.index')],
        @endif
        ['title' => 'Pelanggaran & Skorsing', 'description' => 'Memantau dan mengelola catatan poin, pembatalan poin, skorsing, dan tugas online murid.', 'url' => route('staff.discipline.index')],
    ],
])