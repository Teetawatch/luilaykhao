<?php

namespace App\Support;

/**
 * ของที่ต้องคิดเพิ่มตอนจัดกระเป๋าไปแต่ละประเทศ: ปลั๊ก แรงดันไฟ และของที่ห้ามนำเข้า
 *
 * กฎศุลกากรเปลี่ยนได้ ทุกที่ที่แสดงต้องขึ้นวันที่ตรวจ (CHECKED_AT) กับ DISCLAIMER
 * ประเทศที่ยังไม่มีแถวใน RULES คือยังไม่ได้ตรวจ หน้าจอจะบอกให้เช็กกับศุลกากรเอง
 * ห้ามเติมจากความจำ ทีมงานเพิ่มข้อควรระวังเองรายทริปได้ (trips.travel_prep.packing_notes)
 */
class TravelPacking
{
    public const CHECKED_AT = '2027-01-01';

    public const DISCLAIMER = 'กฎของแต่ละประเทศเปลี่ยนได้ ตรวจกับศุลกากรปลายทางอีกครั้งก่อนจัดกระเป๋า';

    /** ชนิดเต้ารับ + โวลต์ (worldstandards.eu) */
    private const PLUGS = [
        'LA' => ['ABC', 230], 'VN' => ['ABC', 230], 'KH' => ['ABCFG', 230], 'MM' => ['ABCDEFGI', 230],
        'MY' => ['G', 230], 'SG' => ['G', 230], 'ID' => ['CF', 230], 'PH' => ['ABC', 230],
        'NP' => ['CDM', 230], 'IN' => ['DM', 230], 'BT' => ['CDM', 230], 'LK' => ['G', 230],
        'CN' => ['AI', 230], 'TW' => ['AB', 110], 'HK' => ['G', 230], 'JP' => ['AB', 100],
        'KR' => ['CF', 230], 'KG' => ['CF', 230], 'GE' => ['CF', 230], 'TR' => ['CF', 230],
        'AU' => ['I', 230], 'NZ' => ['I', 230], 'CH' => ['CJ', 230], 'FR' => ['CE', 230],
        'IT' => ['CFL', 230], 'IS' => ['CF', 230], 'NO' => ['CF', 230], 'GB' => ['G', 230],
        'US' => ['AB', 120], 'PE' => ['ABC', 230], 'TZ' => ['G', 230],
    ];

    /** เครื่องใช้ไฟของไทยรับไฟ 220 โวลต์ — ต่ำกว่านี้เครื่องทำความร้อนที่ไม่รองรับสองแรงดันใช้ไม่ได้ */
    private const LOW_VOLTAGE = 200;

    /** ใช้กับทุกประเทศ: ออกจากไทยก็ผิดแล้ว ไม่ว่าปลายทางจะว่าอย่างไร (gov.uk, smartraveller.gov.au) */
    private const EVERYWHERE = ['cannabis' => 'กัญชาและของที่มีกัญชาผสม ห้ามนำออกจากไทยโดยไม่มีใบอนุญาต และผิดกฎหมายในหลายประเทศ'];

