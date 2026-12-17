<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#102855">
<title>Konsultasi BK | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e8ef}
*{box-sizing:border-box}body{margin:0;background:var(--ivory);color:var(--ink);font-family:Inter,Arial,sans-serif;line-height:1.6}
header{background:var(--navy);color:#fff;border-bottom:4px solid var(--gold);padding:22px max(22px,calc((100% - 1040px)/2))}
.brand{font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#e9d58b;font-weight:700}header h1{font-size:clamp(25px,4vw,34px);margin:7px 0 2px}header p{margin:0;color:#e5eaf3}
main{width:min(100% - 32px,920px);margin:26px auto 42px}.intro h2{color:var(--navy);margin:0 0 5px}.muted{color:var(--muted);font-size:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:clamp(18px,3vw,26px);margin:17px 0;box-shadow:0 5px 20px rgba(16,40,85,.045)}
.card h2{color:var(--navy);margin:0 0 6px;font-size:21px}
label{display:block;margin:16px 0 7px;font-weight:650}input,select,textarea{display:block;width:100%;padding:12px 13px;border:1px solid #cbd2de;border-radius:8px;background:#fff;color:var(--ink);font:inherit}
input:focus,select:focus,textarea:focus{outline:3px solid rgba(217,182,79,.3);border-color:var(--navy)}textarea{resize:vertical;min-height:120px}
.help{padding:12px 15px;background:#f5f7fb;border-left:3px solid var(--gold);border-radius:7px;color:#46536a;font-size:13px;margin:14px 0}
.button{display:inline-flex;justify-content:center;margin-top:15px;padding:11px 19px;background:var(--navy);color:#fff;border:0;border-radius:8px;font:inherit;font-weight:650;cursor:pointer}.button:hover{background:#18396f}
.alert{padding:12px 15px;border-radius:8px;background:#edf6ee;color:#245b35;border:1px solid #cfe5d3}.error{color:#a52a2a;font-size:13px;margin:5px 0}
.item{padding:17px 0;border-bottom:1px solid var(--line)}.item:last-child{border-bottom:0}.item h3{margin:0;color:var(--navy);font-size:17px}
.meta{color:var(--muted);font-size:13px;margin:5px 0 10px}.status{display:inline-block;padding:4px 10px;border-radius:20px;background:#f1f3f7;color:#46536a;font-size:12px}
.note{padding:12px 14px;background:#f7f8fb;border-radius:8px;margin-top:10px}.note strong{color:var(--navy)}
.back{color:var(--navy);font-weight:650;text-decoration:none}.back:hover{text-decoration:underline}
footer{text-align:center;color:var(--muted);font-size:12px;padding:22px 12px;border-top:1px solid var(--line)}footer strong{color:var(--navy)}
@media(max-width:600px){header{padding:18px 20px}main{width:min(100% - 22px,920px);margin-top:18px}.button{width:100%}}
</style>
</head>
<body>
<header><div class="brand">NAWARA · Student Care &amp; Protection</div><h1>Konsultasi BK</h1><p>SMP Islam Al Azhar 52 Bengkulu</p></header>
<main>
<section class="intro"><h2>Ruang Konsultasi dan Pendampingan</h2><p class="muted">Sampaikan kebutuhanmu kepada Guru BK dan pantau perkembangan permohonan konsultasimu.</p><p><strong>Setiap Anak Berharga, Setiap Suara Bermakna.</strong></p></section>
@if(session('success'))<div class="alert" role="status">{{ session('success') }}</div>@endif

<section class="card">
<h2>Ajukan Konsultasi</h2>
<p class="muted">Pilih Guru BK dan jelaskan topik yang ingin dibicarakan. Informasi permohonan hanya dapat diakses oleh pihak yang berwenang sesuai tugas pendampingan.</p>
<form method="POST" action="{{ route('student.consultations.store') }}">
@csrf
<label for="counselor">Guru BK</label>
<select id="counselor" name="counselor_staff_profile_id" required>
<option value="">Pilih Guru BK</option>
@foreach($counselors as $counselor)
<option value="{{ $counselor->staffProfile->id }}" @selected(old('counselor_staff_profile_id') == $counselor->staffProfile->id)>{{ $counselor->name }}</option>
@endforeach
</select>
@error('counselor_staff_profile_id')<p class="error">{{ $message }}</p>@enderror

<label for="topic">Topik konsultasi</label>
<input id="topic" name="topic" required maxlength="150" value="{{ old('topic') }}" placeholder="Contoh: belajar, pertemanan, atau pengembangan diri">
@error('topic')<p class="error">{{ $message }}</p>@enderror

<label for="details">Ceritakan kebutuhan konsultasimu</label>
<textarea id="details" name="details" rows="5" required minlength="10" maxlength="5000" placeholder="Tuliskan hal yang ingin kamu konsultasikan...">{{ old('details') }}</textarea>
@error('details')<p class="error">{{ $message }}</p>@enderror

<label for="preferred_at">Waktu yang diharapkan (opsional)</label>
<input id="preferred_at" type="datetime-local" name="preferred_at" value="{{ old('preferred_at') }}">
@error('preferred_at')<p class="error">{{ $message }}</p>@enderror
<div class="help">Waktu yang kamu pilih merupakan preferensi. Jadwal konsultasi tetap menunggu konfirmasi Guru BK.</div>
<button class="button" type="submit">Kirim Permohonan</button>
</form>
</section>

<section class="card">
<h2>Riwayat Permohonan</h2>
<p class="muted">Daftar berikut hanya menampilkan permohonan konsultasimu.</p>
@forelse($requests as $item)
<article class="item">
<h3>{{ $item->topic }}</h3>
<div class="meta">Guru BK: {{ $item->counselor->user->name }} · {{ $item->created_at->format('d/m/Y H:i') }}</div>
<span class="status">{{ ucfirst(str_replace('_',' ',$item->status)) }}</span>
<p>{{ $item->details }}</p>
@if($item->preferred_at)<p class="meta">Waktu yang diharapkan: {{ $item->preferred_at->format('d/m/Y H:i') }}</p>@endif
@if($item->response_note)<div class="note"><strong>Tanggapan Guru BK</strong><p>{{ $item->response_note }}</p></div>@endif
</article>
@empty
<p class="muted">Belum ada permohonan konsultasi. Gunakan formulir di atas untuk memulai.</p>
@endforelse
{{ $requests->links() }}
</section>
<p><a class="back" href="{{ route('student.dashboard') }}">← Kembali ke Dashboard</a></p>
</main>
<footer><div><strong>NAWARA · SMP Islam Al Azhar 52 Bengkulu</strong></div><div>Setiap Anak Berharga, Setiap Suara Bermakna.</div><div>© {{ date('Y') }} NAWARA. All Rights Reserved. · Developed by M. Renaldi A.S.</div></footer>
</body></html>