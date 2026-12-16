<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Penanganan Pengaduan</title></head>
<body style="font-family:Arial;background:#F8F7F1;padding:24px">
<main style="max-width:900px;margin:auto">
<a href="{{ auth()->user()->role === 'admin' ? (($isAdminReadOnly ?? false) ? route('admin.complaints.monitoring') : route('admin.complaints.index')) : route('guru-bk.complaints.index') }}">← Daftar</a>
<h1>{{ $complaint->reference_number }} — {{ $complaint->title }}</h1>
<p>Murid: {{ $complaint->student->user->name }}</p>
<p>{{ $complaint->description }}</p>
<p>
    <a href="{{ auth()->user()->role === 'admin' ? route('admin.complaints.archive',$complaint) : route('guru-bk.complaints.archive',$complaint) }}">Unduh arsip kasus (CSV)</a>
    @if($complaint->attachment_path)
        | <a href="{{ auth()->user()->role === 'admin' ? route('admin.complaints.evidence',$complaint) : route('guru-bk.complaints.evidence',$complaint) }}">Unduh bukti privat</a>
    @endif
</p>
@if($errors->any())
    <ul>
    @foreach($errors->all() as $e)
        <li>{{ $e }}</li>
    @endforeach
    </ul>
@endif
@if(!($isAdminReadOnly ?? false))
<form method="POST" action="{{ auth()->user()->role === 'admin' ? route('admin.complaints.update',$complaint) : route('guru-bk.complaints.update',$complaint) }}">
    @csrf
    @method('PATCH')
    <h3>Perkembangan</h3>
    <select name="status">
        <option value="in_review">Sedang ditangani</option>
        <option value="waiting_student">Menunggu murid</option>
        <option value="resolved">Selesai</option>
    </select>
    <p>Ringkasan untuk murid<textarea name="public_summary" rows="4" style="width:100%">{{ $complaint->public_summary }}</textarea></p>
    <p>Catatan internal BK<textarea name="internal_notes" rows="4" style="width:100%">{{ $complaint->internal_notes }}</textarea></p>
    <button>Simpan</button>
</form>
<hr>
<h3>Eskalasi kepada Kepala Sekolah</h3>
<form method="POST" action="{{ auth()->user()->role === 'admin' ? route('admin.complaints.escalate',$complaint) : route('guru-bk.complaints.escalate',$complaint) }}">
    @csrf
    <textarea name="escalation_note" minlength="20" required rows="4" style="width:100%" placeholder="Alasan eskalasi"></textarea>
    <p><button>Eskalasi Kasus</button></p>
</form>
@else
<p><strong>Mode pemantauan Admin:</strong> Anda dapat melihat detail dan mengunduh arsip/bukti. Perubahan penanganan tetap dilakukan petugas yang ditugaskan.</p>
@endif
</main></body></html>