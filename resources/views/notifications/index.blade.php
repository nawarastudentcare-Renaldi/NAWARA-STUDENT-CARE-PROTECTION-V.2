<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Notifikasi | NAWARA</title>
<style>
:root{--n:#102855;--g:#D9B64F;--i:#F8F7F1;--m:#687386}*{box-sizing:border-box}body{margin:0;padding:18px;background:var(--i);font-family:Arial;color:#263247}main{max-width:850px;margin:auto}header,.item{background:white;border-radius:10px;padding:18px;margin:12px 0}header{background:var(--n);color:white;border-bottom:4px solid var(--g)}h1{margin:0;color:white}.muted{font-size:12px;color:var(--m)}.item.unread{border-left:4px solid var(--g)}button{border:0;border-radius:6px;background:var(--n);color:white;padding:10px 14px}a{color:var(--n)}
</style></head><body><main>
<header><h1>Notifikasi</h1><p>{{ $unreadCount }} notifikasi belum dibaca</p></header>
<p><a href="{{ route('dashboard') }}">← Kembali ke Dashboard</a></p>
@if(session('status'))<p>{{ session('status') }}</p>@endif
@if($unreadCount)<form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button type="submit">Tandai semua dibaca</button></form>@endif
@forelse($notifications as $notification)
<article class="item {{ $notification->read_at ? '' : 'unread' }}">
<strong>{{ $notification->data['title'] ?? 'Pemberitahuan NAWARA' }}</strong>
<p>{{ $notification->data['message'] ?? '' }}</p>
<p class="muted">{{ $notification->created_at?->format('d/m/Y H:i') }} · {{ $notification->read_at ? 'Sudah dibaca' : 'Belum dibaca' }}</p>
@if(!$notification->read_at)<form method="POST" action="{{ route('notifications.read', $notification->id) }}">@csrf<button type="submit">Buka dan tandai dibaca</button></form>
@elseif(!empty($notification->data['url']) && is_string($notification->data['url']) && str_starts_with($notification->data['url'], '/') && !str_starts_with($notification->data['url'], '//'))<a href="{{ $notification->data['url'] }}">Buka terkait</a>@endif
</article>
@empty<p>Belum ada notifikasi.</p>@endforelse
{{ $notifications->links() }}
</main></body></html>
