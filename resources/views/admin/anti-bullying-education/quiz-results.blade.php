<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Evaluasi Edukasi Anti-Bullying | NAWARA</title>
<style>
:root{--navy:#102855;--gold:#D9B64F;--ivory:#F8F7F1;--ink:#263247;--muted:#697386}
*{box-sizing:border-box}body{font-family:Arial,sans-serif;background:var(--ivory);color:var(--ink);margin:0;padding:22px;line-height:1.55}
main{max-width:1120px;margin:auto;background:#fff;padding:24px;border-radius:12px}h1,h2{color:var(--navy)}a{color:var(--navy)}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:20px 0}.card{padding:18px;border:1px solid #e4e7ed;border-top:4px solid var(--gold);border-radius:9px}.value{font-size:27px;font-weight:bold;color:var(--navy)}.muted{color:var(--muted);font-size:13px}
.table-wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;min-width:600px}td,th{text-align:left;padding:11px;border-bottom:1px solid #e4e6eb}th{background:#f2f4f8;color:var(--navy)}
.note{padding:14px;background:#f7f6f0;border-radius:8px}
</style></head>
<body><main>
<h1>Evaluasi Edukasi Anti-Bullying</h1>
<p>Ringkasan ini membantu sekolah mengevaluasi pemahaman murid. Nilai kuis bukan alat untuk memberi label, menghukum, atau menyimpulkan karakter murid.</p>
<p><a href="{{ route('admin.anti-bullying-education.index') }}">← Kembali ke materi edukasi</a></p>
<section class="cards">
<div class="card"><div class="muted">Total pengerjaan</div><div class="value">{{ number_format((int) $summary->attempt_count) }}</div></div>
<div class="card"><div class="muted">Murid yang mengikuti</div><div class="value">{{ number_format((int) $summary->student_count) }}</div></div>
<div class="card"><div class="muted">Rata-rata nilai</div><div class="value">{{ $summary->average_percentage === null ? '—' : number_format((float) $summary->average_percentage, 1).'%' }}</div></div>
</section>
<h2>Ringkasan per Kelas</h2>
<div class="table-wrap"><table><thead><tr><th>Kelas</th><th>Murid ikut</th><th>Jumlah pengerjaan</th><th>Rata-rata nilai</th></tr></thead><tbody>
@forelse($byClass as $class)<tr><td>{{ $class->class_name }}</td><td>{{ $class->students }}</td><td>{{ $class->attempts }}</td><td>{{ number_format((float) $class->average_percentage, 1) }}%</td></tr>
@empty<tr><td colspan="4">Belum ada data kelas untuk ditampilkan.</td></tr>@endforelse
</tbody></table></div>
<p class="note">Catatan: satu murid dapat mengerjakan kuis lebih dari sekali. Rata-rata kelas dihitung dari seluruh percobaan yang tercatat, bukan hanya nilai terbaik. Data kelas mengikuti penempatan kelas aktif saat laporan dibuka.</p>
<h2>Riwayat Pengerjaan</h2>
<div class="table-wrap"><table><thead><tr><th>Murid</th><th>Username</th><th>Nilai</th><th>Waktu</th></tr></thead><tbody>
@forelse($attempts as $attempt)<tr><td>{{ $attempt->user->name }}</td><td>{{ $attempt->user->username }}</td><td>{{ $attempt->score }}/{{ $attempt->total_questions }}</td><td>{{ $attempt->completed_at->format('d/m/Y H:i') }}</td></tr>
@empty<tr><td colspan="4">Belum ada hasil kuis.</td></tr>@endforelse
</tbody></table></div>
{{ $attempts->links() }}
</main></body></html>