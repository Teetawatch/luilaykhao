<?php

namespace App\Services;

use App\Models\SchedulePickupPoint;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Support\PickupWaitPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * บังคับให้สตาฟกด "รถถึงแล้ว" — ถ้าไม่กด นาฬิการอ 15 นาที (PickupWaitPolicy),
 * push เตือนก่อนรถออก และปุ่ม "ออกรถ" ไม่ทำงานเลย
 *
 * ระบบเป็นคนถามว่า "รถถึงจุดนี้แล้วหรือยัง" ที่จุดถัดไปที่ยังมีคนรอ:
 *  - near: GPS ของรถ (มือถือสตาฟที่แชร์ตำแหน่ง) อยู่ใกล้จุดนี้ไม่เกิน NEAR_METERS
 *  - time: ไม่มี GPS สด (หรือจุดไม่มีพิกัด) และเลยเวลานัดของจุดนี้แล้ว
 * มี GPS สดแต่รถยังอยู่ไกล = ยังไม่ถาม (รู้อยู่แล้วว่ายังไม่ถึง ไม่ต้องกวน)
 *
 * แอปสตาฟเด้งหน้าต่างที่ปิดเองไม่ได้จาก arrival_prompt ในรายชื่อ/จุดรับ
 * ส่วน push (sendPrompts) ไว้ปลุกสตาฟที่ไม่ได้เปิดหน้ารายชื่อค้างไว้
 */
class PickupArrivalPromptService
{
    /** รถอยู่ใกล้จุดเท่านี้ = น่าจะถึงแล้ว (การ์ดลูกค้าใช้ 200 ม. — เผื่อลานจอดกว้าง) */
    public const NEAR_METERS = 250;

    /** GPS ที่เก่ากว่านี้ไม่เชื่อว่ารถอยู่ตรงนั้น */
    public const GPS_FRESH_MINUTES = 5;

    /** ถามได้ตั้งแต่ก่อนเวลานัดเท่านี้ (รถมาก่อนเวลาเมื่อ GPS บอกว่าใกล้แล้ว) */
    public const EARLY_MINUTES = 60;

    /** เลยเวลานัดเกินเท่านี้ไม่ถามแล้ว — รอบที่ลืมกดทั้งวันไม่ต้องเด้งตอนเย็น */
    public const LATE_MINUTES = 180;

    /** push ซ้ำได้กี่ครั้งต่อจุด และห่างกันกี่นาที */
    public const MAX_PUSHES = 3;

    public const PUSH_GAP_MINUTES = 10;

    public function __construct(
        private PickupArrivalService $arrivals,
        private PickupWaitService $waits,
        private VehicleLocationService $locations,
        private SosParticipantService $participants,
    ) {}

    /**
     * จุดที่ควรถามสตาฟตอนนี้ — null = ไม่ต้องถาม
     *
     * @param  array<int, int>|null  $waiting  pointId => คนที่ยังรอ (ส่งมาถ้าคำนวณไว้แล้ว)
     * @return array{point_id: int, label: string, reason: string, pickup_time: ?string, waiting: int}|null
     */
    public function promptFor(TripSchedule $schedule, ?array $waiting = null): ?array
    {
        if ($schedule->status === 'cancelled' || $schedule->isFlight()) {
            return null;
        }

        $waiting ??= $this->arrivals->waitingCounts($schedule);
        $now = now();

        $candidates = $schedule->pickupPoints
            ->sortBy('sort_order')
            ->filter(fn (SchedulePickupPoint $point) => ($waiting[(int) $point->id] ?? 0) > 0
                && $point->departed_at === null
                && $point->completed_at === null
                && $this->arrivals->freshArrivalOf($point, (int) $schedule->id) === null)
            ->map(function (SchedulePickupPoint $point) use ($schedule, $now) {
                $pickup = $this->waits->pickupInstant($schedule, $point);

                return [
                    'point' => $point,
                    'pickup' => $pickup,
                    // ช่วงที่ถามได้: ตั้งแต่ 1 ชม. ก่อนนัดถึง 3 ชม. หลังนัด
                    'in_window' => $pickup
                        ? $now->gte($pickup->copy()->subMinutes(self::EARLY_MINUTES))
                            && $now->lte($pickup->copy()->addMinutes(self::LATE_MINUTES))
                        : $this->isTravelDay($schedule),
                    'due' => $pickup !== null && $now->gte($pickup),
                ];
            })
            ->filter(fn (array $c) => $c['in_window'])
            ->values();

        if ($candidates->isEmpty()) {
            return null;
        }

        $gps = $schedule->vehicle_id
            ? $this->locations->latestPoint((int) $schedule->vehicle_id, $now->copy()->subMinutes(self::GPS_FRESH_MINUTES))
            : null;

        if ($gps) {
            // รถจอดใกล้จุดไหน ถามจุดนั้นก่อน — ลำดับจริงหน้างานอาจไม่ตรงกับในระบบ
            foreach ($candidates as $c) {
                $point = $c['point'];
                if ($point->latitude === null || $point->longitude === null) {
                    continue;
                }
                $meters = GoogleDistanceService::haversineMeters(
                    (float) $gps->latitude,
                    (float) $gps->longitude,
                    (float) $point->latitude,
                    (float) $point->longitude,
                );
                if ($meters <= self::NEAR_METERS) {
                    return $this->present($c, 'near', $waiting);
                }
            }
        }

        // ไม่มี GPS สด — ถามตามเวลานัด จุดแรกที่ถึงเวลาแล้ว
        // มี GPS สดแต่ไกลทุกจุด = รถยังไม่ถึง ยกเว้นจุดที่ไม่มีพิกัดให้เทียบ
        foreach ($candidates as $c) {
            $point = $c['point'];
            $hasCoords = $point->latitude !== null && $point->longitude !== null;
            if ($c['due'] && (! $gps || ! $hasCoords)) {
                return $this->present($c, 'time', $waiting);
            }
        }

        return null;
    }

