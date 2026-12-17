<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\AuditLog;
use App\\Models\\StoryIdentitySetting;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\View\\View;

class StoryIdentitySettingController extends Controller
{
    public function edit(Request $request): View
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $setting = StoryIdentitySetting::query()->find(1);
        $configured = (bool) ($setting?->code_hash ?: config('story_identity.code_hash'));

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

        return view('admin.stories.identity-settings', compact('configured'));
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $data = $request->validate([
            'current_code' => ['nullable', 'string', 'min:8', 'max:255'],
            'new_code' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $setting = StoryIdentitySetting::query()->find(1);
        $currentHash = (string) ($setting?->code_hash ?: config('story_identity.code_hash', ''));

        if ($currentHash !== '' && (
            empty($data['current_code']) || ! Hash::check($data['current_code'], $currentHash)
        )) {
            return back()->withErrors([
                'current_code' => 'Kode rahasia saat ini tidak valid.',
            ])->withInput($request->except(['current_code', 'new_code', 'new_code_confirmation']));
        }

        DB::transaction(function () use ($request, $data) {
            $locked = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();

            if (! $locked) {
                $locked = new StoryIdentitySetting();
                $locked->setAttribute('id', 1);
            }

            $locked->setAttribute('code_hash', Hash::make($data['new_code']));
            $locked->setAttribute('changed_by_user_id', $request->user()->id);
            $locked->save();

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'story.identity_code_initialized_or_changed',
                'subject_type' => StoryIdentitySetting::class,
                'subject_id' => 1,
                'old_values' => ['code_configured' => true],
                'new_values' => ['code_configured' => true],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.story-identity-settings.edit')
            ->with('success', 'Kode rahasia berhasil disimpan. Simpan kode baru di tempat yang aman.');
    }
}
