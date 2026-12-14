<?php

namespace App\Support;

use App\Models\Partner;
use App\Models\Setting;
use Carbon\Carbon;

/**
 * ตัวเลขของรายได้จากกิจกรรม (Creator Partner) — แก้ได้ที่ /admin/partners แท็บ "ค่าคลิก"
 * โดยไม่ต้อง deploy · เก็บเป็นก้อนของตัวเองใต้ key `partner_rewards` (ไม่ปนกับ SiteSettings
 * ที่ฟอร์มตั้งค่าระบบเขียนทับทั้งก้อน)
 *
 * เงินเก็บเป็นบาทในการตั้งค่า (แอดมินอ่านง่าย) แต่คำนวณเป็นสตางค์เสมอ — satang()
 *
 * ค่าตั้งต้นตามสเปกช่วงทดลอง 2026-12-13 · ค่าคลิกปิดไว้จนทีมงานเปิดเอง
 * หัวใจ/เริ่มจองปิดไว้ตามสเปก ("รองรับไว้ แต่ปิดการจ่ายเงินจริงเป็นค่าเริ่มต้น")
 */
class PartnerRewardSettings
{
    public const KEY = 'partner_rewards';

    public const DEFAULTS = [
        'click_enabled' => false,
        'click_reward' => 0.05,
        // อยู่บนหน้าทริปนานเท่านี้ (เฉพาะตอนหน้าเปิดอยู่จริง) + มีการเลื่อน/แตะ
        'click_min_seconds' => 15,
        'click_daily_max_count' => 100,
        'click_daily_max_amount' => 5,
        // งบรวมทั้งระบบต่อเดือน (คลิก + หัวใจ + เริ่มจอง) — ค่าคอมการจองไม่นับในงบนี้
        'monthly_budget' => 3000,
        // รายได้รอตรวจกี่วันก่อนย้ายไปยอดรอโอน
        'validation_days' => 14,
        // คะแนนความเสี่ยงถึงเท่านี้ = พักรายได้ไว้ให้ทีมงานดู (ไม่ระงับบัญชี)
        'hold_risk_score' => 70,
        'favorite_enabled' => false,
        'favorite_reward' => 0.10,
        'booking_start_enabled' => false,
        'booking_start_reward' => 0.50,
        // บัญชีที่ล็อกอินอยู่ — คลิกลิงก์แล้วจองจากเครื่อง/แอปอื่นภายในกี่วันยังผูกให้
        'attribution_days' => 30,
        // วันสุดท้ายของช่วงทดลอง (Y-m-d เวลาไทย) — เลยแล้วค่าคลิกหยุดเอง · null = ไม่กำหนด
        'pilot_ends_on' => null,
        // ข้อมูลระบุเครื่อง (hash) ของคลิกเก็บกี่วัน — เลยแล้วลบทิ้ง เหลือแค่ยอดนับ
        'traffic_retention_days' => 90,
    ];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        try {
            $stored = Setting::get(self::KEY, []);
        } catch (\Throwable) {
            return self::DEFAULTS;
        }

        return array_merge(self::DEFAULTS, is_array($stored) ? array_intersect_key($stored, self::DEFAULTS) : []);
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public static function bool(string $key): bool
    {
        return (bool) self::get($key);
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    /** ค่าเงิน (บาท) ในการตั้งค่า → สตางค์ */
    public static function satang(string $key): int
    {
        return max(0, (int) round(((float) self::get($key)) * 100));
    }

    /** @param  array<string, mixed>  $values */
    public static function save(array $values): array
    {
        Setting::put(self::KEY, array_merge(self::all(), array_intersect_key($values, self::DEFAULTS)));

        return self::all();
    }

    /** ประเภทนี้เปิดจ่ายอยู่ไหม (รวมเช็คช่วงทดลองสำหรับค่าคลิก) */
    public static function kindEnabled(string $kind, ?Carbon $now = null): bool
    {
        return match ($kind) {
            'click' => self::bool('click_enabled') && ! self::pilotEnded($now),
            'favorite' => self::bool('favorite_enabled'),
            'booking_start' => self::bool('booking_start_enabled'),
            default => false,
        };
    }

    public static function rateSatang(string $kind): int
    {
        return match ($kind) {
            'click' => self::satang('click_reward'),
            'favorite' => self::satang('favorite_reward'),
            'booking_start' => self::satang('booking_start_reward'),
            default => 0,
        };
    }

    // ── กฎอัตราเฉพาะคน (เฟส 3) — partners.*_override, null = ตัวเลขกลาง ─────────

    /** อัตราที่ใช้กับพาร์ทเนอร์คนนี้ (สตางค์) — ค่าคลิกแก้รายคนได้ ประเภทอื่นใช้ตัวเลขกลาง */
    public static function rateSatangFor(Partner $partner, string $kind): int
    {
        if ($kind === 'click' && $partner->click_reward_override !== null) {
            return max(0, (int) round((float) $partner->click_reward_override * 100));
        }

        return self::rateSatang($kind);
    }

    public static function dailyMaxCountFor(Partner $partner): int
    {
        return $partner->click_daily_max_count_override ?? self::int('click_daily_max_count');
    }

    public static function dailyMaxAmountSatangFor(Partner $partner): int
    {
        return $partner->click_daily_max_amount_override !== null
            ? max(0, (int) round((float) $partner->click_daily_max_amount_override * 100))
            : self::satang('click_daily_max_amount');
    }

    public static function pilotEnded(?Carbon $now = null): bool
    {
        $ends = self::get('pilot_ends_on');
        if (blank($ends)) {
            return false;
        }

        $today = ($now ?? Carbon::now('Asia/Bangkok'))->copy()->setTimezone('Asia/Bangkok')->toDateString();

        return $today > (string) $ends;
    }
}
