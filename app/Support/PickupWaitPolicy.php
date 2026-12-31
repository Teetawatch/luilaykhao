<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\TripSchedule;
use Carbon\Carbon;

/**
 * กติกา "รถรอที่จุดรับได้ไม่เกิน N นาที" — ที่เดียวที่รู้ตัวเลขและถ้อยคำ
 *
 * เจ้าของตั้งกติกานี้ 2026-12-15 หลังมีเคสมาสายเกือบชั่วโมงจนทั้งรถต้องรอ:
 *  - นับจากเวลาที่ "ช้ากว่า" ระหว่างเวลานัดกับเวลาที่รถมาถึงจุดรับ
 *    รถมาก่อนนัด → ช่วงก่อนนัดรอให้ฟรี แล้วนับต่ออีก N นาทีจากเวลานัด
 *    รถมาช้า → ลูกค้าได้เต็ม N นาทีนับจากรถถึง ไม่เสียเปรียบเพราะเราช้าเอง
 *  - ครบเวลาแล้วสตาฟกด "ออกรถ" คนที่ยังไม่ขึ้นถือว่าตกรถ ไม่คืนเงินค่าทริป
 *    แต่ยังตามไปขึ้นที่จุดรับถัดไป/จุดหมายเองได้ (ค่าเดินทางเอง)
 *
 * แอดมินเลือกเป็นรายทริปว่าใช้กติกานี้ไหม (`trips.pickup_wait_enabled`) — ทุกจุดที่พูดถึง
 * หรือบังคับใช้กติกาต้องถาม [appliesTo()] ก่อนเสมอ ทริปที่ไม่ใช้ = ไม่ประกาศ ไม่นับถอยหลัง
 * และไม่อ้างกติกากับคนที่มาไม่ทัน
 *
 * ข้อความทุกประโยคผ่าน __() — แปลไว้ใน lang/en.json และ lang/zh.json
 */
class PickupWaitPolicy
{
    /**
     * ตัวเลขอยู่ใน config/legal.php เพราะเป็นข้อหนึ่งในเงื่อนไขที่ลูกค้ากดยอมรับ —
     * เปลี่ยนเลข = เปลี่ยนข้อความเงื่อนไข ต้องขยับ terms_version ตามกติกาในไฟล์นั้น
     * (ไม่ให้แอดมินแก้เองหน้าเว็บ ไม่งั้นลูกค้าที่ยอมรับ 15 นาทีอาจโดนกติกาอื่น)
     */
    public static function minutes(): int
    {
        return max(5, (int) config('legal.policy.pickup_max_wait_minutes', 15));
    }

    /** ทริปนี้ใช้กติกาเวลารอไหม — ไม่รู้ทริป = ใช้ (ค่าตั้งต้นของทุกทริป) */
    public static function appliesToTrip(?Trip $trip): bool
    {
        if (! $trip) {
            return true;
        }

        // บางหน้าโหลดทริปแบบเลือกคอลัมน์ — คอลัมน์ที่ไม่ได้โหลดต้องไม่ถูกอ่านว่า "เปิด"
        if (! array_key_exists('pickup_wait_enabled', $trip->getAttributes())) {
            return (bool) (Trip::whereKey($trip->getKey())->value('pickup_wait_enabled') ?? true);
        }

        return (bool) $trip->pickup_wait_enabled;
    }

    /** รอบนี้มีรถมารับและทริปใช้กติกาเวลารอไหม (รอบเครื่องบินไปเจอกันที่สนามบิน) */
    public static function appliesTo(?TripSchedule $schedule): bool
    {
        return $schedule !== null && ! $schedule->isFlight() && self::appliesToTrip($schedule->trip);
    }

    /** บรรทัดสั้นสำหรับหน้าทริป/หน้าสรุปก่อนจ่าย/ข้อความเตือน */
    public static function shortText(): string
    {
        return __('รถรอที่จุดรับได้ไม่เกิน :minutes นาทีหลังเวลานัด เพื่อไม่ให้ผู้เดินทางท่านอื่นต้องรอ', ['minutes' => self::minutes()]);
    }

    /**
     * ข้อเต็มในเงื่อนไขที่ลูกค้ายอมรับตอนจอง — ข้อเดียวกับใน config/legal.php
     * booking_terms (ภาษาของ request)
     */
    public static function termsText(): string
    {
        return __(self::TERMS_LINE, ['pickup_max_wait_minutes' => self::minutes()]);
    }

    /** ประโยคต้นฉบับในเงื่อนไข — ต้องตรงกับบรรทัดใน config/legal.php booking_terms */
    public const TERMS_LINE = 'รถรอที่จุดรับได้ไม่เกิน :pickup_max_wait_minutes นาที นับจากเวลานัดหรือเวลาที่รถมาถึงจุดรับ แล้วแต่เวลาใดช้ากว่า ครบเวลาแล้วรถจะออกเดินทางทันทีเพื่อไม่ให้ผู้เดินทางท่านอื่นต้องรอ ผู้ที่มาไม่ทันถือว่าสละสิทธิ์การเดินทางจากจุดนั้นและไม่คืนเงินค่าทริป แต่ยังเดินทางไปสมทบที่จุดถัดไปได้เองโดยออกค่าใช้จ่ายเอง';

    /** คำแนะนำก่อนวันเดินทาง — "มาก่อน 10 นาที" คู่กับกติกา */
    public static function reminderText(): string
    {
        return __('กรุณามาถึงจุดรับก่อนเวลานัด 10 นาที รถรอได้ไม่เกิน :minutes นาที', ['minutes' => self::minutes()]);
    }

    /**
     * เวลาที่รถจะออกจากจุดรับ (เวลาจริง, UTC)
     *
     * @param  Carbon|null  $pickupAt  เวลานัดเป็นเวลาจริงแล้ว (ไม่ใช่เวลาไทยที่อ่านเป็น UTC)
     * @param  Carbon|null  $arrivedAt  เวลาที่รถถึงจุดนี้ — null = ยังไม่ถึง ยังบอกไม่ได้
     */
    public static function deadline(?Carbon $pickupAt, ?Carbon $arrivedAt): ?Carbon
    {
        if (! $arrivedAt) {
            return null;
        }

        $start = $pickupAt && $pickupAt->gt($arrivedAt) ? $pickupAt : $arrivedAt;

        return $start->copy()->utc()->addMinutes(self::minutes());
    }

    /** ข้อมูลที่ส่งให้แอป/เว็บของทริปนี้ — null = ไม่ใช้กติกา หน้าจอต้องไม่พูดถึง */
    public static function payloadFor(?Trip $trip): ?array
    {
        return self::appliesToTrip($trip) ? self::payload() : null;
    }

    /** ข้อมูลที่ส่งให้แอป/เว็บวาดเอง */
    public static function payload(): array
    {
        return [
            'minutes' => self::minutes(),
            'text' => self::shortText(),
            'terms' => self::termsText(),
        ];
    }
}
