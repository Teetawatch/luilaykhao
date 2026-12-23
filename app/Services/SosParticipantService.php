<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\TripSchedule;
use Illuminate\Support\Collection;

/**
 * นิยาม "ใครอยู่ในรอบเดินทางนี้" สำหรับระบบ SOS — ที่เดียว
 *
 * ทั้งฝั่งกด (SosController) และฝั่งรับแจ้งเตือน (BroadcastSosAlert) ต้องใช้
 * รายชื่อชุดเดียวกัน เดิมสองฝั่งนิยามไม่ตรงกันจนเกิดช่องโหว่: เพื่อนร่วมใบจอง
 * (BookingMember) เห็นปุ่ม SOS ในแอปแต่กดแล้วได้ 404 และคนขับซึ่งผูกกับรอบ
 * ผ่าน vehicles.driver_user_id ไม่ใช่ pivot สตาฟ ก็ไม่เคยได้รับสัญญาณเลย
 */
class SosParticipantService
{
    /**
     * ทุกคนที่อยู่ในรอบนี้: ผู้เดินทาง (เจ้าของใบจอง + เพื่อนร่วมใบจอง),
     * สตาฟที่ยังรับผิดชอบรอบ และคนขับของรถที่ผูกกับรอบ
     *
     * @return Collection<int, int>
     */
    public function userIds(TripSchedule $schedule): Collection
    {
        return $this->travelerIds($schedule)
            ->merge($this->staffIds($schedule))
            ->merge(array_filter([$this->driverId($schedule)]))
            ->unique()
            ->values();
    }

    public function includes(TripSchedule $schedule, int $userId): bool
    {
        return $this->userIds($schedule)->contains($userId);
    }

