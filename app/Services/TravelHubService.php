<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\FlightUpdate;
use App\Models\User;

/**
 * หน้า "เอกสารและเที่ยวบิน" ของใบจองหนึ่งใบ — ก้อนเดียวที่แอปเก็บไว้เปิดตอนไม่มีเน็ต
 * (เที่ยวบิน เช็กอิน ไฟล์ ตั๋ว ความพร้อมรายคน การ์ดช่วยเหลือ และข้อมูลตอนถึงแล้ว)
 */
class TravelHubService
{
    public function __construct(
        private TravelReadinessService $readiness,
        private TravelWalletService $wallet,
        private TravelHelpService $help,
        private OnlineCheckInService $checkIn,
        private ArrivalModeService $arrival,
    ) {}

    /** ใบจองนี้มีหน้าเอกสารและเที่ยวบินให้เปิดไหม */
    public function available(Booking $booking): bool
    {
        return in_array($booking->status, ['confirmed', 'completed'], true)
            && $this->readiness->applies($booking->schedule);
    }

    /** @return array<string, mixed> */
    public function payload(Booking $booking, User $user): array
    {
        $booking->loadMissing(['schedule.trip', 'passengers']);
        $schedule = $booking->schedule;
        $trip = $schedule->trip;
        $visible = $this->wallet->visiblePassengers($booking, $user);
        $files = $this->wallet->filesFor($booking, $user);
        $answers = $this->readiness->answers($schedule, $visible->pluck('id'));
        $mine = (int) $booking->user_id === (int) $user->id
            ? null
            : $booking->activeMembershipOf((int) $user->id)?->passenger_id;

        return [
            'booking_ref' => $booking->booking_ref,
            'schedule_id' => $schedule->id,
            'trip_title' => $trip?->tr('title'),
            'departure_date' => $schedule->departure_date?->toDateString(),
            'return_date' => $schedule->return_date?->toDateString(),
            'is_flight' => $schedule->isFlight(),
            'is_international' => (bool) $trip?->isInternational(),
            'flight_plan' => $schedule->isFlight() ? $schedule->flightPlan() : null,
            'updates' => FlightUpdate::where('schedule_id', $schedule->id)
                ->where('notified', true)->latest('id')->limit(10)->get()
                ->map(fn (FlightUpdate $update) => [
                    'id' => $update->id,
                    'leg_id' => $update->leg_id,
                    ...app(FlightStatusService::class)->pushText($schedule, $update),
                    'created_at' => $update->created_at?->toIso8601String(),
                ]),
            'round_files' => $files->whereNull('booking_passenger_id')
                ->map(fn ($file) => $this->wallet->present($file))->values(),
            'passengers' => $visible->map(function (BookingPassenger $passenger) use ($booking, $files, $answers, $mine) {
                $items = $this->readiness->itemsFor($booking, $passenger, $files, $answers->get($passenger->id, collect()));

                return [
                    'id' => $passenger->id,
                    'name' => $passenger->name,
                    'name_en' => $passenger->name_en,
                    'is_mine' => $mine !== null && (int) $mine === (int) $passenger->id,
                    'not_going' => $passenger->isNotGoing(),
                    'ticket' => $passenger->isTicketed() ? [
                        'ticketed_at' => $passenger->ticketed_at?->toIso8601String(),
                        'pnr' => $passenger->ticket_pnr,
                        'ticket_no' => $passenger->ticket_no,
                    ] : null,
                    'readiness' => $items,
                    'ready' => $this->readiness->isReady($items),
                    'files' => $files->where('booking_passenger_id', $passenger->id)
                        ->map(fn ($file) => $this->wallet->present($file))->values(),
                ];
            })->values(),
            // เพื่อนที่ยังไม่บอกว่าเป็นใครในใบจอง เห็นได้แค่ของทั้งรอบ
            'needs_identity' => $visible->isEmpty(),
            'notes' => $this->readiness->requirements($schedule)['notes'],
            'help' => $this->help->payload($schedule),
            'online_checkin' => $this->checkIn->payload($schedule, $visible, $answers),
            'arrival' => $this->arrival->payload($schedule),
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
