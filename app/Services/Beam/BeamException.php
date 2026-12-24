<?php

namespace App\Services\Beam;

/**
 * Beam ตอบไม่สำเร็จ หรือติดต่อไม่ได้
 *
 * แยกจาก \Exception ทั่วไปเพราะฝั่งที่เรียกต้องตัดสินใจต่างกัน: ถ้าเป็นตัวนี้แปลว่า
 * "เกตเวย์มีปัญหา" ไม่ใช่ "ลูกค้าทำอะไรผิด" — จึงตกกลับไปหน้าโอนเอง + สลิปได้
 * โดยไม่ต้องโทษลูกค้า
 */
class BeamException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?array $body = null,
    ) {
        parent::__construct($message);
    }

    /**
     * ส่งคำขอไปแล้วแต่ไม่รู้ว่า Beam ทำไปหรือยัง (timeout / 5xx)
     *
     * ต่อไม่ติดตั้งแต่แรก (หา host ไม่เจอ, ถูกปฏิเสธการเชื่อมต่อ) ไม่นับ — คำขอไม่เคยถึง
     */
    public function outcomeUnknown(): bool
    {
        if ($this->status !== null) {
            return $this->status >= 500;
        }

        return ! preg_match('/cURL error (6|7)\b|BEAM_MERCHANT_ID/', $this->getMessage());
    }
}
