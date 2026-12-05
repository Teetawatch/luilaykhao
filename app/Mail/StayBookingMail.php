<?php

namespace App\Mail;

use App\Models\StayBooking;
use App\Services\StayPresenter;
use App\Support\AppLocale;
use App\Support\StayPolicySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * อีเมลใบจองที่พัก — ส่งถึงอีเมลผู้เข้าพักและอีเมลบัญชี (ดู MailService::sendStayBookingEmail)
 *
 * confirmed  ใบยืนยันการเข้าพักฉบับเต็ม: ที่อยู่ เจ้าของ วันเวลา ห้อง ยอดรายคืน นโยบายยกเลิกเป็นวันที่
 * cancelled  ยกเลิกแล้ว + ยอดเงินคืนและขั้นต่อไป
 * refunded   โอนเงินคืนแล้ว
 */
class StayBookingMail extends QueuedMail
{
    use Queueable, SerializesModels;

    public const KINDS = ['confirmed', 'cancelled', 'refunded'];

    public function __construct(
        public StayBooking $booking,
        public string $kind = 'confirmed',
    ) {}

    public function envelope(): Envelope
    {
        $ref = $this->booking->ref;

        return new Envelope(subject: match ($this->kind) {
            'cancelled' => __('ยกเลิกการจองที่พัก #:ref - Luilaykhao', ['ref' => $ref]),
            'refunded' => __('โอนเงินคืนค่าที่พักแล้ว #:ref - Luilaykhao', ['ref' => $ref]),
            default => __('ยืนยันการจองที่พัก #:ref - Luilaykhao', ['ref' => $ref]),
        });
    }

    public function content(): Content
    {
        $b = $this->booking->loadMissing(['stay', 'roomType']);
        $stay = $b->stay;
        $checkIn = CarbonImmutable::parse($b->check_in->toDateString());
        $checkOut = CarbonImmutable::parse($b->check_out->toDateString());

        $nightly = collect($b->nightly_prices ?? [])->map(fn ($price, $night) => [
            'label' => AppLocale::shortDate(CarbonImmutable::parse((string) $night)),
            'amount' => (float) $price * max(1, (int) $b->units),
        ])->values()->all();

        $schedule = in_array($b->status, [StayBooking::STATUS_CONFIRMED, StayBooking::STATUS_AWAITING_PAYMENT, StayBooking::STATUS_PAYMENT_REVIEW], true)
            ? StayPolicySchedule::for($b->cancellation_policy, $checkIn)
            : null;

        return new Content(
            view: 'emails.stay-booking',
            with: [
                'b' => $b,
                'stay' => $stay,
                'kind' => $this->kind,
                'stayName' => $stay?->tr('name') ?? '',
                'communityName' => $stay?->tr('community_name'),
                'province' => $stay?->tr('province'),
                'houseRules' => $stay?->tr('house_rules'),
                'roomName' => $b->roomType ? $b->roomType->tr('name', $b->room_name) : $b->room_name,
                'checkInLabel' => AppLocale::fullDate($checkIn),
                'checkOutLabel' => AppLocale::fullDate($checkOut),
                'nightly' => $nightly,
                'experiences' => collect($b->experiences ?? [])->all(),
                'paidLabel' => $b->paid_at ? AppLocale::shortDateTime($b->paid_at->copy()->setTimezone('Asia/Bangkok')) : null,
                'paymentMethod' => self::methodLabel($b->payment_method),
                'policy' => StayPresenter::policy($b->cancellation_policy),
                'schedule' => $schedule,
                'refund' => StayPresenter::refund($b),
                'contact' => $stay ? StayPresenter::contact($stay, in_array($b->status, [StayBooking::STATUS_CONFIRMED, StayBooking::STATUS_COMPLETED], true)) : null,
                'mapUrl' => $stay?->map_url ?: ($stay?->latitude && $stay?->longitude
                    ? 'https://www.google.com/maps/search/?api=1&query='.$stay->latitude.','.$stay->longitude
                    : null),
                'bookingUrl' => $b->webUrl(),
            ],
        );
    }

    private static function methodLabel(?string $method): ?string
    {
        if (! $method) {
            return null;
        }

        return str_starts_with($method, 'beam')
            ? __('ชำระผ่านระบบออนไลน์ (Beam)')
            : __('โอนผ่านพร้อมเพย์/บัญชีธนาคาร');
    }
}
