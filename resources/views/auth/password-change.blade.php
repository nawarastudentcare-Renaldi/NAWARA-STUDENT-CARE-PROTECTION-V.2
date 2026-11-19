<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#102855">
    <title>Ganti Password | NAWARA</title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: #f8f7f1;
            color: #102855;
            font-family: Arial, Helvetica, sans-serif;
        }

        .container {
            width: 100%;
            max-width: 440px;
            padding: 36px 30px;
            background: #fff;
            border: 1px solid #e9e5d9;
            border-radius: 18px;
            box-shadow: 0 12px 40px rgba(16, 40, 85, .08);
        }

        h1 { margin: 0 0 10px; font-size: 23px; }
        .description {
            margin: 0 0 25px;
            color: #737b89;
            font-size: 14px;
            line-height: 1.6;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: bold;
        }

        .field { margin-bottom: 19px; }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #dce0e7;
            border-radius: 9px;
            font-size: 14px;
        }

        input:focus {
            outline: 2px solid rgba(16, 40, 85, .15);
            border-color: #102855;
        }

        .error {
            margin-top: 7px;
            color: #b42318;
            font-size: 12px;
        }

        .error-summary {
            margin-bottom: 18px;
            padding: 12px;
            border: 1px solid #f5c2c0;
            border-radius: 8px;
            background: #fff1f0;
            color: #a32119;
            font-size: 13px;
        }

        button {
            width: 100%;
            padding: 14px;
            border: 0;
            border-radius: 9px;
            background: #102855;
            color: white;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover { background: #193b72; }

        .note {
            margin-top: 22px;
            padding-top: 16px;
            border-top: 1px solid #eeeae0;
            color: #737b89;
            font-size: 12px;
            line-height: 1.6;
        }
    </style>
</head>
<body>
    <main class="container">
        <h1>Ganti Password</h1>
        <p class="description">
            Demi keamanan akun NAWARA, silakan buat password baru
            sebelum melanjutkan ke dashboard.
        </p>

        @if ($errors->any())
            <div class="error-summary" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('password.change.store') }}">
            @csrf

            <div class="field">
                <label for="current_password">Password Saat Ini</label>
                <input
                    id="current_password"
                    type="password"
                    name="current_password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <div class="field">
                <label for="password">Password Baru</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    autocomplete="new-password"
                    minlength="10"
                    required
                >
            </div>

            <div class="field">
                <label for="password_confirmation">Konfirmasi Password Baru</label>
                <input
                    id="password_confirmation"
                    type="password"
                    name="password_confirmation"
                    autocomplete="new-password"
                    minlength="10"
                    required
                >
            </div>

            <button type="submit">Simpan Password Baru</button>
        </form>

        <div class="note">
            Password minimal 10 karakter dan harus mengandung huruf
            serta angka. Jangan membagikan password kepada siapa pun.
        </div>
    </main>
</body>
</html>
