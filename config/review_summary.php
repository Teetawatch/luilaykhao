<?php

/*
 * สรุปรีวิวด้วย AI บนหน้าทริป (ReviewSummaryService)
 *
 * ใช้ Haiku ตัวเดียวกับที่แปลเนื้อหาทริป (services.anthropic.content_translate_model)
 * เว้นแต่ตั้ง ANTHROPIC_REVIEW_SUMMARY_MODEL แยก — เรียกครั้งเดียวได้ไทย/อังกฤษ/จีน
 * ทริปหนึ่งสรุปใหม่ไม่เกินวันละครั้ง และเฉพาะเมื่อมีรีวิวเปลี่ยน ค่าใช้จ่ายจึงแค่สตางค์
 */
return [
    // สวิตช์ปิดทั้งระบบ (phpunit ปิดไว้ — เทสต์ของฟีเจอร์นี้เปิดเอง)
    'enabled' => (bool) env('REVIEW_SUMMARY_ENABLED', true),

    'model' => env('ANTHROPIC_REVIEW_SUMMARY_MODEL'),

    // รีวิวที่มีข้อความอย่างน้อยเท่านี้ถึงจะสรุป — น้อยกว่านี้ "ลูกค้าส่วนใหญ่" ไม่มีความหมาย
    'min_reviews' => (int) env('REVIEW_SUMMARY_MIN_REVIEWS', 5),

    // ส่งรีวิวล่าสุดไม่เกินเท่านี้ต่อครั้ง (ตัดแต่ละรีวิวที่ max_comment_chars)
    'max_reviews' => 120,
    'max_comment_chars' => 500,

    // ข้อความสั้นกว่านี้ ("ดีครับ") ไม่มีเนื้อหาให้สรุป ไม่นับ
    'min_comment_chars' => 8,

    // สรุปทริปเดิมซ้ำได้ไม่ถี่กว่านี้ แม้มีรีวิวใหม่ทุกชั่วโมง
    'refresh_hours' => 24,

    // หัวข้อที่ต้องมีคนพูดถึงอย่างน้อยกี่รีวิวถึงจะขึ้นหน้าทริป
    'min_mentions' => 2,

    // รอบ sweep หนึ่งครั้งส่งงานได้ไม่เกินกี่ทริป
    'max_per_run' => 40,
];
