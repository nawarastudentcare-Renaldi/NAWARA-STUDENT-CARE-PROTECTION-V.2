<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InAppNotification
{
    public static function isSafeInternalUrl(mixed $url): bool
    {
        if (
            !is_string($url)
            || $url === ''
            || !str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || str_contains($url, '\\')
            || preg_match('/[\\x00-\\x1F\\x7F]/', $url)
        ) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && !isset($parts['scheme'])
            && !isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    public static function send(?User $user, string $title, string $message, string $url, string $event): void
    {
        if (!$user) {
            return;
        }

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'nawara.system',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode([
                'title' => $title,
                'message' => $message,
                'url' => self::isSafeInternalUrl($url) ? $url : '/notifikasi',
                'event' => $event,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
