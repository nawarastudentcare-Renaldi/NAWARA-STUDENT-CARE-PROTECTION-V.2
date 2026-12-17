<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Kasus Tim Anti-Bullying | NAWARA</title>
    <style>
        :root{--navy:#14243a;--gold:#c6a45b;--ivory:#f7f5ee;--ink:#263445;--muted:#687586;--line:#e4e1d8;--white:#fff;--red:#963c35}
        *{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Arial,sans-serif}
        .topbar{background:var(--navy);color:#fff;padding:17px 24px;border-bottom:4px solid var(--gold);display:flex;justify-content:space-between;align-items:center;gap:14px}
        .brand{font-size:21px;font-weight:800;letter-spacing:2px}.tagline{font-size:11px;color:#e7dfc7;margin-top:4px;letter-spacing:.5px}
        .user{font-size:13px;text-align:right}.user a{color:#f3dfa0;text-decoration:none;margin-left:12px}
        main{max-width:1080px;margin:0 auto;padding:28px 22px 40px}.back{display:inline-block;color:var(--navy);font-size:13px;font-weight:bold;text-decoration:none;margin-bottom:18px}
        .intro{background:var(--navy);color:#fff;padding:23px 25px;border-radius:12px;border-bottom:4px solid var(--gold)}
        .intro h1{font-size:23px;margin:0 0 8px}.intro p{margin:0;color:#e7dfc7;font-size:13px;line-height:1.6}
        .notice{background:#fff;border:1px solid var(--line);border-left:4px solid var(--gold);padding:12px 15px;border-radius:8px;margin:16px 0;font-size:13px}
        .error{border-left-color:var(--red);color:var(--red)}
        .case{background:var(--white);border:1px solid var(--line);border-top:3px solid var(--gold);border-radius:11px;padding:20px;margin:16px 0;box-shadow:0 3px 12px #14243a0a}
        .case-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap}
        .case h2{color:var(--navy);font-size:17px;margin:0 0 14px}.tag{background:#fbf5e8;color:#72591d;border-radius:20px;padding:6px 10px;font-size:11px;font-weight:bold}
        .details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:10px 0 18px}
        .detail{background:#faf9f5;border:1px solid var(--line);padding:12px;border-radius:8px;font-size:13px;line-height:1.6;overflow-wrap:anywhere}
        .detail strong{display:block;color:var(--muted);font-size:10px;text-transform:uppercase;letter-spacing:.7px;margin-bottom:3px}
        .description{white-space:pre-wrap;line-height:1.7;font-size:13px;overflow-wrap:anywhere;background:#faf9f5;border:1px solid var(--line);border-radius:8px;padding:15px}.assignment{background:#fff;border-left:3px solid var(--gold)}
        h3{color:var(--navy);font-size:14px;margin:19px 0 10px}.assignment{border:1px solid var(--line);border-radius:8px;padding:15px;margin-top:13px}
        .evidence{display:inline-block;color:var(--navy);font-weight:bold;font-size:12px;text-decoration:none;margin:4px 0 8px}
        label{display:block;color:var(--navy);font-size:12px;font-weight:bold;margin:12px 0 7px}
        select,textarea{width:100%;border:1px solid #cbd2df;border-radius:7px;padding:10px;background:#fff;color:var(--ink);font:13px Arial}
        textarea{resize:vertical;min-height:90px;line-height:1.5}
        .hint{font-size:11px;color:var(--muted);line-height:1.5;margin:7px 0 12px}.privacy{background:#edf3f8;border:1px solid #d7e2ec;border-radius:8px;padding:12px 14px;margin:14px 0;color:#354a60;font-size:12px;line-height:1.6}.assignment h3{margin-top:0}.case h3{margin-top:22px}
        button{background:var(--navy);color:#fff;border:0;border-bottom:3px solid var(--gold);border-radius:7px;padding:11px 17px;font-weight:bold;cursor:pointer}
        .empty{background:#fff;border:1px dashed #cbd2df;border-radius:10px;padding:25px;text-align:center;color:var(--muted);margin-top:18px}
        .pagination{margin-top:20px}footer{text-align:center;color:var(--muted);font-size:11px;border-top:1px solid var(--line);padding:18px 10px;margin-top:28px}
        @media(max-width:620px){.topbar{align-items:flex-start;flex-direction:column;padding:15px 17px}.user{text-align:left}.user a{margin:0 12px 0 0}main{padding:18px 13px 30px}.details{grid-template-columns:1fr}.case{padding:15px}.intro{padding:19px}.intro h1{font-size:20px}}
    </style>
</head>
<body>
<header class="topbar">
    <div><div class="brand">NAWARA</div><div class="tagline">STUDENT CARE &amp; PROTECTION</div></div>
    <div class="user"><strong>{{ auth()->user()->name }}</strong> · Tim Anti-Bullying<br>
        <a href="{{ route('profile.show') }}">Profil Akun</a>
        <a href="{{ route('notifications.index') }}">Notifikasi</a>
    </div>
</header>
<main>
    <a class="back" href="{{ route('anti-bullying.dashboard') }}">← Kembali ke Dashboard</a>
    <section class="intro">
        <h1>Kasus yang Ditugaskan kepada Anda</h1>
        <p>Perbarui perkembangan hanya untuk kasus eskalasi yang ditugaskan kepada akun Anda. Setiap anggota tim hanya dapat mengubah penugasan miliknya sendiri.</p>
    </section>

    @if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="notice error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <div class="privacy"><strong>Informasi akses dan kerahasiaan:</strong> Anda hanya melihat kasus yang ditugaskan kepada akun Anda. Catatan perkembangan ini merupakan catatan koordinasi internal untuk Kepala Sekolah dan petugas penanggung jawab; bukan ringkasan yang ditampilkan kepada murid.</div>\n\n    @forelse($complaints as $c)
        <article class="case">
            <div class="case-head">
                <h2>{{ $c->reference_number }} — {{ $c->title }}</h2>
                <span class="tag">KASUS ESKALASI · PENUGASAN AKTIF</span>
            </div>
            <div class="details">
                <div class="detail"><strong>Murid</strong>{{ $c->student->user->name }}</div>
                <div class="detail"><strong>Alasan eskalasi</strong>{{ $c->escalation_note }}</div>
            </div>
            <h3>Informasi kasus</h3>
            <div class="description">{{ $c->description }}</div>
            @if($c->attachment_path)
                <p><a class="evidence" href="{{ route('anti-bullying.complaints.evidence',$c) }}">Unduh bukti privat →</a></p>
            @endif

            @foreach($c->teamAssignments->where('staff_profile_id',auth()->user()->staffProfile->id)->whereNull('ended_at') as $assignment)
                <section class="assignment">
                    <h3>Perkembangan penanganan Anda</h3>\n                    <p class="hint">Status saat ini: <strong>{{ $assignment->status === 'completed' ? 'Selesai oleh Tim' : 'Sedang ditangani' }}</strong> · Pembaruan terakhir: {{ $assignment->last_updated_at?->format('d/m/Y H:i') ?? 'Belum diperbarui' }}</p>
                    <form method="POST" action="{{ route('anti-bullying.complaints.update',$assignment) }}">
                        @csrf
                        @method('PATCH')
                        <label for="status-{{ $assignment->id }}">Status penanganan</label>
                        <select id="status-{{ $assignment->id }}" name="status" required>
                            <option value="in_progress" @selected($assignment->status === 'in_progress')>Sedang ditangani</option>
                            <option value="completed" @selected($assignment->status === 'completed')>Selesai oleh Tim</option>
                        </select>
                        <label for="note-{{ $assignment->id }}">Catatan perkembangan</label>
                        <textarea id="note-{{ $assignment->id }}" name="progress_note" minlength="10" maxlength="5000" required placeholder="Tuliskan perkembangan penanganan secara jelas dan profesional.">{{ $assignment->progress_note }}</textarea>
                        <p class="hint">Catatan ini dapat dibaca Kepala Sekolah dan petugas penanggung jawab kasus untuk memantau tindak lanjut. Catatan tidak ditampilkan kepada murid. Hindari mencantumkan informasi yang tidak relevan.</p>
                        <button type="submit">Simpan Perkembangan</button>
                    </form>
                </section>
            @endforeach
        </article>
    @empty
        <div class="empty">Belum ada kasus eskalasi aktif yang ditugaskan kepada akun Anda. Kasus yang tidak ditugaskan tidak dapat diakses melalui halaman ini.</div>
    @endforelse

    <div class="pagination">{{ $complaints->links() }}</div>
    <footer>© {{ date('Y') }} NAWARA — Student Care &amp; Protection · SMP Islam Al Azhar 52 Bengkulu<br>Developed by M. Renaldi A.S.</footer>
</main>
</body>
</html>
