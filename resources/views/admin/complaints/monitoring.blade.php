<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pemantauan Pengaduan | NAWARA</title>
    <style>
        body{font-family:Arial,sans-serif;background:#F8F7F1;color:#263247;margin:0;padding:22px}
        header,.card{background:#fff;border-radius:10px;padding:20px;margin:14px auto;max-width:1050px}
        header{background:#102855;color:#fff;border-bottom:4px solid #D9B64F}
        .item{border-bottom:1px solid #ddd;padding:16px 0}
        .muted{color:#697386;font-size:13px;line-height:1.5}
        a{color:#102855}
        .tag{display:inline-block;background:#eef1f7;padding:5px 8px;border-radius:5px;font-size:12px}
        .team-progress{background:#f8f7f1;padding:12px;border-radius:8px;margin:10px 0}
    </style>
</head>
<body>
<header>
    <h1>Pemantauan Seluruh Pengaduan Formal</h1>
    <p>Admin dapat memantau status, murid, petugas penanggung jawab, serta perkembangan Tim Anti-Bullying. Pengelolaan isi kasus hanya dapat dilakukan Admin sebagai petugas pengganti jika kasus memang ditugaskan kepadanya. Admin tidak dapat mengubah penugasan.</p>
</header>
<main class="card">
    @forelse($complaints as $c)
        <article class="item">
            <h3>{{ $c->reference_number }} — {{ $c->title }}</h3>
            <p>
                Murid: {{ $c->student?->user?->name ?? 'Data murid tidak tersedia' }}<br>
                Petugas: {{ $c->assignee?->name ?? 'Belum tersedia' }}<br>
                <span class="tag">{{ str_replace('_', ' ', ucfirst($c->status)) }}</span>
            </p>
            <p class="muted">Dibuat: {{ $c->created_at->format('d/m/Y H:i') }}</p>

            @if($c->teamAssignments->isNotEmpty())
                <section>
                    <strong>Perkembangan Tim Anti-Bullying</strong>
                    @foreach($c->teamAssignments as $assignment)
                        <div class="team-progress">
                            <strong>{{ $assignment->staffProfile?->user?->name ?? 'Petugas tidak tersedia' }}</strong>
                            <p class="muted">
                                Status: {{ str_replace('_', ' ', ucfirst($assignment->status)) }}<br>
                                {{ $assignment->progress_note ?: 'Belum ada catatan perkembangan.' }}
                            </p>
                        </div>
                    @endforeach
                </section>
            @endif

            @if($c->assigned_to_user_id === auth()->id())
                <a href="{{ route('admin.complaints.show', $c) }}">Buka penanganan yang ditugaskan →</a>
            @else
                <a href="{{ route('admin.complaints.show', $c) }}">Lihat detail dan unduh arsip/bukti (mode pemantauan) →</a>
                <p class="muted">Kasus ini tidak ditugaskan kepada akun Admin ini. Perubahan penanganan tetap dilakukan petugas yang ditugaskan.</p>
            @endif
        </article>
    @empty
        <p>Belum ada pengaduan.</p>
    @endforelse

    {{ $complaints->links() }}
    <p><a href="{{ route('admin.dashboard') }}">← Kembali ke dashboard Admin</a></p>
</main>
</body>
</html>
