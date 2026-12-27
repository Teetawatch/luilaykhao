<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** ยอดที่ต้องชำระให้ครบก่อนขึ้นรถ — รวมทุกก้อนที่ถึงกำหนด ไม่ใช่แค่งวดถัดไป */
class BoardingPaymentDueMail extends QueuedMail
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{kind: string, amount: float, installment_no: ?int}>  $items
     */
    public function __construct(
        public Booking $booking,
        public float $due,
        public array $items,
        public ?int $daysLeft = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('กรุณาชำระให้ครบก่อนขึ้นรถ #:ref - Luilaykhao', ['ref' => $this->booking->booking_ref]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.boarding-payment-due');
    }
}
