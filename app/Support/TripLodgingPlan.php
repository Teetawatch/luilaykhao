<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * ที่พักรายคืน — ที่เดียวที่รู้รูปร่างของ `lodging_plan` (ทั้งบนทริปและบนรอบ)
 *
 * พ.ร.บ.ธุรกิจนำเที่ยวฯ มาตรา 26(6) ให้รายการนำเที่ยวบอก "ลักษณะและประเภทของที่พัก"
 * จึงเก็บทั้งประเภท (โรงแรม/แคมป์/…) ระดับ (3 ดาว, เต็นท์ 2 คน) และชื่อของแต่ละคืน
 * ทุกหน้าจออ่านคำชุดเดียวจากที่นี่
 *
 * ที่เก็บ: {nights: [{kind, name, standard, area, similar, map_url, image, note}], note}
 * ลำดับในรายการคือเลขคืน ห้ามตัดแถวว่างตรงกลางทิ้ง ไม่งั้น "คืนที่ 3" จะเลื่อนเป็นคืนที่ 2
 * คืนที่ยังไม่มีชื่อ = บอกตรง ๆ ว่าทีมงานจะแจ้งก่อนเดินทาง
 *
 * null = ยังไม่ระบุ (หน้าจอซ่อนทั้งก้อน) ทริปถือค่าเริ่มต้น รอบแก้ทับได้ทั้งก้อน
 * — ดู TripSchedule::lodging()
 *
 * คนละเรื่องกับ `travel_info.hotels` (ที่อยู่ภาษาท้องถิ่นของทริปบิน เห็นเฉพาะคนในรอบ)
 * และ `stays` (ที่พักชุมชนที่ลูกค้าจองแยกเอง)
 */
class TripLodgingPlan
{
    /** ประเภทที่พัก → ชื่อที่ลูกค้าเห็น (ลำดับนี้คือลำดับในฟอร์มแอดมิน) */
    public const KINDS = [
        'hotel' => 'โรงแรม',
        'resort' => 'รีสอร์ต',
        'homestay' => 'โฮมสเตย์',
        'guesthouse' => 'เกสต์เฮาส์',
        'cabin' => 'บ้านพัก',
        'hut' => 'ที่พักบนเขา',
        'camp' => 'กางเต็นท์',
        'boat' => 'นอนบนเรือ',
        'vehicle' => 'นอนบนรถ',
        'other' => 'ที่พัก',
    ];

    public const MAX_NIGHTS = 30;

    public const NAME_MAX = 150;

    /** "3 ดาว", "เต็นท์ 2 คน/หลัง" */
    public const STANDARD_MAX = 80;

    public const AREA_MAX = 150;

    public const NIGHT_NOTE_MAX = 200;

    public const NOTE_MAX = 300;

