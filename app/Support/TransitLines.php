<?php

namespace App\Support;

/**
 * รถไฟฟ้าใกล้จุดรับ — ลูกค้าส่วนใหญ่อยู่กรุงเทพฯ และนั่ง BTS/MRT มาขึ้นรถ จึงบอก
 * ไว้กับจุดรับว่าลงสถานีไหน ทางออกไหน เดินกี่นาที (`schedule_pickup_points.transit`)
 *
 * ที่เดียวที่รู้รายชื่อสาย สีประจำสาย และชื่อสายทุกภาษา — แอปและเว็บวาดตามค่าที่
 * presentList() ส่งไป ไม่มีตารางสายของตัวเอง (ฟอร์มแอดมินใน SchedulesPage.vue
 * มีรายการคีย์ชุดเดียวกัน เพิ่มสายใหม่ต้องเพิ่มทั้งสองที่)
 *
 * เก็บแถวละ {line, station, code, exit, walk_minutes}: ชื่อสถานีเป็นข้อความไทยที่
 * ContentTranslationService แปลให้ลูกค้าต่างชาติ ส่วน line/code/exit ไม่มีอักษรไทย
 * จึงไม่ถูกส่งไปแปล
 */
class TransitLines
{
    /** สถานีใกล้จุดรับได้ไม่เกินเท่านี้ — จุดเดียวที่อยู่ระหว่างสามสายยังพอ */
    public const MAX_STATIONS = 3;

    /**
     * system = ป้ายตัวใหญ่บนไอคอน (BTS / MRT / ARL / SRT), color = สีประจำสาย,
     * text = สีตัวหนังสือบนพื้นสีสาย (สายสีเหลือง/ทองใช้ตัวเข้มถึงอ่านออก)
     */
    public const LINES = [
        'bts_sukhumvit' => ['system' => 'BTS', 'color' => '#76B82A', 'text' => '#FFFFFF',
            'th' => 'สายสุขุมวิท', 'en' => 'Sukhumvit Line', 'zh' => '素坤逸线'],
        'bts_silom' => ['system' => 'BTS', 'color' => '#00754A', 'text' => '#FFFFFF',
            'th' => 'สายสีลม', 'en' => 'Silom Line', 'zh' => '是隆线'],
        'bts_gold' => ['system' => 'BTS', 'color' => '#C9A227', 'text' => '#2B2100',
            'th' => 'สายสีทอง', 'en' => 'Gold Line', 'zh' => '金线'],
        'mrt_blue' => ['system' => 'MRT', 'color' => '#1B4FA0', 'text' => '#FFFFFF',
            'th' => 'สายสีน้ำเงิน', 'en' => 'Blue Line', 'zh' => '蓝线'],
        'mrt_purple' => ['system' => 'MRT', 'color' => '#6A2C91', 'text' => '#FFFFFF',
            'th' => 'สายสีม่วง', 'en' => 'Purple Line', 'zh' => '紫线'],
        'mrt_yellow' => ['system' => 'MRT', 'color' => '#F2C200', 'text' => '#2B2100',
            'th' => 'สายสีเหลือง', 'en' => 'Yellow Line', 'zh' => '黄线'],
        'mrt_pink' => ['system' => 'MRT', 'color' => '#E1218B', 'text' => '#FFFFFF',
            'th' => 'สายสีชมพู', 'en' => 'Pink Line', 'zh' => '粉红线'],
        'arl' => ['system' => 'ARL', 'color' => '#A6192E', 'text' => '#FFFFFF',
            'th' => 'แอร์พอร์ต เรล ลิงก์', 'en' => 'Airport Rail Link', 'zh' => '机场快线'],
        'srt_dark_red' => ['system' => 'SRT', 'color' => '#B0191E', 'text' => '#FFFFFF',
            'th' => 'สายสีแดงเข้ม', 'en' => 'Dark Red Line', 'zh' => '深红线'],
        'srt_light_red' => ['system' => 'SRT', 'color' => '#E4606A', 'text' => '#FFFFFF',
            'th' => 'สายสีแดงอ่อน', 'en' => 'Light Red Line', 'zh' => '浅红线'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LINES);
    }

    /**
     * แถวที่ใช้ได้จริง — สายไม่รู้จักหรือไม่มีชื่อสถานีถูกตัดทิ้ง, "ทางออก 3"/"Exit 3"
     * เหลือแค่ "3" (ไคลเอนต์เติมคำว่าทางออกเองตามภาษา)
     *
     * @return list<array{line: string, station: string, code: string|null, exit: string|null, walk_minutes: int|null}>
     */
    public static function clean(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $line = trim((string) ($row['line'] ?? ''));
            $station = self::squash($row['station'] ?? '');
            if (! isset(self::LINES[$line]) || $station === '') {
                continue;
            }
            // "สถานีอโศก" → "อโศก" — คำว่าสถานีไคลเอนต์ไม่ได้เติม แต่ซ้ำกับชื่อสายที่อยู่ข้างกัน
            $station = trim((string) preg_replace('/^(สถานี|station)\s*/iu', '', $station)) ?: $station;

            $code = strtoupper(str_replace(' ', '', self::squash($row['code'] ?? ''))) ?: null;
            $exit = trim((string) preg_replace('/^(ทางออก(ที่)?|exit|出口)\s*(no\.?)?\s*/iu', '', self::squash($row['exit'] ?? ''))) ?: null;
            $walk = $row['walk_minutes'] ?? null;
            $walk = is_numeric($walk) && (int) $walk > 0 ? min(60, (int) $walk) : null;

            $clean[] = [
                'line' => $line,
                'station' => mb_substr($station, 0, 80),
                'code' => $code !== null ? mb_substr($code, 0, 8) : null,
                'exit' => $exit !== null ? mb_substr($exit, 0, 20) : null,
                'walk_minutes' => $walk,
            ];
            if (count($clean) >= self::MAX_STATIONS) {
                break;
            }
        }

        return $clean;
    }

    /**
     * ฉบับที่ไคลเอนต์วาด — แถวที่เก็บไว้ + ป้ายระบบ สีสาย และชื่อสายตามภาษาเนื้อหา
     * ของ request (หลังบ้าน/สตาฟเห็นไทยเสมอ เพราะ ContentLocale เป็น null ที่นั่น)
     *
     * @param  mixed  $rows  ค่าที่ผ่าน tr('transit') แล้ว (ชื่อสถานีแปลแล้ว)
     * @return list<array<string, mixed>>
     */
    public static function presentList(mixed $rows): array
    {
        $locale = ContentLocale::current() ?? 'th';

        return array_map(function (array $row) use ($locale) {
            $meta = self::LINES[$row['line']];

            return [
                ...$row,
                'system' => $meta['system'],
                'line_name' => $meta[$locale] ?? $meta['en'],
                'color' => $meta['color'],
                'text_color' => $meta['text'],
            ];
        }, self::clean($rows));
    }

    /**
     * หนึ่งบรรทัดภาษาไทยสำหรับข้อความแจ้งเตือน — "BTS อโศก ทางออก 3"
     * (push ถูกแปลตอนส่งโดย NotificationTranslator สำหรับลูกค้าต่างชาติอยู่แล้ว)
     */
    public static function summary(mixed $rows): ?string
    {
        $first = self::presentList($rows)[0] ?? null;
        if ($first === null) {
            return null;
        }

        $text = $first['system'].' '.$first['station'];

        return $first['exit'] !== null ? $text.' ทางออก '.$first['exit'] : $text;
    }

    private static function squash(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }
}
