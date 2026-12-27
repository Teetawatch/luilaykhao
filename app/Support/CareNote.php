<?php

namespace App\Support;

use App\Models\BookingPassenger;

/**
 * ข้อความแพ้อาหาร/โรคประจำตัวที่ลูกค้ากรอก มีเนื้อหาจริงหรือเป็นแค่คำว่า "ไม่มี"
 *
 * ฟอร์มจองมีปุ่ม "ไม่มี" ที่บันทึกคำนี้ลงช่องตรง ๆ การเช็คแค่ว่าช่องไม่ว่างจึงนับ
 * คนปกติเป็นคนที่ต้องระวังไปด้วย
 *
 * เทียบทั้งข้อความเท่านั้น ห้ามเปลี่ยนเป็นค้นหาบางส่วน — "ไม่แพ้อาหาร แต่แพ้ยา"
 * ต้องไม่หายไปเด็ดขาด
 */
class CareNote
{
    private const EMPTY_ANSWERS = [
        '-', '--', '–', '—', '.',
        'ไม่มี', 'ไม่', 'ไม่แพ้', 'ไม่แพ้อาหาร', 'ไม่แพ้อะไร', 'ไม่มีอาการแพ้', 'ไม่มีโรคประจำตัว',
        'none', 'no', 'nil', 'n/a', 'na',
        '无', '無', '没有', '沒有',
    ];

    public static function clean(?string $text): ?string
    {
        $text = trim((string) $text);
        $answer = trim((string) preg_replace('/\s*(ครับ|ค่ะ|คะ)$/u', '', mb_strtolower($text)));

        return $answer === '' || in_array($answer, self::EMPTY_ANSWERS, true) ? null : $text;
    }

    public static function needsCare(BookingPassenger $passenger): bool
    {
        return self::clean($passenger->allergies) !== null
            || self::clean($passenger->health_notes) !== null
            || (bool) $passenger->halal_food;
    }
}
