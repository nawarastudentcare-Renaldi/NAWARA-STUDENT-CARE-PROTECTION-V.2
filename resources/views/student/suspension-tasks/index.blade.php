<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tugas Pembelajaran | NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--muted:#697386}*{box-sizing:border-box}body{margin:0;padding:18px;background:var(--i);font-family:Arial;color:#263247}main{max-width:850px;margin:auto}header,.task{background:#fff;border-radius:10px;padding:20px;margin:14px 0}header{background:var(--n);color:white;border-bottom:4px solid var(--g)}h1,h2{color:var(--n)}header h1{color:white}.muted{font-size:12px;color:var(--muted);line-height:1.5}label{display:block;font-weight:bold;font-size:13px;margin:12px 0 6px}textarea{width:100%;min-height:150px;padding:11px;border:1px solid #ccd2dc;border-radius:7px;font:inherit}button{background:var(--n);color:white;border:0;border-radius:6px;padding:11px 15px;margin-top:10px}.status{display:inline-block;padding:5px 8px;border-radius:20px;background:#eef1f7;font-size:12px}.success{background:#e5f4e9;padding:10px;border-radius:6px}
</style></head><body><main>
<header><h1>Tugas Pembelajaran</h1><p>Kerjakan dan kirim tugas yang diberikan sekolah selama masa skorsing.</p></header>
<p><a href="{{ route('student.dashboard') }}">← Kembali ke Dashboard</a></p>
@if(session('status'))<p class="success">{{ session('status') }}</p>@endif
@forelse($tasks as $task)<section class="task"><h2>{{ $task->title }}</h2><span class="status">{{ ucfirst($task->status) }}</span><p>{{ $task->instructions }}</p><p class="muted">Masa skorsing: {{ $task->suspension->starts_on?->format('d/m/Y') }} – {{ $task->suspension->ends_on?->format('d/m/Y') }} · Batas tugas: {{ $task->due_date?->format('d/m/Y') ?? 'Tidak ditentukan' }}</p>
@if($task->student_response)<p><strong>Jawaban yang sudah dikirim:</strong></p><p>{{ $task->student_response }}</p>@endif
@if($task->review_feedback)<p><strong>Umpan balik:</strong> {{ $task->review_feedback }}</p>@endif
@if($task->status==='assigned' && (!$task->due_date || $task->due_date->endOfDay()->isFuture()))<form method="POST" action="{{ route('student.suspension-tasks.submit',$task) }}">@csrf<label>Jawaban / hasil tugas</label><textarea name="student_response" minlength="10" maxlength="12000" required>{{ old('student_response') }}</textarea><button type="submit">Kirim Jawaban</button></form>@elseif($task->status==='submitted')<p class="muted">Jawaban sudah dikirim dan menunggu pemeriksaan Guru BK.</p>@elseif($task->status==='reviewed')<p class="muted">Tugas sudah diperiksa.</p>@else<p class="muted">Batas pengumpulan tugas telah lewat.</p>@endif
</section>@empty<section class="task"><p>Belum ada tugas pembelajaran yang perlu dikerjakan.</p></section>@endforelse
</main></body></html>
