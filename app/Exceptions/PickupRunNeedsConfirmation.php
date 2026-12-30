<?php

namespace App\Exceptions;

/**
 * สตาฟกดปุ่มตามจังหวะแล้วมีเรื่องที่ต้องให้ยืนยันก่อน (ดู PickupRunService)
 *
 * reason: far = เครื่องอยู่ไกลจากจุดรับ, missed = มีคนจะตกรถ, unfinished = ยังมีจุดอื่น
 * ที่ยังไม่ได้รับ
 */
class PickupRunNeedsConfirmation extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
