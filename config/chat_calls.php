<?php

/*
|--------------------------------------------------------------------------
| โทรในแอป (เสียงอย่างเดียว) ลูกทริป ↔ ทีมงานของรอบ — ดู ChatCallService
|--------------------------------------------------------------------------
|
| เสียงวิ่งผ่าน Agora (จ่ายตามนาที) — ไม่มี AGORA_APP_ID/AGORA_APP_CERTIFICATE
| = ปุ่มโทรในแอปไม่ขึ้น (ปุ่มโทรเบอร์ปกติยังอยู่) ไม่มีค่าใช้จ่ายใด ๆ
|
| Agora คิด "นาทีต่อคน": สาย 2 คนนาน 1 นาที = 2 นาที ราคาเสียงอย่างเดียว
| $0.99 / 1,000 นาที (agora.io/en/pricing/voice-calling, ธ.ค. 2026)
*/

return [
    'enabled' => (bool) env('CHAT_CALLS_ENABLED', true),

    'agora' => [
        'app_id' => env('AGORA_APP_ID'),
        'app_certificate' => env('AGORA_APP_CERTIFICATE'),
    ],

    // เสียงเรียกเข้าดังนานเท่านี้ (วินาที) แล้วถือว่าไม่ได้รับสาย — ตรงกับ duration
    // ของหน้าจอสายเรียกเข้าในแอป
    'ring_seconds' => 45,

    // สายหนึ่งคุยได้นานสุด (นาที) — token ของ Agora หมดอายุตามนี้ด้วย
    'max_minutes' => 60,

    // แอปส่ง heartbeat ทุก ~20 วินาทีระหว่างคุย เงียบเกินนี้ = แอปตาย/เน็ตหลุด ปิดสายให้
    'heartbeat_grace_seconds' => 90,

    // ลูกทริปโทรหาทีมงานได้ตั้งแต่ N วันก่อนวันเดินทาง จนจบวันกลับ + 1 วัน (เวลาไทย)
    // ก่อนหน้านั้นพิมพ์แชทได้ตามปกติ — ทีมงานไม่ควรโดนโทรตอนตีสองล่วงหน้าเป็นเดือน
    'customer_window_days_before' => 1,
    'customer_window_days_after' => 1,

    'usd_per_1000_minutes' => (float) env('CHAT_CALL_USD_PER_1000_MIN', 0.99),
    'usd_thb' => (float) env('CHAT_CALL_USD_THB', 35),

    // เพดานค่าโทรต่อเดือน (บาท) — ถึงแล้วปุ่มโทรในแอปพักจนขึ้นเดือนใหม่
    // ops:alert เตือนแอดมินตั้งแต่ alert_percent
    'monthly_cap_thb' => (float) env('CHAT_CALL_MONTHLY_CAP_THB', 1000),
    'alert_percent' => 80,
];
