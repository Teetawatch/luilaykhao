<?php

namespace App\Services;

use App\Models\BookingPassenger;
use App\Models\TripLesson;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\CareNote;
use App\Support\Countries;
use App\Support\Nationalities;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * บรีฟของสตาฟก่อนเดินทาง — รวมเรื่องสำคัญของรอบไว้หน้าเดียว
 *
 * สร้างสดทุกครั้งจาก service เดิม ไม่เก็บลงฐานข้อมูล ตัวเลขจึงตรงกับหน้ารายชื่อ
 * และเมนูงานค้างเสมอ ห้ามนับซ้ำเองที่นี่ (คนละเรื่องกับ TripBriefService ซึ่ง
 * เป็นใบสรุปที่ส่งให้ลูกค้า)
 */
class StaffBriefService
{
    /** เปิดบรีฟได้ก่อนวันเดินทางกี่วัน — เท่ากับช่วงที่นับงานเตรียมของใน StaffTodoService */
    public const OPEN_DAYS_BEFORE = StaffTodoService::WINDOW_DAYS;

    private const TIMEZONE = 'Asia/Bangkok';

    public function __construct(
        private TripRosterService $roster,
        private StaffTodoService $todos,
        private PickupArrivalService $pickups,
        private StaffPermitService $permits,
        private WeatherService $weather,
        private HolidayRushService $holidayRush,
        private ChatBirthdayService $birthdays,
        private ConvoyService $convoys,
        private ChatTranslationService $chatLanguages,
    ) {}

    /** ตั้งแต่ 7 วันก่อนเดินทางจนถึงวันกลับ (วันไทย) */
    public function isOpen(TripSchedule $schedule): bool
    {
        $start = $this->startsOn($schedule);
        if ($schedule->status === 'cancelled' || $start === null) {
            return false;
        }

        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $opens = CarbonImmutable::parse($start)->subDays(self::OPEN_DAYS_BEFORE)->toDateString();
        $closes = ($schedule->return_date ?? $schedule->departure_date)->toDateString();

        return $today >= $opens && $today <= $closes;
    }

    /** @return array<string, mixed> */
    public function build(TripSchedule $schedule, User $viewer): array
    {
        $schedule->loadMissing(['trip', 'pickupPoints']);
        $passengers = $this->travellers($schedule);

        return [
            'schedule_id' => $schedule->id,
            'trip_title' => $schedule->trip?->title,
            'departure_date' => $schedule->departure_date?->toDateString(),
            'return_date' => ($schedule->return_date ?? $schedule->departure_date)?->toDateString(),
            // วันที่ทีมออกเดินทางจริง — รถออกคืนก่อนวันทริปคือวันก่อนหน้า
            'starts_on' => $this->startsOn($schedule),
            // ไม่ได้ตั้งเวลาไว้ต้องเป็น null (effectiveDepartsAt() เติมเที่ยงคืนให้ ห้ามเอามาแสดง)
            'depart_time' => $schedule->departs_at?->format('H:i'),
            'first_pickup_time' => $this->firstMeetingTime($schedule, $passengers),
            'is_flight' => $schedule->isFlight(),
            'generated_at' => now()->toIso8601String(),
            'people' => $passengers->count(),
            'care' => $this->care($passengers),
            'todo' => $this->todo($schedule),
            'weather' => $this->optional('weather', fn () => $this->weather($schedule)),
            'water' => $this->optional('water', fn () => $this->water($schedule, $passengers->count())),
            'permit' => $this->permit($schedule, $viewer),
            'rush_note' => $this->optional('rush_note', function () use ($schedule) {
                $period = $this->holidayRush->forSchedule($schedule);

                return $period ? $this->holidayRush->noteFor($period) : null;
            }),
            'foreign' => $this->foreign($schedule, $passengers),
            'birthdays' => $this->optional('birthdays', fn () => $this->birthdays->forSchedule($schedule)
                ->map(fn (array $row) => ['name' => $row['name'], 'date' => $row['date']])
                ->values()->all()) ?? [],
            'convoy' => $this->optional('convoy', function () use ($schedule) {
                $card = $this->convoys->customerCard($schedule);

                return $card ? ['position' => $card['position'], 'total' => $card['total']] : null;
            }),
            'lessons' => TripLesson::forBrief((int) $schedule->trip_id)->map(fn (TripLesson $lesson) => [
                'id' => $lesson->id,
                'category' => $lesson->category,
                'body' => $lesson->body,
                'is_pinned' => $lesson->is_pinned,
                'confirmed_on' => $lesson->confirmedOn(),
            ])->all(),
        ];
    }

    private function startsOn(TripSchedule $schedule): ?string
    {
        return collect([$schedule->effectiveDepartureDate(), $schedule->departure_date])
            ->filter()
            ->map(fn ($date) => $date->toDateString())
            ->min();
    }

