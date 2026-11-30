<?php

/**
 * PendingAccountInvitation
 * เก็บข้อมูลคำเชิญ Organizer/Admin ใน Cache จนกว่าผู้รับจะตั้งรหัสผ่าน
 */

namespace App\Services;

use App\Notifications\AccountPasswordSetup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class PendingAccountInvitation
{
    public const TTL_MINUTES = 60;

    private static function tokenKey(string $token): string
    {
        return 'pending_account_invitation:'.$token;
    }

    private static function emailKey(string $email): string
    {
        return 'pending_account_invitation_email:'.sha1(mb_strtolower(trim($email)));
    }

    public static function store(array $data): string
    {
        $token = bin2hex(random_bytes(32));
        Cache::put(
            self::tokenKey($token),
            $data,
            now()->addMinutes(self::TTL_MINUTES)
        );

        return $token;
    }

    public static function find(string $token): ?array
    {
        $data = Cache::get(self::tokenKey($token));

        if (! is_array($data) || ! isset($data['email'])) {
            return null;
        }

        return Cache::get(self::emailKey($data['email'])) === $token
            ? $data
            : null;
    }

    public static function tokenForEmail(string $email): ?string
    {
        return Cache::get(self::emailKey($email));
    }

    public static function send(string $token, array $data): void
    {
        $url = route('account.password-setup.show', ['token' => $token]);

        Notification::route('mail', $data['email'])
            ->notify(new AccountPasswordSetup(
                $url,
                self::TTL_MINUTES,
                $data['role']
            ));
    }

    public static function activate(string $token, string $email): void
    {
        $emailKey = self::emailKey($email);
        $previousToken = Cache::get($emailKey);

        if (is_string($previousToken) && $previousToken !== $token) {
            Cache::forget(self::tokenKey($previousToken));
        }

        Cache::put(
            $emailKey,
            $token,
            now()->addMinutes(self::TTL_MINUTES)
        );
    }

    public static function forget(string $token, ?string $email = null): void
    {
        $data = Cache::get(self::tokenKey($token));
        Cache::forget(self::tokenKey($token));

        $email ??= is_array($data) ? ($data['email'] ?? null) : null;

        if (is_string($email) && Cache::get(self::emailKey($email)) === $token) {
            Cache::forget(self::emailKey($email));
        }
    }
}
