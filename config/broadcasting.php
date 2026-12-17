<?php

/**
 * broadcasting.php
 * ตั้งค่าการส่งข้อมูลแบบ Real-time (WebSocket ผ่าน Laravel Reverb) ใช้กับผังที่นั่งหน้าจองและหน้าตรวจสอบของผู้จัด
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * BROADCAST_CONNECTION=null = ปิด Real-time (หน้าเว็บจะดึงข้อมูลซ้ำเป็นช่วง ๆ แทน)
 * BROADCAST_CONNECTION=reverb = เปิด Real-time ต้องติดตั้ง laravel/reverb และรัน service reverb (ดู README)
 */

return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST', 'reverb'),
                'port' => env('REVERB_PORT', 8085),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
            // ส่งไม่ทันใน 2 วินาทีให้ยอมเสียข้อความนั้น ดีกว่าให้การจอง/ชำระเงินค้างตาม
            'client_options' => [
                'timeout' => 2,
                'connect_timeout' => 1,
            ],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
