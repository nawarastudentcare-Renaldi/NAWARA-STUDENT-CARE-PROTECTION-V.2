<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#102855">
<title>Pengaduan Formal | NAWARA</title>
<style>
:root{--navy:#102855;--navy2:#193b72;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e6e9ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Arial,Helvetica,sans-serif}
header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:18px max(20px,calc((100% - 1040px)/2));display:flex;justify-content:space-between;align-items:center;gap:15px}
.brand{font-size:21px;font-weight:800;letter-spacing:2px}.brand small{display:block;margin-top:4px;color:#e7dfc7;font-size:9px;letter-spacing:.8px;font-weight:500}
header a{color:#f3dfa0;text-decoration:none;font-size:12px;font-weight:700;border:1px solid #ffffff45;border-radius:7px;padding:9px 12px}
main{max-width:1040px;margin:28px auto;padding:0 18px}.back{display:inline-block;margin-bottom:17px;color:var(--navy);font-size:12px;font-weight:700;text-decoration:none}
.intro{margin-bottom:20px}.eyebrow{color:#987b28;font-size:10px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase}
h1{margin:8px 0;color:var(--navy);font-size:27px}.lead{margin:0;color:var(--muted);font-size:13px;line-height:1.7;max-width:720px}
.notice{margin:18px 0;padding:14px 16px;border:1px solid #e9dfbd;border-left:4px solid var(--gold);border-radius:9px;background:#fffdf6;color:#4d5360;font-size:12px;line-height:1.7}
.grid{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(260px,.9fr);gap:18px;align-items:start}.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:22px;box-shadow:0 6px 22px rgba(16,40,85,.035)}
h2{margin:0 0 16px;color:var(--navy);font-size:17px}.field{margin-bottom:15px}label{display:block;margin-bottom:7px;color:#344054;font-size:12px;font-weight:700}
input,select,textarea{width:100%;border:1px solid #d9dee7;border-radius:8px;background:#fff;color:var(--ink);padding:11px 12px;font:inherit;font-size:13px}
textarea{resize:vertical;min-height:145px;line-height:1.6}input:focus,select:focus,textarea:focus{outline:3px solid #d9b64f55;border-color:var(--navy)}
.hint{margin-top:6px;color:var(--muted);font-size:11px;line-height:1.6}
button{border:0;border-radius:8px;background:var(--navy);color:#fff;padding:12px 18px;font-size:12px;font-weight:800;cursor:pointer}button:hover{background:var(--navy2)}
.alert{margin:0 0 15px;padding:12px 14px;border-radius:8px;font-size:12px;line-height:1.6}.success{background:#edf8f0;border:1px solid #cce8d2;color:#21623a}.errors{background:#fff1f0;border:1px solid #f5c2c0;color:#a32119}
.item{padding:17px 0;border-bottom:1px solid #edf0f3}.item:last-child{border-bottom:0}.ref{font-size:10px;color:#987b28;font-weight:800;letter-spacing:.7px}.item h3{margin:6px 0;color:var(--navy);font-size:14px}.meta{margin:0 0 9px;color:var(--muted);font-size:10px;line-height:1.6}.status{display:inline-block;margin:2px 0 9px;padding:5px 9px;border-radius:20px;background:#f3f0e4;color:var(--navy);font-size:10px;font-weight:700}.result{margin-top:9px;padding:12px;border:1px solid #e9dfbd;border-radius:8px;background:#fffdf6}.result strong{display:block;margin-bottom:5px;color:var(--navy);font-size:11px}.summary{margin:0;color:#4d5360;font-size:12px;line-height:1.7;white-space:pre-line}.pending-summary{margin:0;color:var(--muted);font-size:11px;line-height:1.6}.conversation{margin-top:13px;padding:13px;border:1px solid var(--line);border-radius:9px;background:#fbfcfe}.conversation h4{margin:0 0 10px;color:var(--navy);font-size:12px}.message{padding:9px 11px;margin:8px 0;border-radius:8px;background:#eef3f9;font-size:12px;line-height:1.6;white-space:pre-wrap}.message.mine{background:#fff8e7;border:1px solid #eee0b9}.message small{display:block;margin-bottom:4px;color:var(--muted);font-size:10px;font-weight:700}.reply-form{margin-top:12px}.reply-form textarea{min-height:90px}.reply-form button{margin-top:8px}.empty{padding:18px 0;color:var(--muted);font-size:12px}
footer{text-align:center;margin:30px 0 18px;padding-top:16px;border-top:1px solid var(--line);color:var(--muted);font-size:10px;line-height:1.8}footer strong{color:var(--navy)}
@media(max-width:760px){header{align-items:flex-start;flex-direction:column;padding:16px 18px}.grid{grid-template-columns:1fr}main{margin:22px auto}.card{padding:18px}h1{font-size:23px}}
</style>
</head>
<body>
<header>
<div class="brand">NAWARA<small>STUDENT CARE &amp; PROTECTION · SMP ISLAM AL AZHAR 52 BENGKULU</small></div>
<a href="{{ route('dashboard') }}">Dashboard →</a>
</header>
<main>
<a class="back" href="{{ route('student.dashboard') }}">← Kembali ke Dashboard Murid</a>
<section class="intro">
<div class="eyebrow">Layanan perlindungan murid</div>
<h1>Pengaduan Formal</h1>
<p class="lead">Sampaikan dugaan perundungan, kekerasan, atau kejadian lain yang membutuhkan penanganan resmi sekolah. Pengaduan akan ditangani melalui prosedur perlindungan NAWARA.</p>
</section>
<div class="notice"><strong>Privasi dan tindak lanjut.</strong> Pengaduan ditugaskan otomatis kepada Guru BK berdasarkan beban penanganan. Murid tidak memilih petugas. Informasi hanya dapat diakses pihak yang berwenang sesuai tugas dan tahap penanganan. Jika Anda sedang berada dalam bahaya, segera cari bantuan langsung dari Guru BK, guru, atau pihak sekolah yang dapat dipercaya.</div>
@if(session('success'))<div class="alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert errors" role="alert"><strong>Periksa kembali isian Anda:</strong><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="grid">
<section class="card">
<h2>Buat Pengaduan</h2>
<form method="POST" enctype="multipart/form-data" action="{{ route('student.complaints.store') }}">
@csrf
<div class="field"><label for="category">Kategori kejadian</label>
<select id="category" name="category" required>
<option value="">Pilih kategori</option>
@foreach(['perundungan_fisik'=>'Perundungan fisik','perundungan_verbal'=>'Perundungan verbal','perundungan_sosial'=>'Perundungan sosial','perundungan_digital'=>'Perundungan digital','kekerasan'=>'Kekerasan','lainnya'=>'Lainnya'] as $value=>$label)
<option value="{{ $value }}" @selected(old('category')===$value)>{{ $label }}</option>
@endforeach
</select></div>
<div class="field"><label for="title">Judul pengaduan</label><input id="title" name="title" value="{{ old('title') }}" maxlength="180" required placeholder="Tuliskan judul singkat dan jelas"></div>
<div class="field"><label for="description">Ceritakan kejadian</label><textarea id="description" name="description" minlength="20" maxlength="10000" required placeholder="Jelaskan apa yang terjadi. Sertakan informasi yang Anda ingat agar sekolah dapat memahami situasinya.">{{ old('description') }}</textarea><div class="hint">Minimal 20 karakter. Sampaikan seperlunya dan hindari menyebarkan informasi ini kepada pihak yang tidak berkepentingan.</div></div>
<div class="field"><label for="attachment">Lampiran bukti (opsional)</label><input id="attachment" type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx"><div class="hint">Maksimal 10 MB. Format: JPG, PNG, PDF, DOC, atau DOCX. Lampiran disimpan secara privat.</div></div>
<button type="submit">Kirim Pengaduan</button>
</form>
</section>
<section class="card">
<h2>Riwayat Pengaduan Saya</h2>
@forelse($complaints as $c)
@php
    $statusLabels = [
        'submitted' => 'Diterima',
        'in_review' => 'Sedang Ditangani',
        'waiting_student' => 'Menunggu Informasi Murid',
        'escalated' => 'Dalam Penanganan Lanjutan',
        'resolved' => 'Selesai',
    ];
@endphp
<article class="item">
<div class="ref">{{ $c->reference_number }}</div>
<h3>{{ $c->title }}</h3>
<p class="meta">Dikirim {{ $c->created_at?->translatedFormat('d F Y, H:i') ?? '—' }}</p>
<span class="status">{{ $statusLabels[$c->status] ?? 'Dalam Proses' }}</span>
@if($c->public_summary)
<div class="result">
<strong>Ringkasan tindak lanjut dari petugas</strong>
<p class="summary">{{ $c->public_summary }}</p>
@if($c->status === 'resolved' && $c->resolved_at)
<p class="meta" style="margin:8px 0 0">Diselesaikan {{ $c->resolved_at->translatedFormat('d F Y, H:i') }}</p>
@endif
</div>
@else
<p class="pending-summary">Ringkasan tindak lanjut akan ditampilkan di sini setelah petugas memberikan pembaruan.</p>
@endif
@if($c->messages->isNotEmpty() || $c->status === 'waiting_student')
<div class="conversation">
<h4>Percakapan tindak lanjut</h4>
@forelse($c->messages as $message)
<div class="message {{ $message->sender_user_id === auth()->id() ? 'mine' : '' }}">
<small>{{ $message->sender_user_id === auth()->id() ? 'Anda' : 'Petugas penanganan' }} · {{ $message->created_at?->translatedFormat('d F Y, H:i') }}</small>
{{ $message->message }}
</div>
@empty
<p class="pending-summary">Belum ada pesan. Silakan kirim informasi yang diminta petugas melalui formulir di bawah.</p>
@endforelse
@if($c->status === 'waiting_student')
<form class="reply-form" method="POST" action="{{ route('student.complaints.reply', $c) }}">
@csrf
<label for="reply-{{ $c->id }}">Informasi tambahan untuk petugas</label>
<textarea id="reply-{{ $c->id }}" name="message" minlength="2" maxlength="5000" required placeholder="Tuliskan informasi yang diminta petugas...">{{ old('message') }}</textarea>
<div class="hint">Pesan ini hanya dapat dibaca oleh Anda dan petugas yang ditugaskan.</div>
<button type="submit">Kirim Informasi</button>
</form>
@endif
</div>
@endif
</article>
@empty
<div class="empty">Belum ada pengaduan formal. Jika membutuhkan bantuan, Anda dapat mengirimkan pengaduan melalui formulir ini.</div>
@endforelse
{{ $complaints->links() }}
</section>
</div>
<footer>“Setiap Anak Berharga, Setiap Suara Bermakna.”<br>© {{ date('Y') }} NAWARA. All Rights Reserved.<br><strong>Developed by M. Renaldi A.S.</strong></footer>
</main>
</body>
</html>