<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Kasus Eskalasi | NAWARA</title>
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
        .error{border-left-color:var(--red);color:var(--red)}.case{background:var(--white);border:1px solid var(--line);border-top:3px solid var(--gold);border-radius:11px;padding:20px;margin:16px 0;box-shadow:0 3px 12px #14243a0a}
        .case-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap}.case h2{color:var(--navy);font-size:17px;margin:0 0 14px}
        .tag{background:#fbf5e8;color:#72591d;border-radius:20px;padding:6px 10px;font-size:11px;font-weight:bold}
        .details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:10px 0 18px}
        .detail{background:#faf9f5;border:1px solid var(--line);padding:12px;border-radius:8px;font-size:13px;line-height:1.6;overflow-wrap:anywhere}
        .detail strong{display:block;color:var(--muted);font-size:10px;text-transform:uppercase;letter-spacing:.7px;margin-bottom:3px}
        h3{color:var(--navy);font-size:14px;margin:19px 0 10px}.assignment{border:1px solid var(--line);border-radius:8px;padding:13px;margin:8px 0;font-size:13px;line-height:1.6;background:#faf9f5}
        .assignment strong{color:var(--navy)}.muted{color:var(--muted)}
        .evidence{display:inline-block;color:var(--navy);font-weight:bold;font-size:12px;text-decoration:none;margin:2px 0 8px}
        form{border-top:1px solid var(--line);margin-top:17px;padding-top:16px}label{display:block;color:var(--navy);font-size:12px;font-weight:bold;margin-bottom:7px}
        select{width:100%;max-width:620px;min-height:130px;border:1px solid #cbd2df;border-radius:7px;padding:10px;background:#fff;color:var(--ink);font:13px Arial}
        .hint{font-size:11px;color:var(--muted);margin:7px 0 12px}
        button{background:var(--navy);color:#fff;border:0;border-bottom:3px solid var(--gold);border-radius:7px;padding:11px 17px;font-weight:bold;cursor:pointer}
        .empty{background:#fff;border:1px dashed #cbd2df;border-radius:10px;padding:25px;text-align:center;color:var(--muted);margin-top:18px}
        .pagination{margin-top:20px}footer{text-align:center;color:var(--muted);font-size:11px;border-top:1px solid var(--line);padding:18px 10px;margin-top:28px}
        @media(max-width:620px){.topbar{align-items:flex-start;flex-direction:column;padding:15px 17px}.user{text-align:left}.user a{margin:0 12px 0 0}main{padding:18px 13px 30px}.details{grid-template-columns:1fr}.case{padding:15px}.intro{padding:19px}.intro h1{font-size:20px}}
    </style>
</head>
<body>
<header class="topbar">
    <div><div class="brand">NAWARA</div><div class="tagline">STUDENT CARE &amp; PROTECTION</div></div>
    <div class="user"><strong>{{ auth()->user()->name }}</strong> · Kepala Sekolah<br>
        <a href="{{ route('profile.show') }}">Profil Akun</a>
        <a href="{{ route('notifications.index') }}">Notifikasi</a>
    </div>
</header>
<main>
    <a class="back" href="{{ route('principal.dashboard') }}">← Kembali ke Dashboard</a>
    <section class="intro">
        <h1>Pengaduan Dieskalasikan</h1>
        <p>Halaman khusus Kepala Sekolah untuk meninjau kasus yang telah dieskalasikan Guru BK dan menetapkan Tim Anti-Bullying.</p>
    </section>

    @if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="notice error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @forelse($complaints as $c)
        <article class="case">
            <div class="case-head">
                <h2>{{ $c->reference_number }} — {{ $c->title }}</h2>
                <span class="tag">STATUS: ESKALASI</span>
            </div>
            <div class="details">
                <div class="detail"><strong>Murid</strong>{{ $c->student->user->name }}</div>
                <div class="detail"><strong>Alasan eskalasi</strong>{{ $c->escalation_note }}</div>
            </div>
            @if($c->attachment_path)
                <a class="evidence" href="{{ route('principal.complaints.evidence',$c) }}">Unduh bukti privat →</a>
            @endif

            <section class="detail" style="margin:14px 0;background:#edf3f8"><strong>Isi pengaduan</strong><div style="white-space:pre-wrap">{{ $c->description }}</div></section>
            @if($c->public_summary)
                <section class="detail" style="margin:14px 0;background:#edf3f8"><strong>Ringkasan tindak lanjut untuk murid</strong><div style="white-space:pre-wrap">{{ $c->public_summary }}</div></section>
            @endif
            <h3>Penanggung Jawab Guru BK</h3>
            <div class="assignment">
                <strong>{{ $c->assignee?->name ?? 'Belum ditetapkan' }}</strong>
                @if($c->assigner)
                    <div class="muted">Penetapan terakhir oleh {{ $c->assigner->name }} · {{ $c->assigned_at?->format('d/m/Y H:i') }}</div>
                @elseif($c->assigned_at)
                    <div class="muted">Penugasan otomatis oleh sistem · {{ $c->assigned_at->format('d/m/Y H:i') }}</div>
                @endif
                @if($c->assignment_reason)<div class="muted">Alasan: {{ $c->assignment_reason }}</div>@endif
            </div>
            @if($eligibleHandlers->isNotEmpty())
                <form method="POST" action="{{ route('principal.complaints.counselor.assign',$c) }}">
                    @csrf @method('PATCH')
                    <label for="handler-{{ $c->id }}">Tetapkan atau ubah penanggung jawab</label>
                    <select id="handler-{{ $c->id }}" name="assigned_to_user_id" required style="min-height:42px">
                        <option value="">Pilih petugas</option>
                        @foreach($eligibleHandlers as $handler)
                            <option value="{{ $handler->id }}" @selected($c->assigned_to_user_id===$handler->id)>
                                {{ $handler->name }} — {{ $handler->role === 'admin' ? 'Admin pengganti' : 'Guru BK aktif' }}
                            </option>
                        @endforeach
                    </select>
                    <label for="assignment-reason-{{ $c->id }}">Alasan penetapan / perubahan</label>
                    <textarea id="assignment-reason-{{ $c->id }}" name="assignment_reason" minlength="10" maxlength="1500" required placeholder="Tuliskan alasan penetapan atau perubahan penanggung jawab."></textarea>
                    <p class="hint">Hanya Kepala Sekolah yang dapat menetapkan atau mengubah penanggung jawab. Admin hanya dapat menjadi petugas pengganti jika tidak ada Guru BK aktif.</p>
                    <button type="submit">Simpan Penanggung Jawab</button>
                </form>
            @else
                <p class="muted">Belum ada Guru BK aktif atau Admin pengganti yang memenuhi syarat.</p>
            @endif

            <h3>Perkembangan Tim Anti-Bullying</h3>
            @forelse($c->teamAssignments->whereNull('ended_at') as $assignment)
                <div class="assignment">
                    <strong>{{ $assignment->staffProfile->user->name }}</strong> — {{ $assignment->status }}<br>
                    <span class="muted">{{ $assignment->progress_note ?: 'Belum ada catatan perkembangan.' }}</span>
                </div>
            @empty
                <p class="muted">Tim belum ditetapkan untuk kasus ini.</p>
            @endforelse

            <form method="POST" action="{{ route('principal.complaints.team.assign',$c) }}">
                @csrf
                <label for="team-{{ $c->id }}">Tetapkan atau ubah Tim Anti-Bullying</label>
                <select id="team-{{ $c->id }}" name="staff_profile_ids[]" multiple required>
                    @foreach(\App\Models\StaffProfile::where('employment_status','active')->whereHas('user',fn($q)=>$q->where('role','anti_bullying')->where('status','approved'))->with('user')->get() as $p)
                        <option value="{{ $p->id }}">{{ $p->user->name }}</option>
                    @endforeach
                </select>
                <p class="hint">Pilih satu atau beberapa petugas aktif untuk menangani kasus ini. Penugasan yang disimpan menjadi dasar akses Tim Anti-Bullying terhadap kasus.</p>
                <button type="submit">Simpan Penugasan Tim</button>
            </form>
        </article>
    @empty
        <div class="empty">Tidak ada kasus yang sedang menunggu tindak lanjut Kepala Sekolah. Kasus yang ditampilkan di halaman ini hanya kasus yang telah dieskalasikan melalui alur resmi.</div>
    @endforelse

    <div class="pagination">{{ $complaints->links() }}</div>
    <footer>© {{ date('Y') }} NAWARA — Student Care &amp; Protection · SMP Islam Al Azhar 52 Bengkulu<br>Developed by M. Renaldi A.S.</footer>
</main>
</body>
</html>
