<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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

        $loginIdentifier = $credentials['username'];\n        $matchedUsername = User::query()\n            ->where('username', $loginIdentifier)\n            ->orWhereHas('student', fn ($query) => $query->where('nis', $loginIdentifier))\n            ->value('username');\n\n        $credentials['username'] = $matchedUsername ?? $loginIdentifier;\n        $credentials['status'] = 'approved';

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors([
                    'username' => 'Username atau password salah, atau akun belum disetujui.',
                ])
                ->onlyInput('username');
        }

        $request->session()->regenerate();

        if ($request->user()->must_change_password) {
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
