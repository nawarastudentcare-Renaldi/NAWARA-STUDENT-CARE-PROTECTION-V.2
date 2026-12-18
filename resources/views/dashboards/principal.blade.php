@include('layouts.role-dashboard', [
    'roleLabel' => 'Kepala Sekolah',
    'heading' => 'Dashboard Kepala Sekolah',
    'intro' => 'Pusat tindak lanjut kasus yang telah dieskalasikan Guru BK dan penetapan Tim Anti-Bullying sesuai kewenangan.',
    'navItems' => [
        ['label' => 'Beranda', 'url' => route('principal.dashboard')],
        ['label' => 'Kasus Eskalasi', 'url' => route('principal.complaints.index')],
        ['label' => 'Persetujuan Laporan', 'url' => route('reports.approvals.index')],
    ],
    'modules' => [
        ['title' => 'Kasus Eskalasi', 'description' => 'Meninjau kasus yang dieskalasikan Guru BK dan menentukan penugasan Tim Anti-Bullying.', 'url' => route('principal.complaints.index')],
        ['title' => 'Persetujuan Laporan Resmi', 'description' => 'Memeriksa dan menyetujui laporan resmi yang telah disahkan Guru BK.', 'url' => route('reports.approvals.index')],
    ],
])