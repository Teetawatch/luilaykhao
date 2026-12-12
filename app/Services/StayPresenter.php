<?php

namespace App\Services;

use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayExperience;
use App\Models\StayReview;
use App\Models\StayRoomType;
use App\Support\AppLocale;
use App\Support\ContentLocale;
use App\Support\MediaDisk;
use App\Support\SiteSettings;
use App\Support\StayPolicySchedule;

/**
 * รูปร่าง JSON ของที่พัก/ใบจอง — ลูกค้า เจ้าของ และหลังบ้านเห็นคนละชุด
 *
 * ลูกค้าไม่เห็นเบอร์เจ้าของจนกว่าใบจองจะยืนยัน · เจ้าของเห็นชื่อ เบอร์ จำนวนคน
 * และหมายเหตุของแขกเท่าที่ต้องใช้ต้อนรับ ไม่เห็นอีเมล/ยอดค่าคอม/บัญชีคืนเงิน
 */
class StayPresenter
{
    public static function card(Stay $stay, ?string $distanceNote = null): array
    {
        $rooms = $stay->relationLoaded('roomTypes') ? $stay->roomTypes->where('is_active', true) : collect();

        return [
            'id' => $stay->id,
            'slug' => $stay->slug,
            'name' => $stay->tr('name'),
            'type' => $stay->type,
            'type_label' => __($stay->typeLabel()),
            'community_name' => $stay->tr('community_name'),
            'province' => $stay->tr('province'),
            'district' => $stay->tr('district'),
            'summary' => $stay->tr('summary'),
            'cover_image' => $stay->coverUrl(),
            'booking_mode' => $stay->booking_mode,
            'price_from' => $rooms->isNotEmpty() ? (float) $rooms->min('price_per_night') : null,
            'community_share_percent' => $stay->communitySharePercent(),
            'rating_avg' => $stay->rating_avg !== null ? (float) $stay->rating_avg : null,
            'rating_count' => (int) $stay->rating_count,
            'amenities' => self::amenities($stay->amenities),
            'distance_note' => $distanceNote,
        ];
    }

    /**
     * การ์ดในหน้า "ที่พักที่บันทึกไว้" — ข้อมูลที่ใช้เทียบหลายที่ข้างกันได้ทันที
     */
    public static function compare(Stay $stay): array
    {
        $rooms = $stay->relationLoaded('roomTypes') ? $stay->roomTypes->where('is_active', true) : collect();

        return self::card($stay) + [
            'price_to' => $rooms->isNotEmpty() ? (float) $rooms->max('price_per_night') : null,
            'room_type_count' => $rooms->count(),
            'max_guests' => $rooms->isNotEmpty() ? (int) $rooms->max('max_guests') : null,
            'breakfast' => $rooms->contains(fn ($r) => (bool) $r->breakfast_included),
            'check_in_time' => $stay->check_in_time,
            'check_out_time' => $stay->check_out_time,
            'cancellation_policy' => self::policy($stay->cancellation_policy),
            'status' => $stay->status,
            'bookable' => $stay->isBookable(),
        ];
    }

