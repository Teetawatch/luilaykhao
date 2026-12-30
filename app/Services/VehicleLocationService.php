<?php

namespace App\Services;

use App\Events\VehicleLocationUpdated;
use App\Models\Booking;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Models\VehicleShareStop;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redis;

/**
 * ทางเข้าออกทางเดียวของ "ตอนนี้รถอยู่ไหน"
 *
 * เดิมตรรกะนี้อยู่ในคอนโทรลเลอร์ของ endpoint สาธารณะที่ออกแบบไว้ให้กล่อง GPS /
 * แอปคนขับยิงเข้ามา แต่จริง ๆ แล้วคนขับไม่ได้ใช้แอป คนที่นั่งไปกับรถทุกรอบคือ
 * สตาฟ มือถือของสตาฟจึงเป็นแหล่งพิกัดของรถ และต้องเข้าทางที่ยืนยันตัวตนได้
 * (ดู StaffController::updateVehicleLocation) ไม่ใช่ทางสาธารณะเดิม
 *
 * ทุกเส้นทางที่บันทึกพิกัดต้องผ่าน [record] เพื่อให้สามอย่างนี้เกิดพร้อมกันเสมอ:
 * เก็บประวัติลงฐานข้อมูล, ปักตำแหน่งล่าสุดไว้ใน Redis (คนอ่านมากกว่าคนเขียนมาก)
 * และกระจาย event ให้แผนที่ของลูกค้าขยับเดี๋ยวนั้น
 */
class VehicleLocationService
{
    /** departs_at/departure_date เก็บเป็นเวลาไทย ส่วน app tz เป็น UTC */
    public const TIMEZONE = 'Asia/Bangkok';

    /**
     * ตำแหน่งล่าสุดใน Redis อยู่ได้นานแค่ไหน (วินาที)
     *
     * แคชนี้คือ "แถวที่ recorded_at มากสุดของรถคันนี้" เสมอ (ดู [cache]) อายุยาว
     * จึงไม่ทำให้ใครได้ข้อมูลเก่า — คนอ่านเช็คอายุพิกัดเองอยู่แล้ว — แค่ไม่ต้องถอยไป
     * ถามฐานข้อมูลตอนรถจอดค้างคืน (มือถือสตาฟโหมดประหยัดแบตเงียบได้ทั้งคืน)
     */
    public const CACHE_TTL = 43200;

    /** ช่องในแคชที่ห้ามออกไปนอกเซิร์ฟเวอร์ */
    // driver_phone: รุ่นก่อนเคยเก็บไว้ในแคช (อยู่ได้ 12 ชม. หลังดีพลอย)
    private const INTERNAL_CACHE_KEYS = ['location_id', 'user_id', 'accuracy', 'created_at', 'driver_phone'];

    /** แอปเริ่มแชร์เองก่อนรถออกกี่นาที (คนละเรื่องกับกรอบที่เซิร์ฟเวอร์ยอมรับพิกัด) */
    public const AUTO_START_BEFORE_MINUTES = 90;

    /**
     * คนที่ส่งพิกัดล่าสุดถือสิทธิ์เป็น "รถคันนี้" นานกี่นาที
     *
     * รอบหนึ่งมีสตาฟได้หลายคน ถ้าทุกเครื่องส่งพิกัดของรถคันเดียวกัน หมุดบนแผนที่
     * ลูกค้าจะกระโดดไปมาระหว่างคนที่อยู่หัวรถกับคนที่ยืนอยู่ท้ายแถว (หรือคนละ
     * จังหวัดกันเลยถ้าคนหนึ่งไม่ได้ไปกับรถ) เครื่องแรกที่ส่งจึงถือสิทธิ์ไว้ และ
     * เครื่องอื่นอยู่เฉย ๆ — สิทธิ์หมดอายุเองถ้าเจ้าของเงียบไป เครื่องถัดไปจะ
     * รับช่วงต่อได้เองโดยไม่ต้องมีใครสั่ง
     */
    public const CLAIM_MINUTES = 5;

    /** นาฬิกามือถือเดินเร็วกว่าเซิร์ฟเวอร์ได้เท่านี้ (นาที) — เกินกว่านี้คือเวลาที่เชื่อไม่ได้ */
    public const CLOCK_SKEW_MINUTES = 5;

    /** พิกัดใหม่กว่านี้ (นาที) ถือว่ารถ "กำลังแชร์อยู่" — อุโมงค์/ทางเขาเงียบได้ราวนี้ */
    public const LIVE_MINUTES = 20;

    /** พิกัดที่มาถึงภายในเท่านี้หลังกดปิด ยังนับเป็นของก่อนปิด (วินาที) */
    public const STOP_GRACE_SECONDS = 60;

    /**
     * รถออกไปแล้วกี่นาทีโดยยังไม่มีพิกัดของรอบนี้เลย จึงนับว่า "ขาด" ไม่ใช่ "กำลังจะเปิด"
     *
     * สิบห้านาทีเผื่อรอบที่รถออกช้ากว่ากำหนดนิดหน่อย และสตาฟที่เพิ่งเปิดแอป
     * ตอนขึ้นรถ ซึ่งเป็นเรื่องปกติ ไม่ใช่เรื่องที่ต้องโทรตาม
     */
    public const MISSING_AFTER_MINUTES = 15;

    /** เคยแชร์แล้วเงียบนานเท่านี้ (นาที) ถือว่าการแชร์หลุด — เครื่องรีสตาร์ต/แอปถูกปิด */
    public const STALLED_MINUTES = 45;

    /**
     * หลังรถออกกี่ชั่วโมงที่การไม่มีพิกัดยังเป็นเรื่องต้องตาม
     *
     * เลยจากนี้ส่วนใหญ่รถถึงที่พักและจอดค้างคืน มือถือสตาฟในโหมดประหยัดแบต
     * กรองระยะ 300 เมตร รถที่จอดนิ่งจึงเงียบไปทั้งคืนเป็นเรื่องปกติ
     */
    public const ATTENTION_HOURS = 10;

    /** ขากลับเริ่มได้เร็วสุดกี่ชั่วโมงหลังรถออก — ก่อนนั้นยังเป็นขาไป */
    public const RETURN_AFTER_HOURS = 3;

