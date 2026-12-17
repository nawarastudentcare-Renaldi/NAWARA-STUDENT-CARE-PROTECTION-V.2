<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Detail Ruang Cerita | NAWARA</title>
<style>
body{font-family:Arial;background:#F8F7F1;color:#263247;margin:0;padding:24px}
header,.card{background:#fff;border-radius:10px;padding:20px;margin:14px auto;max-width:900px}
header{background:#102855;color:#fff;border-bottom:4px solid #D9B64F}
.message{padding:13px;border-radius:8px;background:#f1f3f7;margin:10px 0;overflow-wrap:anywhere}
small,.muted{color:#697386}a{color:#102855}
.notice{background:#fff8df;padding:12px;border-radius:8px}
</style></head>
<body>
<header><h1>Detail Ruang Cerita</h1><p>#{{ $conversation->id }} · {{ $conversation->is_anonymous ? 'Murid Anonim' : ($conversation->student?->user?->name ?? 'Data murid tidak tersedia') }}</p></header>
<main class="card">
<p>Guru BK penerima: {{ $conversation->counselor?->user?->name ?? 'Petugas tidak tersedia' }}<br>Status: {{ str_replace('_',' ',$conversation->status) }}<br>Dibuat: {{ $conversation->created_at->format('d/m/Y H:i') }}</p>
@if($conversation->is_anonymous)
<p class="notice">Identitas murid tetap dirahasiakan. Pembukaan identitas memerlukan kode rahasia khusus, alasan pemeriksaan, dan pencatatan audit. Maksimal lima percobaan dalam 15 menit.</p>
<form method="POST" action="{{ route('admin.stories.identity.reveal', $conversation) }}" class="notice">
    @csrf
    <h2>Pembukaan Identitas Anonim</h2>
    <label for="reason">Alasan pemeriksaan (wajib)</label>
    <textarea id="reason" name="reason" minlength="15" maxlength="1000" required>{{ old('reason') }}</textarea>
    @error('reason')<p role="alert">{{ $message }}</p>@enderror
    <label for="secret_code">Kode rahasia khusus</label>
    <input id="secret_code" name="secret_code" type="password" minlength="8" maxlength="255" autocomplete="off" required>
    @error('secret_code')<p role="alert">{{ $message }}</p>@enderror
    <button type="submit">Verifikasi dan Buka Identitas</button>
</form>
@endif
<section class="notice"><strong>Pemantauan Admin</strong><p>Admin dapat membaca isi percakapan untuk pemantauan dan memastikan tindak lanjut. Identitas murid anonim tetap tersembunyi pada halaman ini dan hanya dapat dibuka melalui prosedur khusus dengan alasan serta pencatatan audit.</p></section>
@if($conversation->counselor && ($conversation->counselor->employment_status !== 'active' || $conversation->counselor->user?->role !== 'guru_bk' || $conversation->counselor->user?->status !== 'approved') && ! $conversation->closed_at)
<section class="notice">
    <h2>Penanganan oleh Admin Pengganti</h2>
    <p>Guru BK yang ditugaskan sedang tidak aktif. Admin dapat membantu menangani percakapan ini. Tindakan akan dicatat sebagai tindakan Admin pengganti.</p>
    <form method="POST" action="{{ route('admin.stories.substitute-reply', $conversation) }}">
        @csrf
        <label for="substitute-message">Balasan kepada murid</label>
        <textarea id="substitute-message" name="message" minlength="1" maxlength="10000" required></textarea>
        <button type="submit">Kirim Balasan sebagai Admin Pengganti</button>
    </form>
    <form method="POST" action="{{ route('admin.stories.substitute-close', $conversation) }}">
        @csrf
        <label for="substitute-closing-note">Catatan penutupan (opsional)</label>
        <textarea id="substitute-closing-note" name="closing_note" maxlength="2000"></textarea>
        <button type="submit">Tutup Percakapan sebagai Admin Pengganti</button>
    </form>
</section>
@endif
<h2>Riwayat Percakapan</h2>
@forelse($conversation->messages as $message)
<div class="message"><strong>@if($conversation->is_anonymous){{ $message->sender_user_id === $conversation->student?->user_id ? 'Murid (Anonim)' : ($conversation->counselor?->user?->name ?? 'Guru BK') }}@else{{ $message->sender?->name ?? 'Pengguna' }}@endif</strong><p>{{ $message->message }}</p><small>{{ $message->created_at->format('d/m/Y H:i') }}</small></div>
@empty
<p class="muted">Belum ada pesan.</p>
@endforelse
<p class="muted">Setiap tindakan Admin sebagai petugas pengganti hanya tersedia saat Guru BK yang ditugaskan tidak aktif dan selalu dicatat dalam audit.</p>
<p><a href="{{ route('admin.stories.anonymous.index') }}">← Kembali ke daftar Ruang Cerita</a></p>
</main></body></html>