<?php

namespace App\Support;

/**
 * สายการบินไหนเปิดเช็กอินออนไลน์เมื่อไหร่ ปิดเมื่อไหร่ และกดที่ลิงก์ไหน
 *
 * ใส่เฉพาะสายที่อ่านเจอบนเว็บของสายการบินเอง (CHECKED_AT) และทุกที่ที่แสดงต้องขึ้น
 * วันที่ตรวจ สายที่ไม่อยู่ในนี้หรือหน้าเว็บของเขาเขียนไม่ตรงกัน = ไม่รู้เวลาเปิด
 * ระบบจะเตือนแบบไม่อ้างว่าเปิดแล้ว ห้ามเดาเวลาใส่แทน แอดมินกรอกทับเองได้ที่หน้าเตรียมบิน
 * ({@see Airlines::checkIn()}) ค่าของแอดมินชนะทั้งชุดเสมอ
 */
class OnlineCheckIn
{
    public const CHECKED_AT = '2027-01-01';

    /** เช็กอินออนไลน์ได้และรู้เวลา · ได้แต่ไม่รู้เวลา · ต้องไปเคาน์เตอร์ */
    public const ONLINE = 'online';

    public const UNKNOWN = 'unknown';

    public const COUNTER = 'counter';

    /**
     * opens = เปิดก่อนเครื่องออกกี่ชั่วโมง, closes = ปิดก่อนเครื่องออกกี่นาที
     * scope = เงื่อนไขนี้ใช้กับเที่ยวบินแบบไหน (อีกแบบใช้ `other`)
     */
    private const LIST = [
        'TG' => ['opens' => 24, 'closes' => 90, 'url' => 'https://www.thaiairways.com/en-th/content/check-in/'],
        'FD' => ['opens' => 336, 'closes' => 60, 'url' => 'https://www.airasia.com/check-in'],
        'AK' => ['opens' => 336, 'closes' => 60, 'url' => 'https://www.airasia.com/check-in'],
        'XJ' => ['opens' => 336, 'closes' => 240, 'url' => 'https://www.airasia.com/check-in'],
        'D7' => ['opens' => 336, 'closes' => 240, 'url' => 'https://www.airasia.com/check-in'],
        // เวลาเปิดบนเว็บของเขาเองขัดกัน (24 ชม. กับ 4 ชม.)
        'SL' => ['opens' => null, 'closes' => null, 'url' => 'https://www.lionairthai.com/en/Flight/Web-Checkin'],
        // เว็บของเขาเขียนว่าใช้กับเที่ยวบินระหว่างประเทศไม่ได้
        'VZ' => ['opens' => 24, 'closes' => 60, 'url' => 'https://th.vietjetair.com/page/online-checkin', 'scope' => 'domestic', 'other' => self::COUNTER],
        // รายชื่อประเทศที่ใช้ได้ไม่ชัดว่ารวมไทย
        'VJ' => ['opens' => null, 'closes' => null, 'url' => 'https://www.vietjetair.com/en/checkin'],
        'VN' => ['opens' => 24, 'closes' => 60, 'url' => 'https://www.vietnamairlines.com/th/en/travel-information/check-in/online-check-in'],
        'JL' => ['opens' => 24, 'closes' => 60, 'url' => 'https://www.jal.co.jp/en-us/travel-info/boarding/online-checkin.html'],
        'NH' => ['opens' => 24, 'closes' => 75, 'url' => 'https://www.ana.co.jp/en/us/travel-information/online-check-in/'],
        'SQ' => ['opens' => 48, 'closes' => 90, 'url' => 'https://www.singaporeair.com/en_UK/sg/travel-info/check-in/'],
        'TR' => ['opens' => 48, 'closes' => 90, 'url' => 'https://checkin.flyscoot.com/'],
        'BR' => ['opens' => 48, 'closes' => 70, 'url' => 'https://www.evaair.com/en-global/fly-prepare/at-the-airport/check-in/online-check-in/'],
        'CI' => ['opens' => 48, 'closes' => 60, 'url' => 'https://www.china-airlines.com/us/en/prepare-for-the-fly/information/check-in/online-check-in'],
        'JX' => ['opens' => 48, 'closes' => 60, 'url' => 'https://www.starlux-airlines.com/en-US/check-in-fly/check-in-now/online-check-in'],
        'UO' => ['opens' => 48, 'closes' => 75, 'url' => 'https://www.hkexpress.com/en/travel-help/check-in-guide'],
        'HX' => ['opens' => 48, 'closes' => 90, 'url' => 'https://new.hongkongairlines.com/hxnewb2c/precheckin/search'],
        'KE' => ['opens' => 48, 'closes' => 60, 'url' => 'https://www.koreanair.com/contents/plan-your-travel/check-in/self-check-in/online-check-in?hl=en'],
        '7C' => ['opens' => 24, 'closes' => 90, 'url' => 'https://www.jejuair.net/en/linkService/fastProcedure/guide.do'],
    ];

    /**
     * @return array{mode: string, url: ?string, opens_hours: ?int, closes_minutes: ?int, checked_at: ?string}
     */
    public static function for(?string $airline, bool $domestic): array
    {
        $custom = Airlines::checkIn($airline);
        if ($custom !== null) {
            return $custom['mode'] === self::COUNTER
                ? self::row(self::COUNTER, checkedAt: $custom['checked_at'])
                : self::row(self::ONLINE, $custom['url'], $custom['opens_hours'], $custom['closes_minutes'], $custom['checked_at']);
        }

        $entry = self::LIST[$airline ?? ''] ?? null;
        if ($entry === null) {
            return self::row(self::UNKNOWN);
        }

        if (isset($entry['scope']) && $entry['scope'] !== ($domestic ? 'domestic' : 'international')) {
            return self::row($entry['other'], checkedAt: self::CHECKED_AT);
        }

        return $entry['opens'] === null
            ? self::row(self::UNKNOWN, $entry['url'], checkedAt: self::CHECKED_AT)
            : self::row(self::ONLINE, $entry['url'], $entry['opens'], $entry['closes'], self::CHECKED_AT);
    }

    /** ค่าที่ระบบมีให้ก่อนแอดมินทับ — หน้าแอดมินโชว์เป็นค่าตั้งต้นของช่องกรอก */
    public static function registered(string $airline): ?array
    {
        $entry = self::LIST[$airline] ?? null;

        return $entry ? [
            'url' => $entry['url'],
            'opens_hours' => $entry['opens'],
            'closes_minutes' => $entry['closes'],
            'domestic_only' => ($entry['scope'] ?? null) === 'domestic',
            'checked_at' => self::CHECKED_AT,
        ] : null;
    }

    private static function row(string $mode, ?string $url = null, ?int $opens = null, ?int $closes = null, ?string $checkedAt = null): array
    {
        return [
            'mode' => $mode,
            'url' => $url,
            'opens_hours' => $opens,
            'closes_minutes' => $closes,
            'checked_at' => $checkedAt,
        ];
    }
}
