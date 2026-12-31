<?php

/**
 * EnsureAccountActive
 * ตรวจสอบทุกคำขอของผู้ใช้ที่เข้าสู่ระบบอยู่ หากบัญชีถูกระงับให้บังคับออกจากระบบทันที
 * Author : 67160282 คมชาญ ปุเรตัง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace App\Http\Middleware;

use App\Models\AppUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    private const BANNED_MESSAGE = 'บัญชีนี้ถูกระงับการใช้งาน';

    /**
     * handle($request, $next)
     * ตรวจสถานะบัญชีของผู้ใช้ที่เข้าสู่ระบบ หากถูกระงับให้ยกเลิกเซสชันและพากลับหน้าแรกพร้อมข้อความแจ้งเตือน
     *
     * @param Request $request คำขอ HTTP ที่ส่งเข้ามา
     * @param Closure $next ตัวประมวลผลลำดับถัดไป
     * @return Response ผลลัพธ์จากระบบ หรือการบังคับออกจากระบบ
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof AppUser && $user->isBanned()) {
            Auth::logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => self::BANNED_MESSAGE,
                ], Response::HTTP_FORBIDDEN);
            }

            return redirect('/')
                ->with('open_modal', 'login')
                ->withErrors(['auth' => self::BANNED_MESSAGE]);
        }

        return $next($request);
    }
}
