<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\PassengerReadiness;
use App\Models\TravelFile;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\ArrivalCards;
use App\Support\Countries;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * เช็กความพร้อมก่อนบินรายคน: พาสปอร์ต วีซ่า ตั๋ว ประกัน บัตรขาเข้า
 *
 * แต่ละเรื่องมีเจ้าของคนเดียว — พาสปอร์ตตัดสินที่ TravelDocumentService, ตั๋วที่
 * TicketingService, ไฟล์ที่ TravelWalletService คลาสนี้แค่รวมคำตอบให้หน้าจอลูกค้า
 * หน้าจอแอดมิน และข้อความเตือน พูดตรงกัน
 *
 * สถานะ: done เสร็จแล้ว · todo ลูกค้าต้องทำ · problem ทีมงานแจ้งว่ามีปัญหา ·
 * waiting รอทีมงาน · later ยังไม่ถึงเวลาทำ · none ไม่ต้องใช้
 */
class TravelReadinessService
{
    public const ITEMS = ['passport', 'visa', 'ticket', 'insurance', 'arrival_card'];

    /** เรื่องที่ลูกค้ากดบอกเองได้ว่าเรียบร้อยแล้ว */
    public const CUSTOMER_ITEMS = ['visa', 'insurance', 'arrival_card'];

    /** สถานะที่ทีมงานตั้งทับได้ */
    public const TEAM_STATUSES = ['done', 'problem', 'none'];

    /** สถานะที่ลูกค้าต้องลงมือทำเอง */
    private const ACTIONABLE = ['todo', 'problem'];

    public function __construct(private TravelDocumentService $documents) {}

    /** รอบนี้ต้องเตรียมเอกสารเดินทางไหม — ต่างประเทศทุกแบบ และบินในประเทศ (มีตั๋ว) */
    public function applies(?TripSchedule $schedule): bool
    {
        return $schedule !== null && ($schedule->isFlight() || (bool) $schedule->trip?->isInternational());
    }

    /**
     * ข้อกำหนดของทริป หลังรวมค่าที่แอดมินตั้งกับทะเบียนประเทศ
     *
     * @return array{visa: string, insurance: string, arrival_card: ?array{name: string, days: int, url: ?string, checked_at: ?string}, visa_url: ?string, notes: ?string}
     */
    public function requirements(TripSchedule $schedule): array
    {
        $trip = $schedule->trip;
        $prep = $trip?->travel_prep ?? [];
        $international = (bool) $trip?->isInternational();
        $card = $international ? ArrivalCards::for($trip->country_code, $schedule->isFlight()) : null;

        $arrivalMode = $prep['arrival_card'] ?? 'auto';
        if (! $international || $arrivalMode === 'none') {
            $card = null;
        } elseif ($card || $arrivalMode === 'needed') {
            $card = [
                'name' => $card['name'] ?? 'Arrival Card',
                'days' => (int) ($prep['arrival_card_days'] ?? $card['days'] ?? 3),
                'url' => ($prep['arrival_card_url'] ?? null) ?: ($card['url'] ?? null),
                'checked_at' => $card['checked_at'] ?? null,
            ];
        }

        return [
            'visa' => $international ? ($prep['visa'] ?? 'auto') : 'none',
            'insurance' => $prep['insurance'] ?? ($international ? 'team' : 'none'),
            'arrival_card' => $card,
            'visa_url' => $prep['visa_url'] ?? null,
            'notes' => $prep['notes'] ?? null,
        ];
    }

    /**
     * รายการของผู้เดินทางหนึ่งคน
     *
     * @param  Collection<int, TravelFile>  $files  ไฟล์ทั้งหมดของรอบ
     * @param  Collection<string, PassengerReadiness>  $answers  คำตอบของคนนี้ คีย์ด้วย item
     * @return list<array<string, mixed>>
     */
    public function itemsFor(Booking $booking, BookingPassenger $passenger, Collection $files, Collection $answers): array
    {
        $schedule = $booking->schedule;
        $trip = $schedule->trip;
        $rules = $this->requirements($schedule);
        $own = $files->filter(fn (TravelFile $file) => $file->booking_passenger_id === null
            || (int) $file->booking_passenger_id === (int) $passenger->id);

        return array_values(array_filter([
            $this->passportItem($booking, $trip, $passenger),
            $this->visaItem($trip, $passenger, $rules, $own, $answers->get('visa')),
            $schedule->isFlight() ? $this->ticketItem($passenger, $own) : null,
            $this->insuranceItem($schedule, $rules, $own, $answers->get('insurance')),
            $this->arrivalCardItem($schedule, $rules, $own, $answers->get('arrival_card')),
        ]));
    }