    public static function detail(Stay $stay): array
    {
        $reviews = $stay->reviews()->where('is_hidden', false)->with('user:id,name,nickname,avatar')->latest()->limit(20)->get();

        return self::card($stay) + [
            'description' => $stay->tr('description'),
            'community_story' => $stay->tr('community_story'),
            'highlights' => array_values($stay->tr('highlights', $stay->highlights ?? [])),
            'house_rules' => $stay->tr('house_rules'),
            'address' => $stay->address,
            'latitude' => $stay->latitude,
            'longitude' => $stay->longitude,
            'map_url' => $stay->map_url,
            'check_in_time' => $stay->check_in_time,
            'check_out_time' => $stay->check_out_time,
            'gallery' => $stay->galleryUrls(),
            'license_type' => $stay->license_type,
            'license_label' => $stay->license_type && isset(Stay::LICENSE_TYPES[$stay->license_type]) ? __(Stay::LICENSE_TYPES[$stay->license_type]) : null,
            'license_no' => $stay->license_no,
            'cancellation_policy' => self::policy($stay->cancellation_policy),
            'room_types' => $stay->roomTypes->where('is_active', true)->map(fn (StayRoomType $r) => self::room($r))->values()->all(),
            // ผังห้องจากมุมสูง — null = ไม่มีผัง ลูกค้าเลือกแค่แบบห้อง (ดู StayRoomMapService)
            'room_map' => app(StayRoomMapService::class)->present($stay),
            'experiences' => $stay->experiences->where('is_active', true)->map(fn (StayExperience $e) => self::experience($e))->values()->all(),
            'trips' => $stay->trips->where('status', 'active')->map(fn ($t) => [
                'id' => $t->id,
                'slug' => $t->slug,
                'title' => $t->tr('title'),
                'cover_image' => MediaDisk::url($t->cover_image),
                'distance_note' => $t->pivot?->distance_note,
            ])->values()->all(),
            'reviews' => $reviews->map(fn (StayReview $r) => self::review($r))->all(),
            'payment_minutes' => (int) config('stays.instant_payment_minutes', 30),
            'contact' => self::contact($stay),
            'booking_terms' => self::terms($stay),
        ];
    }

    /**
     * ช่องทางติดต่อที่พัก — LINE และเบอร์ของที่พักเองโชว์บนหน้าที่พักเลย (เจ้าของสั่ง 2026-12-12)
     *
     * ที่พักที่ไม่มี LINE = ปุ่มแชทในระบบแทน; ไม่มีเบอร์เจ้าของ = โทรหาทีมงานที่ช่วยประสานให้
     * `$confirmed` เก็บไว้ให้ผู้เรียกเดิม ผลเหมือนกันแล้ว
     */
    public static function contact(Stay $stay, bool $confirmed = false): array
    {
        $hostPhone = filled($stay->host_phone);
        $supportPhone = SiteSettings::supportPhone();

        return [
            'chat' => true,
            'phone' => $hostPhone ? $stay->host_phone : ($supportPhone ?: null),
            'phone_owner' => $hostPhone ? 'host' : 'team',
            'phone_label' => $hostPhone ? __('โทรหาที่พัก') : __('โทรหาทีมงาน (ช่วยประสานที่พักให้)'),
            'host_name' => $stay->host_name ?: null,
            'line_id' => filled($stay->host_line_id) ? $stay->host_line_id : null,
            'line_url' => $stay->hostLineUrl(),
            'support_line_url' => SiteSettings::supportLineUrl() ?: null,
            'support_hours' => SiteSettings::supportHours(),
        ];
    }

    /**
     * เงื่อนไขการจองเป็นข้อ ๆ — หน้าที่พัก ขั้นจอง และใบจองใช้ชุดเดียวกัน
     *
     * @return array<int, string>
     */
    public static function terms(Stay $stay, ?string $mode = null): array
    {
        $mode ??= $stay->booking_mode;
        $policy = (array) config('stays.policies.'.$stay->cancellation_policy, []);

        $lines = $mode === Stay::MODE_INSTANT
            ? [__('จองแล้วห้องถูกกันไว้ให้ :minutes นาทีระหว่างรอชำระเงิน ชำระแล้วยืนยันห้องทันที', ['minutes' => (int) config('stays.instant_payment_minutes', 30)])]
            : [
                __('ส่งคำขอได้โดยยังไม่ต้องจ่าย ที่พักจะยืนยันห้องว่างภายใน :hours ชั่วโมง', ['hours' => (int) config('stays.request_expire_hours', 48)]),
                __('เมื่อที่พักยืนยันแล้ว ชำระเงินภายใน :hours ชั่วโมงเพื่อยืนยันห้อง', ['hours' => (int) config('stays.request_payment_hours', 24)]),
            ];

        $lines[] = __('เช็คอินตั้งแต่ :in น. · เช็คเอาท์ก่อน :out น.', ['in' => $stay->check_in_time, 'out' => $stay->check_out_time]);
        $lines[] = __('จองได้ครั้งละไม่เกิน :nights คืน', ['nights' => (int) config('stays.max_nights', 14)]);
        $lines[] = __('ยกเลิกเองได้ในแอปหรือเว็บก่อนวันเข้าพัก คืนเงินตามนโยบาย:label', ['label' => __($policy['label'] ?? $stay->cancellation_policy)]);
        $lines[] = __('เงินคืนโอนเข้าบัญชีที่แจ้งไว้ภายใน :days วันทำการ', ['days' => StayPolicySchedule::REFUND_BUSINESS_DAYS]);

        if (! $stay->public_phone) {
            $lines[] = __('ที่อยู่และเบอร์ของเจ้าของที่พักจะแสดงหลังยืนยันการจอง ระหว่างนี้ทักแชทถามที่พักได้เลย');
        }

        return $lines;
    }

