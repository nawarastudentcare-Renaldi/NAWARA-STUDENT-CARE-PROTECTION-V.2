<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ViolationCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ViolationCatalogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);

        $catalog = ViolationCatalog::query()
            ->with('creator')
            ->orderBy('category')
            ->paginate(30);

        return view('admin.violation-catalog.index', compact('catalog'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);

        $data = $request->validate([
            'category' => ['required', 'string', 'min:3', 'max:120', 'unique:violation_catalog,category'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'points' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $item = ViolationCatalog::query()->create($data + [
                'is_active' => true,
                'created_by_user_id' => $request->user()->id,
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'violation_catalog.created',
                'subject_type' => ViolationCatalog::class,
                'subject_id' => $item->id,
                'old_values' => [],
                'new_values' => [
                    'category' => $item->category,
                    'points' => $item->points,
                    'is_active' => true,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.violation-catalog.index')
            ->with('status', 'Katalog pelanggaran berhasil ditambahkan.');
    }

    public function update(Request $request, ViolationCatalog $catalog): RedirectResponse
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);

        $data = $request->validate([
            'category' => ['required', 'string', 'min:3', 'max:120', Rule::unique('violation_catalog', 'category')->ignore($catalog->id)],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'points' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        DB::transaction(function () use ($request, $catalog, $data) {
            $locked = ViolationCatalog::query()->lockForUpdate()->findOrFail($catalog->id);
            $old = $locked->only(['category', 'description', 'points', 'is_active']);
            $locked->update($data);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'violation_catalog.updated',
                'subject_type' => ViolationCatalog::class,
                'subject_id' => $locked->id,
                'old_values' => $old,
                'new_values' => $locked->only(['category', 'description', 'points', 'is_active']),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.violation-catalog.index')
            ->with('status', 'Katalog pelanggaran berhasil diperbarui.');
    }

    public function toggle(Request $request, ViolationCatalog $catalog): RedirectResponse
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);

        DB::transaction(function () use ($request, $catalog) {
            $locked = ViolationCatalog::query()->lockForUpdate()->findOrFail($catalog->id);
            $old = ['is_active' => $locked->is_active];
            $locked->forceFill(['is_active' => ! $locked->is_active])->save();

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'violation_catalog.status_changed',
                'subject_type' => ViolationCatalog::class,
                'subject_id' => $locked->id,
                'old_values' => $old,
                'new_values' => ['is_active' => $locked->is_active],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.violation-catalog.index')
            ->with('status', 'Status katalog pelanggaran berhasil diubah.');
    }
}