    /** @return Collection<int, BookingPassenger> คนที่ยังไป พร้อมใบจองของแต่ละคน */
    private function travellers(TripSchedule $schedule): Collection
    {
        return BookingPassenger::with('booking')
            ->whereIn('id', $this->roster->travelling($schedule)->pluck('passenger_id'))
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * เวลาแรกที่ต้องไปเจอลูกค้า: จุดรับแรกที่มีคนขึ้นจริง หรือเวลานัดพบที่สนามบิน
     *
     * @param  Collection<int, BookingPassenger>  $passengers
     */
    private function firstMeetingTime(TripSchedule $schedule, Collection $passengers): ?string
    {
        if ($schedule->isFlight()) {
            return $schedule->meetingAt()?->format('H:i');
        }

        $points = $schedule->pickupPoints->keyBy('id');
        $validIds = $points->keys()->map(fn ($id) => (int) $id)->all();

        return $passengers
            // จอยทริปไปเจอกันเองหน้างาน ไม่ได้ขึ้นรถของรอบ
            ->reject(fn (BookingPassenger $p) => (bool) $p->booking->is_join_trip)
            ->map(fn (BookingPassenger $p) => $this->pickups->passengerPointId($p->booking, $p, $validIds))
            ->filter()
            ->unique()
            ->map(fn (int $id) => $points[$id]->pickupAt($schedule))
            ->filter()
            ->sort()
            ->first()
            ?->format('H:i');
    }

    /**
     * จำนวนคนที่ต้องระวังกับข้อความที่ลูกค้ากรอก ไม่มีชื่อ (ดูว่าเป็นใครที่หน้ารายชื่อ)
     *
     * @param  Collection<int, BookingPassenger>  $passengers
     * @return array{total: int, allergies: list<array{text: string, count: int}>, health: list<array{text: string, count: int}>, halal: int}
     */
    private function care(Collection $passengers): array
    {
        return [
            'total' => $passengers->filter(fn (BookingPassenger $p) => CareNote::needsCare($p))->count(),
            'allergies' => $this->grouped($passengers->map(fn (BookingPassenger $p) => $p->allergies)),
            'health' => $this->grouped($passengers->map(fn (BookingPassenger $p) => $p->health_notes)),
            'halal' => $passengers->filter(fn (BookingPassenger $p) => (bool) $p->halal_food)->count(),
        ];
    }

    /**
     * @param  Collection<int, ?string>  $notes
     * @return list<array{text: string, count: int}>
     */
    private function grouped(Collection $notes): array
    {
        return $notes
            ->map(fn (?string $note) => CareNote::clean($note))
            ->filter()
            ->groupBy(fn (string $note) => mb_strtolower($note))
            ->map(fn (Collection $same) => ['text' => $same->first(), 'count' => $same->count()])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /** @return array{outstanding: int, rentals: int, shopping: int, fees: int}|null */
    private function todo(TripSchedule $schedule): ?array
    {
        $todo = $this->todos->forSchedule($schedule);

        return $todo ? collect($todo)->only(['outstanding', 'rentals', 'shopping', 'fees'])->all() : null;
    }

    /** @return array<string, mixed>|null */
    private function weather(TripSchedule $schedule): ?array
    {
        $this->weather->attach($schedule);

        return $schedule->weather_forecast;
    }

    /** @return array{total_bottles: int, sizes_line: ?string, refill_label: ?string}|null */
    private function water(TripSchedule $schedule, int $people): ?array
    {
        $tally = $schedule->waterTally($people);

        return $tally ? collect($tally)->only(['total_bottles', 'sizes_line', 'refill_label'])->all() : null;
    }

    /**
     * ฟอร์มอุทยานที่คนเปิดเองยังไม่เซ็น — แอดมินที่ไม่ได้ไปกับรอบไม่ต้องเซ็น
     *
     * @return array{form_name: string, deadline_label: ?string, overdue: bool}|null
     */
    private function permit(TripSchedule $schedule, User $viewer): ?array
    {
        if (! $schedule->activeStaff()->whereKey($viewer->id)->exists()) {
            return null;
        }

        $status = $this->permits->statusFor($schedule, $viewer);

        return $status && $status['open'] && ! $status['signed']
            ? collect($status)->only(['form_name', 'deadline_label', 'overdue'])->all()
            : null;
    }

    /**
     * @param  Collection<int, BookingPassenger>  $passengers
     * @return array{count: int, nationalities: list<array{code: string, label: string, count: int}>, languages: list<string>}|null
     */
    private function foreign(TripSchedule $schedule, Collection $passengers): ?array
    {
        $codes = $passengers
            ->map(fn (BookingPassenger $p) => strtoupper(trim((string) $p->nationality)))
            ->reject(fn (string $code) => $code === '' || $code === Countries::HOME);

        if ($codes->isEmpty()) {
            return null;
        }

        return [
            'count' => $codes->count(),
            'nationalities' => $codes->countBy()->sortDesc()
                ->map(fn (int $count, string $code) => [
                    'code' => $code,
                    'label' => Nationalities::label($code) ?? $code,
                    'count' => $count,
                ])->values()->all(),
            // ภาษาที่คนในห้องแชทอ่าน ตัดไทยออกเพราะทีมใช้อยู่แล้ว
            'languages' => array_values(array_diff(
                $this->optional('languages', fn () => $this->chatLanguages->roomLanguages($schedule)) ?? [],
                ['th'],
            )),
        ];
    }

    /** ส่วนเสริมที่พังต้องไม่ทำให้สตาฟเปิดบรีฟไม่ได้ — จำนวนคนกับเรื่องต้องระวังไม่ผ่านทางนี้ */
    private function optional(string $part, callable $build): mixed
    {
        try {
            return $build();
        } catch (\Throwable $e) {
            Log::warning('Staff brief part failed', ['part' => $part, 'message' => $e->getMessage()]);

            return null;
        }
    }
}
