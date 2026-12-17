<?php

/**
 * PasswordResetCode
 * อีเมลรหัสยืนยัน 6 หลักสำหรับตั้งรหัสผ่านใหม่ (ลืมรหัสผ่าน)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 29/10/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Notifications;

use App\Services\PasswordResetOtp;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetCode extends Notification
{
    /**
     * __construct($code, $firstName)
     * สร้างการแจ้งเตือนรหัสยืนยันสำหรับตั้งรหัสผ่านใหม่
     *
     * @param string $code รหัส 6 หลัก
     * @param string $firstName ชื่อผู้ใช้ (ว่างได้ เช่นบัญชี Organizer/Admin ที่ไม่มีชื่อ
     * @param string $reference รหัสอ้างอิงของรหัสนี้ (แสดงในหัวเรื่องและเนื้อหาอีเมล ว่างได้)
     */
    public function __construct(private string $code, private string $firstName = '', private string $reference = '')
    {
    }

    /**
     * via($notifiable)
     * กำหนดช่องทางส่งการแจ้งเตือน (อีเมล)
     *
     * @param mixed $notifiable ผู้รับการแจ้งเตือน
     * @return array ช่องทางส่ง
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * toMail($notifiable)
     * สร้างอีเมลภาษาไทยจาก template ของเราเอง
     * (HTML: emails/password-reset-code, ข้อความล้วน: emails/password-reset-code-text)
     *
     * @param mixed $notifiable ผู้รับการแจ้งเตือน
     * @return MailMessage ค่าที่ส่งกลับตามที่อธิบายข้างต้น
     */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(
                $this->reference !== ''
                    ? "รหัสยืนยันสำหรับตั้งรหัสผ่านใหม่ (อ้างอิง {$this->reference}) - TEAM 3 Ticket"
                    : 'รหัสยืนยันสำหรับตั้งรหัสผ่านใหม่ - TEAM 3 Ticket'
            )
            ->view(
                [
                    'html' => 'emails.password-reset-code',
                    'text' => 'emails.password-reset-code-text',
                ],
                [
                    'code'        => $this->code,
                    'reference'   => $this->reference,
                    'firstName'   => trim($this->firstName),
                    'ttl'         => PasswordResetOtp::TTL_MINUTES,
                    'maxAttempts' => PasswordResetOtp::MAX_ATTEMPTS,
                ]
            );
    }
}
