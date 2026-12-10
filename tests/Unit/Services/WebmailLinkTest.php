<?php

/**
 * WebmailLinkTest
 * ทดสอบการแปลงโดเมนอีเมลเป็นลิงก์เว็บเมลของบริการ WebmailLink
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Services\WebmailLink;
use Tests\TestCase;

class WebmailLinkTest extends TestCase
{
    /**
     * test_supported_domains_map_to_provider()
     * UT-MAIL-001: โดเมนที่รองรับคืนชื่อผู้ให้บริการและ URL ถูกต้องโดยไม่สนตัวพิมพ์เล็ก-ใหญ่
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_supported_domains_map_to_provider(): void
    {
        $this->assertSame(['label' => 'Gmail', 'url' => 'https://mail.google.com'], WebmailLink::for('User@Gmail.com'));
        $this->assertSame(['label' => 'Gmail', 'url' => 'https://mail.google.com'], WebmailLink::for('user@googlemail.com'));
        $this->assertSame(['label' => 'Outlook', 'url' => 'https://outlook.live.com/mail'], WebmailLink::for('user@HOTMAIL.COM'));
        $this->assertSame(['label' => 'Yahoo Mail', 'url' => 'https://mail.yahoo.com'], WebmailLink::for('user@yahoo.co.th'));
        $this->assertSame(['label' => 'iCloud Mail', 'url' => 'https://www.icloud.com/mail'], WebmailLink::for('user@iCloud.com'));
    }

    /**
     * test_unknown_domain_returns_null()
     * UT-MAIL-002: โดเมนที่ไม่รองรับคืนค่า null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unknown_domain_returns_null(): void
    {
        $this->assertNull(WebmailLink::for('user@unknown-domain.test'));
    }

    /**
     * test_returns_null_when_at_sign_missing()
     * UT-MAIL-003: อีเมลที่ไม่มีเครื่องหมาย @ คืนค่า null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_returns_null_when_at_sign_missing(): void
    {
        $this->assertNull(WebmailLink::for('invalid-email-without-at'));
    }
}
