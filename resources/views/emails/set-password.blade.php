{{--
 * set-password.blade.php
 * อีเมลเชิญตั้งรหัสผ่านครั้งแรกสำหรับบัญชี (HTML)
 * ใช้รูปแบบเดียวกับอีเมลยืนยันการสมัครของ User
 * @Author 67160279 กนกพล แซ่ตั๊น
 * @Create Date 27/11/2569
 * @Update Date 27/11/2569 67160279 กนกพล แซ่ตั๊น
--}}
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>ตั้งรหัสผ่านบัญชี {{ $roleLabel }} - TEAM 3 Ticket</title>
</head>
<body style="margin:0;padding:0;background:#f2f4f8;-webkit-text-size-adjust:100%;">
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#f2f4f8;">
    ตั้งรหัสผ่านบัญชี {{ $roleLabel }} ลิงก์ใช้ได้ครั้งเดียวและหมดอายุใน {{ $ttl }} นาที
  </div>

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f2f4f8;">
    <tr><td align="center" style="padding:32px 12px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#ffffff;border-radius:18px;overflow:hidden;">
        <tr><td align="center" style="background:#0d1757;background-image:linear-gradient(135deg,#0d1757 0%,#24399e 70%,#3a3f9e 100%);padding:34px 24px 30px;font-family:Tahoma,'Leelawadee UI',sans-serif;">
          <p style="margin:0 0 22px;font-size:15px;font-weight:bold;color:#ffffff;">TEAM <span style="color:#f7941d;">3</span> Ticket</p>
          <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            <td align="center" valign="middle" width="72" height="72" style="width:72px;height:72px;border-radius:50%;background:#f7941d;font-size:32px;line-height:72px;">&#9993;&#65039;</td>
          </tr></table>
          <h1 style="margin:20px 0 6px;font-size:24px;line-height:1.35;font-weight:bold;color:#ffffff;">ตั้งรหัสผ่านบัญชี {{ $roleLabel }}</h1>
          <p style="margin:0;font-size:14px;line-height:1.6;color:#c9d1f2;">ยินดีต้อนรับสู่ TEAM 3 Ticket ตั้งค่าบัญชีของคุณเพื่อเริ่มใช้งาน</p>
        </td></tr>

        <tr><td align="center" style="padding:30px 32px 10px;font-family:Tahoma,'Leelawadee UI',sans-serif;">
          <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            <td align="center" style="border-radius:999px;background:#f7941d;">
              <a href="{{ $url }}" target="_blank" style="display:inline-block;padding:15px 44px;font-family:Tahoma,'Leelawadee UI',sans-serif;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:999px;">ตั้งรหัสผ่าน</a>
            </td>
          </tr></table>
          <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;"><tr>
            <td style="background:#fff4e6;border-radius:999px;padding:6px 14px;font-family:Tahoma,'Leelawadee UI',sans-serif;font-size:12px;color:#b4610a;">&#9201; ลิงก์ใช้ได้ครั้งเดียวและหมดอายุใน {{ $ttl }} นาที</td>
          </tr></table>
        </td></tr>

        <tr><td style="padding:22px 32px 6px;">
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-family:Tahoma,'Leelawadee UI',sans-serif;">
            <tr>
              <td width="28" valign="top" style="padding:8px 0;"><div style="width:22px;height:22px;border-radius:50%;background:#0d1757;color:#ffffff;font-size:12px;line-height:22px;text-align:center;font-weight:bold;">1</div></td>
              <td style="padding:8px 0 8px 8px;font-size:14px;line-height:1.6;color:#4b4f63;">กดปุ่ม <b style="color:#1c2138;">ตั้งรหัสผ่าน</b> ด้านบน</td>
            </tr>
            <tr>
              <td width="28" valign="top" style="padding:8px 0;"><div style="width:22px;height:22px;border-radius:50%;background:#0d1757;color:#ffffff;font-size:12px;line-height:22px;text-align:center;font-weight:bold;">2</div></td>
              <td style="padding:8px 0 8px 8px;font-size:14px;line-height:1.6;color:#4b4f63;">กรอกชื่อผู้ใช้และตั้งรหัสผ่านสำหรับบัญชี {{ $roleLabel }}</td>
            </tr>
            <tr>
              <td width="28" valign="top" style="padding:8px 0;"><div style="width:22px;height:22px;border-radius:50%;background:#16a36a;color:#ffffff;font-size:12px;line-height:22px;text-align:center;font-weight:bold;">&#10003;</div></td>
              <td style="padding:8px 0 8px 8px;font-size:14px;line-height:1.6;color:#4b4f63;">เข้าสู่ระบบเพื่อ{{ $accountPurpose }}</td>
            </tr>
          </table>
        </td></tr>

        <tr><td style="padding:18px 32px 30px;font-family:Tahoma,'Leelawadee UI',sans-serif;">
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
            <td style="background:#f5f7fc;border-radius:12px;padding:14px 16px;font-family:Tahoma,'Leelawadee UI',sans-serif;font-size:12px;line-height:1.7;color:#8b8fa3;">
              กดปุ่มไม่ได้? คัดลอกลิงก์นี้ไปเปิดในเบราว์เซอร์<br>
              <a href="{{ $url }}" target="_blank" style="color:#e8820a;word-break:break-all;">{{ $url }}</a>
            </td>
          </tr></table>
        </td></tr>
      </table>

      <p style="margin:18px 0 0;font-family:Tahoma,'Leelawadee UI',sans-serif;font-size:12px;line-height:1.7;color:#8b8fa3;text-align:center;">
        หากคุณไม่ได้คาดว่าจะได้รับอีเมลนี้ โปรดติดต่อผู้ดูแลระบบ<br>
        &copy; {{ now()->year + 543 }} TEAM 3 Ticket
      </p>
    </td></tr>
  </table>
</body>
</html>
