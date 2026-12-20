<?php

/*
 * น้องนำทาง — Your AI Travel Buddy (TravelBuddyService)
 *
 * ผู้ช่วย AI ตัวเดียวบนเว็บ (ปุ่มลอยทุกหน้า) และในแอป: คนยังไม่ล็อกอินได้คำแนะนำทริป
 * คนล็อกอินแล้วถามเรื่องการจองของตัวเองได้ด้วย ตอบจากข้อมูลจริงเท่านั้น
 *
 * ค่าใช้จ่ายนับเป็นบาทจาก usage ที่ Anthropic ตอบกลับจริงทุกครั้ง (TravelBuddyMeter)
 * ครบเพดานเดือน → น้องนำทางตอบว่า "พักก่อน" แล้วส่งต่อให้ทีมงาน จนขึ้นเดือนใหม่ (เวลาไทย)
 */
return [
    // ปิดทั้งระบบ: ปุ่มลอยไม่ขึ้น ในแอปซ่อนทางเข้า
    'enabled' => (bool) env('TRAVEL_BUDDY_ENABLED', true),

    // รุ่นโมเดล — เจ้าของเลือกแบบประหยัด (Haiku 5.5 + effort low) ตอนวางแผน 2026-12-20
    // เปลี่ยนเป็นรุ่นใหญ่ได้ที่ .env ถ้าอยากให้ตอบลึกขึ้น (ค่าใช้จ่ายสูงขึ้นหลายสิบเท่า)
    'model' => env('ANTHROPIC_BUDDY_MODEL', 'claude-haiku-5-5'),

    'monthly_cap_thb' => (float) env('TRAVEL_BUDDY_MONTHLY_CAP_THB', 1000),

    'alert_percent' => (int) env('TRAVEL_BUDDY_ALERT_PERCENT', 80),

    // คำถามต่อคน (บัญชี หรือ IP ถ้ายังไม่ล็อกอิน) — กันสคริปต์ไล่ถามจนงบหมด
    'per_minute' => (int) env('TRAVEL_BUDDY_PER_MINUTE', 8),
    'per_day_guest' => (int) env('TRAVEL_BUDDY_PER_DAY_GUEST', 40),
    'per_day_member' => (int) env('TRAVEL_BUDDY_PER_DAY_MEMBER', 80),

    // ตั้งสูงกว่าเรตจริงนิดหน่อยโดยตั้งใจ — ประมาณการต้องไม่ต่ำกว่าบิล
    'usd_thb' => (float) env('TRAVEL_BUDDY_USD_THB', 36),

    // USD ต่อ 1 ล้าน token (input, output) — รุ่นที่ไม่อยู่ในตารางใช้ 'unknown' (แพงไว้ก่อน)
    'usd_per_mtok' => [
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50],
        'claude-haiku-4-5' => ['input' => 1.00, 'output' => 5.00],
        'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00],
        'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00],
        'unknown' => ['input' => 10.00, 'output' => 50.00],
    ],

    'pricing_checked_at' => '2026-12-20',
];
