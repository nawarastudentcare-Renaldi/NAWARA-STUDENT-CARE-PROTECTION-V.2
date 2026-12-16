<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        abort_unless($user && $user->status === 'approved', 403);

        return view('profile.show', [
            'user' => $user,
            'roleLabel' => match ($user->role) {
                'admin' => 'Administrator',
                'guru_bk' => 'Guru Bimbingan dan Konseling',
                'student' => 'Murid',
                'principal' => 'Kepala Sekolah',
                'anti_bullying' => 'Tim Anti-Bullying',
                default => 'Pengguna',
            },
        ]);
    }
}
