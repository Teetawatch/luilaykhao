<?php

namespace App\Services;

use App\Models\SmartNotification;
use App\Support\SiteSettings;
use Carbon\CarbonImmutable;

/**
 * เพดาน push การตลาดต่อคนต่อวัน (วันไทย) — ค่าตั้งต้น 2 ข้อความ แอดมินปรับได้ที่
 * /admin/settings ("ข่าวประจำวัน")
 *
 * นับรวมทุกประเภทใน [TYPES]: ประกาศอัตโนมัติถึงลูกค้าทุกคน (ทริปใหม่ ใกล้เต็ม Flash Sale
 * ฯลฯ จาก BroadcastNotificationService) และ "ข่าวประจำวัน" (DailyPickService) ก่อนมี
 * เพดานนี้ วันที่หลายรอบใกล้เต็มพร้อมกันลูกค้าคนเดียวโดน 5–10 ข้อความ
 *
 * ไม่นับ/ไม่จำกัด: เรื่องการจอง การจ่ายเงิน วันเดินทาง และ push ที่ลูกค้าขอเอง
 * (trip_alert "แจ้งเตือนฉัน") — รวมถึงข้อความที่แอดมินเขียนส่งเองจากหน้าประกาศ
 */
class MarketingPushCap
{
    public const TIMEZONE = 'Asia/Bangkok';

    /** ประเภทที่นับและถูกจำกัด — ทุกตัวต้องอยู่หมวด promotion ของ NotificationPreferenceService */
    public const TYPES = [
        'new_trip',
        'new_schedule',
        'flash_sale',
        'low_seats',
        'sold_out',
        'seats_freed',
        'almost_ready',
        'guaranteed',
        'sale_campaign',
        DailyPickService::TYPE,
    ];

    public static function limit(): int
    {
        return min(10, max(1, SiteSettings::int('marketing_daily_cap')));
    }

    public static function applies(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /** ต้นวันไทยของวันนี้ ในเวลาที่ฐานข้อมูลเก็บ (UTC) */
    public static function dayStart(?CarbonImmutable $now = null): CarbonImmutable
    {
        return ($now ?? CarbonImmutable::now(self::TIMEZONE))
            ->timezone(self::TIMEZONE)
            ->startOfDay()
            ->utc();
    }

    /**
     * ได้ push การตลาดไปแล้วกี่ข้อความวันนี้ — คนที่ยังไม่ได้เลยไม่อยู่ในผลลัพธ์
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int> user id → จำนวน
     */
    public function sentToday(array $userIds, ?CarbonImmutable $now = null): array
    {
        if ($userIds === []) {
            return [];
        }

        return SmartNotification::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('type', self::TYPES)
            ->where('created_at', '>=', self::dayStart($now))
            ->selectRaw('user_id, COUNT(*) as aggregate')
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * คนที่ยังรับได้อีก (ยังไม่ถึงเพดานวันนี้) — คงลำดับเดิม
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    public function allowed(array $userIds, ?CarbonImmutable $now = null): array
    {
        $sent = $this->sentToday($userIds, $now);
        $limit = self::limit();

        return array_values(array_filter(
            $userIds,
            fn (int $id) => ($sent[$id] ?? 0) < $limit,
        ));
    }
}
