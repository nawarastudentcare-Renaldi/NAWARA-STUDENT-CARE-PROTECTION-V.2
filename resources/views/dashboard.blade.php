<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#102855">
    <title>Dashboard | NAWARA</title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            background: #f8f7f1;
            color: #102855;
            font-family: Arial, Helvetica, sans-serif;
        }

        header {
            padding: 20px 6%;
            background: #102855;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .brand {
            font-size: 23px;
            font-weight: bold;
            letter-spacing: 2px;
        }

        .brand small {
            display: block;
            margin-top: 5px;
            color: #d9b64f;
            font-size: 10px;
            letter-spacing: 1px;
        }

        .logout button {
            padding: 10px 17px;
            border: 1px solid #d9b64f;
            border-radius: 8px;
            background: transparent;
            color: white;
            cursor: pointer;
        }

        main {
            width: 90%;
            max-width: 1050px;
            margin: 45px auto;
        }

        .welcome {
            padding: 30px;
            border: 1px solid #e9e5d9;
            border-radius: 16px;
            background: white;
        }

        .welcome h1 {
            margin-top: 0;
            font-size: 25px;
        }

        .welcome p {
            color: #737b89;
            line-height: 1.7;
        }

        .status {
            display: inline-block;
            margin-top: 12px;
            padding: 8px 13px;
            border-radius: 7px;
            background: #f8f2dc;
            color: #81631a;
            font-size: 12px;
        }

        footer {
            padding: 25px;
            text-align: center;
            color: #858b95;
            font-size: 11px;
        }

        @media (max-width: 480px) {
            header { padding: 18px 5%; }
            .brand { font-size: 19px; }
            main { margin-top: 25px; }
            .welcome { padding: 23px; }
        }
    </style>
</head>
<body>
    <header>
        <div class="brand">
            NAWARA
            <small>STUDENT CARE &amp; PROTECTION</small>
        </div>

        <form class="logout" method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Keluar</button>
        </form>
    </header>

    <main>
        <section class="welcome">
            <h1>Selamat Datang, {{ auth()->user()->name }}</h1>

            <p>
                Anda berhasil masuk ke sistem NAWARA
                SMP Islam Al Azhar 52 Bengkulu.
            </p>

            <div class="status">Login berhasil</div>
        </section>
    </main>

    <footer>
        System Developer: M. Renaldi A.S.
    </footer>
</body>
</html>
