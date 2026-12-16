<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Penempatan Kelas | NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}header{background:#102855;color:#fff;padding:20px 26px;border-bottom:4px solid #D9B64F}main{max-width:900px;margin:28px auto;padding:0 18px}.back{color:#102855;text-decoration:none}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px;margin-top:18px}h1,h2{color:#102855}label{display:block;font-weight:bold;margin:16px 0 7px}select,textarea{width:100%;padding:12px;border:1px solid #cbd2dc;border-radius:7px;font:inherit}textarea{min-height:100px}.button{display:inline-block;background:#102855;color:white;padding:12px 17px;border:0;border-radius:7px;text-decoration:none;font-weight:bold;cursor:pointer;margin-top:18px}.muted{color:#697386;font-size:13px}.notice{padding:12px;background:#edf7ef;border-radius:8px;margin:16px 0}.error{color:#a12626;margin-top:8px}.rule{background:#f4f5f8;padding:14px;border-radius:8px;line-height:1.6}.history{border-top:1px solid #e5e7eb;margin-top:20px;padding-top:16px}
</style></head><body>
<header><strong>NAWARA — STUDENT CARE &amp; PROTECTION</strong></header>
<main>
<a class="back" href="{{ route('admin.students.index') }}">← Kembali ke Data Murid</a>
<section class="panel">
<h1>Penempatan & Mutasi Kelas</h1>
<p><strong>{{ $student->user?->name }}</strong> · NIS {{ $student->nis }}</p>
<p class="muted">Jalur program: {{ $student->program === 'bilingual' ? 'Bilingual' : 'Reguler' }}. Jalur ini dikunci sampai murid lulus kelas IX.</p>
@if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="rule">Kelas tujuan hanya menampilkan kelas aktif dengan jalur program yang sama. Kapasitas maksimum setiap kelas adalah 40 murid. Riwayat kelas sebelumnya tetap disimpan.</div>
@if($isCounselor)
<form method="POST" action="{{ route('admin.students.placement.store', $student) }}">
@csrf
<label for="school_class_id">Kelas tujuan</label>
<select id="school_class_id" name="school_class_id" required>
<option value="">Pilih kelas</option>
@foreach($classes as $class)
<option value="{{ $class->id }}" @selected(old('school_class_id') == $class->id) @disabled($currentHistory && $currentHistory->school_class_id == $class->id)>
{{ $class->name }} · Kelas {{ $class->grade_level }} · {{ $class->academicYear?->name }} · {{ $class->active_student_count }}/{{ min($class->capacity, 40) }} murid
</option>
@endforeach
</select>
<label for="reason">Alasan penempatan/mutasi (opsional, catatan internal)</label>
<textarea id="reason" name="reason" maxlength="1000" placeholder="Tidak ditampilkan kepada murid atau wali murid.">{{ old('reason') }}</textarea>
<button class="button" type="submit">Simpan Penempatan / Mutasi</button>
</form>
@else
<div class="rule">Mode pemantauan Admin: penempatan dan riwayat kelas hanya dapat dilihat, tidak dapat diubah.</div>
@endif
@if($currentHistory)
<div class="history">
<h2>Catatan Internal Aktif</h2>
@if($isCounselor)
<form method="POST" action="{{ route('admin.students.placement.reason', [$student, $currentHistory]) }}">
@csrf @method('PATCH')
<label for="reason_update">Alasan</label>
<textarea id="reason_update" name="reason" maxlength="1000">{{ old('reason', $currentHistory->reason) }}</textarea>
<button class="button" type="submit">Perbarui Catatan</button>
</form>
@else
<p class="muted">Catatan internal hanya dapat diubah oleh Guru BK.</p>
@endif
</div>
@endif
</section></main></body></html>
