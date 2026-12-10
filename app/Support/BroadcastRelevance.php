<?php

namespace App\Support;

use App\Models\SaleCampaign;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Services\BroadcastNotificationService;

/**
 * ประกาศอัตโนมัติยังจริงอยู่ไหม ณ ตอนที่จะส่ง
 *
 * ประกาศทุกแบบรอพ้นช่วงเงียบ (21:00–08:00) ก่อนส่ง — "เหลือ 2 ที่นั่ง" ที่เกิดตอนห้าทุ่ม
 * อาจเต็มไปแล้วตอนแปดโมงเช้า จึงเช็คซ้ำก่อนส่งจริงแทนการปลุกลูกค้ากลางดึก
 * ประเภทที่ไม่รู้จัก (รวมข้อความที่แอดมินเขียนเอง) ถือว่ายังจริงเสมอ
 */
class BroadcastRelevance
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function stillRelevant(string $type, array $data): bool
    {
        return match ($type) {
            'low_seats' => self::withSchedule($data, fn (TripSchedule $s) => $s->available_seats > 0
                && $s->available_seats <= BroadcastNotificationService::lowSeatThreshold()),
            'seats_freed', 'almost_ready', 'guaranteed', 'new_schedule' => self::withSchedule(
                $data,
                fn (TripSchedule $s) => $s->available_seats > 0,
            ),
            'sold_out' => self::withSchedule($data, fn (TripSchedule $s) => $s->available_seats <= 0, requireOpen: false),
            'flash_sale' => self::withSchedule($data, fn (TripSchedule $s) => $s->flashSaleActive() && $s->available_seats > 0),
            'new_trip' => self::tripActive($data),
            'sale_campaign' => self::campaignLive($data),
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function withSchedule(array $data, callable $check, bool $requireOpen = true): bool
    {
        $id = (int) ($data['schedule_id'] ?? 0);
        if ($id === 0) {
            return true;
        }

        $schedule = TripSchedule::with('trip')->find($id);
        if (! $schedule || $schedule->departure_date === null) {
            return false;
        }
        if ($schedule->departure_date->lt(now(BroadcastNotificationService::TIMEZONE)->startOfDay())) {
            return false;
        }
        if ($schedule->status === 'cancelled' || ($schedule->trip && $schedule->trip->status !== 'active')) {
            return false;
        }
        if ($requireOpen && $schedule->status !== 'open') {
            return false;
        }

        return (bool) $check($schedule);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function tripActive(array $data): bool
    {
        $id = (int) ($data['trip_id'] ?? 0);

        return $id === 0 || Trip::whereKey($id)->where('status', 'active')->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function campaignLive(array $data): bool
    {
        $id = (int) ($data['sale_campaign_id'] ?? 0);
        if ($id === 0) {
            return true;
        }
        $campaign = SaleCampaign::find($id);

        return $campaign !== null && $campaign->isLive();
    }
}