    /**
     * สถานะเงินคืนของใบที่ยกเลิกหลังจ่าย — หน้า "ติดตามการคืนเงิน"
     *
     * ขั้น: ยกเลิกแล้ว → แจ้งบัญชีรับเงินคืน → ทีมงานโอนคืน → ได้รับเงินคืน
     * null = ไม่ได้ยกเลิก หรือยังไม่เคยจ่าย (ไม่มีอะไรให้ติดตาม)
     */
    public static function refund(StayBooking $b): ?array
    {
        if ($b->status !== StayBooking::STATUS_CANCELLED || ! $b->isPaid()) {
            return null;
        }

        $paid = (float) $b->paid_amount;
        $amount = (float) $b->refund_amount;
        $status = $amount <= 0 ? 'none' : ($b->refund_status === StayBooking::REFUND_REFUNDED ? 'refunded' : 'pending');
        $accountSet = $b->refund_account !== null;
        $accountAt = $accountSet ? ($b->refund_account_at ?? $b->cancelled_at) : null;
        $expected = $status === 'pending' && $accountAt ? StayPolicySchedule::refundExpectedBy($accountAt) : null;

        $steps = [];
        if ($status !== 'none') {
            $steps = [
                ['key' => 'cancelled', 'label' => __('ยกเลิกการจองแล้ว'), 'done' => true, 'at' => $b->cancelled_at?->toISOString()],
                ['key' => 'account', 'label' => __('แจ้งบัญชีรับเงินคืน'), 'done' => $accountSet, 'at' => $accountAt?->toISOString()],
                ['key' => 'transfer', 'label' => __('ทีมงานกำลังโอนเงินคืน'), 'done' => $status === 'refunded', 'at' => null],
                ['key' => 'refunded', 'label' => __('ได้รับเงินคืนแล้ว'), 'done' => $status === 'refunded', 'at' => $b->refunded_at?->toISOString()],
            ];
            // ขั้นปัจจุบัน = ขั้นแรกที่ยังไม่เสร็จ
            foreach ($steps as $i => $step) {
                if (! $step['done']) {
                    $steps[$i]['current'] = true;
                    break;
                }
            }
        }

        return [
            'status' => $status,
            'status_label' => match ($status) {
                'refunded' => __('คืนเงินเรียบร้อยแล้ว'),
                'pending' => $accountSet ? __('ทีมงานกำลังโอนเงินคืน') : __('รอคุณแจ้งบัญชีรับเงินคืน'),
                default => __('ยกเลิกหลังกำหนด ไม่มีเงินคืนตามนโยบาย'),
            },
            'paid_amount' => $paid,
            'amount' => $amount,
            'percent' => $paid > 0 ? (int) round($amount / $paid * 100) : 0,
            'retained_amount' => round(max(0, $paid - $amount), 2),
            'cancelled_by' => $b->cancelled_by,
            'cancelled_at' => $b->cancelled_at?->toISOString(),
            'cancel_reason' => $b->cancel_reason,
            'account_set' => $accountSet,
            'account_masked' => $accountSet ? self::maskAccount((array) $b->refund_account) : null,
            'can_edit_account' => $status === 'pending',
            'expected_by' => $expected?->toDateString(),
            'expected_by_label' => $expected ? __('ภายใน :date', ['date' => AppLocale::shortDate($expected)]) : null,
            'refunded_at' => $b->refunded_at?->toISOString(),
            'refund_note' => $b->refund_note,
            'business_days' => StayPolicySchedule::REFUND_BUSINESS_DAYS,
            'steps' => $steps,
        ];
    }

