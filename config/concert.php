<?php

/**
 * concert
 * ค่าตั้งค่ากลางสำหรับการสร้างและตรวจสอบข้อมูลคอนเสิร์ต
 * Author : 67160308 สิรวิชญ์ สุภาผล
 * Created : 07/12/2569
 * Updated : 07/12/2569 67160308 สิรวิชญ์ สุภาผล
 */

return [
    'poster' => [
        'max_size_mb' => 5,
        'min_width' => 500,
        'min_height' => 750,
        'ratio_label' => '2:3',
    ],
    'seat_map' => [
        'max_size_mb' => 5,
        'min_width' => 400,
        'min_height' => 400,
        'ratio_label' => '1:1',
    ],
    'default_zone_color' => '#1D4ED8',
    'min_ticket_per_order' => 1,
    'max_ticket_per_order' => 4,
    'max_total_rows' => 100,
    'max_seats_per_row' => 200,
];
