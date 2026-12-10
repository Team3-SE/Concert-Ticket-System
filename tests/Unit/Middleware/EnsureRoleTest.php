<?php

/**
 * EnsureRoleTest
 * ทดสอบการตรวจสอบสิทธิ์การเข้าถึงตาม Role ใน Middleware EnsureRole
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Middleware;

use App\Http\Middleware\EnsureRole;
use App\Models\AppUser;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EnsureRoleTest extends TestCase
{
    /**
     * test_guest_is_allowed_when_guest_role_is_listed()
     * UT-AUTH-001: อนุญาตผู้เยี่ยมชมที่ยังไม่เข้าสู่ระบบเมื่อ route ระบุ GUEST
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_guest_is_allowed_when_guest_role_is_listed(): void
    {
        $middleware = new EnsureRole();
        $request = Request::create('/concerts', 'GET');
        $request->setUserResolver(static fn () => null);

        $response = $middleware->handle(
            $request,
            static fn (): Response => response('OK', 200),
            'GUEST',
            'USER'
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
    }

    /**
     * test_guest_on_protected_route_throws_authentication_exception()
     * UT-AUTH-004: โยน AuthenticationException เมื่อยังไม่เข้าสู่ระบบและ route ไม่อนุญาต GUEST
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_guest_on_protected_route_throws_authentication_exception(): void
    {
        $middleware = new EnsureRole();
        $request = Request::create('/booking', 'GET');
        $request->setUserResolver(static fn () => null);

        $this->expectException(AuthenticationException::class);

        $middleware->handle(
            $request,
            static fn (): Response => response('OK', 200),
            'USER'
        );
    }

    /**
     * test_matching_role_is_allowed()
     * UT-AUTH-003: อนุญาตผู้ใช้ที่มี role ตรงกับรายการที่กำหนด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_matching_role_is_allowed(): void
    {
        $middleware = new EnsureRole();
        $user = new AppUser([
            'role'           => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);

        $request = Request::create('/booking', 'GET');
        $request->setUserResolver(static fn (): AppUser => $user);

        $response = $middleware->handle(
            $request,
            static fn (): Response => response('Allowed', 200),
            'USER'
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Allowed', $response->getContent());
    }

    /**
     * test_mismatched_html_request_redirects_to_home()
     * UT-AUTH-002: ส่ง redirect ไปหน้าแรกของ role ตนเองเมื่อคำขอ HTML มี role ไม่ตรง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_mismatched_html_request_redirects_to_home(): void
    {
        $middleware = new EnsureRole();
        $organizer = new AppUser(['role' => AppUser::ROLE_ORGANIZER]);

        $request = Request::create('/admin/users', 'GET');
        $request->setUserResolver(static fn (): AppUser => $organizer);

        $response = $middleware->handle(
            $request,
            static fn (): Response => response('Should Not Pass', 200),
            'ADMIN'
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringEndsWith('/organizer/dashboard', (string) $response->headers->get('Location'));
    }

    /**
     * test_mismatched_json_request_aborts_403()
     * UT-AUTH-005: ปฏิเสธด้วย HTTP 403 เมื่อคำขอ JSON มี role ไม่ตรง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_mismatched_json_request_aborts_403(): void
    {
        $middleware = new EnsureRole();
        $organizer = new AppUser(['role' => AppUser::ROLE_ORGANIZER]);

        $request = Request::create('/admin/users', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $request->setUserResolver(static fn (): AppUser => $organizer);

        $this->expectException(HttpException::class);

        try {
            $middleware->handle(
                $request,
                static fn (): Response => response('Should Not Pass', 200),
                'ADMIN'
            );
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            throw $exception;
        }
    }
}
