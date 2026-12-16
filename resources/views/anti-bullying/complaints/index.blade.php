<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kasus Tim</title></head>
<body style="font-family:Arial;background:#F8F7F1;padding:24px">
<main style="max-width:1000px;margin:auto">
<a href="{{ route('anti-bullying.dashboard') }}">← Dashboard</a>
<h1>Kasus yang Ditugaskan kepada Anda</h1>
@if(session('success'))
    <p>{{ session('success') }}</p>
@endif
@forelse($complaints as $c)
    <article style="background:white;padding:18px;margin:12px 0">
        <b>{{ $c->reference_number }} — {{ $c->title }}</b>
        <p>Murid: {{ $c->student->user->name }}</p>
        <p>{{ $c->description }}</p>
        <p>Alasan eskalasi: {{ $c->escalation_note }}</p>
        @if($c->attachment_path)
            <p><a href="{{ route('anti-bullying.complaints.evidence',$c) }}">Unduh bukti privat</a></p>
        @endif
        @foreach($c->teamAssignments->where('staff_profile_id',auth()->user()->staffProfile->id)->whereNull('ended_at') as $assignment)
            <form method="POST" action="{{ route('anti-bullying.complaints.update',$assignment) }}">
                @csrf
                @method('PATCH')
                <label>Perkembangan penanganan</label><br>
                <select name="status">
                    <option value="in_progress">Sedang ditangani</option>
                    <option value="completed">Selesai oleh Tim</option>
                </select>
                <p><textarea name="progress_note" minlength="10" required rows="3" style="width:100%" placeholder="Catatan perkembangan untuk Kepala Sekolah">{{ $assignment->progress_note }}</textarea></p>
                <button>Simpan Perkembangan</button>
            </form>
        @endforeach
    </article>
@empty
    <p>Belum ada kasus yang ditugaskan.</p>
@endforelse
{{ $complaints->links() }}
</main></body></html>