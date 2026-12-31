<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingSeat;
use App\Models\SchedulePickupPoint;
use App\Support\AppLocale;
use App\Support\TransitLines;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * ช่องของการ์ดวันเดินทางแบบใหม่ (iOS) — เวลาตัวใหญ่ ตัวนับถอยหลัง ขั้น ที่นั่ง จุดรับ
 * และปุ่ม QR [TripActivityService] เป็นคนเลือกว่าช่วงไหนใส่ช่องไหน คลาสนี้แค่ประกอบ
 * ชิ้นส่วนในภาษาของ request ปัจจุบัน
 *
 * ห้ามส่งประโยคเดียวกันสองช่อง: APNs รับได้ 4KB และไทยหนึ่งตัวกิน 6 ไบต์ ช่องที่
 * เหมือน headline/detail จึงปล่อยเป็น null แล้วการ์ดถอยไปใช้สองช่องนั้นเอง
 */
class TripActivityCard
{
    /** ทุกช่องของการ์ดใหม่ — ทุกทางออกของ state ต้องเริ่มจากชุดนี้ ไม่งั้นค่าเก่าค้าง */
    public const EMPTY = [
        'caption' => null,
        'title' => null,
        'note' => null,
        'place' => null,
        'countdown_to' => null,
        'step_labels' => null,
        'step_total' => null,
        'step_index' => null,
        'seat_label' => null,
        'pass_label' => null,
        'minute_unit' => null,
        'short_text' => null,
    ];

    /** ชื่อขั้นต่อชุด — สี่ขั้นคือมากสุดที่ชื่อยังอ่านออกบนการ์ดกว้าง 360pt */
    private const STEPS = [
        'pickup' => ['เตรียมตัว', 'รถกำลังมา', 'รถถึง', 'ขึ้นรถ'],
        'trip' => ['ขึ้นรถ', 'ระหว่างทริป', 'ขากลับ', 'ถึงจุดส่ง'],
        'flight' => ['เตรียมตัว', 'เจอทีมงาน', 'ขึ้นเครื่อง', 'ออกเดินทาง'],
        'flight_home' => ['เตรียมตัว', 'ขึ้นเครื่อง', 'ระหว่างบิน', 'ถึงแล้ว'],
    ];

    /** ขีดไม่มีชื่อเกินจำนวนนี้แคบจนนับไม่ได้ — กลับไปใช้แถบเรียบ */
    private const MAX_SEGMENTS = 10;

    /** ที่นั่งมากกว่านี้บอกเป็นจำนวน */
    private const MAX_SEATS_LISTED = 3;

    private const TIMEZONE = 'Asia/Bangkok';

    /** "20:00 น." / "20:00" — เวลาเป็นตัวเลขนาฬิกาไทยอยู่แล้ว ไม่แปลงโซน */
    public function clock(Carbon $wallClock): string
    {
        return $wallClock->format('H:i').(AppLocale::isForeign() ? '' : ' น.');
    }

    /** @return array{step_labels: list<string>, step_total: int, step_index: int} */
    public function steps(string $set, int $index): array
    {
        $labels = array_map(fn (string $label) => __($label), self::STEPS[$set]);

        return ['step_labels' => $labels, 'step_total' => count($labels), 'step_index' => $index];
    }

    /**
     * ขีดไม่มีชื่อ — จุดในกำหนดการ หรือวันของทริป
     *
     * @return array{step_labels: null, step_total: int|null, step_index: int|null}
     */
    public function segments(int $total, int $index): array
    {
        $fits = $total > 0 && $total <= self::MAX_SEGMENTS;

        return [
            'step_labels' => null,
            'step_total' => $fits ? $total : null,
            'step_index' => $fits ? max(0, min($index, $total - 1)) : null,
        ];
    }

