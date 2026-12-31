<?php

namespace App\Support;

/**
 * บัตรขาเข้าออนไลน์ที่ต้องกรอกเองก่อนถึงประเทศปลายทาง (ฟรีทุกประเทศในรายการนี้)
 *
 * กฎเปลี่ยนบ่อย ทุกที่ที่แสดงต้องขึ้นวันที่ตรวจ (CHECKED_AT) แอดมินทับลิงก์และจำนวนวัน
 * ได้รายทริป (trips.travel_prep) `url` = null คือยังไม่ได้ยืนยันลิงก์ทางการ ห้ามเดาลิงก์
 * มีเว็บปลอมที่เก็บเงินค่ากรอกเลียนแบบเว็บของทุกประเทศในรายการนี้
 */
class ArrivalCards
{
    public const CHECKED_AT = '2026-12-31';

    /** days = กรอกได้ตั้งแต่กี่วันก่อนถึง */
    private const LIST = [
        'MY' => ['name' => 'MDAC (Malaysia Digital Arrival Card)', 'days' => 3, 'url' => 'https://imigresen-online.imi.gov.my/mdac/main'],
        'SG' => ['name' => 'SG Arrival Card', 'days' => 3, 'url' => 'https://www.ica.gov.sg/'],
        'ID' => ['name' => 'All Indonesia Arrival Card', 'days' => 3, 'url' => 'https://allindonesia.imigrasi.go.id/'],
        'TW' => ['name' => 'TWAC (Taiwan Arrival Card)', 'days' => 7, 'url' => 'https://twac.immigration.gov.tw/'],
        'KH' => ['name' => 'Cambodia e-Arrival', 'days' => 7, 'url' => 'https://www.arrival.gov.kh/', 'air_only' => true],
        'KR' => ['name' => 'Korea e-Arrival Card', 'days' => 3, 'url' => 'https://www.e-arrivalcard.go.kr/'],
        'PH' => ['name' => 'eTravel', 'days' => 3, 'url' => 'https://etravel.gov.ph/'],
    ];

    /**
     * @param  bool  $byAir  บางประเทศบังคับเฉพาะคนที่เข้าทางอากาศ
     * @return array{name: string, days: int, url: ?string, checked_at: string}|null
     */
    public static function for(?string $country, bool $byAir): ?array
    {
        $entry = self::LIST[strtoupper((string) $country)] ?? null;
        if (! $entry || (($entry['air_only'] ?? false) && ! $byAir)) {
            return null;
        }

        return [
            'name' => $entry['name'],
            'days' => $entry['days'],
            'url' => $entry['url'],
            'checked_at' => self::CHECKED_AT,
        ];
    }
}
