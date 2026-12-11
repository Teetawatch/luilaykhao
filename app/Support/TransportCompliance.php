<?php

namespace App\Support;

use App\Models\Driver;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;

/**
 * "ใช้รถและคนขับที่มีใบอนุญาตครบเท่านั้น" — ด่านเดียวของงานรถรับส่งและเหมารถตู้
 *
 * รถต้องมีเลขใบอนุญาตประกอบการขนส่งไม่ประจำทาง (ป้ายเหลือง) ที่ยังไม่หมดอายุ และ
 * ประกันภัยที่ยังไม่หมดอายุ ถึงวันสุดท้ายของงาน คนขับต้องมีเลขใบขับขี่ที่ยังไม่หมดอายุ
 * ช่องที่ว่าง = ไม่รู้ = ไม่ผ่าน (ไม่เดาว่าครบ)
 *
 * รถของพาร์ทเนอร์ที่ไม่อยู่ในทะเบียนต้องกรอกชื่อผู้ประกอบการและเลขใบอนุญาตแทน
 * (ตรวจที่ผู้เรียก)
 */
class TransportCompliance
{
    /** @return string|null เหตุที่ใช้รถคันนี้ไม่ได้ — null = ใช้ได้ */
    public static function vehicleProblem(Vehicle $vehicle, Carbon|string $lastDay): ?string
    {
        $lastDay = Carbon::parse($lastDay)->toDateString();
        $name = $vehicle->license_plate ?: $vehicle->name;

        if (blank($vehicle->transport_license_no)) {
            return "รถ {$name} ยังไม่มีเลขใบอนุญาตประกอบการขนส่ง (ป้ายเหลือง) ในทะเบียนรถ";
        }

        if (! $vehicle->transport_license_expires_at
            || $vehicle->transport_license_expires_at->toDateString() < $lastDay) {
            return "ใบอนุญาตประกอบการขนส่งของรถ {$name} หมดอายุก่อนวันงาน หรือยังไม่ได้กรอกวันหมดอายุ";
        }

        if (! $vehicle->insurance_expires_at || $vehicle->insurance_expires_at->toDateString() < $lastDay) {
            return "ประกันภัยของรถ {$name} หมดอายุก่อนวันงาน หรือยังไม่ได้กรอกวันหมดอายุ";
        }

        return null;
    }

    /** @return string|null เหตุที่ใช้คนขับคนนี้ไม่ได้ — null = ใช้ได้ */
    public static function driverProblem(Driver $driver, Carbon|string $lastDay): ?string
    {
        $lastDay = Carbon::parse($lastDay)->toDateString();

        if (! $driver->is_active) {
            return "คนขับ {$driver->name} ถูกปิดการใช้งานอยู่";
        }

        if (blank($driver->license_number)) {
            return "คนขับ {$driver->name} ยังไม่มีเลขใบขับขี่ในทะเบียนคนขับ";
        }

        if (! $driver->license_expires_at || $driver->license_expires_at->toDateString() < $lastDay) {
            return "ใบขับขี่ของ {$driver->name} หมดอายุก่อนวันงาน หรือยังไม่ได้กรอกวันหมดอายุ";
        }

        return null;
    }

    /**
     * รถพาร์ทเนอร์ (ไม่อยู่ในทะเบียน) — ต้องรู้ว่าใครรับผิดชอบและใบอนุญาตเลขอะไร
     *
     * @param  array<string, mixed>  $data
     */
    public static function partnerProblem(array $data): ?string
    {
        foreach ([
            'provider_name' => 'ชื่อผู้ประกอบการรถ',
            'provider_license_no' => 'เลขใบอนุญาตประกอบการขนส่งของพาร์ทเนอร์',
            'vehicle_plate' => 'ทะเบียนรถ',
            'driver_name' => 'ชื่อคนขับ',
            'driver_phone' => 'เบอร์คนขับ',
        ] as $field => $label) {
            if (blank($data[$field] ?? null)) {
                return "กรอก{$label}ให้ครบก่อน";
            }
        }

        return null;
    }
}
