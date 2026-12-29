<?php

namespace App\Support;

use App\Models\TripSchedule;
use App\Models\User;

/**
 * "รถคันไหน ใครขับ ใครดูแล" ของหน้าติดตามรถ — รูปรถ รุ่นกับสี รูปคนขับ และสตาฟ
 * ของรอบพร้อมบทบาท ใช้ชุดเดียวกันทั้งลูกค้าที่ล็อกอินและคนที่ค้นหาการจอง
 *
 * ไม่มีเบอร์โทรของสตาฟในนี้ และไม่มีคนที่ถูกปลดออกจากรอบแล้ว: หน้านี้พูดถึงคนที่
 * กำลังมารับลูกค้าตอนนี้เท่านั้น
 */
class TrackingCrewCard
{
    /**
     * @return array{vehicle_image_url: ?string, vehicle_traits: ?string, driver_photo: ?string, crew: list<array{role: string, name: string, photo_url: ?string}>}
     */
    public static function for(?TripSchedule $schedule): array
    {
        $vehicle = $schedule?->vehicle;

        return [
            'vehicle_image_url' => $vehicle?->cardImageUrl(),
            // "สีขาว · Toyota Commuter" ตามภาษาของผู้เรียก — ทะเบียนส่งแยกอยู่แล้ว
            'vehicle_traits' => implode(' · ', $vehicle?->traits() ?? []) ?: null,
            'driver_photo' => MediaDisk::url($vehicle?->driver_photo),
            'crew' => self::crew($schedule),
        ];
    }

    /**
     * หัวหน้าทริปมาก่อน ที่เหลือเรียงตามที่ถูกมอบหมาย คนขับที่ถูกใส่เป็นสตาฟด้วย
     * ไม่ขึ้นซ้ำ เพราะมีรูปอยู่ข้างรถแล้ว
     *
     * @return list<array{role: string, name: string, photo_url: ?string}>
     */
    private static function crew(?TripSchedule $schedule): array
    {
        if (! $schedule) {
            return [];
        }

        $driverId = $schedule->vehicle?->driver_user_id;

        return $schedule->activeStaff
            ->reject(fn (User $staff) => $driverId !== null && (int) $staff->id === (int) $driverId)
            ->sortByDesc(fn (User $staff) => (bool) $staff->pivot->is_lead)
            ->map(fn (User $staff) => [
                'role' => $staff->pivot->is_lead ? 'lead' : 'staff',
                'name' => trim((string) $staff->nickname) ?: (string) $staff->name,
                // ไม่มีรูปจริงส่ง null — แอปวาดอักษรย่อเอง ดีกว่ารูปอักษรย่อจากเว็บอื่น
                'photo_url' => $staff->avatar ? $staff->avatar_url : null,
            ])
            ->values()
            ->all();
    }
}
