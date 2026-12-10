<?php

namespace App\Services;

use App\Models\User;

/**
 * หมวดแจ้งเตือนที่ลูกค้าปิดเองได้ (แอป: บัญชี → การแจ้งเตือน)
 *
 * ปิดหมวดแล้ว = ไม่ส่ง push และ LINE ของประเภทในหมวดนั้น แต่แถวในหน้า
 * "การแจ้งเตือน" ในแอปยังถูกสร้างตามปกติ ลูกค้าเปิดดูย้อนหลังได้
 *
 * ปิดได้เฉพาะประเภทที่อยู่ใน [TYPES] เท่านั้น ประเภทอื่นทั้งหมดส่งเสมอ — ตั้งใจ
 * ให้ค่าเริ่มต้นเป็น "ส่ง" เพราะเรื่องที่ห้ามพลาด (SOS เหตุฉุกเฉิน ทริปถูกยกเลิก/
 * เลื่อน การคืนเงิน ใกล้ครบกำหนดชำระ สลิปไม่ผ่าน คิวสำรองได้ที่นั่ง รถถึงจุดรับ
 * งานของทีมงาน) ต้องถึงลูกค้าแม้จะปิดหมวดไว้ ประเภทใหม่ที่เพิ่มเข้ามาจึงไม่ถูกปิด
 * โดยไม่ตั้งใจ ถ้าอยากให้ปิดได้ต้องมาเพิ่มที่นี่
 *
 * แชทไม่อยู่ในนี้ — มีระดับการแจ้งเตือนของห้องเอง (ChatNotificationPreference)
 * การ์ด "วันเดินทาง" (Live Activity / data message) ก็ไม่ถูกกรอง
 *
 * หมวด promotion ใช้คอลัมน์ `marketing_push_enabled` (ประกาศถึงทุกคนกรองด้วยคอลัมน์นี้
 * อยู่แล้วใน SendBroadcastNotificationJob) หมวดอื่นอยู่ใน `notification_preferences`
 */
class NotificationPreferenceService
{
    public const CATEGORIES = ['booking', 'payment', 'promotion', 'reminder', 'tracking'];

    public const PROMOTION = 'promotion';

    /** @var array<string, array<int, string>> หมวด → ประเภทแจ้งเตือนที่ปิดได้ */
    public const TYPES = [
        'booking' => [
            'booking_created',
            'booking_confirmed',
            'booking_transferred',
            'checked_in',
            'seat_handover_claimed',
            'seat_handover_received',
            'gift_received',
            'gift_claimed',
            'gift_voucher_active',
            'gift_voucher_restored',
            'waitlist_expired',
            'waitlist_round_reopened',
            'trip_departure_confirmed',
            'schedule_rally_nudge',
            'album_photos_added',
            'trip_expense_added',
            'trip_expense_changed',
            'trip_expense_settled',
            'rental_order_paid',
            'medal_earned',
            'medal_kudos',
            'challenge_completed',
            'loyalty_points_received',
        ],
        'payment' => [
            'payment_confirmed',
            'deposit_paid',
            'balance_paid',
            'installment_paid',
            'extra_paid',
            'slip_approved',
            'split_started',
            'split_share_created',
            'split_share_paid',
            'split_share_receipt',
            'split_all_paid',
        ],
        'promotion' => [
            'trip_alert',
            'booking_winback',
            'birthday_coupon',
            'year_review',
            'sale_campaign',
            'new_trip',
            'new_schedule',
            'flash_sale',
            'low_seats',
            'sold_out',
            'seats_freed',
            // ใกล้การันตี / การันตีออกเดินทาง — ประกาศถึงทุกคน เดิมตกหล่นจากหมวดนี้
            'almost_ready',
            'guaranteed',
            // ข่าวประจำวัน (DailyPickService)
            'daily_pick',
        ],
        'reminder' => [
            'trip_reminder',
            'trip_checklist',
            'checkin_reminder',
            'trip_departure_soon',
            'meeting_spot_reminder',
            'trip_day_guide',
            'weather_alert',
            'safe_travels',
            'attendance_check',
            'review_invite',
            'rental_order_reminder',
            'loyalty_points_expiring',
        ],
        'tracking' => [
            'vehicle_departed',
            'vehicle_approaching',
            // รถจะถึงช้ากว่านัด (PickupDelayService) — ข่าวของรถคันเดียวกับข้างบน ปิดพร้อมกัน
            'pickup_running_late',
            'pickup_approaching',
            'pickup_mate_arrived',
        ],
    ];

    /** หมวดของประเภทนี้ — null = ส่งเสมอ ปิดไม่ได้ */
    public static function categoryOf(?string $type): ?string
    {
        if ($type === null || $type === '') {
            return null;
        }

        foreach (self::TYPES as $category => $types) {
            if (in_array($type, $types, true)) {
                return $category;
            }
        }

        return null;
    }

    /**
     * @return array<string, bool> ทุกหมวด — ไม่เคยตั้ง = true
     */
    public function forUser(User $user): array
    {
        $stored = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        $prefs = [];
        foreach (self::CATEGORIES as $category) {
            $prefs[$category] = $category === self::PROMOTION
                ? $user->marketing_push_enabled !== false
                : ($stored[$category] ?? true) !== false;
        }

        return $prefs;
    }

    /** ลูกค้าเคยแตะหน้าตั้งค่านี้แล้วหรือยัง (แอปใช้ย้ายค่าที่เคยปิดไว้ในเครื่องขึ้นมาครั้งแรก) */
    public function isCustomized(User $user): bool
    {
        return $user->notification_preferences !== null || $user->marketing_push_enabled === false;
    }

    /**
     * @param  array<string, bool>  $changes  เฉพาะหมวดที่เปลี่ยน
     * @return array<string, bool>
     */
    public function update(User $user, array $changes): array
    {
        $stored = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        foreach (self::CATEGORIES as $category) {
            if (! array_key_exists($category, $changes) || $category === self::PROMOTION) {
                continue;
            }
            $stored[$category] = (bool) $changes[$category];
        }

        $user->notification_preferences = $stored;
        if (array_key_exists(self::PROMOTION, $changes)) {
            $user->marketing_push_enabled = (bool) $changes[self::PROMOTION];
        }
        $user->save();

        return $this->forUser($user);
    }

    /** ส่ง push/LINE ประเภทนี้ถึงคนนี้ได้ไหม */
    public function allows(int $userId, ?string $type): bool
    {
        $category = self::categoryOf($type);
        if ($category === null) {
            return true;
        }

        return $this->allowedUserIds([$userId], $type) !== [];
    }

    /**
     * คัดเฉพาะคนที่ยังเปิดหมวดของประเภทนี้ไว้ — query เดียวทั้งชุด (ใช้กับการส่งเป็นกลุ่ม)
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    public function allowedUserIds(array $userIds, ?string $type): array
    {
        $category = self::categoryOf($type);
        if ($category === null || $userIds === []) {
            return array_values(array_unique($userIds));
        }

        $users = User::whereIn('id', array_unique($userIds))
            ->get(['id', 'notification_preferences', 'marketing_push_enabled']);

        $muted = $users
            ->filter(fn (User $user) => $this->forUser($user)[$category] === false)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_diff(array_unique($userIds), $muted));
    }
}
