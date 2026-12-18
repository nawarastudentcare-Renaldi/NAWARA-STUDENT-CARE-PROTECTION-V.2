<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    public function create(): View
    {
        return view('auth.password-change');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => [
                'required',
                'confirmed',
                Password::min(10)->letters()->numbers(),
            ],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            $user = $request->user()->newQuery()
                ->whereKey($request->user()->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(Hash::check($validated['current_password'], $user->password), 422, 'Password saat ini tidak sesuai.');

            $user->password = Hash::make($validated['password']);
            $user->must_change_password = false;
            $user->setRememberToken(str()->random(60));
            $user->save();

            // Revoke every other database-backed session while preserving this password-change session.
            if (config('session.driver') === 'database' && $request->hasSession()) {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->getKey())
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            }
        });

        return redirect()
            ->route('dashboard')
            ->with('success', 'Password berhasil diperbarui.');
    }
}