    /** "กสิกรไทย ••••1234 · สมชาย" — ไม่ส่งเลขบัญชีเต็มกลับไปที่หน้าจอ */
    public static function maskAccount(array $account): string
    {
        $number = preg_replace('/\D/', '', (string) ($account['number'] ?? ''));
        $tail = $number !== '' ? '••••'.substr($number, -4) : '';

        return trim(implode(' · ', array_filter([
            trim(((string) ($account['bank'] ?? '')).' '.$tail),
            (string) ($account['name'] ?? ''),
        ])));
    }

    public static function room(StayRoomType $room): array
    {
        return [
            'id' => $room->id,
            'name' => $room->tr('name'),
            'description' => $room->tr('description'),
            'units' => (int) $room->units,
            'base_guests' => (int) $room->base_guests,
            'max_guests' => (int) $room->max_guests,
            'price_per_night' => (float) $room->price_per_night,
            'weekend_price' => $room->weekend_price !== null ? (float) $room->weekend_price : null,
            'extra_guest_price' => (float) $room->extra_guest_price,
            'breakfast_included' => (bool) $room->breakfast_included,
            'photos' => $room->photoUrls(),
        ];
    }

    public static function experience(StayExperience $e): array
    {
        return [
            'id' => $e->id,
            'title' => $e->tr('title'),
            'description' => $e->tr('description'),
            'price_per_person' => (float) $e->price_per_person,
            'duration_label' => $e->tr('duration_label'),
            'image' => $e->imageUrl(),
        ];
    }

    public static function review(StayReview $r): array
    {
        $name = trim((string) ($r->user?->nickname ?: $r->user?->name ?: __('ผู้เข้าพัก')));

        return [
            'id' => $r->id,
            'rating' => (int) $r->rating,
            'comment' => $r->comment,
            'host_reply' => $r->host_reply,
            // ชื่อเต็มของลูกค้าไม่ออกสู่หน้าสาธารณะ
            'author' => mb_substr($name, 0, 1).str_repeat('•', max(2, min(6, mb_strlen($name) - 1))),
            'created_at' => $r->created_at?->toISOString(),
        ];
    }

    public static function policy(string $key): array
    {
        $policy = (array) config('stays.policies.'.$key, []);
        $tiers = collect($policy['tiers'] ?? [])->sortByDesc('days')->values();

        $lines = $tiers->map(fn ($t) => __('ยกเลิกก่อนเข้าพัก :days วันขึ้นไป คืน :percent%', ['days' => $t['days'], 'percent' => $t['percent']]))->all();
        $last = $tiers->last();
        if ($last) {
            $lines[] = __('น้อยกว่า :days วัน ไม่คืนเงิน', ['days' => $last['days']]);
        }

        return [
            'key' => $key,
            'label' => __($policy['label'] ?? $key),
            'lines' => $lines,
        ];
    }