    private const RULES = [
        'JP' => [
            'source' => 'https://www.maff.go.jp/aqs/english/',
            'rules' => [
                'meat' => 'ห้ามนำเนื้อสัตว์และของแปรรูปเข้าเกือบทุกชนิด เช่น ไส้กรอก แฮม เบคอน เนื้อแห้ง และซาลาเปาไส้เนื้อ',
                'fresh' => 'ผักและผลไม้สดส่วนใหญ่ห้ามนำเข้า',
                'medicine' => 'ยามีจำนวนที่นำเข้าได้จำกัด ถ้าต้องใช้ยาประจำให้ตรวจก่อนเดินทาง',
            ],
        ],
        'TW' => [
            'source' => 'https://web.customs.gov.tw/etaipei',
            'rules' => [
                'meat' => 'ห้ามนำเนื้อสัตว์เข้าเกือบทุกชนิด รวมถึงอาหารบนเครื่องที่กินไม่หมด ปรับตั้งแต่ 200,000 ดอลลาร์ไต้หวัน',
                'vape' => 'บุหรี่ไฟฟ้า น้ำยา และบุหรี่แบบให้ความร้อน ห้ามนำเข้า',
            ],
        ],
        'KR' => [
            'source' => 'https://english.visitkorea.or.kr/',
            'rules' => [
                'meat' => 'ห้ามนำเนื้อสัตว์ แฮม ไส้กรอก และเนื้อแห้งเข้า ไม่แจ้งอาจถูกปรับถึง 10 ล้านวอน',
                'fresh' => 'ผลไม้สด เช่น มะม่วง ส้ม มะละกอ ห้ามนำเข้า',
            ],
        ],
        'HK' => [
            'source' => 'https://www.taco.gov.hk/',
            'rules' => [
                'vape' => 'บุหรี่ไฟฟ้าและบุหรี่แบบให้ความร้อน ห้ามนำเข้า และห้ามพกในที่สาธารณะ',
                'meat' => 'เนื้อสัตว์ สัตว์ปีก และไข่ ต้องมีใบอนุญาตจึงนำเข้าได้',
            ],
        ],
        'SG' => [
            'source' => 'https://www.customs.gov.sg/',
            'rules' => [
                'vape' => 'บุหรี่ไฟฟ้าทุกชนิดผิดกฎหมาย ห้ามนำเข้าและห้ามพก',
                'gum' => 'ห้ามนำหมากฝรั่งเข้า',
                'meat' => 'เนื้อสัตว์นำเข้าได้เฉพาะจากแหล่งที่สิงคโปร์อนุมัติ และไม่เกิน 5 กิโลกรัม',
            ],
        ],
        'CN' => [
            'source' => 'http://english.customs.gov.cn/',
            'rules' => [
                'meat' => 'ห้ามนำเนื้อสัตว์ นม ไข่ และอาหารทะเลส่วนใหญ่เข้า',
                'fresh' => 'ผัก ผลไม้สด และเมล็ดพันธุ์ ห้ามนำเข้า',
            ],
        ],
        'VN' => [
            'source' => 'https://www.gov.uk/foreign-travel-advice/vietnam/safety-and-security',
            'rules' => ['vape' => 'บุหรี่ไฟฟ้าผิดกฎหมาย ห้ามนำเข้าประเทศ'],
        ],
        'LA' => [
            'source' => 'https://www.smartraveller.gov.au/destinations/asia/laos',
            'rules' => ['vape' => 'บุหรี่ไฟฟ้า บุหรี่แบบให้ความร้อน และบารากู่ ห้ามนำเข้าหรือพก แม้แค่ผ่านทาง'],
        ],
        'KH' => [
            'source' => 'https://www.tobaccocontrollaws.org/legislation/cambodia',
            'rules' => ['vape' => 'บุหรี่ไฟฟ้า บุหรี่แบบให้ความร้อน และบารากู่ ห้ามนำเข้า ห้ามใช้ และห้ามพก'],
        ],
        'AU' => [
            'source' => 'https://www.agriculture.gov.au/biosecurity-trade/travelling/bringing-mailing-goods',
            'rules' => [
                'fresh' => 'ผักผลไม้สดและเนื้อสัตว์ห้ามนำเข้า',
                'declare' => 'อาหาร พืช และของที่ทำจากสัตว์ทุกอย่างต้องแจ้งที่ด่าน ไม่แจ้งถูกปรับและอาจถูกยกเลิกวีซ่า',
            ],
        ],
        'NZ' => [
            'source' => 'https://www.mpi.govt.nz/bring-send-to-nz/bringing-and-posting-items-to-nz/travelling-to-new-zealand',
            'rules' => ['declare' => 'อาหารทุกชนิดต้องแจ้งที่ด่านหรือทิ้งก่อน ไม่แจ้งถูกปรับทันที 400 ดอลลาร์นิวซีแลนด์ แม้ลืมโดยไม่ตั้งใจ'],
        ],
    ];

    /**
     * @param  ?string  $notes  ข้อควรระวังที่ทีมงานเพิ่มเอง บรรทัดละข้อ
     * @return array<string, mixed>|null
     */
    public static function for(?string $country, ?string $notes = null): ?array
    {
        $country = strtoupper((string) $country);
        if (! Countries::exists($country) || $country === Countries::HOME) {
            return null;
        }

        $known = self::RULES[$country] ?? null;
        $own = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $notes) ?: []), 'filled'));

        return [
            'country' => __(Countries::name($country)),
            'plug' => self::plug($country),
            'rules' => [
                ...self::rows($known['rules'] ?? []),
                ...self::rows(self::EVERYWHERE),
                ...array_map(fn (string $text) => ['key' => 'note:'.substr(md5($text), 0, 8), 'text' => $text], $own),
            ],
            // false = ยังไม่มีข้อมูลที่ตรวจแล้วของประเทศนี้ หน้าจอต้องบอกตรง ๆ ไม่ใช่เงียบ
            'rules_known' => $known !== null,
            'source_url' => $known['source'] ?? null,
            'checked_at' => self::CHECKED_AT,
            'disclaimer' => __(self::DISCLAIMER),
        ];
    }

    /** @return array{types: list<string>, volts: int, adapter: string, low_voltage: bool}|null */
    private static function plug(string $country): ?array
    {
        if (! isset(self::PLUGS[$country])) {
            return null;
        }

        [$types, $volts] = self::PLUGS[$country];
        $flat = str_contains($types, 'A');
        $round = str_contains($types, 'C');

        return [
            'types' => str_split($types),
            'volts' => $volts,
            // ปลั๊กในไทยมีหัวแบน (A) กับหัวกลม (C): รับได้ทั้งคู่ / รับได้แบบเดียว / ไม่ได้เลย
            'adapter' => match (true) {
                $flat && $round => 'none',
                $flat => 'flat_only',
                $round => 'round_only',
                default => 'needed',
            },
            'low_voltage' => $volts < self::LOW_VOLTAGE,
        ];
    }

    /** @param  array<string, string>  $rules */
    private static function rows(array $rules): array
    {
        return array_map(fn (string $key) => ['key' => $key, 'text' => __($rules[$key])], array_keys($rules));
    }
}
