<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tambah Petugas | NAWARA</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}
        header{background:#102855;color:#fff;padding:22px 28px;border-bottom:4px solid #D9B64F}header strong{font-size:22px;letter-spacing:2px}
        header small{display:block;margin-top:5px;color:#e7dfc7}main{max-width:760px;margin:28px auto;padding:0 18px}
        a.back{color:#102855;text-decoration:none;font-size:14px}.card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:25px;margin-top:18px}
        h1{margin:0 0 8px;color:#102855;font-size:24px}.intro{margin:0 0 22px;color:#697386;line-height:1.5;font-size:14px}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{margin-bottom:16px}label{display:block;margin-bottom:7px;font-size:13px;font-weight:bold;color:#102855}
        input,select{width:100%;padding:12px;border:1px solid #d9dee7;border-radius:8px;font-size:14px;background:#fff}
        input:focus,select:focus{outline:2px solid #d9b64f;border-color:#102855}.error{color:#b42318;font-size:12px;margin-top:6px}
        .hint{color:#697386;font-size:12px;line-height:1.5;margin-top:6px}.alert{padding:12px;background:#fff1f0;border:1px solid #f5c2c0;color:#a32119;border-radius:8px;margin-bottom:18px}
        button{background:#102855;color:#fff;border:0;border-radius:8px;padding:13px 18px;font-weight:bold;cursor:pointer}
        .actions{display:flex;gap:10px;align-items:center;margin-top:8px}.cancel{color:#102855;text-decoration:none;font-size:14px}
        @media(max-width:600px){.grid{grid-template-columns:1fr}.card{padding:19px}header{padding:18px}}
    </style>
</head>
<body>
<header><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></header>
<main>
    <a class="back" href="{{ route('admin.staff-accounts.index') }}">← Kembali ke Manajemen Akun</a>
    <section class="card">
        <h1>Tambah Akun Petugas</h1>
        <p class="intro">Akun petugas dibuat aktif dan diwajibkan mengganti password pada login pertama. Admin tidak dapat membuat akun Admin melalui formulir ini.</p>
        @if ($errors->any())
            <div class="alert" role="alert"><strong>Periksa kembali data berikut:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('admin.staff-accounts.store') }}">
            @csrf
            <div class="field"><label for="name">Nama lengkap *</label><input id="name" name="name" value="{{ old('name') }}" maxlength="255" required></div>
            <div class="grid">
                <div class="field"><label for="username">Username *</label><input id="username" name="username" value="{{ old('username') }}" maxlength="50" pattern="[A-Za-z0-9_-]+" required><div class="hint">Gunakan huruf, angka, garis bawah, atau tanda hubung.</div></div>
                <div class="field"><label for="email">Email (opsional)</label><input id="email" type="email" name="email" value="{{ old('email') }}" maxlength="255"></div>
            </div>
            <div class="grid">
                <div class="field"><label for="role">Peran petugas *</label><select id="role" name="role" required><option value="">Pilih peran</option>@foreach ($roles as $role)<option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ match($role->value) {'guru_bk' => 'Guru BK', 'principal' => 'Kepala Sekolah', 'anti_bullying' => 'Tim Anti-Bullying', default => $role->value} }}</option>@endforeach</select></div>
                <div class="field"><label for="employee_number">Nomor pegawai</label><input id="employee_number" name="employee_number" value="{{ old('employee_number') }}" maxlength="30"></div>
            </div>
            <div class="grid">
                <div class="field"><label for="gender">Jenis kelamin</label><select id="gender" name="gender"><option value="">Pilih (opsional)</option><option value="L" @selected(old('gender') === 'L')>Laki-laki</option><option value="P" @selected(old('gender') === 'P')>Perempuan</option></select></div>
                <div class="field"><label for="join_date">Tanggal bergabung</label><input id="join_date" type="date" name="join_date" value="{{ old('join_date') }}"></div>
            </div>
            <div class="grid">
                <div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" value="{{ old('phone') }}" maxlength="25"></div>
                <div class="field"><label for="initial_password">Password awal *</label><input id="initial_password" type="password" name="initial_password" minlength="8" maxlength="100" autocomplete="new-password" required><div class="hint">Minimal 8 karakter. Petugas wajib menggantinya saat login pertama. Password disimpan dalam bentuk hash.</div></div>
            </div>
            <div class="actions"><button type="submit">Simpan Akun Petugas</button><a class="cancel" href="{{ route('admin.staff-accounts.index') }}">Batal</a></div>
        </form>
    </section>
</main>
</body>
</html>