    /** ใบจองในมุมของลูกค้า */
    public static function booking(StayBooking $b): array
    {
        $stay = $b->stay;
        $confirmed = in_array($b->status, [StayBooking::STATUS_CONFIRMED, StayBooking::STATUS_COMPLETED], true);

        return self::bookingBase($b) + [
            'stay' => $stay ? [
                'id' => $stay->id,
                'slug' => $stay->slug,
                'name' => $stay->tr('name'),
                'cover_image' => $stay->coverUrl(),
                'province' => $stay->tr('province'),
                'community_name' => $stay->tr('community_name'),
                'check_in_time' => $stay->check_in_time,
                'check_out_time' => $stay->check_out_time,
                'community_share_percent' => round(100 - (float) $b->commission_percent, 2),
                // ที่อยู่และเบอร์เจ้าของ — เปิดหลังยืนยันการจองแล้ว
                'address' => $confirmed ? $stay->address : null,
                'map_url' => $confirmed ? $stay->map_url : null,
                'latitude' => $confirmed ? $stay->latitude : null,
                'longitude' => $confirmed ? $stay->longitude : null,
                'host_name' => $confirmed ? $stay->host_name : null,
                'host_phone' => $confirmed ? $stay->host_phone : null,
                'host_line_id' => $confirmed ? $stay->host_line_id : null,
            ] : null,
            'guest_email' => $b->guest_email,
            'nightly_prices' => $b->nightly_prices ?? [],
            'room_amount' => (float) $b->room_amount,
            'extra_guest_amount' => (float) $b->extra_guest_amount,
            'experiences' => $b->experiences ?? [],
            'experiences_amount' => (float) $b->experiences_amount,
            'host_amount' => (float) $b->host_amount,
            'cancellation_policy' => self::policy($b->cancellation_policy),
            'payment_due_at' => $b->payment_due_at?->toISOString(),
            'payment_note' => $b->payment_note,
            'paid_at' => $b->paid_at?->toISOString(),
            'payment_method' => $b->payment_method,
            'decline_reason' => $b->decline_reason,
            'cancel_reason' => $b->cancel_reason,
            'refund_amount' => (float) $b->refund_amount,
            'refund_status' => $b->refund_status,
            'refund_account_set' => $b->refund_account !== null,
            'refunded_at' => $b->refunded_at?->toISOString(),
            'refund' => self::refund($b),
            'policy_schedule' => $b->check_in ? StayPolicySchedule::for($b->cancellation_policy, $b->check_in) : null,
            'contact' => $stay ? self::contact($stay, $confirmed) : null,
            'booking_terms' => $stay ? self::terms($stay, $b->booking_mode) : [],
            'can_pay' => $b->canPay(),
            'can_cancel' => $b->canCancel(),
            'can_review' => $b->canReview() && ! ($b->relationLoaded('review') ? $b->review !== null : $b->review()->exists()),
            'review' => $b->relationLoaded('review') && $b->review ? self::review($b->review) : null,
            'trip_booking_ref' => $b->relationLoaded('tripBooking') ? $b->tripBooking?->booking_ref : null,
        ];
    }

    /** ใบจองในมุมของเจ้าของที่พัก */
    public static function hostBooking(StayBooking $b): array
    {
        return self::bookingBase($b) + [
            'host_amount' => (float) $b->host_amount,
            'paid' => $b->isPaid(),
        ];
    }

