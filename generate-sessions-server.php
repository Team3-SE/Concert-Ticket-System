<?php

/**
 * generate-sessions-server.php
 * รันฝั่ง Laravel container/server เพื่อสร้าง test USER accounts + Laravel sessions จริง
 * รองรับ 200 / 400 / 1,000 VUs โดยไม่ติด throttle:10,1,login และไม่ต้องส่งอีเมลยืนยัน
 *
 * วิธีใช้ (รันในโฟลเดอร์ Laravel หรือใน container concert_app):
 *   docker cp generate-sessions-server.php concert_app:/tmp/generate-sessions-server.php
 *   docker exec concert_app php /tmp/generate-sessions-server.php 200 /tmp/k6-sessions.json
 *   docker cp concert_app:/tmp/k6-sessions.json ./k6-sessions.json
 */

declare(strict_types=1);

use App\Models\AppUser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$count = max(1, (int) ($argv[1] ?? 200));
$outPath = $argv[2] ?? 'php://stdout';
$appRoot = $argv[3] ?? '/var/www/html';

if (! file_exists($appRoot . '/vendor/autoload.php')) {
    $appRoot = getcwd();
}

require $appRoot . '/vendor/autoload.php';
$app = require $appRoot . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$cookieName = (string) config('session.cookie');
$encrypter = $app->make('encrypter');
$sessionManager = $app->make('session');
$guardKey = Auth::guard('web')->getName();
$passwordHash = Hash::make('Password123!');
$now = now();

$sessions = [];

for ($i = 1; $i <= $count; $i++) {
    $email = sprintf('k6user%04d@example.test', $i);
    $phone = sprintf('0899%06d', $i);

    $user = AppUser::where('email', $email)->first();
    if (! $user) {
        $user = AppUser::create([
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_ACTIVE,
            'first_name' => 'K6User',
            'last_name' => (string) $i,
            'phone' => $phone,
            'created_at' => $now,
        ]);
    }

    $driver = $sessionManager->driver();
    $sessionId = Str::random(40);
    $csrfToken = Str::random(40);

    $driver->setId($sessionId);
    $driver->flush();
    $driver->put('_token', $csrfToken);
    $driver->put($guardKey, $user->u_id);
    $driver->save();

    $payload = class_exists(CookieValuePrefix::class)
        ? CookieValuePrefix::create($cookieName, $encrypter->getKey()) . $sessionId
        : $sessionId;
    $encryptedCookie = $encrypter->encrypt($payload, false);

    $sessions[] = [
        'cookieHeader' => $cookieName . '=' . rawurlencode($encryptedCookie),
        'csrfToken' => $csrfToken,
    ];
}

$json = json_encode($sessions, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

if ($outPath === 'php://stdout') {
    echo $json;
} else {
    file_put_contents($outPath, $json);
    fwrite(STDERR, "Generated {$count} sessions -> {$outPath}\n");
}
