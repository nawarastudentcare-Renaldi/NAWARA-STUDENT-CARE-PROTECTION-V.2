<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manajemen Akun Petugas | NAWARA</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}
        header{background:#102855;color:#fff;padding:22px 28px;border-bottom:4px solid #D9B64F}
        header strong{font-size:22px;letter-spacing:2px}header small{display:block;margin-top:5px;color:#e7dfc7}
        main{max-width:1100px;margin:30px auto;padding:0 20px}.heading{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}
        h1{color:#102855;font-size:25px;margin:0}.button{display:inline-block;background:#102855;color:#fff;text-decoration:none;border:0;border-radius:8px;padding:12px 16px;font-weight:bold}
        .back{color:#102855;text-decoration:none;font-size:14px}.notice{padding:13px 16px;background:#edf7ef;border:1px solid #b9dfc0;color:#205b2b;border-radius:8px;margin:20px 0}
        .panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;margin-top:22px;overflow:hidden}.table-wrap{overflow-x:auto}
        table{width:100%;border-collapse:collapse;min-width:650px}th,td{text-align:left;padding:14px 16px;border-bottom:1px solid #edf0f3;font-size:14px}
        th{background:#f3f5f8;color:#102855;font-size:12px;text-transform:uppercase;letter-spacing:.5px}
        .muted{color:#697386}.pill{display:inline-block;padding:5px 9px;border-radius:20px;background:#edf7ef;color:#205b2b;font-size:12px}
        .pagination{padding:15px}.empty{padding:30px;text-align:center;color:#697386}
        @media(max-width:600px){main{padding:0 14px;margin:22px auto}header{padding:18px}}
    </style>
</head>
<body>
<header><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></header>
<main>
    <a class="back" href="{{ route('admin.dashboard') }}">← Kembali ke Dashboard</a>
    <div class="heading" style="margin-top:20px">
        <h1>Manajemen Akun Petugas</h1>
        <a class="button" href="{{ route('admin.staff-accounts.create') }}">+ Tambah Petugas</a>
    </div>
    @if (session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Nama</th><th>Username</th><th>Nomor Pegawai</th><th>Role</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                @forelse ($staff as $person)
                    <tr>
                        <td>{{ $person->name }}</td>
                        <td>{{ $person->username }}</td>
                        <td>{{ $person->staffProfile?->employee_number ?: '—' }}</td>
                        <td>{{ match($person->role) {'guru_bk' => 'Guru BK', 'principal' => 'Kepala Sekolah', 'anti_bullying' => 'Tim Anti-Bullying', default => $person->role} }}</td>
                        <td><span class="pill" style="{{ $person->status === 'approved' ? '' : 'background:#fff1f0;color:#a32119' }}">{{ $person->status === 'approved' ? 'Aktif' : ($person->status === 'inactive' ? 'Nonaktif' : 'Menunggu') }}</span></td>
                        <td style="white-space:nowrap"><a href="{{ route('admin.staff-accounts.edit', $person) }}">Edit</a>
                            <form method="POST" action="{{ route('admin.staff-accounts.status', $person) }}" style="display:inline;margin-left:10px">@csrf @method('PATCH')
                                <button type="submit" style="border:0;background:none;color:{{ $person->status === 'approved' ? '#a32119' : '#205b2b' }};font:inherit;cursor:pointer" onclick="return confirm('{{ $person->status === 'approved' ? 'Nonaktifkan akun petugas ini?' : 'Aktifkan kembali akun petugas ini?' }}')">{{ $person->status === 'approved' ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Belum ada akun petugas.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $staff->links() }}</div>
    </section>
</main>
</body>
</html>
