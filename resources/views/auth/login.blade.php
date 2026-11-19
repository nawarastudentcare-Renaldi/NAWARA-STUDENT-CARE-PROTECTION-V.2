<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#102855">
    <title>Login | NAWARA</title>

    <style>
        * {
            box-sizing: border-box;
        }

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

        .login-container {
            width: 100%;
            max-width: 430px;
            background: #ffffff;
            border: 1px solid #e9e5d9;
            border-radius: 18px;
            padding: 38px 32px;
            box-shadow: 0 12px 40px rgba(16, 40, 85, 0.08);
        }

        .brand {
            text-align: center;
            margin-bottom: 32px;
        }

        .brand-mark {
            width: 62px;
            height: 62px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #102855;
            color: #d9b64f;
            border-radius: 16px;
            font-size: 27px;
            font-weight: bold;
        }

        .brand h1 {
            margin: 0;
            font-size: 29px;
            letter-spacing: 3px;
        }

        .brand p {
            margin: 9px 0 0;
            color: #6d7480;
            font-size: 13px;
            line-height: 1.6;
        }

        .gold-line {
            width: 48px;
            height: 3px;
            margin: 20px auto 0;
            background: #d9b64f;
            border-radius: 5px;
        }

        .form-title {
            margin-bottom: 22px;
        }

        .form-title h2 {
            margin: 0 0 7px;
            font-size: 20px;
        }

        .form-title p {
            margin: 0;
            color: #737b89;
            font-size: 13px;
        }

        .field {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #dce0e7;
            border-radius: 9px;
            outline: none;
            font-size: 14px;
        }

        input:focus {
            border-color: #102855;
            box-shadow: 0 0 0 3px rgba(16, 40, 85, 0.08);
        }

        .error {
            margin-top: 7px;
            color: #b42318;
            font-size: 12px;
        }

        .error-summary {
            padding: 12px;
            margin-bottom: 18px;
            background: #fff1f0;
            border: 1px solid #f5c2c0;
            border-radius: 8px;
            color: #a32119;
            font-size: 13px;
        }

        button {
            width: 100%;
            padding: 14px;
            margin-top: 5px;
            border: none;
            border-radius: 9px;
            background: #102855;
            color: #ffffff;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #193b72;
        }

        .footer {
            margin-top: 28px;
            padding-top: 18px;
            border-top: 1px solid #eeeae0;
            text-align: center;
            color: #858b95;
            font-size: 11px;
            line-height: 1.7;
        }

        .footer strong {
            color: #102855;
            font-weight: 600;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 30px 22px;
            }
        }
    </style>
</head>
<body>
    <main class="login-container">
        <header class="brand">
            <div class="brand-mark">N</div>
            <h1>NAWARA</h1>
            <p>Student Care &amp; Protection<br>
                SMP Islam Al Azhar 52 Bengkulu</p>
            <div class="gold-line"></div>
        </header>

        <section>
            <div class="form-title">
                <h2>Selamat Datang</h2>
                <p>Silakan masuk menggunakan akun Anda.</p>
            </div>

            @if ($errors->any())
                <div class="error-summary" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div class="field">
                    <label for="username">NIS / Username</label>
                    <input
                        id="username"
                        type="text"
                        name="username"
                        value="{{ old('username') }}"
                        placeholder="Masukkan NIS atau username"
                        autocomplete="username"
                        maxlength="50"
                        required
                        autofocus
                    >
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        placeholder="Masukkan password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit">Masuk ke NAWARA</button>
            </form>
        </section>

        <footer class="footer">
            Sistem Perlindungan dan Pendampingan Murid<br>
            <strong>System Developer: M. Renaldi A.S.</strong>
        </footer>
    </main>
</body>
</html>
