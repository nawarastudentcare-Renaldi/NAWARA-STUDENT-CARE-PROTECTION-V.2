<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Poin Kedisiplinan | NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--ink:#263247;--m:#687386;--line:#e5e7eb}*{box-sizing:border-box}body{margin:0;padding:18px;background:var(--i);font-family:Arial;color:var(--ink)}main{max-width:850px;margin:auto}header,.panel{background:#fff;border-radius:10px;padding:18px;margin:12px 0}header{background:var(--n);color:#fff;border-bottom:4px solid var(--g)}h1{margin:0;color:#fff}h2{color:var(--n)}.level{display:inline-block;padding:7px 12px;border-radius:20px;font-size:12px;font-weight:bold}.green{background:#e5f4e9;color:#176536}.yellow{background:#fff2cf;color:#805800}.red{background:#fde7e7;color:#9b2020}.muted{font-size:12px;color:var(--m);line-height:1.5}.record{border:1px solid var(--line);border-radius:8px;padding:14px;margin:10px 0}label{display:block;font-size:12px;font-weight:bold;margin:10px 0 5px}textarea{width:100%;min-height:90px;padding:10px;border:1px solid #cbd2df;border-radius:6px;font:inherit}button,a{display:inline-block;background:var(--n);color:#fff;padding:10px 14px;border:0;border-radius:6px;text-decoration:none;cursor:pointer}.success{background:#e5f4e9;padding:10px;border-radius:6px}
</style></head><body><main>
<header><h1>Ringkasan Poin Kedisiplinan</h1><p>Informasi poin yang telah diverifikasi oleh Guru BK.</p></header>
<p><a href="{{ route('student.dashboard') }}">← Kembali ke Dashboard</a></p>
@if(session('status'))<p class="success">{{ session('status') }}</p>@endif
<section class="panel">
<h2>Ringkasan Poin</h2>
<p>Total poin terverifikasi: <strong>{{ $points }}</strong></p>
<p>Status: <span class="level {{ $level['class'] }}">{{ $level['label'] }}</span></p>
<p class="muted">Poin hanya bertambah setelah laporan pelanggaran diperiksa dan dinyatakan terverifikasi. Rincian internal, bukti, dan catatan pemeriksaan hanya dapat diakses petugas yang berwenang.</p>
</section>
<section class="panel">
<h2>Tanggapan yang Dapat Disampaikan</h2>
<p class="muted">Bagian ini hanya menampilkan pemberitahuan singkat untuk laporan yang masih menunggu verifikasi. Anda dapat menyampaikan tanggapan tanpa harus menyetujui laporan tersebut.</p>
@forelse($pendingViolations as $violation)
<article class="record">
<strong>{{ $violation->category }}</strong>
<p class="muted">Tanggal kejadian: {{ $violation->incident_date?->format('d/m/Y') }} · Status: Menunggu Verifikasi · Belum menambah poin</p>
@if($violation->student_response)
<p><strong>Tanggapan Anda sudah dikirim.</strong></p>
<p>{{ $violation->student_response }}</p>
<p class="muted">Dikirim {{ $violation->student_responded_at?->format('d/m/Y H:i') }}</p>
@else
<form method="POST" action="{{ route('student.discipline.respond',$violation) }}">@csrf
<label>Tanggapan Anda</label><textarea name="student_response" minlength="10" maxlength="3000" required placeholder="Sampaikan penjelasan atau tanggapan Anda terkait pemberitahuan ini."></textarea>
<button type="submit">Kirim Tanggapan</button>
</form>
@endif
</article>
@empty
<p class="muted">Tidak ada laporan yang menunggu tanggapan saat ini.</p>
@endforelse
</section>
</main></body></html>
