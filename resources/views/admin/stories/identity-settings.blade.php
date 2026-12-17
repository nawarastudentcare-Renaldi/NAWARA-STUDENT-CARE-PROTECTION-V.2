<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pengaturan Kode Rahasia | NAWARA</title>
<style>
*{box-sizing:border-box}body{font-family:Arial,sans-serif;background:#F8F7F1;color:#263247;margin:0;padding:24px}
main{max-width:720px;margin:30px auto}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:24px}
header{background:#102855;color:#fff;border-bottom:4px solid #D9B64F;border-radius:12px;padding:22px;margin-bottom:18px}
h1{margin:0 0 8px;font-size:24px}p{line-height:1.6}.muted{color:#697386}.notice{background:#fff8df;padding:13px;border-radius:8px}
label{display:block;font-weight:600;margin:16px 0 7px}input{width:100%;padding:12px;border:1px solid #cbd2df;border-radius:7px;font-size:16px}
button{margin-top:20px;background:#102855;color:#fff;border:0;padding:12px 18px;border-radius:7px;font-weight:600;cursor:pointer}
.error{color:#a32626;margin:6px 0}.success{background:#eaf6ed;padding:12px;border-radius:7px;color:#205b32}
a{color:#102855}
</style></head>
<body><main>
<header><h1>Pengaturan Kode Rahasia Admin</h1><p>Pengamanan pembukaan identitas murid anonim pada Ruang Cerita NAWARA.</p></header>
<section class="panel">
@if(session('success'))<p class="success">{{ session('success') }}</p>@endif
@if($authorizedAdmin)
<p class="notice"><strong>Admin berwenang:</strong> {{ $authorizedAdmin->name }} ({{ $authorizedAdmin->username }}). Hanya akun ini yang dapat membuka identitas anonim dan mengelola kode rahasia.</p>
@else
<p class="notice">Admin yang menyelesaikan pengaturan awal akan ditetapkan sebagai Admin berwenang untuk pembukaan identitas anonim.</p>
@endif
@if($configured)
<p class="notice">Kode rahasia sudah aktif. Untuk menggantinya, masukkan kode saat ini lalu buat kode baru.</p>
@else
<p class="notice">Kode rahasia belum diatur. Ini adalah pengaturan awal; Admin dapat membuat kode pertama tanpa kode lama. Setelah tersimpan, setiap perubahan wajib memverifikasi kode yang sedang aktif.</p>
@endif
<form method="POST" action="{{ route('admin.story-identity-settings.update') }}">
@csrf
@method('PUT')
@if($configured)
<label for="current_code">Kode rahasia saat ini</label>
<input id="current_code" name="current_code" type="password" minlength="8" maxlength="255" autocomplete="current-password" required>
@error('current_code')<p class="error">{{ $message }}</p>@enderror
@endif
<label for="new_code">Kode rahasia baru</label>
<input id="new_code" name="new_code" type="password" minlength="12" maxlength="255" autocomplete="new-password" required>
@error('new_code')<p class="error">{{ $message }}</p>@enderror
<label for="new_code_confirmation">Konfirmasi kode rahasia baru</label>
<input id="new_code_confirmation" name="new_code_confirmation" type="password" minlength="12" maxlength="255" autocomplete="new-password" required>
@error('new_code_confirmation')<p class="error">{{ $message }}</p>@enderror
<p class="muted">Gunakan minimal 12 karakter. Kode tidak ditampilkan kembali setelah disimpan dan hanya hash yang tersimpan di sistem.</p>
<button type="submit">{{ $configured ? 'Ganti Kode Rahasia' : 'Aktifkan Kode Rahasia' }}</button>
</form>

@if($authorizedAdmin && $eligibleAdmins->isNotEmpty())
<hr style="border:0;border-top:1px solid #e5e7eb;margin:24px 0">
<h2 style="font-size:18px">Alihkan Kewenangan Admin</h2>
<p class="muted">Gunakan saat pergantian petugas. Hanya Admin berwenang saat ini yang dapat melakukan pengalihan. Kode rahasia tetap sama.</p>
<form method="POST" action="{{ route('admin.story-identity-settings.transfer') }}">
@csrf
<label for="new_admin_id">Admin penerima kewenangan</label>
<select id="new_admin_id" name="new_admin_id" required style="width:100%;padding:12px;border:1px solid #cbd2df;border-radius:7px;font-size:16px">
<option value="">Pilih Admin</option>
@foreach($eligibleAdmins as $admin)
<option value="{{ $admin->id }}" @selected(old('new_admin_id') == $admin->id)>{{ $admin->name }} ({{ $admin->username }})</option>
@endforeach
</select>
@error('new_admin_id')<p class="error">{{ $message }}</p>@enderror
<label for="transfer_current_code">Verifikasi kode rahasia saat ini</label>
<input id="transfer_current_code" name="current_code" type="password" minlength="8" maxlength="255" autocomplete="current-password" required>
@error('current_code')<p class="error">{{ $message }}</p>@enderror
<label for="transfer_reason">Alasan pengalihan</label>
<textarea id="transfer_reason" name="reason" minlength="10" maxlength="1000" required style="width:100%;padding:12px;border:1px solid #cbd2df;border-radius:7px;font:inherit">{{ old('reason') }}</textarea>
@error('reason')<p class="error">{{ $message }}</p>@enderror
<button type="submit" onclick="return confirm('Alihkan kewenangan kepada Admin yang dipilih? Anda tidak lagi dapat mengelola kode atau membuka identitas anonim setelah pengalihan.')">Alihkan Kewenangan</button>
</form>
@endif

<p><a href="{{ route('admin.stories.anonymous.index') }}">← Kembali ke Ruang Cerita</a></p>
</section></main></body></html>
