<?php

/**
 * AppServiceProvider
 * ตั้งค่าบริการเริ่มต้นของแอปพลิเคชัน เช่น View Composer และรูปแบบวันเวลา (พ.ศ.)
 * Author :
 * Created :
 * Updated : 27/11/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Providers;

use App\View\Composers\AuthModalComposer;
use Carbon\Carbon as BaseCarbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * register()
     * Register any application services.
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function register(): void
    {
        //
    }

    /**
     * boot()
     * Bootstrap any application services.
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        // ข้อมูลหน้าต่างเข้าสู่ระบบ/สมัครสมาชิก/ลืมรหัสผ่าน/ตรวจอีเมล (user/partials/auth-modals)
        View::composer('user.partials.auth-modals', AuthModalComposer::class);

        // รูปแบบวันเวลามาตรฐานของระบบ: ว/ด/ป(พ.ศ.) และเวลา 24 ชม.
        //   $dt->thDate()     -> 16/10/2569
        //   $dt->thDateLong() -> 16 ตุลาคม 2569
        //   $dt->thDateTime() -> 16/10/2569 20:00
        foreach ([BaseCarbon::class, Carbon::class, CarbonImmutable::class] as $class) {
            $class::macro('thDate', function () {
                /** @var \Carbon\CarbonInterface $this */
                return $this->format('d/m/') . ($this->year + 543);
            });
            // 30 ตุลาคม 2569
            $class::macro('thDateLong', function () {
                /** @var \Carbon\CarbonInterface $this */
                $months = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
                           'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
                return $this->day . ' ' . $months[$this->month - 1] . ' ' . ($this->year + 543);
            });
            $class::macro('thDateTime', function () {
                /** @var \Carbon\CarbonInterface $this */
                return $this->format('d/m/') . ($this->year + 543) . ' ' . $this->format('H:i');
            });
        }
    }

    /**
     * configureRateLimiting()
     * ตั้งค่า RateLimiter ตามประเภทเส้นทาง:
     * - seat-status: ไม่จำกัดเป็นค่าเริ่มต้น (ใช้ cache ลดภาระ DB; ปรับผ่าน RATE_LIMIT_SEAT_STATUS ได้)
     * - login: นับแยกตาม email + IP เพื่อกันเดารหัสผ่านรายบัญชีโดยไม่บล็อกคนอื่นจาก IP เดียวกัน
     * - paymock-webhook: รองรับ webhook ปริมาณสูงจาก gateway
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('seat-status', function (Request $request) {
            $limit = (int) config('app.rate_limits.seat_status', 0);
            if ($limit <= 0) {
                return Limit::none();
            }

            return Limit::perMinute($limit)->by($request->user()?->u_id ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            $limit = max(1, (int) config('app.rate_limits.login', 10));
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute($limit)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('paymock-webhook', function (Request $request) {
            $limit = (int) config('app.rate_limits.paymock_webhook', 1200);
            if ($limit <= 0) {
                return Limit::none();
            }

            return Limit::perMinute($limit)->by($request->ip());
        });
    }
}