    /**
     * ที่นั่งของคนที่ถือเครื่อง — ที่นั่งไม่มี FK ไปหาผู้โดยสาร จึงจับคู่ด้วยชื่อ
     * และใช้ลำดับเฉพาะเมื่อไม่มีที่นั่งไหนมีชื่อเลย จับไม่ได้ (หรือจับได้ไม่ครบคน)
     * ให้ซ่อน: บอกที่นั่งผิดแย่กว่าไม่บอก
     *
     * fallback: false — เพื่อนที่ยังไม่ได้เลือกชื่อตัวเองต้องไม่เห็นที่นั่งทั้งใบ
     */
    public function seatLabel(Booking $booking, ?int $userId): ?string
    {
        $seats = $booking->seats->sortBy('id')->values();
        if ($booking->is_join_trip || $seats->isEmpty()) {
            return null;
        }

        $mine = TripActivityViewer::seatsOf($booking, $userId, fallback: false)
            ->reject(fn (BookingPassenger $p) => $p->isNotGoing())
            ->pluck('id');

        $ids = $booking->passengers->isEmpty()
            ? $seats->pluck('seat_id')
            : $this->seatsByPassenger($booking->passengers->sortBy('id')->values(), $seats)
                ->only($mine->all())
                ->values();

        return match (true) {
            $ids->isEmpty(), $ids->count() < $mine->count() => null,
            $ids->count() > self::MAX_SEATS_LISTED => AppLocale::choice(':count ที่นั่ง', $ids->count()),
            default => AppLocale::choice('ที่นั่ง :seats', $ids->count(), ['seats' => $ids->implode(', ')]),
        };
    }

    /**
     * @param  Collection<int, BookingPassenger>  $passengers
     * @param  Collection<int, BookingSeat>  $seats
     * @return Collection<int, string> passenger id → เลขที่นั่ง
     */
    private function seatsByPassenger(Collection $passengers, Collection $seats): Collection
    {
        $name = fn (?string $value) => preg_replace('/\s+/u', ' ', trim((string) $value));

        if ($seats->every(fn (BookingSeat $s) => $name($s->passenger_name) === '')) {
            return $seats->count() === $passengers->count()
                ? $passengers->pluck('id')->combine($seats->pluck('seat_id'))
                : collect();
        }

        $free = $seats->all();
        $found = collect();

        foreach ($passengers as $passenger) {
            foreach ($free as $key => $seat) {
                if ($name($seat->passenger_name) !== '' && $name($seat->passenger_name) === $name($passenger->name)) {
                    $found->put($passenger->id, $seat->seat_id);
                    unset($free[$key]);

                    break;
                }
            }
        }

        // เหลือคนเดียวกับที่นั่งเดียว = ที่นั่งของคนนั้นแน่นอน — เพื่อนที่ถูกจองให้ด้วย
        // ชื่อเล่นแล้วมากรอกชื่อจริงเองทีหลัง ชื่อบนที่นั่งไม่ได้เปลี่ยนตาม
        $left = $passengers->reject(fn (BookingPassenger $p) => $found->has($p->id));
        if ($passengers->count() === $seats->count() && $left->count() === 1) {
            $found->put($left->first()->id, reset($free)->seat_id);
        }

        return $found;
    }

    /** บรรทัดใต้จุดรับ — จุดสังเกต (ไม่มีก็สถานีรถไฟฟ้า) ตามด้วยรถที่ต้องมองหา */
    public function placeNote(?SchedulePickupPoint $point, ?string $vehicleLabel): ?string
    {
        $spot = trim((string) $point?->tr('meeting_spot')) ?: $this->station($point);

        return implode(' · ', array_filter([$spot, $vehicleLabel])) ?: null;
    }

    /** "BTS หมอชิต ทางออก 1" — ประกอบเองเพราะ TransitLines::summary() เป็นไทยเสมอ */
    private function station(?SchedulePickupPoint $point): ?string
    {
        $first = $point ? (TransitLines::presentList($point->tr('transit'))[0] ?? null) : null;
        if ($first === null) {
            return null;
        }

        $exit = $first['exit'] !== null ? ' '.__('ทางออก :exit', ['exit' => $first['exit']]) : '';

        return $first['system'].' '.$first['station'].$exit;
    }

    /**
     * เวลาจริงที่การ์ดนับถอยหลังไปหา — รับเป็นตัวเลขนาฬิกาไทยในคอลัมน์ UTC
     * (ดู TripActivityService::nowThai) เครื่องนับเองทุกวินาทีจึงต้องได้ instant ที่ถูก
     */
    public function countdownTo(?Carbon $wallClock): ?string
    {
        if ($wallClock === null) {
            return null;
        }

        $instant = Carbon::parse($wallClock->format('Y-m-d H:i:s'), self::TIMEZONE)->utc();

        return $instant->isFuture() ? $instant->toIso8601String() : null;
    }

    /** ปุ่มเปิด QR — เฉพาะใบที่ยืนยันแล้วและคนนี้ยังรอขึ้นรถอยู่จริง */
    public function passLabel(Booking $booking, TripActivityViewer $viewer, bool $flight = false): ?string
    {
        if ($booking->status !== 'confirmed' || $viewer->boarded || $viewer->missed) {
            return null;
        }

        return $flight ? __('QR เช็คอิน') : __('QR ขึ้นรถ');
    }
}
