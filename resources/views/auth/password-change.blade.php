<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102855">
    <meta name="description" content="Perbarui kata sandi akun NAWARA — SMP Islam Al Azhar 52 Bengkulu.">
    <title>Ganti Password | NAWARA — SMP Islam Al Azhar 52 Bengkulu</title>
    <style>
        :root{--navy:#102855;--navy2:#193b72;--gold:#d9b64f;--ivory:#f8f7f1;--ink:#243149;--muted:#667085;--line:#e8e6de}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:24px;background:var(--ivory);color:var(--ink);font-family:Arial,Helvetica,sans-serif;display:grid;place-items:center}
        .shell{width:min(900px,100%);min-height:570px;display:grid;grid-template-columns:.9fr 1.1fr;background:#fff;border:1px solid var(--line);border-radius:19px;overflow:hidden;box-shadow:0 18px 55px rgba(16,40,85,.09)}
        .intro{padding:42px;background:linear-gradient(145deg,var(--navy),var(--navy2));color:#fff;border-bottom:5px solid var(--gold);display:flex;flex-direction:column;justify-content:space-between}
        .brand{display:flex;align-items:center;gap:12px}.mark{width:46px;height:46px;border-radius:12px;background:var(--gold);color:var(--navy);display:grid;place-items:center;font-size:23px;font-weight:800}
        .brand strong{display:block;font-size:20px;letter-spacing:2px}.brand small{display:block;margin-top:3px;color:#d8dfeb;font-size:9px;letter-spacing:1px}
        .school{margin-top:60px;color:#f0d77f;font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase}
        .intro h1{margin:13px 0;font-size:34px;line-height:1.2}.intro p{color:#e2e8f2;font-size:13px;line-height:1.8}
        .motto{padding-top:20px;border-top:1px solid #ffffff35;color:#f2e4b7;font-size:12px;font-weight:700}
        .panel{padding:48px;display:flex;flex-direction:column;justify-content:center}
        .eyebrow{color:#987b28;font-size:10px;font-weight:800;letter-spacing:1.6px;text-transform:uppercase}
        h2{margin:9px 0;color:var(--navy);font-size:25px}.description{margin:0 0 24px;color:var(--muted);font-size:13px;line-height:1.7}
        .error-summary{padding:12px 14px;margin-bottom:17px;border:1px solid #f5c2c0;border-radius:9px;background:#fff1f0;color:#a32119;font-size:13px}
        .field{margin-bottom:17px}label{display:block;margin-bottom:8px;color:#344054;font-size:12px;font-weight:700}
        input{width:100%;height:46px;padding:0 13px;border:1px solid #d9dee7;border-radius:9px;color:var(--ink);font:inherit;font-size:13px;outline:none}
        input:focus{border-color:var(--navy);box-shadow:0 0 0 3px rgba(16,40,85,.09)}
        .field-error{margin-top:6px;color:#b42318;font-size:12px}
        .rules{margin:4px 0 19px;padding:12px 14px;border-radius:9px;background:var(--ivory);color:var(--muted);font-size:11px;line-height:1.7}
        button{width:100%;min-height:47px;border:0;border-radius:9px;background:var(--navy);color:white;font-size:13px;font-weight:800;cursor:pointer}
        button:hover{background:var(--navy2)}button:focus-visible,a:focus-visible{outline:3px solid var(--gold);outline-offset:3px}
        .footer{margin-top:28px;padding-top:16px;border-top:1px solid var(--line);color:#858b95;font-size:10px;line-height:1.8}.footer strong{color:var(--navy)}
        @media(max-width:680px){body{padding:13px}.shell{grid-template-columns:1fr;max-width:470px;min-height:0}.intro{padding:25px 25px 22px}.school{margin-top:30px}.intro h1{font-size:27px}.motto{margin-top:20px}.panel{padding:30px 25px}}
    </style>
</head>
<body>
<main class="shell">
    <section class="intro" aria-label="Identitas NAWARA">
        <div>
            <a class="brand" href="{{ route('home') }}" aria-label="Halaman utama NAWARA">
                <span class="mark">N</span>
                <span><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></span>
            </a>
            <div class="school">SMP Islam Al Azhar 52 Bengkulu</div>
            <h1>Keamanan akun dimulai dari kata sandi yang kuat.</h1>
            <p>Perubahan kata sandi diperlukan untuk menjaga keamanan akses dan melindungi informasi dalam sistem pendampingan murid.</p>
        </div>
        <div class="motto">Setiap Anak Berharga, Setiap Suara Bermakna.</div>
    </section>

    <section class="panel">
        <div class="eyebrow">Pembaruan keamanan akun</div>
        <h2>Ganti Password</h2>
        <p class="description">Sebelum melanjutkan ke dashboard, silakan ganti password awal dengan password baru yang hanya Anda ketahui.</p>

        @if ($errors->any())
            <div class="error-summary" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('password.change.store') }}">
            @csrf
            <div class="field">
                <label for="current_password">Password Saat Ini</label>
                <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                @error('current_password')<div class="field-error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password">Password Baru</label>
                <input id="password" type="password" name="password" autocomplete="new-password" minlength="10" required>
                @error('password')<div class="field-error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password_confirmation">Konfirmasi Password Baru</label>
                <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required>
            </div>
            <div class="rules">Password minimal 10 karakter dan wajib mengandung huruf serta angka. Hindari menggunakan informasi pribadi yang mudah ditebak.</div>
            <button type="submit">Simpan Password Baru</button>
        </form>

        <footer class="footer">© {{ date('Y') }} NAWARA. All Rights Reserved.<br><strong>Developed by M. Renaldi A.S.</strong></footer>
    </section>
</main>
</body>
</html>