    /** รอบที่ไม่มีทั้งกำหนดการและเวลากลับ ถือว่าออกเดินทางกลับราวบ่ายโมง */
    private const RETURN_DEFAULT_HOUR = 13;

    /**
     * บันทึกพิกัดหนึ่งจุด + แคช + กระจาย event
     *
     * @param  array<string, mixed>  $data  latitude/longitude และของแถมที่มีบ้างไม่มีบ้าง
     */
    public function record(Vehicle $vehicle, array $data, ?int $userId = null): VehicleLocation
    {
        $location = VehicleLocation::create([
            'vehicle_id' => $vehicle->id,
            'user_id' => $userId,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'speed' => $data['speed'] ?? null,
            'heading' => $data['heading'] ?? null,
            'accuracy' => $data['accuracy'] ?? null,
            'recorded_at' => $this->recordedAt($data['recorded_at'] ?? null),
        ]);

        $this->broadcastLatest($vehicle, $location);

        return $location;
    }

    /**
     * เวลาของพิกัดที่เครื่องส่งมา → เวลาจริง (UTC)
     *
     * แอปคนขับส่งนาฬิกาเครื่องโดยไม่มีโซนเวลา ("2026-12-24T15:00:00") จึงอ่านเป็นเวลาไทย
     * — อ่านเป็น UTC จะล้ำไป 7 ชม. ส่วนเวลาในอนาคตไม่มีจริง ถ้าปล่อยลงแคช จุดนั้นจะ
     * "ใหม่ที่สุด" และบังพิกัดจริงทุกจุดหลังจากนั้น จึงปัดเป็นตอนนี้แทน
     */
    public function recordedAt(mixed $value): Carbon
    {
        if ($value === null || $value === '') {
            return now();
        }

        $at = match (true) {
            $value instanceof \DateTimeInterface => Carbon::instance($value),
            preg_match('/(z|utc|gmt|[+-]\d{2}:?\d{2})$/i', trim((string) $value)) === 1 => Carbon::parse((string) $value),
            default => Carbon::parse((string) $value, self::TIMEZONE),
        };

        return $at->utc()->min(now());
    }

    /**
     * บัญชีนี้ส่งพิกัดในนามรถคันนี้ได้ไหม
     *
     * แอดมิน/โอเปอเรเตอร์ได้ทุกคัน นอกนั้นต้องเป็นทีมงานที่ผูกกับรถ: คนขับที่ผูกบัญชีหรือ
     * เบอร์ไว้กับรถ หรือสตาฟของรอบที่รถคันนี้วิ่งอยู่ — ต้องมี role ทีมงานเสมอ เพราะเบอร์
     * ในโปรไฟล์ลูกค้าแก้เองได้ ไม่ใช่หลักฐานว่าเป็นคนขับ
     */
    public function canReportFor(User $user, Vehicle $vehicle): bool
    {
        if ($user->hasAnyRole(['admin', 'operator'])) {
            return true;
        }

        if (! $user->hasAnyRole(['driver', 'staff'])) {
            return false;
        }

        if ($vehicle->driver_user_id && (int) $vehicle->driver_user_id === (int) $user->id) {
            return true;
        }

        if (PhoneNumber::matches($vehicle->driver_phone, $user->phone)) {
            return true;
        }

        // เผื่อวันเดียวหัวท้าย: รถออกคืนก่อนวันทริป และกลับถึงหลังเที่ยงคืน
        $today = $this->nowThai()->startOfDay();

        return $user->activeAssignedSchedules()
            ->where('trip_schedules.vehicle_id', $vehicle->id)
            ->where('trip_schedules.status', '!=', 'cancelled')
            ->whereDate('trip_schedules.departure_date', '<=', $today->copy()->addDay()->toDateString())
            ->where(fn ($q) => $q
                ->whereDate('trip_schedules.return_date', '>=', $today->copy()->subDay()->toDateString())
                ->orWhere(fn ($q2) => $q2
                    ->whereNull('trip_schedules.return_date')
                    ->whereDate('trip_schedules.departure_date', '>=', $today->copy()->subDay()->toDateString())))
            ->exists();
    }

    /** แคช + ยิง event ของพิกัดล่าสุด — แยกไว้เพื่อให้ batch ยิงแค่จุดท้ายสุดของแต่ละคัน */
    public function broadcastLatest(Vehicle $vehicle, VehicleLocation $location): void
    {
        $schedule = $this->activeScheduleFor($vehicle->id);

        $this->cache($vehicle, $location, $schedule);

        broadcast(new VehicleLocationUpdated(
            vehicleId: $vehicle->id,
            latitude: (float) $location->latitude,
            longitude: (float) $location->longitude,
            speed: $location->speed !== null ? (float) $location->speed : null,
            heading: $location->heading !== null ? (float) $location->heading : null,
            vehicleName: $vehicle->name,
            licensePlate: $vehicle->license_plate ?? '',
            type: $vehicle->type,
            recordedAt: $location->recorded_at->toIso8601String(),
            driverName: $vehicle->driver_name,
            destLat: $schedule?->trip?->latitude,
            destLng: $schedule?->trip?->longitude,
            tripTitle: $schedule?->trip?->title,
            scheduleId: $schedule?->id,
        ));
    }

    /**
     * รอบที่รถคันนี้กำลังวิ่งอยู่ตอนนี้ — ใช้ทั้งตอน broadcast, cache และหน้า dashboard
     * เพื่อให้ทุกทางเห็น "รอบที่กำลังเดินทาง" ตรงกัน (ทริปหลายวันก็ยังนับ)
     */
    public function activeScheduleFor(int $vehicleId): ?TripSchedule
    {
        return TripSchedule::with('trip')
            ->where('vehicle_id', $vehicleId)
            ->where('status', '!=', 'cancelled')
            ->inProgressOn(now(self::TIMEZONE))
            ->orderBy('departure_date')
            ->first();
    }