    /**
     * กฎตรวจฟอร์มแอดมิน — ใช้ทั้งฟอร์มทริปและฟอร์มรอบให้ตรงกัน
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'lodging_plan' => ['nullable', 'array'],
            'lodging_plan.nights' => ['nullable', 'array', 'max:'.self::MAX_NIGHTS],
            'lodging_plan.nights.*' => ['array'],
            'lodging_plan.nights.*.kind' => ['nullable', 'in:'.implode(',', array_keys(self::KINDS))],
            'lodging_plan.nights.*.name' => ['nullable', 'string', 'max:'.self::NAME_MAX],
            'lodging_plan.nights.*.standard' => ['nullable', 'string', 'max:'.self::STANDARD_MAX],
            'lodging_plan.nights.*.area' => ['nullable', 'string', 'max:'.self::AREA_MAX],
            'lodging_plan.nights.*.similar' => ['nullable', 'boolean'],
            'lodging_plan.nights.*.map_url' => ['nullable', 'url:http,https', 'max:500'],
            'lodging_plan.nights.*.image' => ['nullable', 'string', 'max:2048'],
            'lodging_plan.nights.*.note' => ['nullable', 'string', 'max:'.self::NIGHT_NOTE_MAX],
            'lodging_plan.note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
        ];
    }

    /**
     * รูปเดียวที่เก็บลงฐานข้อมูล — null เมื่อไม่มีคืนไหนระบุอะไรเลย
     *
     * @return array{nights: list<array<string, mixed>>, note: string}|null
     */
    public static function normalize(mixed $raw): ?array
    {
        if (! is_array($raw) || ! is_array($raw['nights'] ?? null)) {
            return null;
        }

        $nights = [];
        foreach (array_slice(array_values($raw['nights']), 0, self::MAX_NIGHTS) as $row) {
            $row = is_array($row) ? $row : [];
            $kind = $row['kind'] ?? null;
            $nights[] = [
                'kind' => is_string($kind) && isset(self::KINDS[$kind]) ? $kind : '',
                'name' => self::clip($row['name'] ?? '', self::NAME_MAX),
                'standard' => self::clip($row['standard'] ?? '', self::STANDARD_MAX),
                'area' => self::clip($row['area'] ?? '', self::AREA_MAX),
                'similar' => filter_var($row['similar'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'map_url' => self::link($row['map_url'] ?? ''),
                'image' => self::clip($row['image'] ?? '', 2048),
                'note' => self::clip($row['note'] ?? '', self::NIGHT_NOTE_MAX),
            ];
        }

        $filled = array_filter($nights, fn (array $n) => $n['kind'] !== '' || $n['name'] !== '');
        if ($filled === []) {
            return null;
        }

        return ['nights' => $nights, 'note' => self::clip($raw['note'] ?? '', self::NOTE_MAX)];
    }

    /**
     * ฉบับที่หน้าจอลูกค้าวาด — คืนติดกันที่พักที่เดียวกันรวมเป็นการ์ดเดียว
     *
     * ใส่ $startDate (วันเดินทางของรอบ) เมื่อรู้รอบแล้ว แต่ละคืนจะมีวันที่จริงติดไป
     *
     * @return array<string, mixed>|null
     */
    public static function present(mixed $raw, ?CarbonInterface $startDate = null): ?array
    {
        $plan = self::normalize($raw);
        if ($plan === null) {
            return null;
        }

        $groups = [];
        foreach ($plan['nights'] as $index => $night) {
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['night'] === $night) {
                $groups[$last]['to'] = $index + 1;

                continue;
            }
            $groups[] = ['from' => $index + 1, 'to' => $index + 1, 'night' => $night];
        }

        $stays = array_map(fn (array $g) => self::stay($g, $startDate), $groups);
        $count = count($plan['nights']);
        $label = AppLocale::choice('พัก :count คืน', $count);
        $places = collect($stays)->reject(fn ($s) => $s['pending'])->pluck('title')->unique()->values()->all();

        return [
            'nights_count' => $count,
            'label' => $label,
            'summary' => $places === [] ? $label : $label.' · '.implode(' · ', $places),
            'stays' => $stays,
            'has_pending' => collect($stays)->contains('pending', true),
            'note' => $plan['note'] !== '' ? $plan['note'] : null,
        ];
    }

    /**
     * ข้อความหลายบรรทัดสำหรับห้องแชทและผู้ช่วย AI — null เมื่อยังไม่ระบุ (ห้ามเดา)
     */
    public static function text(mixed $raw, ?CarbonInterface $startDate = null): ?string
    {
        $lodging = self::present($raw, $startDate);
        if ($lodging === null) {
            return null;
        }

        $lines = ['🛏️ '.__('ที่พักระหว่างทริป').': '.$lodging['label']];
        foreach ($lodging['stays'] as $stay) {
            $head = $stay['label'].($stay['date_label'] ? ' ('.$stay['date_label'].')' : '');
            $lines[] = '• '.$head.': '.implode(' · ', array_filter([$stay['title'], $stay['detail'], $stay['note']]));
        }
        if ($lodging['note']) {
            $lines[] = __('หมายเหตุ').': '.$lodging['note'];
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{from: int, to: int, night: array<string, mixed>}  $group
     * @return array<string, mixed>
     */
    private static function stay(array $group, ?CarbonInterface $startDate): array
    {
        ['from' => $from, 'to' => $to, 'night' => $night] = $group;

        $kindLabel = $night['kind'] !== '' ? __(self::KINDS[$night['kind']]) : null;
        // นอนบนรถ/กางเต็นท์ไม่ต้องมีชื่อก็ครบแล้ว — ที่เหลือไม่มีชื่อ = ยังบอกไม่ได้
        $pending = $night['name'] === '' && ! in_array($night['kind'], ['vehicle', 'boat', 'camp'], true);
        $title = $night['name'] !== '' ? $night['name'] : ($kindLabel ?? __('ที่พัก'));
        if ($night['similar'] && $night['name'] !== '') {
            $title = __(':name หรือเทียบเท่า', ['name' => $title]);
        }

        $start = $startDate?->copy()->startOfDay()->addDays($from - 1);
        $end = $startDate?->copy()->startOfDay()->addDays($to - 1);

        return [
            'from' => $from,
            'to' => $to,
            'nights' => $to - $from + 1,
            'label' => $from === $to
                ? __('คืนที่ :night', ['night' => $from])
                : __('คืนที่ :from–:to', ['from' => $from, 'to' => $to]),
            'date' => $start?->toDateString(),
            'date_label' => $start
                ? ($from === $to
                    ? AppLocale::shortDate($start)
                    : AppLocale::shortDate($start).' – '.AppLocale::shortDate($end))
                : null,
            'kind' => $night['kind'] !== '' ? $night['kind'] : 'other',
            'kind_label' => $kindLabel,
            'title' => $title,
            // "โรงแรม · 3 ดาว · เวียงจันทน์" — ไม่ซ้ำประเภทเมื่อหัวการ์ดคือประเภทอยู่แล้ว
            'detail' => implode(' · ', array_filter([
                $night['name'] !== '' ? $kindLabel : null,
                $night['standard'],
                $night['area'],
            ])) ?: null,
            'pending' => $pending,
            'pending_label' => $pending ? __('ทีมงานจะแจ้งชื่อที่พักก่อนเดินทาง') : null,
            'map_url' => $night['map_url'] !== '' ? $night['map_url'] : null,
            'image' => $night['image'] !== '' ? $night['image'] : null,
            'note' => $night['note'] !== '' ? $night['note'] : null,
        ];
    }

    /** ลิงก์แผนที่ไปอยู่ใน href ของหน้าลูกค้า — รับเฉพาะ http(s) */
    private static function link(mixed $value): string
    {
        $url = self::clip($value, 500);

        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    private static function clip(mixed $value, int $max): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : '';
    }
}
