<?php

namespace App\Support;

/**
 * น้ำดื่มที่ทีมงานแจก — ที่เดียวที่รู้รูปร่างของ `water_plan` (ทั้งบนทริปและบนรอบ)
 *
 * ลูกค้าเคยเข้าใจว่าน้ำมีให้ไม่จำกัด แล้วไปเจอหน้างานว่าได้คนละขวดสองขวด จึงต้องบอก
 * เป็นตัวเลขชัด ๆ ว่าคนละกี่ขวด ขวดละกี่ ml แจกตอนไหน และพูดออกมาตรง ๆ ว่า
 * "แจกตามจำนวนนี้ ไม่ได้มีให้ไม่จำกัด" ทุกหน้าจอ (หน้าสรุปก่อนจ่าย ใบจอง คู่มือวัน
 * เดินทาง แชท ใบเดินทาง) อ่านคำชุดเดียวจากที่นี่
 *
 * ที่เก็บ: {handouts: [{when, bottles, ml}], refill: available|none|'', bring_ml: int|null, note}
 * null = ยังไม่ระบุ (หน้าจอซ่อนทั้งก้อน) ต่างจาก handouts ว่าง = "ระบุแล้วว่าไม่มีน้ำแจก"
 *
 * ทริปถือค่าเริ่มต้น รอบแก้ทับได้ (ช่วงร้อนแจกเพิ่ม) — ดู TripSchedule::waterPlan()
 */
class TripWaterPlan
{
    /** มีจุดให้เติมน้ำระหว่างทริป (แคมป์ ร้านค้า ถังน้ำบนรถ) */
    public const REFILL_AVAILABLE = 'available';

    /** ไม่มีที่เติม — ต้องพกให้พอตั้งแต่ต้น */
    public const REFILL_NONE = 'none';

    public const REFILLS = [self::REFILL_AVAILABLE, self::REFILL_NONE];

    public const MAX_HANDOUTS = 10;

    public const MAX_BOTTLES = 20;

    public const MIN_ML = 100;

    public const MAX_ML = 6000;

    /** แนะนำพกเพิ่มได้ไม่เกิน 10 ลิตร — มากกว่านี้คือพิมพ์ผิด */
    public const MAX_BRING_ML = 10000;

    /** "ตอนขึ้นรถ", "ก่อนเริ่มเดินวันที่ 2" — ยาวกว่านี้ไปเขียนในหมายเหตุ */
    public const WHEN_MAX = 80;

    public const NOTE_MAX = 300;