    /**
     * รอบที่หน้าติดตามรถควรใช้วัด "พิกัดนี้ของรอบไหน"
     *
     * แอปรู้ว่าตัวเองติดตามรอบไหนจึงส่ง [scheduleId] มา (ต้องเป็นรอบของรถคันนี้)
     * ถ้าไม่ส่งมาใช้รอบที่กำลังวิ่งอยู่ ไม่มีก็รอบถัดไป — เช้ามืดวันเดินทางที่รถ
     * ยังไม่ออก รอบของวันนี้ยังไม่ "กำลังวิ่ง" แต่เป็นรอบที่ลูกค้ารออยู่
     */
    public function scheduleForTracking(int $vehicleId, ?int $scheduleId = null): ?TripSchedule
    {
        if ($scheduleId) {
            $schedule = TripSchedule::with('trip')
                ->where('vehicle_id', $vehicleId)
                ->find($scheduleId);

            if ($schedule) {
                return $schedule;
            }
        }

        return $this->activeScheduleFor($vehicleId)
            ?? TripSchedule::with('trip')
                ->where('vehicle_id', $vehicleId)
                ->where('status', '!=', 'cancelled')
                ->whereDate('departure_date', '>=', $this->nowThai()->toDateString())
                ->orderBy('departure_date')
                ->first();
    }

    /**
     * พิกัดของรถนับเป็นของรอบนี้ตั้งแต่เมื่อไหร่ — 6 ชม. ก่อนวันเดินทาง (หรือก่อน
     * เวลารถออก ถ้ารถออกตั้งแต่คืนก่อนวันทริป)
     *
     * คืนเป็นเวลาจริงแบบ UTC เพื่อเทียบกับ recorded_at ได้ตรง ๆ: departure_date /
     * departs_at เก็บตัวเลขนาฬิกาไทยในคอลัมน์ชนิด UTC ถ้าเทียบดิบ ๆ จุดเริ่มจะช้า
     * กว่าจริง 7 ชม. รอบที่รถออก 22:30 คืนก่อนจะไม่มีพิกัดให้เห็นชั่วโมงแรก
     */
    public function trackingSince(TripSchedule $schedule): Carbon
    {
        $departureDay = $schedule->departure_date
            ? $schedule->departure_date->copy()->startOfDay()
            : $this->nowThai()->startOfDay();

        $start = $schedule->departs_at
            ? $schedule->departs_at->copy()->min($departureDay)
            : $departureDay;

        return Carbon::parse($start->subHours(6)->format('Y-m-d H:i:s'), self::TIMEZONE)->utc();
    }

    /**
     * พิกัดล่าสุดของรถที่เป็นของรอบนี้จริง — null เมื่อรอบนี้ยังไม่มีใครส่งพิกัดมา
     *
     * รถคันเดียววิ่งหลายรอบ ถ้าหยิบ "จุดล่าสุด" เฉย ๆ เช้าวันเดินทางก่อนสตาฟเปิดแอป
     * ลูกค้าจะเห็นรถจอดอยู่ปลายทางของทริปเมื่อวานเหมือนเป็นตำแหน่งสด และ ETA ก็
     * คำนวณจากจุดนั้นไปด้วย
     *
     * @return array<string, mixed>|null รูปแบบเดียวกับ [format]
     */
    public function latestForSchedule(Vehicle $vehicle, TripSchedule $schedule): ?array
    {
        $since = $this->trackingSince($schedule);

        $cached = $this->cached($vehicle->id);
        if (
            $cached
            && isset($cached['latitude'], $cached['longitude'], $cached['recorded_at'])
            && Carbon::parse($cached['recorded_at'])->gte($since)
        ) {
            // ช่องที่เก็บไว้ใช้ภายใน — ผลนี้ออกไปทางหน้าติดตามรถสาธารณะด้วย
            return array_diff_key($cached, array_flip(self::INTERNAL_CACHE_KEYS));
        }

        $latest = $this->latestPoint($vehicle->id, $since);

        return $latest ? $this->format($vehicle, $latest, $schedule, $since) : null;
    }

    /**
     * แถวล่าสุด (recorded_at มากสุด) ของรถคันนี้ — Redis ก่อน ถอยไปฐานข้อมูลเมื่อไม่มี
     *
     * ทางเดียวที่ควรใช้ตอบ "ตอนนี้รถอยู่ไหน" และ "มีพิกัดตั้งแต่ X ไหม": ตัวหลังเท่ากับ
     * "แถวล่าสุดใหม่กว่า X ไหม" พอดี จึงตอบจาก Redis ได้โดยไม่ต้องแตะตาราง
     * vehicle_locations ที่โตขึ้นทุกวัน
     *
     * เชื่อแคชเฉพาะคำตอบ "มี": แคชเก่ากว่า [since] อาจแปลว่า Redis สะดุดตอนเขียน
     * รอบก่อน จึงถามฐานข้อมูลยืนยันอีกที (เกิดเฉพาะรถที่ยังไม่ส่งพิกัดในกรอบนั้น)
     *
     * แถวที่ได้จากแคชเป็นโมเดลที่ไม่ได้โหลดจากฐานข้อมูล — อ่านค่าได้ ห้าม save()
     */
    public function latestPoint(int $vehicleId, ?\DateTimeInterface $since = null): ?VehicleLocation
    {
        $cached = $this->cachedPoint($vehicleId);

        if ($cached && ($since === null || $cached->recorded_at->gte($since))) {
            return $cached;
        }

        return VehicleLocation::where('vehicle_id', $vehicleId)
            ->where('recorded_at', '<=', now()->addMinutes(self::CLOCK_SKEW_MINUTES))
            ->when($since, fn ($q) => $q->where('recorded_at', '>=', $since))
            ->orderByDesc('recorded_at')
            ->first();
    }

    /**
     * พิกัดล่าสุดในรูปที่งานคำนวณ ETA ใช้ (lat/lng/speed/recorded_at) — ไม่ดูอายุ
     *
     * @return array{latitude: float, longitude: float, speed: ?float, recorded_at: string}|null
     */
    public function latestCoordinates(int $vehicleId): ?array
    {
        $latest = $this->latestPoint($vehicleId);

        return $latest ? [
            'latitude' => (float) $latest->latitude,
            'longitude' => (float) $latest->longitude,
            'speed' => $latest->speed !== null ? (float) $latest->speed : null,
            'recorded_at' => $latest->recorded_at->toIso8601String(),
        ] : null;
    }

