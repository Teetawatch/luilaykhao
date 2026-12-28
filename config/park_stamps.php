<?php

/**
 * สมุดตราอุทยาน — ให้ AI ช่วยอ่านว่าหน้าที่ถ่ายเป็นอุทยานไหน (ลูกค้ายืนยันเองเสมอ)
 */
return [
    // ปิดแล้วลูกค้ายังเก็บตราได้ตามปกติ แค่ต้องเลือกอุทยานเอง
    'recognize_enabled' => (bool) env('PARK_STAMP_RECOGNIZE_ENABLED', true),

    'model' => env('ANTHROPIC_PARK_STAMP_MODEL', 'claude-haiku-5-5'),

    // จำนวนครั้งที่อ่านรูปได้ต่อเดือนรวมทุกคน (ครั้งละไม่ถึง 10 สตางค์) ครบแล้วให้เลือกเอง
    'recognize_monthly_calls' => (int) env('PARK_STAMP_MONTHLY_CALLS', 10000),
];
