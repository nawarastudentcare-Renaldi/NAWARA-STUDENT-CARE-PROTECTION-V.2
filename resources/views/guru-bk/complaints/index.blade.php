<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pengaduan Ditugaskan</title></head>
<body style="font-family:Arial;background:#F8F7F1;padding:24px">
<main style="max-width:1000px;margin:auto">
<a href="{{ auth()->user()->role === 'admin' ? route('admin.dashboard') : route('guru-bk.dashboard') }}">← Dashboard</a>
<h1>Pengaduan Formal Ditugaskan</h1>
@foreach(auth()->user()->unreadNotifications as $notification)
    @if($notification->type === 'formal_complaint_retention_reminder')
        <aside style="background:#fff4d6;padding:14px;margin:12px 0;border-left:4px solid #D9B64F">
            <strong>{{ $notification->data['title'] }}</strong>
            <p>{{ $notification->data['message'] }}</p>
            <small>Nomor: {{ $notification->data['reference_number'] }}</small>
            <p><a href="{{ auth()->user()->role === 'admin' ? route('admin.complaints.archive',$notification->data['formal_complaint_id']) : route('guru-bk.complaints.archive',$notification->data['formal_complaint_id']) }}">Unduh arsip pengaduan (CSV)</a></p>
        </aside>
    @endif
@endforeach
@if(session('success'))
    <p>{{ session('success') }}</p>
@endif
@forelse($complaints as $c)
    <article style="background:white;padding:18px;margin:12px 0">
        <b>{{ $c->reference_number }} — {{ $c->title }}</b>
        <p>Murid: {{ $c->student->user->name }} | Status: {{ $c->status }}</p>
        <a href="{{ auth()->user()->role === 'admin' ? route('admin.complaints.show',$c) : route('guru-bk.complaints.show',$c) }}">Buka penanganan →</a>
    </article>
@empty
    <p>Tidak ada pengaduan aktif.</p>
@endforelse
{{ $complaints->links() }}
</main></body></html>