    /** ใบจองในมุมของหลังบ้าน */
    public static function adminBooking(StayBooking $b, bool $detail = false): array
    {
        $row = self::bookingBase($b) + [
            'stay' => $b->stay ? ['id' => $b->stay->id, 'name' => $b->stay->name, 'slug' => $b->stay->slug] : null,
            'user' => $b->user ? ['id' => $b->user->id, 'name' => $b->user->name, 'email' => $b->user->email, 'phone' => $b->user->phone] : null,
            'guest_email' => $b->guest_email,
            'commission_percent' => (float) $b->commission_percent,
            'commission_amount' => (float) $b->commission_amount,
            'host_amount' => (float) $b->host_amount,
            'payment_due_at' => $b->payment_due_at?->toISOString(),
            'paid_at' => $b->paid_at?->toISOString(),
            'paid_amount' => (float) $b->paid_amount,
            // promptpay = โอน+สลิป · beam_* = จ่ายผ่าน Beam (คืนเงินผ่าน Beam ได้ถ้าเป็นบัตร)
            'payment_method' => $b->payment_method,
            'slip_ocr_status' => $b->slip_ocr_status,
            'refund_amount' => (float) $b->refund_amount,
            'refund_status' => $b->refund_status,
            'payout_id' => $b->payout_id,
            'payout_eligible_at' => $b->payout_eligible_at?->toISOString(),
        ];

        if (! $detail) {
            return $row;
        }

        return $row + [
            'nightly_prices' => $b->nightly_prices ?? [],
            'room_amount' => (float) $b->room_amount,
            'extra_guest_amount' => (float) $b->extra_guest_amount,
            'experiences' => $b->experiences ?? [],
            'experiences_amount' => (float) $b->experiences_amount,
            'cancellation_policy' => self::policy($b->cancellation_policy),
            'responded_at' => $b->responded_at?->toISOString(),
            'responded_by' => $b->responded_by,
            'decline_reason' => $b->decline_reason,
            'slip_url' => $b->slip_path ? MediaDisk::slipUrl($b->slip_path) : null,
            'slip_ocr_result' => $b->slip_ocr_result,
            'payment_ref' => $b->payment_ref,
            'payment_note' => $b->payment_note,
            'cancelled_at' => $b->cancelled_at?->toISOString(),
            'cancelled_by' => $b->cancelled_by,
            'cancel_reason' => $b->cancel_reason,
            'refund_account' => $b->refund_account,
            'refunded_at' => $b->refunded_at?->toISOString(),
            'refund_note' => $b->refund_note,
            'completed_at' => $b->completed_at?->toISOString(),
            'admin_note' => $b->admin_note,
            'trip_booking_ref' => $b->tripBooking?->booking_ref,
        ];
    }

    private static function bookingBase(StayBooking $b): array
    {
        return [
            'id' => $b->id,
            'ref' => $b->ref,
            'status' => $b->status,
            'status_label' => $b->statusLabel(),
            'booking_mode' => $b->booking_mode,
            'room_type_id' => $b->room_type_id,
            // ชื่อห้องที่แช่ไว้ในใบจองเป็นไทย — หน้าอังกฤษหาคำแปลจากแบบห้อง (หน้าไทยไม่โหลดอะไรเพิ่ม)
            'room_name' => ContentLocale::active() && $b->roomType ? $b->roomType->tr('name', $b->room_name) : $b->room_name,
            'check_in' => $b->check_in?->toDateString(),
            'check_out' => $b->check_out?->toDateString(),
            'nights' => (int) $b->nights,
            'units' => (int) $b->units,
            // ห้องจริงที่ใบนี้ถือ (ที่พักที่มีผังห้อง) — ว่าง = ไม่ได้ระบุห้อง
            'rooms' => self::bookingRooms($b),
            'guests' => (int) $b->guests,
            'guest_name' => $b->guest_name,
            'guest_phone' => $b->guest_phone,
            'note' => $b->note,
            'total_amount' => (float) $b->total_amount,
            'created_at' => $b->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<int, array{id: int|null, name: string}>
     */
    public static function bookingRooms(StayBooking $b): array
    {
        $foreign = ContentLocale::active();

        return $b->bookingRooms->map(fn ($row) => [
            'id' => $row->stay_room_id,
            'name' => $foreign && $row->room ? (string) $row->room->tr('name', $row->room_label) : $row->room_label,
        ])->values()->all();
    }

    /**
     * @param  array<int, string>|null  $keys
     * @return array<int, array{key: string, label: string, icon: string}>
     */
    public static function amenities(?array $keys): array
    {
        $known = (array) config('stays.amenities', []);

        return collect($keys ?? [])
            ->filter(fn ($k) => isset($known[$k]))
            ->map(fn ($k) => ['key' => $k, 'label' => __($known[$k][0]), 'icon' => $known[$k][1]])
            ->values()
            ->all();
    }

    /** @return array<int, array{key: string, label: string, icon: string}> */
    public static function amenityOptions(): array
    {
        return self::amenities(array_keys((array) config('stays.amenities', [])));
    }
}
