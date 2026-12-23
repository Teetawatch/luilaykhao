<?php

namespace App\Services\Wallet;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\SchedulePickupPoint;
use App\Models\User;
use App\Services\CheckInPassService;
use App\Support\AppLocale;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\App;

/**
 * สร้างเนื้อหาบัตร Wallet จากบัตรขึ้นรถที่ผู้ใช้คนนี้ "เห็นได้อยู่แล้ว" เท่านั้น
 *
 * สิทธิ์ทั้งหมดมาจาก CheckInPassService — เจ้าของได้ทุกใบ + QR กลุ่ม, เพื่อนที่ผูกชื่อ
 * ได้ของตัวเองใบเดียว — ห้ามอ่าน qr_code ของผู้เดินทางทางอื่น (เป็น $hidden)
 */
class WalletPassFactory
{
    /** สถานะใบจองที่ยังมีบัตรขึ้นรถให้เก็บ */
    public const STATUSES = ['confirmed'];

    public function __construct(private readonly CheckInPassService $passes) {}

    /**
     * @param  int|null  $passengerId  null = QR ของทั้งกลุ่ม
     * @return WalletPassData|null null = คนนี้ไม่มีบัตรใบนั้น
     */
    public function make(Booking $booking, User $user, ?int $passengerId, string $locale): ?WalletPassData
    {
        if (! in_array($booking->status, self::STATUSES, true)) {
            return null;
        }

        $booking->loadMissing(['passengers', 'pickupPoint', 'schedule.trip']);
        $schedule = $booking->schedule;

        if (! $schedule || ! $schedule->trip) {
            return null;
        }

        $visible = $this->passes->passesFor($booking, $user);

        if (! $visible) {
            return null;
        }

        $passenger = null;

        if ($passengerId === null) {
            $code = $visible['group']['code'] ?? null;
            $count = (int) ($visible['group']['passenger_count'] ?? 0);
        } else {
            $pass = collect($visible['passes'])
                ->first(fn (array $p) => (int) $p['passenger_id'] === $passengerId && ! $p['not_going']);
            $code = $pass['code'] ?? null;
            $passenger = $pass ? $booking->passengers->firstWhere('id', $passengerId) : null;
            $count = 1;
        }

        if (! filled($code) || ($passengerId !== null && ! $passenger)) {
            return null;
        }

        $previous = App::getLocale();
        App::setLocale(AppLocale::normalise($locale) ?? 'th');

        try {
            return $this->build($booking, $passenger, (string) $code, $count);
        } finally {
            App::setLocale($previous);
        }
    }

    private function build(Booking $booking, ?BookingPassenger $passenger, string $code, int $count): WalletPassData
    {
        $schedule = $booking->schedule;
        $point = $this->pointFor($booking, $passenger);
        $pin = $passenger?->ownPickupPin() ?? ($point ? null : $booking->pickupPin());

        // เวลารถมารับของจุดนี้ ไม่มีก็ใช้เวลาออกรถของรอบ — ไม่ได้ตั้งทั้งคู่ = ไม่บอกเวลา
        $wallClock = $point?->pickupAt($schedule) ?? ($schedule->departs_at ? $schedule->departs_at->copy() : null);
        $relevantAt = $wallClock ? $this->bangkok($wallClock) : null;

        $day = $wallClock ?? $schedule->departure_date;
        $lastDay = $schedule->return_date ?? $schedule->departure_date;
        $expiresAt = CarbonImmutable::parse(($lastDay ?? now())->format('Y-m-d'), 'Asia/Bangkok')->addDay()->endOfDay();

        $place = $point?->pickup_location ?: ($pin['label'] ?? null);
        $lat = $point ? ($point->meeting_latitude ?? $point->latitude) : ($pin['lat'] ?? null);
        $lng = $point ? ($point->meeting_longitude ?? $point->longitude) : ($pin['lng'] ?? null);

        $holder = $passenger
            ? $passenger->displayName()
            : __('ทั้งกลุ่ม :count คน', ['count' => $count]);

        return new WalletPassData(
            serial: $this->serial($booking, $passenger, $code, $day, $place),
            code: $code,
            bookingRef: (string) $booking->booking_ref,
            tripTitle: (string) $schedule->trip->tr('title', $schedule->trip->title),
            holder: $holder,
            dateLabel: AppLocale::fullDate($day),
            pickupTime: $wallClock ? $wallClock->format('H:i').(AppLocale::isForeign() ? '' : ' น.') : null,
            pickupPlace: filled($place) ? (string) $place : null,
            latitude: $lat !== null ? (float) $lat : null,
            longitude: $lng !== null ? (float) $lng : null,
            relevantAt: $relevantAt,
            expiresAt: $expiresAt,
            locale: App::getLocale(),
            labels: [
                'description' => __('บัตรขึ้นรถ'),
                'trip' => __('ชื่อทริป'),
                'holder' => $passenger ? __('ผู้เดินทาง') : __('บัตรของทั้งกลุ่ม'),
                'date' => __('วันเดินทาง'),
                'time' => __('เวลารถมารับ'),
                'pickup' => __('จุดรับ'),
                'ref' => __('รหัสการจอง'),
                'hint' => __('ยื่น QR นี้ให้สตาฟสแกนตอนขึ้นรถ'),
                'nearby' => __('ใกล้จุดรับแล้ว เปิดบัตรขึ้นรถไว้ได้เลย'),
            ],
        );
    }

    /** จุดรับของที่นั่งนี้ — คนที่เลือกจุดของตัวเองชนะจุดของใบจอง */
    private function pointFor(Booking $booking, ?BookingPassenger $passenger): ?SchedulePickupPoint
    {
        if ($passenger?->pickup_point_id) {
            return $passenger->pickupPoint;
        }

        if ($passenger?->ownPickupPin()) {
            return null;
        }

        return $booking->pickupPoint;
    }

    /** departs_at / pickupAt เก็บนาฬิกาไทยในกรอบ UTC — อ่านตัวเลขแล้วตีความเป็นเวลาไทย */
    private function bangkok(CarbonInterface $wallClock): CarbonImmutable
    {
        return CarbonImmutable::parse($wallClock->format('Y-m-d H:i:s'), 'Asia/Bangkok');
    }

    private function serial(Booking $booking, ?BookingPassenger $passenger, string $code, ?CarbonInterface $day, ?string $place): string
    {
        $who = $passenger ? 'p'.$passenger->id : 'group';
        $hash = substr(hash('sha256', implode('|', [$code, $day?->format('Y-m-d H:i'), $place, $passenger?->displayName()])), 0, 10);

        return "llk-{$booking->id}-{$who}-{$hash}";
    }
}