    /**
     * ผลนี้ออกทาง endpoint สาธารณะ (tracking/current) — ห้ามใส่เบอร์คนขับ
     * ลูกค้าได้เบอร์จากใบจองของตัวเอง แอดมินได้จาก admin/tracking/current
     *
     * @return array<string, mixed>
     */
    public function format(
        Vehicle $vehicle,
        ?VehicleLocation $latest,
        ?TripSchedule $schedule = null,
        ?\DateTimeInterface $trackingSince = null,
    ): array {
        return [
            'vehicle_id' => $vehicle->id,
            'vehicle_name' => $vehicle->name,
            'license_plate' => $vehicle->license_plate,
            'type' => $vehicle->type,
            'driver_name' => $vehicle->driver_name,
            'latitude' => $latest?->latitude,
            'longitude' => $latest?->longitude,
            'speed' => $latest?->speed,
            'heading' => $latest?->heading,
            'recorded_at' => $latest?->recorded_at->toIso8601String(),
            'dest_lat' => $schedule?->trip?->latitude,
            'dest_lng' => $schedule?->trip?->longitude,
            'trip_title' => $schedule?->trip?->title,
            'schedule_id' => $schedule?->id,
            'departure_date' => $schedule?->departure_date?->toDateString(),
            'return_date' => $schedule?->return_date?->toDateString(),
            'departs_at' => $schedule?->departs_at?->toIso8601String(),
            'tracking_since' => $trackingSince?->format('c'),
        ];
    }

    public function cache(Vehicle $vehicle, VehicleLocation $location, ?TripSchedule $schedule = null): void
    {
        // คิวออฟไลน์ของแอปส่งจุดเก่าตามมาทีหลังได้ — แคชต้องเป็นจุดล่าสุดจริงเสมอ
        // (ตรงกับ ORDER BY recorded_at DESC) ไม่ใช่จุดที่มาถึงทีหลังสุด
        $current = $this->cachedPoint($vehicle->id);
        if ($current && $current->recorded_at->gt($location->recorded_at)) {
            return;
        }

        $data = $this->format($vehicle, $location, $schedule ?? $this->activeScheduleFor($vehicle->id)) + [
            // ใช้ภายในเท่านั้น (เจ้าของสิทธิ์แชร์ / เช็คว่าเปิดกลับมาหลังกดปิด) —
            // latestForSchedule ตัดช่องพวกนี้ออกก่อนส่งให้ลูกค้า (INTERNAL_CACHE_KEYS)
            'location_id' => $location->id,
            'user_id' => $location->user_id,
            'accuracy' => $location->accuracy,
            'created_at' => $location->created_at?->toIso8601String(),
        ];

        try {
            Redis::setex("vehicle:location:{$vehicle->id}", self::CACHE_TTL, json_encode($data));
        } catch (\Exception $e) {
            // Redis ล่ม — ยังอ่านจากฐานข้อมูลได้ ไม่ต้องทำให้การบันทึกพัง
        }
    }

