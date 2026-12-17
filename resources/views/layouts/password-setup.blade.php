{{--
 * password-setup.blade.php
 * Layout แบบเต็มหน้าจอสำหรับขั้นตอนตั้งรหัสผ่านบัญชี Organizer
 * @Author 67160279 กนกพล แซ่ตั๊น
 * @Create Date 27/11/2569
 * @Update Date 27/11/2569 67160279 กนกพล แซ่ตั๊น
--}}
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'ตั้งรหัสผ่าน Organizer') - TEAM 3 Ticket</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  @vite(['resources/css/user.css', 'resources/js/user.js'])
</head>
<body class="organizer-password-setup">
  @yield('content')
</body>
</html>
