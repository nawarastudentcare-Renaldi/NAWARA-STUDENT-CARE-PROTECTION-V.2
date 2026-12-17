<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $authorizedAdminId = \\App\\Models\\StoryIdentitySetting::query()
            ->whereKey(1)
            ->value('authorized_admin_user_id');

        abort_unless(
            $authorizedAdminId !== null
            && (int) $authorizedAdminId === (int) $request->user()->id,
            403,
            'Riwayat audit lengkap hanya dapat diakses Admin Utama yang ditunjuk.'
        );

        $filters = $request->validate([
            'event' => ['nullable', 'string', 'max:120'],
            'actor_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $logs = AuditLog::query()
            ->with('actor')
            ->when($filters['event'] ?? null, fn ($query, $event) => $query->where('event', 'like', '%' . $event . '%'))
            ->when($filters['actor_user_id'] ?? null, fn ($query, $actorId) => $query->where('actor_user_id', $actorId))
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString();

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'audit_log.viewed',
            'subject_type' => AuditLog::class,
            'subject_id' => null,
            'old_values' => [],
            'new_values' => [
                'filters' => $filters,
                'page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total_records' => $logs->total(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('admin.audit.index', compact('logs', 'filters'));
    }
}
