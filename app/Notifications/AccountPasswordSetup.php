<?php

/**
 * AccountPasswordSetup
 * ส่งอีเมลเชิญตั้งรหัสผ่านให้บัญชี Organizer หรือ Admin
 * Author : 67160279 กนกพล แซ่ตั๊น
 * Created : 27/11/2569
 * Updated : 27/11/2569 67160279 กนกพล แซ่ตั๊น
 */

namespace App\Notifications;

use App\Models\AppUser;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountPasswordSetup extends Notification
{
    /**
     * __construct(url, ttl, role)
     *
     * @param  string  $url  ลิงก์ตั้งรหัสผ่านที่มี token ใช้ครั้งเดียว
     * @param  int  $ttl  อายุลิงก์เป็นนาที
     * @param  string  $role  บทบาทของบัญชีผู้รับ
     */
    public function __construct(
        private string $url,
        private int $ttl,
        private string $role
    ) {}

    /**
     * via(notifiable)
     *
     * @param  mixed  $notifiable  ผู้รับอีเมล
     * @return array ช่องทางส่งการแจ้งเตือน
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * toMail(notifiable)
     * สร้างอีเมล HTML และ plain text ตามรูปแบบอีเมลยืนยันสมาชิก
     *
     * @param  mixed  $notifiable  ผู้รับอีเมล
     * @return MailMessage อีเมลเชิญตั้งรหัสผ่าน
     */
    public function toMail($notifiable): MailMessage
    {
        $roleLabel = $this->role === AppUser::ROLE_ADMIN ? 'Admin' : 'Organizer';
        $accountPurpose = $this->role === AppUser::ROLE_ADMIN
            ? 'ใช้งานระบบในฐานะผู้ดูแล'
            : 'เริ่มจัดการคอนเสิร์ต';

        return (new MailMessage)
            ->subject("ตั้งรหัสผ่านบัญชี {$roleLabel} - TEAM 3 Ticket")
            ->view(
                [
                    'html' => 'emails.set-password',
                    'text' => 'emails.set-password-text',
                ],
                [
                    'url' => $this->url,
                    'ttl' => $this->ttl,
                    'roleLabel' => $roleLabel,
                    'accountPurpose' => $accountPurpose,
                ]
            );
    }
}
