<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Permohonan Pembukaan Identitas | NAWARA</title>
<style>
body{font-family:Arial,sans-serif;background:#F8F7F1;color:#263247;margin:0;padding:24px}
header,main{max-width:760px;margin:14px auto;background:#fff;border-radius:12px;padding:22px}
header{background:#102855;color:#fff;border-bottom:4px solid #D9B64F}
label{display:block;font-weight:700;margin:16px 0 7px}
textarea,input{box-sizing:border-box;width:100%;padding:12px;border:1px solid #cbd2dc;border-radius:7px;font:inherit}
textarea{min-height:150px}
button{margin-top:18px;background:#102855;color:#fff;border:0;border-radius:7px;padding:12px 18px;font-weight:700}
.notice{background:#fff8df;padding:13px;border-radius:8px}
.error{color:#a12626}
a{color:#102855}
</style>
</head>
<body>
<header><h1>Permohonan Pembukaan Identitas Anonim</h1><p>Ruang Cerita #{{ $conversation->id }}</p></header>
<main>
<p class="notice">Permohonan ini ditujukan kepada Admin Utama. Identitas murid tetap tersembunyi sampai Admin Utama memeriksa dokumen dan menyetujui permohonan. Lampirkan dokumen resmi sekolah yang ditandatangani Kepala Sekolah; stempel sekolah dianjurkan.</p>
@if($errors->any())<div class="error" role="alert"><strong>Periksa kembali isian:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('admin.stories.identity-requests.store', $conversation) }}" enctype="multipart/form-data">
@csrf
<label for="reason">Alasan dan urgensi pembukaan identitas</label>
<textarea id="reason" name="reason" minlength="15" maxlength="2000" required>{{ old('reason') }}</textarea>
<label for="document">Dokumen resmi sekolah (PDF, maksimal 10 MB)</label>
<input id="document" name="document" type="file" accept="application/pdf,.pdf" required>
<button type="submit">Kirim Permohonan kepada Admin Utama</button>
</form>
<p><a href="{{ route('admin.stories.show', $conversation) }}">← Kembali ke percakapan</a></p>
</main>
</body>
</html>
