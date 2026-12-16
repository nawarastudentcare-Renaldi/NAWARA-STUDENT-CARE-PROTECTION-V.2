@include('layouts.role-dashboard', [
    'roleLabel' => 'Kepala Sekolah',
    'heading' => 'Dashboard Kepala Sekolah',
    'intro' => 'Pusat tindak lanjut kasus yang telah dieskalasikan Guru BK dan penetapan Tim Anti-Bullying sesuai kewenangan.',
    'navItems' => [
        ['label' => 'Beranda', 'url' => route('principal.dashboard')],
        ['label' => 'Kasus Eskalasi', 'url' => route('principal.complaints.index')],
    ],
    'modules' => [
        ['title' => 'Kasus Eskalasi', 'description' => 'Meninjau kasus yang dieskalasikan Guru BK dan menentukan penugasan Tim Anti-Bullying.', 'url' => route('principal.complaints.index')],
    ],
])