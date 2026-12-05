<?php

namespace App\Support;

use App\Models\PublicHoliday;
use Carbon\CarbonImmutable;

/**
 * นโยบายยกเลิกที่พักเป็นวันที่จริง — "ยกเลิกภายใน 5 ธ.ค. คืน 100%" แทน "ก่อน 7 วัน"
 *
 * ใช้สูตรเดียวกับ StayBookingService::refundPercent(): วันที่ยกเลิกอยู่ห่างวันเข้าพัก
 * อย่างน้อย days วันของ tier ไหน ได้คืนตาม tier นั้น — ทั้งสองที่ต้องตรงกันเสมอ
 * วันเข้าพักเองยกเลิกในแอปไม่ได้ (StayBooking::canCancel) ช่วงสุดท้ายจึงจบวันก่อนเข้าพัก
 */
class StayPolicySchedule
{
    /** เงินคืนเข้าบัญชีภายในกี่วันทำการนับจากลูกค้าแจ้งบัญชี */
    public const REFUND_BUSINESS_DAYS = 7;

    /**
     * @return array{
     *   windows: array<int, array{percent: int, from: ?string, until: string, label: string, current: bool, past: bool}>,
     *   free_until: ?string,
     *   free_until_label: ?string,
     *   current_percent: ?int,
     *   check_in_note: string
     * }
     */
    public static function for(string $policy, \DateTimeInterface|string $checkIn, ?string $today = null): array
    {
        $checkIn = CarbonImmutable::parse(is_string($checkIn) ? $checkIn : $checkIn->format('Y-m-d'))->startOfDay();
        $today ??= now('Asia/Bangkok')->toDateString();

        $tiers = collect(config('stays.policies.'.$policy.'.tiers', []))
            ->sortByDesc('days')
            ->values();

        $raw = [];
        $prevDays = null;
        foreach ($tiers as $tier) {
            $days = (int) $tier['days'];
            $raw[] = [
                'percent' => (int) $tier['percent'],
                'from' => $prevDays === null ? null : $checkIn->subDays($prevDays - 1),
                'until' => $checkIn->subDays($days),
            ];
            $prevDays = $days;
        }

        // ใกล้กว่าทุก tier = ไม่คืน จนถึงวันก่อนเข้าพัก
        $raw[] = [
            'percent' => 0,
            'from' => $prevDays === null ? null : $checkIn->subDays($prevDays - 1),
            'until' => $checkIn->subDay(),
        ];

        $windows = [];
        $current = null;
        foreach ($raw as $w) {
            if ($w['from'] !== null && $w['from']->gt($w['until'])) {
                continue;
            }

            $from = $w['from']?->toDateString();
            $until = $w['until']->toDateString();
            $past = $until < $today;
            $isCurrent = ! $past && ($from === null || $from <= $today);
            if ($isCurrent) {
                $current = $w['percent'];
            }

            $windows[] = [
                'percent' => $w['percent'],
                'from' => $from,
                'until' => $until,
                'label' => self::label($w['percent'], $w['from'], $w['until']),
                'current' => $isCurrent,
                'past' => $past,
            ];
        }

        $first = $windows[0] ?? null;
        $free = $first && $first['percent'] === 100 && $first['from'] === null ? $first['until'] : null;

        return [
            'windows' => $windows,
            'free_until' => $free,
            'free_until_label' => $free !== null
                ? __('ยกเลิกฟรีถึง :date', ['date' => AppLocale::shortDate(CarbonImmutable::parse($free))])
                : null,
            'current_percent' => $current,
            'check_in_note' => __('วันเข้าพักยกเลิกเองไม่ได้ กรุณาติดต่อทีมงาน'),
        ];
    }

    /**
     * วันที่เงินคืนควรถึงบัญชี — นับวันทำการ (ข้ามเสาร์ อาทิตย์ และวันหยุดราชการ) จากวันที่แจ้งบัญชี
     */
    public static function refundExpectedBy(\DateTimeInterface $start, int $businessDays = self::REFUND_BUSINESS_DAYS): CarbonImmutable
    {
        $day = CarbonImmutable::instance($start)->setTimezone('Asia/Bangkok')->startOfDay();

        try {
            $holidays = PublicHoliday::query()
                ->where('is_active', true)
                ->whereBetween('date', [$day->toDateString(), $day->addDays($businessDays * 3 + 10)->toDateString()])
                ->pluck('date')
                ->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())
                ->flip();
        } catch (\Throwable) {
            $holidays = collect();
        }

        $left = $businessDays;
        while ($left > 0) {
            $day = $day->addDay();
            if ($day->isWeekend() || $holidays->has($day->toDateString())) {
                continue;
            }
            $left--;
        }

        return $day;
    }

    private static function label(int $percent, ?CarbonImmutable $from, CarbonImmutable $until): string
    {
        $untilLabel = AppLocale::shortDate($until);

        if ($percent === 0) {
            return $from === null
                ? __('ยกเลิกภายใน :date ไม่คืนเงิน', ['date' => $untilLabel])
                : __('ยกเลิกตั้งแต่ :date ไม่คืนเงิน', ['date' => AppLocale::shortDate($from)]);
        }

        if ($from === null) {
            return __('ยกเลิกภายใน :date คืนเงิน :percent%', ['date' => $untilLabel, 'percent' => $percent]);
        }

        if ($from->isSameDay($until)) {
            return __('ยกเลิกวันที่ :date คืนเงิน :percent%', ['date' => $untilLabel, 'percent' => $percent]);
        }

        return __('ยกเลิก :from – :until คืนเงิน :percent%', [
            'from' => AppLocale::shortDate($from),
            'until' => $untilLabel,
            'percent' => $percent,
        ]);
    }
}
