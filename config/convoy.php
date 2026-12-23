<?php

/**
 * ขบวนรถ (ทริปเดียวกันวันเดียวกันหลายคัน) — ดู ConvoyService / ConvoyRoomService / ConvoyBoardService
 */
return [
    // รถอยู่ห่างจุดรวมขบวนไม่เกินนี้ (เมตร) = ถึงจุดรวมแล้ว
    'arrive_meters' => (int) env('CONVOY_ARRIVE_METERS', 300),

    // พิกัดรถเก่ากว่านี้ (นาที) ไม่ใช้คำนวณระยะห่างในขบวน
    'fresh_minutes' => (int) env('CONVOY_FRESH_MINUTES', 20),

    // คันนำกับคันปิดท้ายห่างกันเกินนี้ (กม. เส้นตรง) = เตือนบนกระดานขบวน
    'spread_warn_km' => (float) env('CONVOY_SPREAD_WARN_KM', 15),
];
