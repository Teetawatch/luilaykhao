<?php

namespace App\Mail;

use App\Models\StaffApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * ผลใบสมัครสตาฟฟรีแลนซ์ถึงผู้สมัคร — ผ่าน / ขอข้อมูลเพิ่ม / ไม่ผ่าน
 * (คนที่สมัครผ่านเว็บและไม่มีแอปรู้ผลจากฉบับนี้)
 */
class StaffApplicationDecisionMail extends QueuedMail
{
    use Queueable, SerializesModels;

    public function __construct(
        public StaffApplication $application,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->application->status) {
            StaffApplication::STATUS_APPROVED => __('ใบสมัครสตาฟของคุณผ่านแล้ว - Luilaykhao'),
            StaffApplication::STATUS_NEEDS_INFO => __('ทีมงานขอข้อมูลเพิ่มสำหรับใบสมัครสตาฟ - Luilaykhao'),
            default => __('ผลการสมัครสตาฟ - Luilaykhao'),
        });
    }

    public function content(): Content
    {
        $locale = $this->locale ?? app()->getLocale();
        $prefix = in_array($locale, ['en', 'zh'], true) ? '/'.$locale : '';

        return new Content(
            view: 'emails.staff-application-decision',
            with: [
                'status' => $this->application->status,
                'pageUrl' => rtrim((string) config('app.frontend_url', config('app.url')), '/').$prefix.'/join-team',
            ],
        );
    }
}