    private function passportItem(Booking $booking, ?Trip $trip, BookingPassenger $passenger): ?array
    {
        if (! $trip?->needsPassportFor($passenger->travel_document, $passenger->nationality)) {
            return null;
        }

        $minimum = $this->documents->minimumExpiry($booking);
        $expires = $passenger->passport_expires_at;

        [$status, $hint] = match (true) {
            blank($passenger->passport_no) || blank($passenger->name_en) || ! $expires => ['todo', __('ยังไม่ได้กรอกข้อมูลพาสปอร์ต')],
            $minimum !== null && $expires->lt($minimum) => ['problem', __('พาสปอร์ตเหลืออายุไม่ถึง 6 เดือน ต้องต่ออายุก่อนเดินทาง')],
            default => ['done', null],
        };

        return $this->row('passport', __('พาสปอร์ต'), $status, $hint, ['action' => $status === 'done' ? null : 'passport']);
    }

    private function visaItem(?Trip $trip, BookingPassenger $passenger, array $rules, Collection $files, ?PassengerReadiness $answer): ?array
    {
        if ($rules['visa'] === 'none'
            || $trip?->resolveTravelDocument($passenger->travel_document, $passenger->nationality) === Trip::DOC_BORDER_PASS) {
            return null;
        }

        $thai = ($passenger->nationality ?: Countries::HOME) === Countries::HOME;
        $visa = $thai ? Countries::visa($trip?->country_code) : null;
        $needed = $rules['visa'] === 'needed' || in_array($visa['status'] ?? null, [Countries::VISA_ONLINE, Countries::VISA_REQUIRED], true);
        $extra = [
            'url' => $rules['visa_url'],
            'checked_at' => $visa['checked_at'] ?? null,
            'disclaimer' => __(Countries::VISA_DISCLAIMER),
        ];

        if ($this->hasFile($files, 'visa')) {
            return $this->row('visa', __('วีซ่า'), 'done', null, $extra);
        }

        if ($answer) {
            return $this->answered('visa', __('วีซ่า'), $answer, $extra);
        }

        if (! $thai) {
            return $this->row('visa', __('วีซ่า'), 'todo', __('ตรวจกับสถานทูตว่าสัญชาติของคุณต้องใช้วีซ่าไหม แล้วกดว่าเรียบร้อย'), ['can_confirm' => true] + $extra);
        }

        $note = filled($visa['note'] ?? null) ? __($visa['note']) : null;

        return $needed
            ? $this->row('visa', __('วีซ่า'), 'todo', $note ?? __('ทริปนี้ต้องมีวีซ่าก่อนเดินทาง'), ['can_confirm' => true] + $extra)
            : $this->row('visa', __('วีซ่า'), 'none', $note, $extra);
    }

    private function ticketItem(BookingPassenger $passenger, Collection $files): array
    {
        $done = $passenger->isTicketed() || $this->hasFile($files, 'eticket');

        return $this->row('ticket', __('ตั๋วเครื่องบิน'), $done ? 'done' : 'waiting',
            $done ? null : __('ทีมงานกำลังดำเนินการ ออกตั๋วแล้วจะแจ้งให้ทราบ'));
    }

    private function insuranceItem(TripSchedule $schedule, array $rules, Collection $files, ?PassengerReadiness $answer): ?array
    {
        if ($rules['insurance'] === 'none') {
            return null;
        }

        $label = __('ประกันเดินทาง');

        if ($this->hasFile($files, 'insurance') || filled($schedule->travel_info['insurance']['policy_no'] ?? null)) {
            return $this->row('insurance', $label, 'done');
        }

        if ($answer) {
            return $this->answered('insurance', $label, $answer);
        }

        return $rules['insurance'] === 'customer'
            ? $this->row('insurance', $label, 'todo', __('ทริปนี้ต้องซื้อประกันเดินทางเอง'), ['can_confirm' => true])
            : $this->row('insurance', $label, 'waiting', __('ทีมงานทำประกันให้ ได้กรมธรรม์แล้วจะแจ้งให้ทราบ'));
    }

    private function arrivalCardItem(TripSchedule $schedule, array $rules, Collection $files, ?PassengerReadiness $answer): ?array
    {
        $card = $rules['arrival_card'];
        if (! $card) {
            return null;
        }

        $label = __('บัตรขาเข้าออนไลน์');
        $opens = $this->arrivalCardOpensOn($schedule, $card['days']);
        $extra = [
            'name' => $card['name'],
            'url' => $card['url'],
            'checked_at' => $card['checked_at'],
            'opens_on' => $opens?->toDateString(),
        ];

        if ($this->hasFile($files, 'arrival_card')) {
            return $this->row('arrival_card', $label, 'done', null, $extra);
        }

        if ($answer) {
            return $this->answered('arrival_card', $label, $answer, $extra);
        }

        if ($opens && now('Asia/Bangkok')->toDateString() < $opens->toDateString()) {
            return $this->row('arrival_card', $label, 'later',
                __('กรอก :name ได้ตั้งแต่ :days วันก่อนถึง', ['name' => $card['name'], 'days' => $card['days']]), $extra);
        }

        return $this->row('arrival_card', $label, 'todo',
            __('กรอก :name ให้เสร็จก่อนขึ้นเครื่อง ไม่มีค่าใช้จ่าย', ['name' => $card['name']]), ['can_confirm' => true] + $extra);
    }