    /** แคชในรูปโมเดล — null เมื่อไม่มีหรืออ่านไม่ได้ */
    private function cachedPoint(int $vehicleId): ?VehicleLocation
    {
        $data = $this->cached($vehicleId);

        if (! is_array($data) || ! isset($data['latitude'], $data['longitude'], $data['recorded_at'])) {
            return null;
        }

        $point = (new VehicleLocation)->forceFill([
            'id' => $data['location_id'] ?? null,
            'vehicle_id' => $vehicleId,
            'user_id' => $data['user_id'] ?? null,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'speed' => $data['speed'] ?? null,
            'heading' => $data['heading'] ?? null,
            'accuracy' => $data['accuracy'] ?? null,
            'recorded_at' => Carbon::parse($data['recorded_at']),
            'created_at' => isset($data['created_at']) ? Carbon::parse($data['created_at']) : null,
        ]);
        $point->exists = true;

        return $point;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function cached(int $vehicleId): ?array
    {
        try {
            $data = Redis::get("vehicle:location:{$vehicleId}");

            $point = $data ? json_decode($data, true) : null;

            // จุดจาก "อนาคต" (ค้างมาจากก่อนมี recordedAt) จะบังพิกัดจริงทุกจุด — ถือว่าไม่มีแคช
            if (is_array($point) && isset($point['recorded_at'])
                && Carbon::parse($point['recorded_at'])->gt(now()->addMinutes(self::CLOCK_SKEW_MINUTES))) {
                return null;
            }

            return $point;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * ช่วงเวลาที่ยอมให้สตาฟแชร์ตำแหน่งรถของรอบนี้ (เวลาไทย)
     *
     * เปิดก่อนรถออก 12 ชม. เพราะหลายรอบสตาฟไปถึงจุดรวมพลตั้งแต่กลางดึก และปิด
     * หลังวันกลับ 6 ชม. — ตำแหน่งของคนที่นั่งรถกลับบ้านไปแล้วไม่ใช่ตำแหน่งของรถ
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function sharingWindow(TripSchedule $schedule): array
    {
        $departureDay = $schedule->departure_date
            ? $schedule->departure_date->copy()->startOfDay()
            : $this->nowThai()->startOfDay();

        $start = ($schedule->departs_at ? $schedule->departs_at->copy()->min($departureDay) : $departureDay)
            ->subHours(12);

        $end = ($schedule->return_date ?: $schedule->departure_date)
            ? ($schedule->return_date ?: $schedule->departure_date)->copy()->endOfDay()->addHours(6)
            : $departureDay->copy()->endOfDay()->addHours(6);

        return [$start, $end];
    }

    /**
     * ช่วงที่ "ลูกค้า" เห็นแผนที่ติดตามรถ (เวลาไทย) — แคบกว่า [sharingWindow]
     *
     * กรอบรับพิกัดเปิดกว้าง 12 ชม. ก่อนต้นวันเดินทาง ซึ่งเอามาบอกลูกค้าไม่ได้:
     * รอบออก 04:00 จะขึ้นว่า "ติดตามได้ตั้งแต่ 12:00 เมื่อวาน" ทั้งที่แผนที่ว่าง
     * ไปอีกครึ่งวัน ลูกค้าจึงเห็นตั้งแต่มือถือสตาฟเริ่มแชร์เอง (เวลารถออกจริง
     * − AUTO_START_BEFORE_MINUTES) แต่ถ้าสตาฟเปิดแชร์เองก่อนหน้านั้นและมีพิกัด
     * เข้ามาแล้ว ก็เปิดให้ดูทันที — มีรถให้ดูจริงก็ไม่ควรขวาง
     *
     * รอบที่ไม่ได้กรอกเวลารถออก: ต้นวันเดินทาง (เดาเวลาไม่ได้ ไม่บอกเวลาที่ไม่จริง)
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function viewerWindow(TripSchedule $schedule, ?Carbon $now = null): array
    {
        [$serverStart, $end] = $this->sharingWindow($schedule);
        $now ??= $this->nowThai();

        $opens = ($this->autoShareStartsAt($schedule)
            ?? $schedule->departure_date?->copy()->startOfDay()
            ?? $serverStart)->max($serverStart);

        if (
            $schedule->vehicle_id
            && $now->lt($opens)
            && $now->gte($serverStart)
            // กรอบเป็นนาฬิกาไทย ส่วน recorded_at เป็น UTC จริง
            && $this->latestPoint(
                (int) $schedule->vehicle_id,
                Carbon::parse($serverStart->format('Y-m-d H:i:s'), self::TIMEZONE)->utc(),
            )
        ) {
            $opens = $serverStart;
        }

        return [$opens, $end];
    }

    /**
     * โหมดการแชร์ที่ควรเป็นตอนนี้ของรอบนี้ — null = ไม่ต้องแชร์
     *
     * แยกจาก [withinSharingWindow] ตั้งใจ: กรอบนั้นคือ "เซิร์ฟเวอร์ยอมรับพิกัด
     * ไหม" ซึ่งเปิดกว้าง (12 ชม. ก่อนรถออก) ส่วนอันนี้คือ "มือถือของสตาฟควรเริ่ม
     * ส่งเองเมื่อไหร่" ซึ่งต้องแคบกว่ามาก — เปิดเองตั้งแต่เย็นวันก่อนแปลว่าเรา
     * ออกอากาศตำแหน่งส่วนตัวของสตาฟทั้งคืนในนามของรถ แถมกินแบตจนถึงเช้า
     *
     * - pickup  = ยังวิ่งเก็บคนอยู่ ลูกค้าที่ยืนรอต้องการตำแหน่งถี่ ๆ
     * - onboard = รับครบทุกจุดแล้ว คนที่ยังดูอยู่คือคนที่บ้าน ส่งห่างขึ้นได้
     */
    public function autoShareMode(
        TripSchedule $schedule,
        ?Carbon $now = null,
        ?int $forUserId = null,
    ): ?string {
        if (! $schedule->vehicle_id || $schedule->status === 'cancelled') {
            return null;
        }

        // มีเครื่องอื่นถือสิทธิ์อยู่ — เครื่องนี้ไม่ต้องเปิดเอง
        $sharer = $this->currentSharerId((int) $schedule->vehicle_id);
        if ($forUserId !== null && $sharer !== null && $sharer !== $forUserId) {
            return null;
        }

        $now ??= $this->nowThai();
        [, $end] = $this->sharingWindow($schedule);

        $departsAt = $this->departsAtThai($schedule);

        if (! $departsAt) {
            return null;
        }

        $start = $departsAt->subMinutes(self::AUTO_START_BEFORE_MINUTES);

        if ($now->lt($start) || $now->gt($end)) {
            return null;
        }

        // สตาฟคนหนึ่งกดปิดพร้อมเหตุผลแล้ว (ถึงที่หมาย ฯลฯ) — เครื่องของสตาฟคนอื่น
        // ในรอบเดียวกันต้องไม่เปิดแชร์ต่อให้เอง
        if ($this->stopInEffect($schedule)) {
            return null;
        }

        // รอบที่รถไม่ได้ออก (คนไม่ถึงขั้นต่ำและไม่ได้ยืนยัน หรือไม่มีลูกค้าเลย) — ห้าม
        // เปิดแชร์ตำแหน่งส่วนตัวของสตาฟในนามของรถที่ไม่ได้วิ่ง
        if (! $schedule->goesAhead()) {
            return null;
        }

        return $this->everyoneAboard($schedule) ? 'onboard' : 'pickup';
    }

    /**
     * รับคนครบแล้วหรือยัง — ยึด "จุดรับถูกปิดครบ" เป็นหลัก เพราะเป็นสิ่งที่สตาฟ
     * ติ๊ก (และการเช็คอินคนสุดท้ายของจุดก็ปิดให้เองอยู่แล้ว) รอบที่ไม่มีจุดรับ
     * ตายตัวใช้ "ไม่มีใครค้างเช็คอิน" แทน
     */
    private function everyoneAboard(TripSchedule $schedule): bool
    {
        $points = $schedule->pickupPoints()->count();

        if ($points > 0) {
            // กดออกจากจุดไปแล้ว (คนที่ไม่มา = ตกรถ) ก็จบที่จุดนั้นเหมือนกัน
            return $schedule->pickupPoints()
                ->whereNull('completed_at')
                ->whereNull('departed_at')
                ->doesntExist();
        }

        $confirmed = Booking::where('schedule_id', $schedule->id)->where('status', 'confirmed');

        return $confirmed->clone()->exists()
            && $confirmed->clone()->where('checked_in', false)->doesntExist();
    }

    /**
     * ใครกำลังเป็น "รถคันนี้" อยู่ตอนนี้ — null เมื่อไม่มีใครส่งมาสักพักแล้ว
     */
    public function currentSharerId(int $vehicleId): ?int
    {
        // ถูกถามทุกครั้งที่มือถือสตาฟส่งพิกัด — จุดล่าสุดในแคชตอบได้เกือบทุกครั้ง
        // (คนส่งจุดล่าสุดคือเจ้าของสิทธิ์) ถอยไปฐานข้อมูลเฉพาะตอนแคชตอบไม่ได้
        $cached = $this->cachedPoint($vehicleId);
        if ($cached && $cached->user_id
            && $cached->recorded_at->gte(now()->subMinutes(self::CLAIM_MINUTES))) {
            return (int) $cached->user_id;
        }

        $latest = VehicleLocation::where('vehicle_id', $vehicleId)
            ->where('recorded_at', '>=', now()->subMinutes(self::CLAIM_MINUTES))
            ->whereNotNull('user_id')
            ->orderByDesc('recorded_at')
            ->first(['user_id']);

        return $latest ? (int) $latest->user_id : null;
    }

    /**
     * เวลารถออก (นาฬิกาไทย) — รอบที่แอดมินไม่ได้กรอกเวลาใช้ 06:00 ของวันเดินทาง
     *
     * ค่าตัวแทน 06:00 มีไว้คิดว่า "ถึงเวลาเปิดแชร์หรือยัง" เท่านั้น ห้ามพิมพ์ออกไป
     * ให้ใครเห็นเป็นเวลารถออก
     */
    public function departsAtThai(TripSchedule $schedule): ?Carbon
    {
        return $schedule->departs_at?->copy()
            ?: $schedule->departure_date?->copy()->setTime(6, 0);
    }

    /**
     * เวลาที่มือถือสตาฟจะเริ่มแชร์เอง (นาฬิกาไทย) — null เมื่อรอบไม่ได้กรอกเวลารถออก
     * เพราะเวลาที่คิดจาก 06:00 ตัวแทนไม่ใช่เวลาที่ควรบอกใคร
     */
    public function autoShareStartsAt(TripSchedule $schedule): ?Carbon
    {
        return $schedule->departs_at?->copy()->subMinutes(self::AUTO_START_BEFORE_MINUTES);
    }

    /**
     * สถานะการแชร์ตำแหน่งรถของรอบนี้ — คำตอบเดียวกันทั้งหน้าแอดมิน งานเตือน และ
     * "สิ่งที่รอคุณ"
     *
     * - upcoming = ยังไม่ถึงเวลาที่แอปจะเปิดแชร์เอง
     * - waiting  = ถึงเวลาแล้ว แต่รถยังไม่ออก (หรือเพิ่งออกไม่ถึง 15 นาที)
     * - missing  = รถออกแล้วแต่รอบนี้ยังไม่มีพิกัดเลย — ลูกค้ามองไม่เห็นรถ
     * - live     = มีพิกัดใหม่
     * - stalled  = เคยมีพิกัด แต่เงียบไปนานแล้ว
     * - stopped  = เงียบเพราะสตาฟกดปิดเอง (บอกเหตุผลไว้) — ไม่ใช่การแชร์หลุด
     *
     * needs_attention = ต้องมีคนโทรตามสตาฟเดี๋ยวนี้ (เฉพาะช่วงวันเดินทางที่รถวิ่งจริง)
     *
     * @return array{state: string, needs_attention: bool, last_recorded_at: ?string, minutes_since: ?int, sharer: ?array{id: int, name: string}, stopped: ?array{reason: string, reason_label: string, at: string, by: ?array{id: int, name: string}}}
     */
    public function sharingStatus(TripSchedule $schedule, ?Carbon $now = null): array
    {
        $now ??= $this->nowThai();
        $departsAt = $this->departsAtThai($schedule);

        $latest = $schedule->vehicle_id
            ? $this->latestPoint((int) $schedule->vehicle_id, $this->trackingSince($schedule))
            : null;
        $latest?->loadMissing('user:id,name');

        // อายุของพิกัดเทียบกับเวลาจริง (recorded_at เป็น UTC จริง) ไม่ใช่นาฬิกาไทย
        $minutesSince = $latest
            ? (int) floor(abs($latest->recorded_at->diffInMinutes(now())))
            : null;

        // ปิดก่อนเคยส่งสักจุด = ลูกค้ายังไม่เคยเห็นรถ ยังต้องตามอยู่ดี
        $stop = $latest ? $this->stopInEffect($schedule) : null;

        if ($stop) {
            $state = 'stopped';
        } elseif ($latest) {
            $state = $minutesSince <= self::LIVE_MINUTES ? 'live' : 'stalled';
        } elseif (! $departsAt || $now->lt($departsAt->copy()->subMinutes(self::AUTO_START_BEFORE_MINUTES))) {
            $state = 'upcoming';
        } elseif ($now->lt($departsAt->copy()->addMinutes(self::MISSING_AFTER_MINUTES))) {
            $state = 'waiting';
        } else {
            $state = 'missing';
        }

        $onTheRoad = $departsAt
            && $now->gte($departsAt->copy()->addMinutes(self::MISSING_AFTER_MINUTES))
            && $now->lte($departsAt->copy()->addHours(self::ATTENTION_HOURS));

        $needsAttention = $onTheRoad && (
            $state === 'missing'
            || ($state === 'stalled' && $minutesSince >= self::STALLED_MINUTES)
        );

        return [
            'state' => $state,
            'needs_attention' => $needsAttention,
            'last_recorded_at' => $latest?->recorded_at?->toIso8601String(),
            'minutes_since' => $minutesSince,
            'sharer' => $latest?->user
                ? ['id' => (int) $latest->user->id, 'name' => (string) $latest->user->name]
                : null,
            'stopped' => $stop ? [
                'reason' => $stop->reason,
                'reason_label' => $stop->reasonLabel(),
                'at' => $stop->stopped_at->toIso8601String(),
                'by' => $stop->user
                    ? ['id' => (int) $stop->user->id, 'name' => (string) $stop->user->name]
                    : null,
            ] : null,
        ];
    }

    /**
     * สตาฟกดปิดแชร์เอง — จดไว้ว่าใคร กี่โมง เพราะอะไร
     *
     * ผูกกับพิกัดล่าสุดของรถตอนนั้น ไม่ใช่เวลา: เวลาในพิกัดมาจากนาฬิกาของมือถือ
     * ซึ่งเพี้ยนได้ ส่วน id ของแถวเรียงตามลำดับที่เข้ามาจริงเสมอ
     */
    public function recordStop(TripSchedule $schedule, User $user, string $reason): VehicleShareStop
    {
        $lastLocationId = $schedule->vehicle_id
            ? VehicleLocation::where('vehicle_id', $schedule->vehicle_id)->max('id')
            : null;

        return VehicleShareStop::create([
            'schedule_id' => $schedule->id,
            'vehicle_id' => $schedule->vehicle_id,
            'user_id' => $user->id,
            'reason' => array_key_exists($reason, VehicleShareStop::REASONS) ? $reason : 'other',
            'last_location_id' => $lastLocationId,
            'stopped_at' => now(),
        ]);
    }

    /**
     * ส่งลูกทริปครบทุกคนแล้ว — ปิดแชร์ให้เอง สตาฟไม่ต้องจำว่าต้องกลับมาปิด
     *
     * มีผลจนกว่าจะมีคนกดเปิดเอง ([clearAllDropped]) พิกัดที่ค้างส่งไม่ทำให้มันหลุด
     */
    public function recordAllDropped(TripSchedule $schedule, ?int $userId): void
    {
        if (! $schedule->vehicle_id || $this->allDropped($schedule)) {
            return;
        }

        VehicleShareStop::create([
            'schedule_id' => $schedule->id,
            'vehicle_id' => $schedule->vehicle_id,
            'user_id' => $userId,
            'reason' => VehicleShareStop::ALL_DROPPED,
            'last_location_id' => VehicleLocation::where('vehicle_id', $schedule->vehicle_id)->max('id'),
            'stopped_at' => now(),
        ]);
    }

    /** สตาฟยกเลิก "ส่งแล้ว" หรือกดเปิดแชร์เองหลังส่งครบ — รถยังวิ่งอยู่ */
    public function clearAllDropped(TripSchedule $schedule): void
    {
        VehicleShareStop::where('schedule_id', $schedule->id)
            ->where('reason', VehicleShareStop::ALL_DROPPED)
            ->delete();
    }

    public function allDropped(TripSchedule $schedule): bool
    {
        return $this->stopInEffect($schedule)?->reason === VehicleShareStop::ALL_DROPPED;
    }

    /**
     * ขากลับแล้วแต่ยังไม่มีใครส่งตำแหน่งรถ — ใช้ถามสตาฟว่าจะเปิดแชร์ไหม
     *
     * เปิดให้เองไม่ได้: มือถือเป็นของส่วนตัวของสตาฟ และเขากดปิดไปแล้วตอนรับครบ
     */
    public function returnShareNeeded(TripSchedule $schedule, ?Carbon $now = null): bool
    {
        $departsAt = $this->departsAtThai($schedule);
        $lastDay = $schedule->return_date ?? $schedule->departure_date;

        if (! $departsAt || ! $lastDay || ! $schedule->vehicle_id || $schedule->status === 'cancelled') {
            return false;
        }

        $now ??= $this->nowThai();
        [, $end] = $this->sharingWindow($schedule);

        if ($now->lt($lastDay->copy()->startOfDay())
            || $now->lt($departsAt->copy()->addHours(self::RETURN_AFTER_HOURS))
            || $now->gt($end)) {
            return false;
        }

        if ($stop = $this->stopInEffect($schedule)) {
            return $stop->reason !== VehicleShareStop::ALL_DROPPED && $schedule->goesAhead();
        }

        // ไม่มีใครกดปิด — รถที่จอดพักอยู่ไม่ส่งพิกัดใหม่ จึงรอให้เงียบนานก่อนค่อยถาม
        return $this->latestPoint((int) $schedule->vehicle_id, now()->subMinutes(self::STALLED_MINUTES)) === null
            && $schedule->goesAhead();
    }

    /**
     * เวลา (นาฬิกาไทย) ที่รอบนี้น่าจะออกเดินทางกลับ — จังหวะเตือนสตาฟให้เปิดแชร์
     *
     * กำหนดการวันสุดท้ายบอกไว้ใช้เวลานั้น ไม่มีก็ถอยจากเวลากลับถึง 2 ชั่วโมง
     */
    public function returnStartsAt(TripSchedule $schedule): ?Carbon
    {
        $departsAt = $this->departsAtThai($schedule);
        $lastDay = $schedule->return_date ?? $schedule->departure_date;

        if (! $departsAt || ! $lastDay) {
            return null;
        }

        $singleDay = $lastDay->toDateString() === $schedule->departure_date?->toDateString();
        $planned = $schedule->itineraryItems()
            ->whereNotNull('time')
            ->when(
                $singleDay,
                fn ($q) => $q->where(fn ($w) => $w->whereNull('item_date')->orWhereDate('item_date', $lastDay->toDateString())),
                fn ($q) => $q->whereDate('item_date', $lastDay->toDateString()),
            )
            ->get()
            ->filter(fn ($item) => preg_match('/^\d{1,2}:\d{2}/', (string) $item->time)
                && preg_match('/เดินทางกลับ(?!ที่พัก|โรงแรม|แคมป์)|กลับ(กรุงเทพ|กทม|บ้าน)|ขากลับ/u', (string) $item->title)
                && ! preg_match('/ถึง(กรุงเทพ|กทม|บ้าน|จุดส่ง)|สวัสดิภาพ/u', (string) $item->title))
            ->map(fn ($item) => $lastDay->copy()->setTimeFromTimeString($item->time))
            ->sort()
            ->first();

        $startsAt = $planned
            ?? ($schedule->return_time
                ? $lastDay->copy()->setTimeFromTimeString($schedule->return_time)->subHours(2)
                : $lastDay->copy()->setTime(self::RETURN_DEFAULT_HOUR, 0));

        return $startsAt->max($departsAt->copy()->addHours(self::RETURN_AFTER_HOURS));
    }

    /**
     * การปิดครั้งล่าสุดของรอบนี้ ถ้ายังมีผลอยู่ — null เมื่อไม่เคยปิด หรือเปิดกลับมา
     * ส่งพิกัดใหม่แล้ว (ปิดชั่วคราวแล้วเปิดต่อ ต้องกลับไปตามได้ตามปกติ)
     *
     * นับเฉพาะการปิดหลังรถออก: ปิดก่อนรถออกแปลว่าลูกค้าจะไม่เห็นรถทั้งวัน ยังต้อง
     * ตามอยู่ดีไม่ว่าเหตุผลจะเป็นอะไร ยกเว้นสตาฟกด "รับครบ" ไปแล้ว (PickupRunService)
     * — รับครบก่อนเวลารถออกที่แอดมินกรอกไว้เป็นเรื่องปกติ
     */
    public function stopInEffect(TripSchedule $schedule): ?VehicleShareStop
    {
        $departsAt = $this->departsAtThai($schedule);

        if (! $departsAt) {
            return null;
        }

        $departedUtc = Carbon::parse($departsAt->format('Y-m-d H:i:s'), self::TIMEZONE)->utc();

        $finished = $schedule->pickup_run_finished_at;
        if ($finished && $finished->lt($departedUtc) && $finished->gte($departedUtc->copy()->subHours(12))) {
            $departedUtc = $finished->copy();
        }

        $stop = VehicleShareStop::with('user:id,name')
            ->where('schedule_id', $schedule->id)
            ->where('stopped_at', '>=', $departedUtc)
            ->orderByDesc('id')
            ->first();

        // ส่งครบแล้วปิดให้เอง — พิกัดที่เข้ามาทีหลังไม่ได้แปลว่ามีคนตั้งใจเปิดต่อ
        if (! $stop || ! $schedule->vehicle_id || $stop->reason === VehicleShareStop::ALL_DROPPED) {
            return $stop;
        }

        // พิกัดที่ส่งค้างอยู่กลางทางตอนกดปิดมาถึงทีหลังได้ — ให้เวลาหนึ่งนาที
        // ไม่งั้นจุดสุดท้ายจุดนั้นจะถูกนับว่า "เปิดกลับมาแล้ว"
        $resumedAfter = $stop->stopped_at->copy()->addSeconds(self::STOP_GRACE_SECONDS);

        // จุดล่าสุดในแคชผ่านเงื่อนไข = มีแถวแบบนั้นจริง ไม่ต้องถามฐานข้อมูล
        $cached = $this->cachedPoint((int) $schedule->vehicle_id);
        if ($cached && $cached->id && $cached->created_at
            && $cached->id > (int) $stop->last_location_id
            && $cached->created_at->gt($resumedAfter)) {
            return null;
        }

        $resumed = VehicleLocation::where('vehicle_id', $schedule->vehicle_id)
            ->where('id', '>', (int) $stop->last_location_id)
            ->where('created_at', '>', $resumedAfter)
            ->exists();

        return $resumed ? null : $stop;
    }

    /**
     * สถานะการแชร์ของทุกรอบที่มีรถและกำลังเดินทาง/ออกวันนี้ พร้อมสตาฟที่ต้องโทรตาม
     * — ข้อมูลของหน้าติดตามรถฝั่งแอดมิน และกอง "สิ่งที่รอคุณ"
     *
     * มีชื่อและเบอร์โทรสตาฟ ห้ามส่งออกทาง endpoint สาธารณะ
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function sharingBoard(): Collection
    {
        $today = now(self::TIMEZONE);

        // รอบที่ออกพรุ่งนี้มืด ๆ ก็เปิดแชร์เองตั้งแต่ก่อนเที่ยงคืนได้ — ตัดทิ้งทีหลัง
        // ถ้ายังไม่ถึงเวลา (state = upcoming)
        $schedules = TripSchedule::with(['trip:id,title', 'vehicle', 'activeStaff:id,name,phone'])
            ->whereNotNull('vehicle_id')
            ->where('status', '!=', 'cancelled')
            // คนไม่ถึงขั้นต่ำและไม่ได้ยืนยันออกเดินทาง = รถไม่ได้ออก — ห้ามขึ้นเป็น
            // "รถออกแล้วแต่ไม่มีตำแหน่ง"
            ->goingAhead()
            ->where(fn ($q) => $q
                ->inProgressOn($today)
                ->orWhere(fn ($q2) => $q2->departingOn($today->copy()->addDay())))
            ->orderBy('departure_date')
            ->get()
            ->filter(fn (TripSchedule $s) => $s->vehicle !== null);

        $order = ['missing' => 0, 'stalled' => 1, 'waiting' => 2, 'live' => 3, 'stopped' => 4, 'upcoming' => 5];

        return $schedules
            ->map(function (TripSchedule $s) {
                $status = $this->sharingStatus($s);

                return [
                    'schedule_id' => $s->id,
                    'vehicle_id' => (int) $s->vehicle_id,
                    'vehicle_name' => $s->vehicle->name,
                    'license_plate' => $s->vehicle->license_plate,
                    'trip_title' => $s->trip?->title,
                    'departure_date' => $s->departure_date?->toDateString(),
                    // เวลาจริงที่แอดมินกรอกเท่านั้น — 06:00 ตัวแทนห้ามพิมพ์
                    'departs_time' => $s->departs_at?->format('H:i'),
                    'departs_sort' => $this->departsAtThai($s)?->format('Y-m-d H:i:s'),
                    'staff' => $s->activeStaff
                        ->map(fn ($u) => ['id' => (int) $u->id, 'name' => $u->name, 'phone' => $u->phone])
                        ->values()
                        ->all(),
                ] + $status;
            })
            // ยังไม่ถึงเวลาเปิดแชร์ — ยังไม่มีอะไรต้องดู
            ->reject(fn (array $row) => $row['state'] === 'upcoming')
            ->sortBy(fn (array $row) => sprintf(
                '%d-%d-%s',
                $row['needs_attention'] ? 0 : 1,
                $order[$row['state']] ?? 9,
                $row['departs_sort'] ?? '',
            ))
            ->map(function (array $row) {
                unset($row['departs_sort']);

                return $row;
            })
            ->values();
    }

    /** อยู่ในช่วงที่รถของรอบนี้ควรมีตำแหน่งให้ติดตามไหม */
    public function withinSharingWindow(TripSchedule $schedule, ?Carbon $now = null): bool
    {
        [$start, $end] = $this->sharingWindow($schedule);

        return ($now ?? $this->nowThai())->betweenIncluded($start, $end);
    }

    /**
     * "ตอนนี้" ในกรอบเดียวกับที่ departs_at/departure_date ถูกเก็บ
     *
     * คอลัมน์พวกนี้เก็บตัวเลขนาฬิกาไทยตรง ๆ ในชนิด UTC (ดู SendDepartureSoonRemindersJob)
     * การเทียบกับ now('Asia/Bangkok') ซึ่งเป็น "ขณะเดียวกัน" จะคลาดไป 7 ชั่วโมงเสมอ
     * — รอบที่รถออก 23:30 คืนก่อนหน้าเคยเปิดแชร์ไม่ได้จนถึง 18:30 แทนที่จะเป็น 11:30
     */
    private function nowThai(): Carbon
    {
        return Carbon::parse(now(self::TIMEZONE)->format('Y-m-d H:i:s'));
    }
}
