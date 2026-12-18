<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Catatan Pembinaan | NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--ink:#263247;--muted:#697386;--line:#e5e7eb}*{box-sizing:border-box}body{margin:0;padding:20px;background:var(--i);font-family:Arial;color:var(--ink)}main{max-width:1050px;margin:auto}header,.panel{background:#fff;border-radius:10px;padding:20px;margin:14px 0}header{background:var(--n);color:#fff;border-bottom:4px solid var(--g)}header h1{color:#fff}h2,h3{color:var(--n)}.muted{color:var(--muted);font-size:12px;line-height:1.5}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}label{display:block;font-size:12px;font-weight:bold;margin:10px 0 5px}input,select,textarea{width:100%;padding:10px;border:1px solid #cbd2df;border-radius:6px;font:inherit}textarea{min-height:90px}button{background:var(--n);color:white;border:0;border-radius:6px;padding:10px 14px;margin-top:12px;cursor:pointer}.record{border:1px solid var(--line);padding:14px;border-radius:8px;margin:10px 0}.level{display:inline-block;padding:6px 10px;border-radius:20px;font-size:12px;font-weight:bold}.green{background:#e5f4e9;color:#176536}.yellow{background:#fff2cf;color:#805800}.red{background:#fde7e7;color:#9b2020}.success{background:#e5f4e9;padding:10px;border-radius:6px}.download{display:inline-block;background:var(--n);color:#fff;padding:10px 14px;border-radius:6px;text-decoration:none;margin-top:8px}
</style></head><body><main>
<header><h1>Catatan Pembinaan Murid</h1><p>{{ $student->user?->name }} · NIS {{ $student->nis }}</p></header>
<p><a href="{{ route('staff.discipline.index') }}">← Kembali ke daftar murid</a></p>
@if(session('status'))<p class="success">{{ session('status') }}</p>@endif
@if($isAdminUtamaReadOnly)<p class="muted">Mode Admin Utama: pemantauan baca-saja. Rincian dapat ditinjau dan PDF dapat diunduh, tetapi catatan, verifikasi, pemanggilan orang tua, skorsing, dan penilaian tugas tidak dapat diubah.</p>@endif
<section class="panel"><h2>Ringkasan internal</h2><p>Total poin terverifikasi: <strong>{{ $points }}</strong> <span class="level {{ $level['class'] }}">{{ $level['label'] }}</span></p><p class="muted">Rincian ini hanya dapat diakses Admin dan Guru BK yang berwenang.</p>
@if($points >= 50)<a class="download" href="{{ route('staff.discipline.red-report',$student) }}">Unduh PDF Pembinaan Kategori Merah</a>@endif
</section>
@if(! $isAdminUtamaReadOnly)
<section class="panel"><h2>Tambah Catatan Pelanggaran</h2>
<form method="POST" action="{{ route('staff.discipline.violations.store',$student) }}">@csrf
<div class="grid"><div><label>Tanggal kejadian</label><input type="date" name="incident_date" max="{{ now()->toDateString() }}" required value="{{ old('incident_date') }}"></div>
<div><label>Jenis pelanggaran dari katalog resmi</label><select name="violation_catalog_id" required><option value="">Pilih jenis pelanggaran</option>@foreach($catalog as $item)<option value="{{ $item->id }}" @selected((string)old('violation_catalog_id')===(string)$item->id)>{{ $item->category }} — {{ $item->points }} poin</option>@endforeach</select></div></div>
<label>Deskripsi internal / kronologi</label><textarea name="description" required minlength="10" maxlength="5000">{{ old('description') }}</textarea>
<p class="muted">Catatan baru berstatus Menunggu Verifikasi dan belum menambah poin. Bobot poin diambil otomatis dari katalog resmi.</p>
<button type="submit" @disabled($catalog->isEmpty())>Simpan untuk Verifikasi</button></form></section>
@endif
<section class="panel"><h2>Riwayat Pelanggaran</h2>
@forelse($student->violations as $violation)
<article class="record">
<strong>{{ $violation->category }} · {{ in_array($violation->status,['verified','active'],true) ? $violation->points.' poin dihitung' : '0 poin dihitung' }}</strong>
<p class="muted">{{ $violation->incident_date?->format('d/m/Y') }} ·
{{ match($violation->status) {'pending_verification'=>'Menunggu Verifikasi','verified'=>'Terverifikasi','unproven'=>'Tidak Terbukti','revoked'=>'Dibatalkan','active'=>'Terverifikasi (data lama)',default=>'Status tidak diketahui'} }}
· Dicatat {{ $violation->recorder?->name ?? '—' }}</p>
<p>{{ $violation->description }}</p>
@if($violation->student_response)
<p><strong>Tanggapan murid:</strong><br>{{ $violation->student_response }}</p>
<p class="muted">Dikirim: {{ $violation->student_responded_at?->format('d/m/Y H:i') }}</p>
@else
<p class="muted">Murid belum mengirim tanggapan.</p>
@endif
@if($violation->status==='pending_verification')
@if(! $isAdminUtamaReadOnly)
<form method="POST" action="{{ route('staff.discipline.violations.verify',[$student,$violation]) }}">@csrf @method('PATCH')
<label>Keputusan verifikasi</label><select name="decision" required><option value="verified">Terverifikasi — poin ditambahkan</option><option value="unproven">Tidak Terbukti — tanpa poin</option></select>
<label>Catatan pemeriksaan</label><textarea name="verification_note" required minlength="10" maxlength="1500"></textarea>
<button type="submit">Simpan Keputusan Verifikasi</button></form>
@endif
@elseif(in_array($violation->status,['verified','active'],true))
<p class="muted">Diverifikasi oleh {{ $violation->verifier?->name ?? $violation->recorder?->name ?? 'Petugas' }} · {{ $violation->verified_at?->format('d/m/Y H:i') ?? 'Data lama' }}</p>
@if($violation->verification_note)<p><strong>Catatan verifikasi:</strong> {{ $violation->verification_note }}</p>@endif
@if(! $isAdminUtamaReadOnly)
<form method="POST" action="{{ route('staff.discipline.violations.revoke',[$student,$violation]) }}">@csrf @method('PATCH')<label>Alasan pembatalan poin</label><textarea name="revocation_reason" required minlength="10" maxlength="1000"></textarea><button type="submit">Batalkan Catatan / Poin</button></form>
@endif
@elseif($violation->verification_note)
<p class="muted">Diperiksa oleh {{ $violation->verifier?->name ?? 'Petugas' }} · {{ $violation->verified_at?->format('d/m/Y H:i') }}</p>
<p class="muted">Catatan keputusan: {{ $violation->verification_note }}</p>
@endif
</article>
@empty<p class="muted">Belum ada catatan pelanggaran.</p>@endforelse</section>
<section class="panel">
<h2>Catatan Pemanggilan Orang Tua / Wali</h2>
<p class="muted">Catatan ini akan dilampirkan pada PDF pembinaan murid kategori merah. Isi hasil pertemuan dan tindak lanjut jika sudah tersedia.</p>
@if(! $isAdminUtamaReadOnly)
<form method="POST" action="{{ route('staff.discipline.parent-summons.store',$student) }}">@csrf
<div class="grid">
<div><label>Tanggal pemanggilan</label><input type="date" name="summons_date" required value="{{ old('summons_date',now()->toDateString()) }}"></div>
<div><label>Tujuan pemanggilan</label><input type="text" name="purpose" minlength="10" maxlength="500" required value="{{ old('purpose') }}" placeholder="Tujuan pemanggilan orang tua/wali"></div>
</div>
<label>Hasil pertemuan (opsional)</label><textarea name="meeting_outcome" minlength="3" maxlength="3000" placeholder="Ringkasan hasil pertemuan dengan orang tua/wali">{{ old('meeting_outcome') }}</textarea>
<label>Tindak lanjut (opsional)</label><textarea name="follow_up" minlength="3" maxlength="3000" placeholder="Kesepakatan dan tindak lanjut yang perlu dilakukan">{{ old('follow_up') }}</textarea>
<button type="submit">Simpan Catatan Pemanggilan</button>
</form>
@endif
<h3>Riwayat Pemanggilan</h3>
@forelse($student->parentSummons as $summons)
<article class="record">
<strong>{{ $summons->summons_date?->format('d/m/Y') }}</strong>
<p><strong>Tujuan:</strong> {{ $summons->purpose }}</p>
<p><strong>Hasil pertemuan:</strong> {{ $summons->meeting_outcome ?: 'Belum dicatat' }}</p>
<p><strong>Tindak lanjut:</strong> {{ $summons->follow_up ?: 'Belum dicatat' }}</p>
<p class="muted">Dicatat oleh {{ $summons->recorder?->name ?? 'Petugas NAWARA' }}</p>
</article>
@empty
<p class="muted">Belum ada catatan pemanggilan orang tua/wali.</p>
@endforelse
</section>
@if(! $isAdminUtamaReadOnly)
<section class="panel"><h2>Buat Skorsing & Tugas Online</h2><p class="muted">Alasan skorsing bersifat internal. Murid hanya melihat tugas yang diberikan, bukan alasan atau rincian poin.</p>
<form method="POST" action="{{ route('staff.discipline.suspensions.store',$student) }}">@csrf
<div class="grid"><div><label>Mulai skorsing</label><input type="date" name="starts_on" required></div><div><label>Selesai skorsing</label><input type="date" name="ends_on" required></div></div>
<label>Alasan internal</label><textarea name="internal_reason" required minlength="10" maxlength="3000"></textarea>
<h3>Tugas yang harus dikerjakan murid</h3><label>Judul tugas</label><input name="task_title" maxlength="160" required>
<label>Instruksi tugas</label><textarea name="task_instructions" required minlength="10" maxlength="5000"></textarea>
<label>Batas pengumpulan (opsional)</label><input type="date" name="task_due_date">
<button type="submit">Tetapkan Skorsing & Tugas</button></form></section>
@endif
<section class="panel"><h2>Riwayat Skorsing & Tugas</h2>
@forelse($student->suspensions as $suspension)<article class="record"><strong>{{ $suspension->starts_on?->format('d/m/Y') }} – {{ $suspension->ends_on?->format('d/m/Y') }} · {{ ucfirst($suspension->status) }}</strong><p class="muted">Alasan internal: {{ $suspension->internal_reason }}</p>
@if(! $isAdminUtamaReadOnly && $suspension->status==='active')<form method="POST" action="{{ route('staff.discipline.suspensions.cancel',[$student,$suspension]) }}">@csrf @method('PATCH')<label>Alasan pembatalan</label><textarea name="cancellation_reason" minlength="10" maxlength="1000" required></textarea><button type="submit">Batalkan Skorsing</button></form>@endif
@foreach($suspension->tasks as $task)<div class="record"><strong>{{ $task->title }} · {{ ucfirst($task->status) }}</strong><p>{{ $task->instructions }}</p><p class="muted">Batas: {{ $task->due_date?->format('d/m/Y') ?? 'Tidak ditentukan' }}</p>@if($task->student_response)<p><strong>Jawaban murid:</strong><br>{{ $task->student_response }}</p>@endif
@if(! $isAdminUtamaReadOnly && $task->status==='submitted')<form method="POST" action="{{ route('staff.discipline.tasks.review',[$suspension,$task]) }}">@csrf @method('PATCH')<label>Umpan balik Guru BK / Admin</label><textarea name="review_feedback" required minlength="3" maxlength="3000"></textarea><button type="submit">Periksa Tugas</button></form>@elseif($task->review_feedback)<p class="muted">Umpan balik: {{ $task->review_feedback }}</p>@endif</div>@endforeach
</article>@empty<p class="muted">Belum ada riwayat skorsing.</p>@endforelse
</section>
</main></body></html>