    /** วันแรกที่กรอกบัตรขาเข้าได้ (วันไทย) — นับจากวันที่ถึง ถ้ารู้เวลาไฟลต์ ไม่งั้นใช้วันออก */
    public function arrivalCardOpensOn(TripSchedule $schedule, int $days): ?Carbon
    {
        $legs = $schedule->flightLegs()['outbound'];
        $last = $legs === [] ? null : end($legs);
        $arrives = filled($last['effective_arrive_at'] ?? null)
            ? Carbon::parse($last['effective_arrive_at'])
            : $schedule->departure_date?->copy();

        return $arrives?->startOfDay()->subDays($days);
    }

    private function answered(string $item, string $label, PassengerReadiness $answer, array $extra = []): array
    {
        return $this->row($item, $label, $answer->status, $answer->note, [
            'by_team' => $answer->by_team,
            // ที่ทีมงานตั้งไว้ ลูกค้าแก้เองไม่ได้ ยกเว้นตอนทีมงานบอกว่ามีปัญหาแล้วแก้เสร็จ
            'can_confirm' => ! $answer->by_team || $answer->status === 'problem',
        ] + $extra);
    }

    private function row(string $item, string $label, string $status, ?string $hint = null, array $extra = []): array
    {
        return [
            'item' => $item,
            'label' => $label,
            'status' => $status,
            'hint' => $hint,
            'action' => null,
            'can_confirm' => false,
            'by_team' => false,
            'name' => null,
            'url' => null,
            'opens_on' => null,
            'checked_at' => null,
            'disclaimer' => null,
            ...$extra,
        ];
    }

    private function hasFile(Collection $files, string $kind): bool
    {
        return $files->contains(fn (TravelFile $file) => $file->kind === $kind);
    }

    /** @param  list<array<string, mixed>>  $items */
    public function isReady(array $items): bool
    {
        return collect($items)->every(fn (array $item) => in_array($item['status'], ['done', 'none'], true));
    }

    /**
     * เรื่องที่ลูกค้าต้องลงมือเอง
     *
     * @param  list<array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    public function actionable(array $items): Collection
    {
        return collect($items)->whereIn('status', self::ACTIONABLE)->values();
    }

    /**
     * คำตอบทั้งหมดของกลุ่มผู้เดินทาง: passenger_id → item → แถว
     *
     * @param  iterable<int>  $passengerIds
     * @return Collection<int, Collection<string, PassengerReadiness>>
     */
    public function answers(TripSchedule $schedule, iterable $passengerIds): Collection
    {
        return PassengerReadiness::where('schedule_id', $schedule->id)
            ->whereIn('booking_passenger_id', collect($passengerIds))
            ->get()
            ->groupBy('booking_passenger_id')
            ->map(fn (Collection $rows) => $rows->keyBy('item'));
    }

    /**
     * ลูกค้าบอกว่าเรื่องนี้เรียบร้อยแล้ว หรือกดผิดแล้วถอนคำตอบ
     *
     * @throws \Exception
     */
    public function confirm(Booking $booking, BookingPassenger $passenger, string $item, bool $done, User $user): void
    {
        $files = TravelFile::where('schedule_id', $booking->schedule_id)->get();
        $answers = $this->answers($booking->schedule, [$passenger->id])->get($passenger->id, collect());
        $current = collect($this->itemsFor($booking, $passenger, $files, $answers))->firstWhere('item', $item);

        if (! $current || ! in_array($item, self::CUSTOMER_ITEMS, true) || ! $current['can_confirm']) {
            throw new \Exception('รายการนี้ทีมงานเป็นคนอัปเดต');
        }

        if (! $done) {
            PassengerReadiness::where('booking_passenger_id', $passenger->id)
                ->where('schedule_id', $booking->schedule_id)
                ->where('item', $item)
                ->where('by_team', false)
                ->delete();

            return;
        }

        $this->write($booking->schedule_id, $passenger->id, $item, 'done', null, false, $user);
    }

    /** ทีมงานตั้งสถานะให้ — status null = ล้างกลับไปคิดเอง */
    public function setByTeam(TripSchedule $schedule, BookingPassenger $passenger, string $item, ?string $status, ?string $note, User $actor): void
    {
        if ($status === null) {
            PassengerReadiness::where('booking_passenger_id', $passenger->id)
                ->where('schedule_id', $schedule->id)
                ->where('item', $item)
                ->delete();

            return;
        }

        $this->write($schedule->id, $passenger->id, $item, $status, $note, true, $actor);
    }

    private function write(int $scheduleId, int $passengerId, string $item, string $status, ?string $note, bool $byTeam, User $user): void
    {
        PassengerReadiness::updateOrCreate(
            ['booking_passenger_id' => $passengerId, 'schedule_id' => $scheduleId, 'item' => $item],
            ['status' => $status, 'note' => $note, 'by_team' => $byTeam, 'updated_by' => $user->id],
        );
    }

    public function purgePassenger(int $passengerId): void
    {
        PassengerReadiness::where('booking_passenger_id', $passengerId)->delete();
    }

    public function purgeBooking(Booking $booking): void
    {
        PassengerReadiness::whereIn('booking_passenger_id', $booking->passengers()->pluck('id'))->delete();
    }
}