    /**
     * push ถามสตาฟของทุกรอบที่ถึงเวลา — เรียกทุกนาทีจาก pickups:last-call
     * ต่อจุดได้ไม่เกิน MAX_PUSHES ครั้ง ห่างกัน PUSH_GAP_MINUTES นาที จนกว่าจะกด
     */
    public function sendPrompts(): int
    {
        $sent = 0;
        $today = now('Asia/Bangkok')->toDateString();

        $schedules = TripSchedule::query()
            // whereDate — SQLite เก็บวันที่พร้อมเวลา whereBetween กับวันล้วนจะหลุดวันนี้
            ->whereDate('departure_date', '>=', now('Asia/Bangkok')->subDay()->toDateString())
            ->whereDate('departure_date', '<=', $today)
            ->where('status', '!=', 'cancelled')
            ->whereHas('pickupPoints', fn ($q) => $q->whereNull('departed_at')->whereNull('completed_at'))
            ->with(['trip', 'pickupPoints'])
            ->get();

        foreach ($schedules as $schedule) {
            $prompt = $this->promptFor($schedule);
            if (! $prompt) {
                continue;
            }

            $key = "pickup_arrival_prompt:{$prompt['point_id']}:{$today}";
            $log = Cache::get($key, ['count' => 0, 'last' => 0]);
            if ($log['count'] >= self::MAX_PUSHES
                || ($log['last'] > 0 && now()->timestamp - $log['last'] < self::PUSH_GAP_MINUTES * 60)) {
                continue;
            }
            Cache::put($key, ['count' => $log['count'] + 1, 'last' => now()->timestamp], now()->addDay());

            $title = $prompt['reason'] === 'near'
                ? 'รถถึง'.$prompt['label'].'แล้วใช่ไหม?'
                : 'ถึงเวลานัดที่'.$prompt['label'].'แล้ว รถถึงหรือยัง?';
            $body = 'กด "รถถึงแล้ว" ในแอปเพื่อแจ้งลูกค้าที่รออยู่ '.$prompt['waiting'].' คน'
                .(PickupWaitPolicy::appliesTo($schedule)
                    ? ' และเริ่มนับเวลารอ '.PickupWaitPolicy::minutes().' นาที'
                    : '');

            foreach ($this->participants->staffIds($schedule) as $userId) {
                SmartNotification::send($userId, 'staff_pickup_arrival', $title, $body, [
                    'schedule_id' => $schedule->id,
                    'pickup_point_id' => $prompt['point_id'],
                    'trip_title' => $schedule->trip?->title,
                    'route' => 'staff_manifest',
                ]);
                $sent++;
            }
        }

        return $sent;
    }

    /** วันเดินทางของรอบ (เวลาไทย) — ใช้กับจุดที่ไม่ได้ตั้งเวลานัด */
    private function isTravelDay(TripSchedule $schedule): bool
    {
        return $schedule->effectiveDepartureDate()?->toDateString() === now('Asia/Bangkok')->toDateString();
    }

    /**
     * @param  array{point: SchedulePickupPoint, pickup: ?Carbon}  $candidate
     * @param  array<int, int>  $waiting
     */
    private function present(array $candidate, string $reason, array $waiting): array
    {
        $point = $candidate['point'];

        return [
            'point_id' => (int) $point->id,
            'label' => $this->arrivals->label($point),
            'reason' => $reason,
            'pickup_time' => $candidate['pickup'] ? PickupWaitService::clock($candidate['pickup']) : null,
            'waiting' => $waiting[(int) $point->id] ?? 0,
        ];
    }
}