    /**
     * กฎตรวจฟอร์มแอดมิน — ใช้ทั้งฟอร์มทริปและฟอร์มรอบ (สร้าง/แก้) ให้ตรงกันทุกที่
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'water_plan' => ['nullable', 'array'],
            'water_plan.handouts' => ['nullable', 'array', 'max:'.self::MAX_HANDOUTS],
            'water_plan.handouts.*.when' => ['nullable', 'string', 'max:'.self::WHEN_MAX],
            'water_plan.handouts.*.bottles' => ['required', 'integer', 'min:1', 'max:'.self::MAX_BOTTLES],
            'water_plan.handouts.*.ml' => ['required', 'integer', 'min:'.self::MIN_ML, 'max:'.self::MAX_ML],
            'water_plan.refill' => ['nullable', 'string', 'in:'.implode(',', self::REFILLS)],
            'water_plan.bring_ml' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_BRING_ML],
            'water_plan.note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
        ];
    }

    /**
     * จัดระเบียบค่าดิบให้อยู่ในรูปที่เก็บ — null เมื่อไม่ได้ส่งรูปที่รู้จักมาเลย
     *
     * แถวที่ไม่มีจำนวนขวดหรือขนาดถูกทิ้ง (บอก "แจกน้ำ" โดยไม่มีตัวเลขคือปัญหาเดิม)
     * ตัวเลขเกินขอบถูกบีบเข้าขอบ ไม่ปัดทิ้ง
     *
     * @return array{handouts: array<int, array{when: string, bottles: int, ml: int}>, refill: string, bring_ml: int|null, note: string}|null
     */
    public static function normalize(mixed $raw): ?array
    {
        if (! is_array($raw) || ! array_key_exists('handouts', $raw) || ! is_array($raw['handouts'] ?? [])) {
            return null;
        }

        $handouts = [];
        foreach (array_values($raw['handouts'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $bottles = self::int($row['bottles'] ?? null);
            $ml = self::int($row['ml'] ?? null);
            if ($bottles === null || $bottles < 1 || $ml === null || $ml < 1) {
                continue;
            }

            $handouts[] = [
                'when' => self::clip($row['when'] ?? '', self::WHEN_MAX),
                'bottles' => min(self::MAX_BOTTLES, $bottles),
                'ml' => max(self::MIN_ML, min(self::MAX_ML, $ml)),
            ];

            if (count($handouts) >= self::MAX_HANDOUTS) {
                break;
            }
        }

        $refill = $raw['refill'] ?? '';
        $bring = self::int($raw['bring_ml'] ?? null);

        return [
            'handouts' => $handouts,
            'refill' => in_array($refill, self::REFILLS, true) ? $refill : '',
            'bring_ml' => $bring !== null && $bring > 0 ? min(self::MAX_BRING_ML, $bring) : null,
            'note' => self::clip($raw['note'] ?? '', self::NOTE_MAX),
        ];
    }

    /**
     * รูปที่หน้าจอลูกค้าวาด — null เมื่อยังไม่ได้ระบุ
     *
     * @return array<string, mixed>|null
     */
    public static function present(mixed $raw): ?array
    {
        $plan = self::normalize($raw);
        if ($plan === null) {
            return null;
        }

        $handouts = array_map(fn (array $row) => [
            'when' => $row['when'] !== '' ? $row['when'] : null,
            'bottles' => $row['bottles'],
            'ml' => $row['ml'],
            'size_label' => self::sizeLabel($row['ml']),
            // "1 ขวด × 600 ml"
            'amount_label' => AppLocale::choice(':count ขวด', $row['bottles']).' × '.self::sizeLabel($row['ml']),
        ], $plan['handouts']);

        $bottles = array_sum(array_column($plan['handouts'], 'bottles'));
        $totalMl = array_sum(array_map(fn (array $row) => $row['bottles'] * $row['ml'], $plan['handouts']));
        $sizes = array_values(array_unique(array_column($plan['handouts'], 'ml')));

        return [
            'handouts' => $handouts,
            'total_bottles' => $bottles,
            'total_ml' => $totalMl,
            'has_water' => $bottles > 0,
            'label' => $bottles > 0
                ? AppLocale::choice('น้ำดื่ม :count ขวด', $bottles)
                : __('ไม่มีน้ำดื่มแจก'),
            'summary' => self::summary($bottles, $totalMl, $sizes),
            // ประโยคที่ต้องอยู่ข้างตัวเลขเสมอ — ปัญหาจริงคือคนคิดว่าน้ำไม่จำกัด
            'limited_notice' => $bottles > 0
                ? __('แจกตามจำนวนนี้เท่านั้น ไม่ได้มีให้ไม่จำกัด')
                : __('ทริปนี้ไม่ได้แจกน้ำดื่ม กรุณาเตรียมมาเอง'),
            'refill' => $plan['refill'] !== '' ? $plan['refill'] : null,
            'refill_label' => match ($plan['refill']) {
                self::REFILL_AVAILABLE => __('มีจุดให้เติมน้ำระหว่างทริป'),
                self::REFILL_NONE => __('ไม่มีจุดเติมน้ำระหว่างทาง'),
                default => null,
            },
            'bring_ml' => $plan['bring_ml'],
            'bring_label' => $plan['bring_ml'] !== null
                ? __('แนะนำพกน้ำเพิ่มเองอย่างน้อย :amount', ['amount' => self::sizeLabel($plan['bring_ml'])])
                : null,
            'note' => $plan['note'] !== '' ? $plan['note'] : null,
        ];
    }

    /**
     * ข้อความหลายบรรทัดสำหรับที่ที่วาดการ์ดไม่ได้ — ห้องแชท ใบเดินทาง ผู้ช่วย AI
     */
    public static function text(mixed $raw): ?string
    {
        $water = self::present($raw);
        if ($water === null) {
            return null;
        }

        $lines = ['💧 '.__('น้ำดื่ม').': '.$water['summary']];
        foreach ($water['handouts'] as $row) {
            $lines[] = '• '.($row['when'] !== null ? $row['when'].': ' : '').$row['amount_label'];
        }
        $lines[] = $water['limited_notice'];

        $extra = array_values(array_filter([$water['refill_label'], $water['bring_label']]));
        if ($extra !== []) {
            $lines[] = implode(' · ', $extra);
        }
        if ($water['note'] !== null) {
            $lines[] = __('หมายเหตุ').': '.$water['note'];
        }

        return implode("\n", $lines);
    }

    /** "600 ml" / "1.5 ลิตร" */
    public static function sizeLabel(int $ml): string
    {
        if ($ml < 1000) {
            return $ml.' ml';
        }

        $liters = rtrim(rtrim(number_format($ml / 1000, 2, '.', ''), '0'), '.');

        return __(':liters ลิตร', ['liters' => $liters]);
    }

    /**
     * "แจกน้ำดื่มคนละ 2 ขวด · ขวดละ 600 ml" — ขนาดปนกันบอกยอดรวมแทน
     *
     * @param  array<int, int>  $sizes
     */
    private static function summary(int $bottles, int $totalMl, array $sizes): string
    {
        if ($bottles === 0) {
            return __('ไม่มีน้ำดื่มแจก — กรุณาเตรียมมาเอง');
        }

        $head = AppLocale::choice('แจกน้ำดื่มคนละ :count ขวด', $bottles);

        return count($sizes) === 1
            ? $head.' · '.__('ขวดละ :size', ['size' => self::sizeLabel($sizes[0])])
            : $head.' · '.__('รวม :size', ['size' => self::sizeLabel($totalMl)]);
    }

    private static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\s*\d+\s*$/', $value)) {
            return (int) $value;
        }
        if (is_float($value)) {
            return (int) round($value);
        }

        return null;
    }

    private static function clip(mixed $value, int $max): string
    {
        $text = is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';

        return mb_substr($text, 0, $max);
    }
}
