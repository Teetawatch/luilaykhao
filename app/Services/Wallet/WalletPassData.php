<?php

namespace App\Services\Wallet;

use Carbon\CarbonImmutable;

/**
 * เนื้อหาบัตรขึ้นรถหนึ่งใบ (คนเดียว หรือ QR ทั้งกลุ่ม) ที่ทั้ง Apple และ Google ใช้ร่วมกัน
 * ข้อความแปลตามภาษาของคนขอแล้ว — builder แค่จัดวาง
 */
final readonly class WalletPassData
{
    /**
     * @param  array<string, string>  $labels  ป้ายกำกับช่องต่าง ๆ ในภาษาของคนขอ
     */
    public function __construct(
        /** ไม่ซ้ำและคงที่ต่อเนื้อหา — เนื้อหาเปลี่ยน (จุดรับ/วัน) = ใบใหม่ */
        public string $serial,
        public string $code,
        public string $bookingRef,
        public string $tripTitle,
        public string $holder,
        public string $dateLabel,
        public ?string $pickupTime,
        public ?string $pickupPlace,
        public ?float $latitude,
        public ?float $longitude,
        /** เวลาที่บัตรควรเด้งขึ้นจอล็อก — null เมื่อรอบไม่ได้ตั้งเวลา (ห้ามเดาเที่ยงคืน) */
        public ?CarbonImmutable $relevantAt,
        public CarbonImmutable $expiresAt,
        public string $locale,
        public array $labels,
    ) {}
}
