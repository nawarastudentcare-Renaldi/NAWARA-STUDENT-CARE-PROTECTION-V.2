<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Impor Murid | NAWARA</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F8F7F1;color:#263247;font-family:Arial,sans-serif}header{background:#102855;color:#fff;padding:22px 28px;border-bottom:4px solid #D9B64F}header strong{font-size:22px;letter-spacing:2px}header small{display:block;margin-top:5px;color:#e7dfc7}main{max-width:900px;margin:30px auto;padding:0 20px}.back{color:#102855;text-decoration:none}h1{color:#102855;font-size:25px;margin:20px 0}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px;margin-top:18px}.step{display:flex;gap:12px;margin:15px 0;align-items:flex-start}.num{background:#102855;color:white;border-radius:50%;min-width:28px;height:28px;text-align:center;padding-top:6px;font-size:13px}.muted{color:#697386;font-size:13px;line-height:1.6}.button{display:inline-block;background:#102855;color:white;border:0;border-radius:8px;padding:12px 16px;text-decoration:none;font-weight:bold;cursor:pointer}input[type=file]{width:100%;padding:14px;border:1px dashed #aab3c2;border-radius:8px;margin:10px 0}.error{background:#fff0ee;border:1px solid #efc0ba;color:#9c2a20;padding:12px;border-radius:8px;margin:14px 0}.hint{background:#f4f6fa;border-left:3px solid #D9B64F;padding:13px;margin:16px 0;font-size:13px;line-height:1.6}.actions{display:flex;gap:10px;flex-wrap:wrap}
</style></head><body><header><strong>NAWARA</strong><small>STUDENT CARE &amp; PROTECTION</small></header><main>
<a class="back" href="{{ route('admin.students.index') }}">← Kembali ke Data Murid</a><h1>Impor Data Murid</h1>
<div class="panel">
<p class="muted">Impor mendukung file Excel .xlsx dan CSV. Data tidak langsung disimpan: sistem akan memeriksa dan menampilkan pratinjau terlebih dahulu.</p>
@if($errors->any())<div class="error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="step"><span class="num">1</span><div><strong>Unduh template</strong><p class="muted">Isi kolom sesuai format. File CSV template dapat dibuka dan diedit menggunakan Microsoft Excel atau aplikasi spreadsheet lainnya.</p><a class="button" href="{{ route('admin.students.import.template') }}">Unduh Template CSV</a></div></div>
<div class="hint"><strong>Kolom wajib:</strong> nama, nis, username, jenis_kelamin (L/P), tanggal_lahir (YYYY-MM-DD atau kosong), program (bilingual/regular), kelas, tahun_ajaran. Nama kelas dan tahun ajaran harus sama persis dengan data di NAWARA.</div>
<div class="step"><span class="num">2</span><div><strong>Unggah dan periksa</strong><p class="muted">Maksimal 5 MB. Pastikan semua data murid dan penempatan kelas sudah benar.</p>
<form method="POST" action="{{ route('admin.students.import.preview') }}" enctype="multipart/form-data">@csrf
<input type="file" name="file" accept=".xlsx,.csv,.txt" required>
<div class="actions"><button class="button" type="submit">Unggah &amp; Pratinjau</button><a class="button" style="background:#edf0f5;color:#102855" href="{{ route('admin.students.index') }}">Batal</a></div>
</form></div></div>
</div></main></body></html>