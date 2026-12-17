<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Penanganan Pengaduan | NAWARA</title>
<style>
:root{--navy:#14243a;--navy2:#203954;--gold:#c6a45b;--ivory:#f7f5ee;--ink:#263445;--muted:#687586;--line:#e4e1d8;--white:#fff;--bluebg:#edf3f8;--goldbg:#fbf5e8}
*{box-sizing:border-box}body{margin:0;padding:28px 16px;background:var(--ivory);font-family:Arial,sans-serif;color:var(--ink);line-height:1.55}.shell{max-width:980px;margin:auto}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px}.back{color:var(--navy);font-weight:700;text-decoration:none}.brand{font-size:12px;letter-spacing:1.4px;color:var(--muted);font-weight:700}.hero{background:var(--navy);color:white;padding:26px;border-radius:14px;border-bottom:4px solid var(--gold)}.eyebrow{color:#e4c982;font-size:11px;letter-spacing:1.5px;font-weight:700}.hero h1{font-size:23px;margin:7px 0}.hero p{margin:5px 0;color:#e3e8ee}.card{background:var(--white);border:1px solid var(--line);border-radius:12px;padding:22px;margin-top:18px}.card h2{font-size:17px;color:var(--navy);margin:0 0 5px}.hint{font-size:13px;color:var(--muted);margin:0 0 16px}.description{white-space:pre-wrap;background:#faf9f5;border:1px solid var(--line);border-radius:8px;padding:15px;margin-top:12px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.panel{border-radius:10px;padding:17px}.public{background:var(--bluebg);border:1px solid #d7e2ec}.private{background:var(--goldbg);border:1px solid #eadbb8}.panel h3{font-size:14px;margin:0 0 5px;color:var(--navy)}.panel p{font-size:12px;color:var(--muted);margin:0 0 12px}.value{white-space:pre-wrap;font-size:14px;min-height:30px}.empty{color:#77818c;font-style:italic}label{display:block;font-size:13px;font-weight:700;color:var(--navy);margin:14px 0 6px}input,select,textarea{width:100%;border:1px solid #cfd4da;border-radius:7px;padding:11px;font:inherit;background:white;color:var(--ink)}textarea{resize:vertical}button,.action{display:inline-block;border:0;border-radius:7px;background:var(--navy);color:white;padding:11px 17px;font-weight:700;text-decoration:none;cursor:pointer}.action.secondary{background:white;color:var(--navy);border:1px solid var(--line)}.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:15px}.notice{padding:13px 15px;border-radius:8px;background:#f1f2f3;color:#4e5c6a;font-size:13px;margin-top:16px}.error{padding:12px 15px;background:#fff0ee;border:1px solid #efc9c3;color:#8b3025;border-radius:8px;margin-top:16px}.section-title{display:flex;justify-content:space-between;gap:10px;align-items:center}.status{font-size:11px;background:#edf0f3;color:#34465a;border-radius:20px;padding:5px 10px;font-weight:700}
@media(max-width:650px){body{padding:18px 12px}.grid{grid-template-columns:1fr}.hero{padding:20px}.hero h1{font-size:20px}.card{padding:17px}.top{align-items:flex-start;flex-direction:column}}
</style>
</head>
<body>
<main class="shell">
<div class="top">
<a class="back" href="{{ auth()->user()->role === 'admin' ? (($isAdminReadOnly ?? false) ? route('admin.complaints.monitoring') : route('admin.complaints.index')) : route('guru-bk.complaints.index') }}">← Kembali ke daftar pengaduan</a>
<div class="brand">NAWARA · STUDENT CARE & PROTECTION</div>
</div>
<header class="hero">
<div class="eyebrow">PENANGANAN PENGADUAN FORMAL</div>
<h1>{{ $complaint->reference_number }} — {{ $complaint->title }}</h1>
<p>Murid: <strong>{{ $complaint->student->user->name }}</strong></p>
<p>Status: {{ $complaint->status === 'resolved' ? 'Selesai' : ($complaint->status === 'waiting_student' ? 'Menunggu Informasi Murid' : ($complaint->status === 'escalated' ? 'Dalam Penanganan Lanjutan' : 'Sedang Ditangani')) }}</p>
</header>
<section class="card">
<div class="section-title"><h2>Isi pengaduan</h2><span class="status">INFORMASI KASUS</span></div>
<div class="description">{{ $complaint->description }}</div>
<div class="actions">
<a class="action secondary" href="{{ auth()->user()->role === 'admin' ? route('admin.complaints.archive',$complaint) : route('guru-bk.complaints.archive',$complaint) }}">Unduh arsip kasus (CSV)</a>
@if($complaint->attachment_path)
<a class="action secondary" href="{{ auth()->user()->role === 'admin' ? route('admin.complaints.evidence',$complaint) : route('guru-bk.complaints.evidence',$complaint) }}">Unduh bukti privat</a>
@endif
</div>
</section>
@if($errors->any())
<div class="error"><strong>Periksa kembali data berikut:</strong><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<section class="card">
<h2>Pemisahan catatan penanganan</h2>
<p class="hint">Pastikan informasi yang ditujukan kepada murid tidak bercampur dengan catatan internal petugas.</p>
<div class="grid">
<div class="panel public">
<h3>Ringkasan tindak lanjut untuk murid</h3>
<p>Informasi ini dapat dibaca murid pada halaman riwayat pengaduannya. Gunakan bahasa yang jelas dan tidak memuat informasi rahasia pihak lain.</p>
<div class="value">{{ $complaint->public_summary ?: 'Belum ada ringkasan tindak lanjut.' }}</div>
</div>
<div class="panel private">
<h3>Catatan internal petugas</h3>
<p>Catatan terbatas untuk petugas berwenang. Tidak ditampilkan kepada murid.</p>
<div class="value">{{ $complaint->internal_notes ?: 'Belum ada catatan internal.' }}</div>
</div>
</div>
</section>
<section class="card">
<h2>Percakapan dengan Murid</h2>
<p class="hint">Pesan terlihat oleh murid dan petugas yang ditugaskan. Admin Utama juga dapat memantau seluruh percakapan secara baca-saja. Catatan internal dan alasan eskalasi tetap terpisah.</p>
@if($complaint->messages->isNotEmpty())
<div style="display:grid;gap:12px;margin-top:14px">
@foreach($complaint->messages as $message)
<div style="max-width:85%;padding:13px 15px;border-radius:10px;border:1px solid var(--line);background:{{ $message->sender_user_id === auth()->id() ? '#edf3f8' : '#fbf5e8' }};margin-left:{{ $message->sender_user_id === auth()->id() ? 'auto' : '0' }}">
<strong style="font-size:12px;color:var(--navy)">{{ $message->sender_user_id === auth()->id() ? 'Anda' : 'Murid' }}</strong>
<div class="value" style="white-space:pre-wrap;margin-top:5px">{{ $message->message }}</div>
<small style="display:block;color:var(--muted);font-size:11px;margin-top:7px">{{ $message->created_at?->format('d/m/Y H:i') }}</small>
</div>
@endforeach
</div>
@else
<p class="empty">Belum ada pesan dalam percakapan.</p>
@endif
@if(!($isAdminReadOnly ?? false) && in_array($complaint->status, ['in_review', 'waiting_student'], true))
<form method="POST" action="{{ auth()->user()->role === 'admin' ? route('admin.complaints.reply',$complaint) : route('guru-bk.complaints.reply',$complaint) }}" style="margin-top:18px">
@csrf
<label for="handler_message">Kirim pesan kepada murid</label>
<textarea id="handler_message" name="message" rows="4" minlength="2" maxlength="5000" required placeholder="Tuliskan pertanyaan, arahan, atau tanggapan yang dapat dibaca murid.">{{ old('message') }}</textarea>
<div class="actions"><button type="submit">Kirim Pesan</button></div>
</form>
@elseif(in_array($complaint->status, ['escalated', 'resolved'], true))
<p class="notice">Percakapan telah ditutup untuk pengiriman pesan karena pengaduan sudah {{ $complaint->status === 'escalated' ? 'dieskalasikan' : 'diselesaikan' }}.</p>
@endif
</section>
@if(!($isAdminReadOnly ?? false))
@if($complaint->status !== 'escalated' && $complaint->status !== 'resolved')
<section class="card">
<h2>Perbarui perkembangan</h2>
<p class="hint">Ringkasan publik dan catatan internal disimpan pada kolom terpisah. Ringkasan minimal 10 karakter wajib diisi ketika status diubah menjadi selesai.</p>
<form method="POST" action="{{ auth()->user()->role === 'admin' ? route('admin.complaints.update',$complaint) : route('guru-bk.complaints.update',$complaint) }}">
@csrf
@method('PATCH')
<label for="status">Status penanganan</label>
<select id="status" name="status" required>
<option value="in_review" {{ $complaint->status === 'in_review' ? 'selected' : '' }}>Sedang ditangani</option>
<option value="waiting_student" {{ $complaint->status === 'waiting_student' ? 'selected' : '' }}>Menunggu informasi murid</option>
<option value="resolved" {{ $complaint->status === 'resolved' ? 'selected' : '' }}>Selesai</option>
</select>
<label for="public_summary">Ringkasan tindak lanjut untuk murid</label>
<textarea id="public_summary" name="public_summary" rows="5" minlength="10" maxlength="5000" placeholder="Tuliskan perkembangan atau hasil penanganan dengan bahasa yang dapat dipahami murid.">{{ old('public_summary', $complaint->public_summary) }}</textarea>
<label for="internal_notes">Catatan internal petugas (rahasia)</label>
<textarea id="internal_notes" name="internal_notes" rows="5" maxlength="10000" placeholder="Catatan koordinasi, analisis, atau informasi internal yang tidak ditampilkan kepada murid.">{{ old('internal_notes', $complaint->internal_notes) }}</textarea>
<div class="actions"><button type="submit">Simpan perkembangan</button></div>
</form>
</section>
<section class="card">
<h2>Eskalasi kepada Kepala Sekolah</h2>
<p class="hint">Gunakan eskalasi apabila kasus memerlukan penanganan lanjutan di luar kewenangan penanganan Guru BK.</p>
<form method="POST" action="{{ auth()->user()->role === 'admin' ? route('admin.complaints.escalate',$complaint) : route('guru-bk.complaints.escalate',$complaint) }}">
@csrf
<label for="escalation_note">Alasan eskalasi (khusus internal)</label>
<textarea id="escalation_note" name="escalation_note" minlength="20" required rows="4" placeholder="Jelaskan alasan dan kebutuhan penanganan lanjutan."></textarea>
<div class="actions"><button type="submit">Eskalasi kasus</button></div>
</form>
</section>
@else
<div class="notice">Kasus ini telah {{ $complaint->status === 'escalated' ? 'dieskalasikan. Pembaruan selanjutnya dilakukan melalui alur penanganan Kepala Sekolah dan Tim Anti-Bullying yang ditugaskan.' : 'diselesaikan. Riwayat dan ringkasan tindak lanjut tetap tersedia untuk ditinjau.' }}</div>
@endif
@else
<div class="notice"><strong>Mode pemantauan Admin:</strong> Halaman ini bersifat baca-saja. Anda dapat meninjau informasi kasus serta mengunduh arsip dan bukti privat. Perubahan penanganan dilakukan petugas sesuai penugasan.</div>
@endif
<footer style="text-align:center;color:#7b8490;font-size:11px;margin:28px 0 8px">NAWARA — Setiap Anak Berharga, Setiap Suara Bermakna.</footer>
</main>
</body>
</html>
