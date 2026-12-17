<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StoryIdentitySetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StoryIdentitySettingController extends Controller
{
    public function edit(Request $request): View
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $setting = StoryIdentitySetting::query()->find(1);
        abort_if(
            $setting?->authorized_admin_user_id !== null
            && $setting->authorized_admin_user_id !== $request->user()->id,
            403,
            'Pengaturan kode identitas hanya dapat dikelola Admin yang ditunjuk.'
        );
        $configured = (bool) ($setting?->code_hash ?: config('story_identity.code_hash'));
        $authorizedAdmin = $setting?->authorizedAdmin;
        $eligibleAdmins = User::query()->where('role', 'admin')->where('status', 'approved')->whereKeyNot($request->user()->id)->orderBy('name')->get(['id', 'name', 'username']);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'story.identity_code_settings_viewed',
            'subject_type' => StoryIdentitySetting::class,
            'subject_id' => 1,
            'old_values' => [],
            'new_values' => ['code_configured' => $configured],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('admin.stories.identity-settings', compact('configured', 'authorizedAdmin', 'eligibleAdmins'));
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $data = $request->validate([
            'current_code' => ['nullable', 'string', 'min:8', 'max:255'],
            'new_code' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $locked = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_if(
                $locked?->authorized_admin_user_id !== null
                && $locked->authorized_admin_user_id !== $request->user()->id,
                403,
                'Pengaturan kode identitas hanya dapat dikelola Admin yang ditunjuk.'
            );

            $currentHash = (string) ($locked?->code_hash ?: config('story_identity.code_hash', ''));

            if ($currentHash !== '' && (
                empty($data['current_code']) || ! Hash::check($data['current_code'], $currentHash)
            )) {
                throw ValidationException::withMessages([
                    'current_code' => 'Kode rahasia saat ini tidak valid.',
                ]);
            }

            $oldConfigured = $currentHash !== '';

            if (! $locked) {
                $locked = new StoryIdentitySetting();
                $locked->setAttribute('id', 1);
            }

            $locked->setAttribute('code_hash', Hash::make($data['new_code']));
            $locked->setAttribute('authorized_admin_user_id', $request->user()->id);
            $locked->setAttribute('changed_by_user_id', $request->user()->id);
            $locked->save();

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'story.identity_code_initialized_or_changed',
                'subject_type' => StoryIdentitySetting::class,
                'subject_id' => 1,
                'old_values' => ['code_configured' => $oldConfigured],
                'new_values' => ['code_configured' => true],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.story-identity-settings.edit')
            ->with('success', 'Kode rahasia berhasil disimpan. Simpan kode baru di tempat yang aman.');
    }

    public function transfer(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $data = $request->validate([
            'current_code' => ['required', 'string', 'min:8', 'max:255'],
            'new_admin_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();

            abort_unless(
                (int) $setting->authorized_admin_user_id === (int) $request->user()->id,
                403,
                'Hanya Admin berwenang saat ini yang dapat mengalihkan kewenangan.'
            );

            if (! Hash::check($data['current_code'], (string) $setting->code_hash)) {
                throw ValidationException::withMessages([
                    'current_code' => 'Kode rahasia saat ini tidak valid.',
                ]);
            }

            $newAdmin = User::query()
                ->whereKey($data['new_admin_id'])
                ->where('role', 'admin')
                ->where('status', 'approved')
                ->firstOrFail();

            if ((int) $newAdmin->id === (int) $request->user()->id) {
                throw ValidationException::withMessages([
                    'new_admin_id' => 'Pilih akun Admin lain sebagai penerima kewenangan.',
                ]);
            }

            $previousAdminId = $setting->authorized_admin_user_id;
            $setting->setAttribute('authorized_admin_user_id', $newAdmin->id);
            $setting->setAttribute('changed_by_user_id', $request->user()->id);
            $setting->save();

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'story.identity_authority_transferred',
                'subject_type' => StoryIdentitySetting::class,
                'subject_id' => 1,
                'old_values' => ['authorized_admin_user_id' => $previousAdminId],
                'new_values' => [
                    'authorized_admin_user_id' => $newAdmin->id,
                    'reason' => $data['reason'],
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.story-identity-settings.edit')
            ->with('success', 'Kewenangan Admin berwenang berhasil dialihkan.');
    }
}