    /**
     * ผู้เดินทางในรอบ — เจ้าของใบจองที่ยืนยันแล้ว บวกเพื่อนร่วมใบจองที่ตอบรับ
     * คำเชิญแล้ว (คนกลุ่มหลังเห็นใบจองในแอปเหมือนกัน จึงต้องกด SOS ได้เหมือนกัน)
     *
     * @return Collection<int, int>
     */
    public function travelerIds(TripSchedule $schedule): Collection
    {
        $bookingIds = Booking::where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            ->pluck('id');

        if ($bookingIds->isEmpty()) {
            return collect();
        }

        $ownerIds = Booking::whereIn('id', $bookingIds)->pluck('user_id');

        $companionIds = BookingMember::whereIn('booking_id', $bookingIds)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->whereNotNull('user_id')
            ->pluck('user_id');

        return $ownerIds->merge($companionIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * สตาฟที่ยังรับผิดชอบรอบนี้อยู่ — ไม่รวมคนที่ถูกปลดหลังรอบจบแล้ว
     *
     * @return Collection<int, int>
     */
    public function staffIds(TripSchedule $schedule): Collection
    {
        return $schedule->activeStaff()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    /**
     * บทบาทในทีมของผู้ใช้คนนี้สำหรับรอบนี้ — 'staff' | 'driver' | null (ไม่ใช่ทีม)
     *
     * ใช้ตัดสินว่าใครกด "รับเรื่อง" เคส SOS ได้: ผู้เดินทางด้วยกันเห็นเคสและช่วย
     * ได้ แต่คำว่า "ทีมงานรับเรื่องแล้ว" ต้องหมายถึงคนที่รับผิดชอบรอบนี้จริง
     */
    public function teamRole(TripSchedule $schedule, int $userId): ?string
    {
        if ($this->staffIds($schedule)->contains($userId)) {
            return 'staff';
        }

        if ($this->driverId($schedule) === $userId) {
            return 'driver';
        }

        // ทีมงานคันอื่นในขบวน — รับเรื่องแทนได้ (บทบาทของเขาในคันตัวเอง)
        if (! $this->convoyResponderIds($schedule)->contains($userId)) {
            return null;
        }

        $vans = app(ConvoyService::class)->vans($schedule);
        $isDriver = $vans->contains(fn (TripSchedule $van) => (int) $van->vehicle?->driver_user_id === $userId);
        $isStaff = $vans->contains(fn (TripSchedule $van) => $van->activeStaff->contains('id', $userId));

        return $isStaff || ! $isDriver ? 'staff' : 'driver';
    }

    /** คนขับของรอบ — ผูกผ่านรถ ไม่ใช่ตาราง schedule_staff_assignments */
    public function driverId(TripSchedule $schedule): ?int
    {
        $schedule->loadMissing('vehicle');

        $id = $schedule->vehicle?->driver_user_id;

        return $id ? (int) $id : null;
    }

    /**
     * ทีมงานของคันอื่นในขบวนเดียวกัน (สตาฟ + คนขับ) — ได้รับ SOS ของคันนี้ เปิดดูเคส
     * และกด "รับเรื่อง" ได้ เพราะคันข้าง ๆ มักอยู่ใกล้กว่าใคร (ขบวนรถเฟส 4)
     * ลูกค้าคันอื่นไม่รวม
     *
     * @return Collection<int, int>
     */
    public function convoyResponderIds(TripSchedule $schedule): Collection
    {
        return app(ConvoyService::class)->otherVansCrewIds($schedule);
    }

    /** เห็น/ช่วยเคสของรอบนี้ได้ = คนในรอบ หรือทีมงานคันอื่นในขบวนเดียวกัน */
    public function canRespond(TripSchedule $schedule, int $userId): bool
    {
        return $this->includes($schedule, $userId)
            || $this->convoyResponderIds($schedule)->contains($userId);
    }

    /**
     * คันอื่นในขบวนของรอบที่ผู้ใช้เป็นสตาฟ/คนขับอยู่ (เฉพาะรอบที่เพิ่งออกไม่นาน)
     * — ให้ "เคส SOS ที่ยังเปิด" ของคันข้าง ๆ ขึ้นในแอปด้วย
     *
     * @return Collection<int, int>
     */
    public function convoyScheduleIdsFor(int $userId): Collection
    {
        $since = now('Asia/Bangkok')->subDays(30)->toDateString();
        $convoys = app(ConvoyService::class);

        return TripSchedule::query()
            ->whereDate('departure_date', '>=', $since)
            ->where(function ($query) use ($userId) {
                $query->whereHas('activeStaff', fn ($q) => $q->where('users.id', $userId))
                    ->orWhereHas('vehicle', fn ($q) => $q->where('driver_user_id', $userId));
            })
            ->get()
            ->flatMap(fn (TripSchedule $schedule) => $convoys->vans($schedule)->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * ทางกลับของ [userIds] — รอบทั้งหมดที่ผู้ใช้คนนี้เกี่ยวข้อง ไม่ว่าจะในฐานะ
     * ผู้เดินทาง เพื่อนร่วมใบจอง สตาฟ หรือคนขับ
     *
     * @return Collection<int, int>
     */
    public function scheduleIdsFor(int $userId): Collection
    {
        $bookingIds = Booking::query()
            ->where('status', 'confirmed')
            ->where(function ($query) use ($userId) {
                $query->where('user_id', $userId)
                    ->orWhereIn('id', BookingMember::query()
                        ->where('user_id', $userId)
                        ->where('status', BookingMember::STATUS_ACTIVE)
                        ->select('booking_id'));
            })
            ->pluck('schedule_id');

        $staffScheduleIds = TripSchedule::query()
            ->whereHas('activeStaff', fn ($query) => $query->where('users.id', $userId))
            ->pluck('id');

        $drivenScheduleIds = TripSchedule::query()
            ->whereHas('vehicle', fn ($query) => $query->where('driver_user_id', $userId))
            ->pluck('id');

        return $bookingIds
            ->merge($staffScheduleIds)
            ->merge($drivenScheduleIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }
}
