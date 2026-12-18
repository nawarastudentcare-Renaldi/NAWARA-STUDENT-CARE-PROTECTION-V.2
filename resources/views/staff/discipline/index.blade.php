<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Poin Pelanggaran | NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--ink:#263247;--muted:#697386}*{box-sizing:border-box}body{margin:0;padding:20px;background:var(--i);font-family:Arial;color:var(--ink)}main{max-width:1100px;margin:auto}header,.panel{background:#fff;border-radius:10px;padding:20px;margin:14px 0}header{background:var(--n);color:#fff;border-bottom:4px solid var(--g)}h1,h2{color:var(--n)}header h1{color:#fff}.muted{color:var(--muted);font-size:12px}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:650px}th,td{text-align:left;padding:12px;border-bottom:1px solid #e5e7eb;font-size:13px}th{background:#f1f3f7;color:var(--n)}a{color:var(--n)}.level{display:inline-block;padding:5px 9px;border-radius:20px;font-size:12px;font-weight:bold}.green{background:#e5f4e9;color:#176536}.yellow{background:#fff2cf;color:#805800}.red{background:#fde7e7;color:#9b2020}
</style></head><body><main>
<header><h1>Poin Pelanggaran & Skorsing</h1><p>Pencatatan internal untuk Admin dan Guru BK. Rincian poin tidak ditampilkan kepada murid maupun wali murid.</p></header>
<p><a href="{{ route(auth()->user()->role === 'admin' ? 'admin.dashboard' : 'guru-bk.dashboard') }}">← Kembali ke Dashboard</a></p>
@if($isAdminUtamaReadOnly)<p class="muted">Mode Admin Utama: pemantauan baca-saja. Anda dapat melihat ringkasan dan rincian pembinaan, tetapi tidak dapat mengubah catatan atau keputusan.</p>@endif
<section class="panel"><h2>Daftar Murid</h2><p class="muted">Hijau: di bawah 30 poin · Kuning: 30–49 poin · Merah: 50 poin atau lebih. Poin dihitung hanya dari catatan yang telah terverifikasi.</p>
<div class="table-wrap"><table><thead><tr><th>Murid</th><th>NIS</th><th>Kelas aktif</th><th>Total poin terverifikasi</th><th>Status pembinaan</th><th></th></tr></thead><tbody>
@forelse($students as $student)
<tr><td>{{ $student->user?->name ?? 'Akun tidak tersedia' }}</td><td>{{ $student->nis }}</td><td>{{ $student->classHistories->first()?->schoolClass?->name ?? 'Belum ditempatkan' }}</td><td>{{ (int)($student->verified_violation_points ?? 0) }}</td><td><span class="level {{ $student->discipline_level['class'] }}">{{ $student->discipline_level['label'] }}</span></td><td><a href="{{ route('staff.discipline.show',$student) }}">Kelola catatan →</a></td></tr>
@empty<tr><td colspan="6">Belum ada data murid.</td></tr>@endforelse
</tbody></table></div>{{ $students->links() }}</section>
</main></body></html>
