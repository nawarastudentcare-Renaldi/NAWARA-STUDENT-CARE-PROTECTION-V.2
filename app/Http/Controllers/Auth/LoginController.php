<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
        ]);

        $loginIdentifier = $credentials['username'];
        $matchedUsername = User::query()
            ->where('username', $loginIdentifier)
            ->orWhereHas('student', fn ($query) => $query->where('nis', $loginIdentifier))
            ->value('username');

        $credentials['username'] = $matchedUsername ?? $loginIdentifier;
        $credentials['status'] = 'approved';

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors([
                    'username' => 'NIS/username atau password salah, atau akun belum disetujui.',
                ])
                ->onlyInput('username');
        }

        $authenticatedUser = $request->user();

        // Do not establish a usable session for a Guru BK whose employment has ended.
        if (
            $authenticatedUser->role === 'guru_bk'
            && $authenticatedUser->staffProfile()->value('employment_status') !== 'active'
        ) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors([
                    'username' => 'NIS/username atau password salah, atau akun belum disetujui.',
                ])
                ->onlyInput('username');
        }

        $request->session()->regenerate();

        if ($authenticatedUser->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->intended('/dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
