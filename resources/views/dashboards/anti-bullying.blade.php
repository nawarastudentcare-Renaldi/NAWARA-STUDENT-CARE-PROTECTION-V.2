@include('layouts.role-dashboard', [
    'roleLabel' => 'Tim Anti-Bullying',
    'heading' => 'Dashboard Tim Anti-Bullying',
    'intro' => 'Ruang kerja untuk menindaklanjuti kasus yang secara resmi ditugaskan oleh Kepala Sekolah.',
    'navItems' => [
        ['label' => 'Beranda', 'url' => route('anti-bullying.dashboard')],
        ['label' => 'Kasus yang Ditugaskan', 'url' => route('anti-bullying.complaints.index')],
    ],
    'modules' => [
        ['title' => 'Kasus yang Ditugaskan', 'description' => 'Melihat kasus sesuai penugasan aktif dan memperbarui perkembangan penanganan untuk Kepala Sekolah.', 'url' => route('anti-bullying.complaints.index')],
    ],
])