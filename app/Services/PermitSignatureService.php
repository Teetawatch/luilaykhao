<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\PermitForm;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\PermitFormFields;
use App\Support\ThaiAddress;
use App\Support\ThaiDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ลายเซ็นบนแบบฟอร์มอุทยาน
 *
 * อุทยานให้แนบแบบฟอร์มที่เซ็นแล้วตอนลงทะเบียนออนไลน์ล่วงหน้า ผู้เดินทางจึงต้อง
 * เซ็นก่อนวันลงทะเบียน (`permit_forms.sign_due_days` วันก่อนเดินทาง) เซ็นได้จาก
 * แอป เว็บ และลิงก์ของเพื่อน (/f/) — ทุกช่องทางมาจบที่ sign() ที่เดียว
 *
 * ใครเซ็นให้ใครได้ (ตามกติกาเดียวกับ "ไปครบไหม"): คนจองเซ็นได้ทุกคนในใบจอง
 * (พ่อแม่เซ็นแทนลูก, คนจองที่กรอกให้ทั้งกลุ่ม) เพื่อนที่ผูกชื่อแล้วเซ็นได้เฉพาะ
 * ตัวเอง ลิงก์ของเพื่อนเซ็นได้เฉพาะเจ้าของลิงก์
 *
 * ลูกค้าต้องเห็นแบบฟอร์มเต็มก่อนเซ็นเสมอ (มีข้อสละสิทธิ์ฟ้องร้อง) และเก็บเวลา IP
 * ช่องทาง และบัญชีที่เซ็นไว้เป็นหลักฐาน ภาพลายเซ็นลบทิ้งหลังจบทริป ดู
 * PurgePermitSignaturesJob
 */
class PermitSignatureService
{
    public const DISK = PermitFormService::DISK;

    /**
     * สีหมึกของลายเซ็น — น้ำเงินปากกาลูกลื่น ให้แบบฟอร์มที่ยื่นอุทยานดูเหมือนเซ็นด้วยปากกา
     * จริง (และแยกออกจากตัวพิมพ์สีดำ) ช่องเซ็นทุกช่องทางวาดสีนี้ (#1A3FA8) และเซิร์ฟเวอร์ย้อม
     * ซ้ำตอนเก็บ แอปเวอร์ชันเก่าที่ยังส่งสีดำมาก็ได้สีเดียวกัน
     */
    public const INK_RGB = [26, 63, 168];

    /** ภาพลายเซ็นใหญ่สุดที่รับ (ไบต์ของ PNG หลังถอด base64) */
    public const MAX_BYTES = 600 * 1024;

    public const CHANNEL_APP = 'app';

    public const CHANNEL_WEB = 'web';

    public const CHANNEL_FRIEND_LINK = 'friend_link';

    public function formFor(Booking $booking): ?PermitForm
    {
        $booking->loadMissing('schedule.trip.permitForm');

        return $booking->schedule?->trip?->permitForm;
    }

    /** ทริปนี้ให้ลูกค้าเซ็นไหม — มีแบบฟอร์มและวางช่องลายเซ็นไว้ */
    public function formNeedingSignature(Booking $booking): ?PermitForm
    {
        $form = $this->formFor($booking);

        return $form?->requiresSignature() ? $form : null;
    }

    /**
     * วันสุดท้ายที่ใบนี้ควรเซ็น — กำหนดของรอบ แต่ใบที่จองเข้ามาหลังพ้นกำหนดได้เวลาถึง
     * พรุ่งนี้ (Booking::paperworkDueDate) null = รอบยังไม่มีวันเดินทาง
     */
    public function deadline(Booking $booking, PermitForm $form): ?CarbonInterface
    {
        $round = $this->roundDeadline($booking->schedule, $form);

        return $round ? $booking->paperworkDueDate($round) : null;
    }

    /**
     * คำขอในข้อความเตือนทุกช่องทาง (push แชท สตาฟ ข้อความส่งทางไลน์) — "ทันที" เสมอ
     * ไม่บอกวันที่ (เจ้าของต้องการให้ลงมือตอนเห็นข้อความ ไม่ใช่รอใกล้กำหนด) วันกำหนด
     * ยังใช้เลือกวันเตือนอัตโนมัติ และแสดงในหน้าเซ็น/หน้าแอดมิน
     */
    public const SIGN_REQUEST = 'กรุณาเซ็นทันที';

    public function roundDeadline(?TripSchedule $schedule, PermitForm $form): ?CarbonInterface
    {
        $departure = $schedule?->departure_date;

        if (! $departure) {
            return null;
        }

        return Carbon::parse($departure->toDateString(), 'Asia/Bangkok')->subDays($form->signDueDays());
    }

    /**
     * ยังเซ็นได้ไหม — ใบจองที่ยังไม่ยกเลิก จนถึงวันเดินทาง (เลยกำหนดแล้วก็ยังเซ็นได้
     * ทีมงานอาจยังลงทะเบียนให้ทัน แค่ขึ้นเตือนว่าเลยกำหนด)
     */
    public function isOpen(Booking $booking): bool
    {
        $departure = $booking->schedule?->departure_date;

        return in_array($booking->status, ['confirmed', 'pending'], true)
            && $departure !== null
            && $departure->toDateString() >= now('Asia/Bangkok')->toDateString();
    }

    /**
     * ผู้เดินทางที่ผู้ใช้คนนี้เซ็นให้ได้ในใบจองนี้
     *
     * @return Collection<int, BookingPassenger>
     */
    public function signablePassengers(Booking $booking, User $user): Collection
    {
        $passengers = $booking->passengers()->whereNull('not_going_at')->orderBy('id')->get();

        if ((int) $booking->user_id === (int) $user->id) {
            return $passengers;
        }

        $mine = BookingMember::where('booking_id', $booking->id)
            ->where('user_id', $user->id)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->value('passenger_id');

        return $passengers->where('id', (int) $mine)->values();
    }

    /** สถานะการเซ็นของใบจอง ตามสิทธิ์ของผู้ดู — ใช้ในแอปและเว็บ */
    public function summary(Booking $booking, User $user): ?array
    {
        $form = $this->formNeedingSignature($booking);

        if (! $form) {
            return null;
        }

        $passengers = $this->signablePassengers($booking, $user);
        $deadline = $this->deadline($booking, $form);
        $isOwner = (int) $booking->user_id === (int) $user->id;

        return [
            'form' => ['id' => $form->id, 'name' => $form->name],
            'open' => $this->isOpen($booking),
            'deadline' => $deadline?->toDateString(),
            'deadline_label' => $deadline ? ThaiDate::full($deadline) : null,
            'overdue' => $deadline !== null && $deadline->toDateString() < now('Asia/Bangkok')->toDateString(),
            'viewer_role' => $isOwner ? 'owner' : 'member',
            'signed_count' => $passengers->filter(fn (BookingPassenger $p) => $p->hasCompletedPermitForm($form))->count(),
            'total' => $passengers->count(),
            'passengers' => $passengers->map(fn (BookingPassenger $p) => [
                'id' => $p->id,
                'name' => $p->displayName(),
                'signed' => $p->hasCompletedPermitForm($form),
                'signed_at' => $p->hasCompletedPermitForm($form) ? $p->permit_signed_at?->toISOString() : null,
                // คนจองส่งลิงก์ให้เพื่อนเซ็นเองได้ — ลิงก์ของเพื่อนไม่มีข้อมูลส่วนตัวเต็ม
                'sign_url' => $isOwner ? url('/f/'.$p->ensurePassToken().'/permit') : null,
            ])->values()->all(),
        ];
    }

    /**
     * บันทึกลายเซ็น
     *
     * @param  string  $dataUrl  PNG แบบ data URL (`data:image/png;base64,...`) จากแผ่นเซ็นของทุกช่องทาง
     * @param  array{channel: string, ip?: string|null, user_agent?: string|null, user_id?: int|null}  $meta
     * @param  array<string, mixed>  $extra  ข้อมูลที่ฟอร์มถามตอนเซ็น (ภูมิลำเนา โทรศัพท์บ้าน คำถามที่ตั้งเอง) ดู askSpec()
     *
     * @throws \Exception ข้อความภาษาไทยสำหรับแสดงลูกค้า
     */
    public function sign(BookingPassenger $passenger, PermitForm $form, string $dataUrl, array $meta, array $extra = []): BookingPassenger
    {
        $booking = $passenger->booking;

        if (! $this->isOpen($booking)) {
            throw new \Exception('ใบจองนี้เซ็นแบบฟอร์มไม่ได้แล้ว');
        }

        if ($passenger->not_going_at !== null) {
            throw new \Exception('คนนี้แจ้งว่าไม่ไปแล้ว ไม่ต้องเซ็นแบบฟอร์ม');
        }

        // ตรวจข้อมูลก่อนแตะลายเซ็น — กรอกไม่ครบต้องไม่เหลือลายเซ็นค้างอยู่ครึ่ง ๆ
        $extra = $this->validateExtra($form, $extra);

        $path = $this->storeImage($dataUrl, (string) $passenger->id);

        $passenger->forceFill([
            'permit_signature_path' => $path,
            'permit_signed_at' => now(),
            'permit_signed_form_id' => $form->id,
            'permit_sign_meta' => [
                'channel' => $meta['channel'],
                'ip' => $meta['ip'] ?? null,
                'user_agent' => Str::limit((string) ($meta['user_agent'] ?? ''), 255, ''),
                'user_id' => $meta['user_id'] ?? null,
            ],
            'permit_extra' => $extra === [] ? null : $extra,
        ])->save();

        // คนสุดท้ายของรอบเซ็นแล้ว — ห้องที่เคยถูกทวงได้ยินว่าครบแล้ว
        if ($booking->schedule && $this->roundUnsigned($booking->schedule, $form)->isEmpty()) {
            app(ChatRoomEventService::class)->permitAllSigned($booking->schedule, $form);
        }

        return $passenger;
    }

    /**
     * ตรวจ ตัดขอบ ย้อมหมึก แล้วเก็บภาพลายเซ็น — ทั้งลูกทริปและสตาฟใช้ทางนี้
     *
     * @return string path บนดิสก์ส่วนตัว
     *
     * @throws \Exception
     */
    public function storeImage(string $dataUrl, string $prefix): string
    {
        $png = $this->trim($this->decode($dataUrl));

        $path = 'permit-signatures/'.$prefix.'-'.Str::random(16).'.png';
        Storage::disk(self::DISK)->put($path, $png);

        return $path;
    }

    /**
     * ข้อมูลที่ต้องถามตอนเซ็นสำหรับฟอร์มนี้ — ว่าง = ฟอร์มไม่ได้วางช่องที่อยู่หรือคำถามไว้
     *
     * @return list<array{key: string, label: string, allow_none: bool, max_length: int, custom: bool, hint: string}>
     */
    public function askSpec(PermitForm $form): array
    {
        return PermitFormFields::askSpec($form->fields ?? []);
    }

    /**
     * ตรวจข้อมูลที่ถาม — ทุกช่องบังคับ (อุทยานไม่รับช่องว่าง) ช่องที่หลายคนไม่มีจริง
     * (หมู่ ซอย ถนน โทรศัพท์บ้าน และคำถามที่แอดมินเปิดให้) ตอบ "-" ได้ ตำบล/อำเภอ/จังหวัด
     * ต้องเป็นชุดที่มีจริง
     *
     * @return array<string, string> เฉพาะช่องที่ฟอร์มถาม + รหัสไปรษณีย์ที่หาให้
     *
     * @throws \Exception
     */
    public function validateExtra(PermitForm $form, array $input): array
    {
        $clean = [];

        foreach (PermitFormFields::askSpec($form->fields ?? []) as $item) {
            ['key' => $key, 'label' => $label, 'allow_none' => $allowNone] = $item;
            $value = trim(preg_replace('/\s+/u', ' ', (string) ($input[$key] ?? '')));
            // คำถามที่ตั้งเองพิมพ์ได้ทุกแบบ ("ทำงานที่ไหน") — ยกทั้งคำถามมาบอก ไม่ต่อท้าย "กรุณากรอก"
            $missing = $item['custom'] ? "กรุณาตอบ \"{$label}\"" : "กรุณากรอก{$label}";

            if ($value === '' || ($value === '-' && ! $allowNone)) {
                throw new \Exception($missing.($allowNone ? ' (ถ้าไม่มี ติ๊ก "ไม่มี")' : ''));
            }

            if (mb_strlen($value) > $item['max_length']) {
                throw new \Exception($item['custom'] ? "คำตอบของ \"{$label}\" ยาวเกินไป" : "{$label}ยาวเกินไป");
            }

            if ($key === 'home_phone' && $value !== '-' && ! preg_match('/^[0-9+\-\s()#]{6,20}$/', $value)) {
                throw new \Exception('โทรศัพท์บ้านไม่ถูกต้อง (ถ้าไม่มี ติ๊ก "ไม่มี")');
            }

            $clean[$key] = $value;
        }

        if (array_key_exists('province', $clean)) {
            $zip = ThaiAddress::zipFor($clean['sub_district'], $clean['district'], $clean['province']);

            if ($zip === null) {
                throw new \Exception('ไม่พบแขวง/ตำบล เขต/อำเภอ และจังหวัดชุดนี้ กรุณาเลือกจากรายการ');
            }

            $clean['zip'] = $zip;
        }

        return $clean;
    }

    /**
     * แจ้งคนจองครั้งแรกว่าทริปนี้ต้องเซ็นแบบฟอร์ม — ทันทีที่ยืนยันการจอง ไม่ต้องรอ
     * ช่วงเตือนใกล้กำหนด (คนที่จองล่วงหน้าเป็นเดือนจะได้ไม่มารู้ตอนใกล้วันลงทะเบียน)
     *
     * ครั้งเดียวต่อใบจอง (`permit_requested_at`) รอบที่ยังมีคนไม่ครบขั้นต่ำยังไม่แจ้ง
     * — ขอให้เซ็นตอนนี้เท่ากับบอกว่ารอบออกแน่แล้ว RemindPermitSignaturesJob มาแจ้ง
     * ให้เองเมื่อรอบครบหรือทีมงานยืนยันออกเดินทาง
     *
     * @return bool ส่งแล้วหรือไม่
     */
    public function sendFirstRequest(Booking $booking): bool
    {
        $booking->loadMissing(['schedule.trip.permitForm', 'passengers']);
        $schedule = $booking->schedule;
        $form = $this->formNeedingSignature($booking);

        if (! $form
            || $booking->status !== 'confirmed'
            || ! $booking->user_id
            || $booking->permit_requested_at !== null
            || ($booking->force_majeure_at !== null && $booking->force_majeure_resolved_at === null)
            || ! $schedule
            || $schedule->status === 'cancelled'
            || $schedule->holdsTravelMessages()
            || ! $this->isOpen($booking)) {
            return false;
        }

        $unsigned = $booking->passengers
            ->whereNull('not_going_at')
            ->reject(fn (BookingPassenger $p) => $p->hasCompletedPermitForm($form));

        if ($unsigned->isEmpty()) {
            return false;
        }

        // บันทึกก่อนส่ง — งานถูกลองซ้ำได้ อย่าให้คนจองได้ข้อความซ้ำ และนับเป็นการเตือน
        // ของวันนี้ด้วย ใบที่จองเข้ามาในช่วงเตือนจะได้ไม่ได้สองข้อความในวันเดียว
        $booking->ensureBriefToken();
        $booking->forceFill([
            'permit_requested_at' => now(),
            'permit_reminded_at' => now(),
        ])->saveQuietly();

        $total = $booking->passengers->whereNull('not_going_at')->count();

        SmartNotification::send(
            $booking->user_id,
            'permit_sign_reminder',
            'ทริปนี้ต้องเซ็นแบบฟอร์มอุทยาน',
            ($schedule->trip?->title ?? 'ทริปของคุณ').' — อุทยานให้ผู้เดินทางทุกคนเซ็นแบบฟอร์มก่อนลงทะเบียน'
                .' '.self::SIGN_REQUEST
                .' ข้อมูลกรอกไว้ให้แล้ว แค่อ่านและเซ็น'
                .($total > 1 ? ' (ส่งลิงก์ให้เพื่อนเซ็นเองได้)' : ''),
            [
                'booking_ref' => $booking->booking_ref,
                'route' => 'permit_form',
                'web_url' => $booking->briefUrl().'#permit',
            ],
        );

        return true;
    }

    /**
     * เตือนคนที่ยังไม่เซ็น — คนจอง (สรุปทั้งใบ) + เพื่อนที่ผูกชื่อในแอปและยังไม่เซ็นของตัวเอง
     *
     * @param  bool  $manual  แอดมินกด "ส่งแจ้งเตือนอีกครั้ง" — ไม่นับเป็นโควตาเตือนอัตโนมัติ
     * @return bool ส่งแล้วหรือไม่ (ทุกคนเซ็นครบแล้ว = ไม่ส่ง)
     */
    public function sendReminder(Booking $booking, PermitForm $form, bool $manual = false): bool
    {
        $booking->loadMissing(['schedule.trip', 'passengers']);
        $going = $booking->passengers->whereNull('not_going_at');
        $unsigned = $going->reject(fn (BookingPassenger $p) => $p->hasCompletedPermitForm($form));

        if ($unsigned->isEmpty() || ! $booking->user_id) {
            return false;
        }

        // บันทึกก่อนส่ง — งานถูกลองซ้ำได้ อย่าให้คนเดียวกันได้ข้อความสองรอบในวันเดียว
        $booking->ensureBriefToken();
        $booking->forceFill([
            'permit_reminded_at' => now(),
            'permit_reminder_count' => $booking->permit_reminder_count + ($manual ? 0 : 1),
        ])->saveQuietly();

        $trip = $booking->schedule?->trip?->title ?? 'ทริปของคุณ';
        $data = [
            'booking_ref' => $booking->booking_ref,
            'route' => 'permit_form',
            'web_url' => $booking->briefUrl().'#permit',
        ];

        $total = $going->count();
        $signed = $total - $unsigned->count();
        // ใบของตัวเอง — บอกชื่อเลยว่าใครยังค้าง ไม่ต้องเปิดแอปไปไล่ดูเอง
        $waiting = $unsigned->map(fn (BookingPassenger $p) => $p->displayName())->implode(', ');

        SmartNotification::send(
            $booking->user_id,
            'permit_sign_reminder',
            $total > 1 ? "เซ็นแบบฟอร์มอุทยานแล้ว {$signed}/{$total} คน" : 'อย่าลืมเซ็นแบบฟอร์มอุทยาน',
            $total > 1
                ? "ยังไม่ได้เซ็น: {$waiting} — {$trip} ต้องแนบแบบฟอร์มที่เซ็นแล้วตอนลงทะเบียนกับอุทยาน ".self::SIGN_REQUEST.' ให้แต่ละคนเซ็นเอง หรือส่งลิงก์ให้เพื่อนได้'
                : "{$trip} ต้องแนบแบบฟอร์มที่เซ็นแล้วตอนลงทะเบียนกับอุทยาน ".self::SIGN_REQUEST.' — ใช้เวลาไม่ถึงนาที',
            $data,
        );

        BookingMember::where('booking_id', $booking->id)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->whereIn('passenger_id', $unsigned->pluck('id'))
            ->where('user_id', '!=', $booking->user_id)
            ->pluck('user_id')
            ->unique()
            ->each(fn ($userId) => SmartNotification::send(
                $userId,
                'permit_sign_reminder',
                'อย่าลืมเซ็นแบบฟอร์มอุทยาน',
                "{$trip} ต้องแนบแบบฟอร์มที่เซ็นแล้วตอนลงทะเบียนกับอุทยาน ".self::SIGN_REQUEST,
                $data,
            ));

        return true;
    }

    /**
     * ผู้เดินทางของรอบที่ยังเซ็นไม่เสร็จ — ใบจองที่ยืนยันแล้ว ไม่นับคนที่แจ้งไม่ไป
     * (สตาฟไม่อยู่ในนี้: ห้องแชทเป็นของลูกทริป สตาฟเตือนแยก ดู StaffPermitService)
     *
     * @return Collection<int, BookingPassenger>
     */
    public function roundUnsigned(TripSchedule $schedule, PermitForm $form): Collection
    {
        return $this->roundPassengers($schedule)
            ->reject(fn (BookingPassenger $p) => $p->hasCompletedPermitForm($form))
            ->values();
    }

    /**
     * โพสต์สรุปในห้องแชทของรอบว่าใครยังไม่เซ็น — วันละครั้ง ทั้งเตือนอัตโนมัติและปุ่มแอดมิน
     * ใช้คีย์เดียวกัน รอบที่ยังไม่ยืนยันออกเดินทางไม่โพสต์ (ขอให้เซ็น = บอกว่ารอบออกแน่)
     */
    public function postRoundReminder(TripSchedule $schedule, PermitForm $form): bool
    {
        if ($schedule->holdsTravelMessages()) {
            return false;
        }

        $people = $this->roundPassengers($schedule);
        $unsigned = $people->reject(fn (BookingPassenger $p) => $p->hasCompletedPermitForm($form));

        if ($unsigned->isEmpty()) {
            return false;
        }

        return app(ChatRoomEventService::class)->permitUnsigned(
            $schedule,
            $form,
            $unsigned->map(fn (BookingPassenger $p) => self::chatName($p))->values()->all(),
            $people->count() - $unsigned->count(),
            $people->count(),
        );
    }

    /**
     * ปุ่มแอดมิน "เตือนทั้งรอบ" — สรุปในห้องแชท + push ถึงคนจองทุกใบที่ยังมีคนไม่เซ็น
     * (และเพื่อนที่ผูกชื่อไว้) ใบที่ได้เตือนไปแล้ววันนี้ข้าม ไม่กินโควตาเตือนอัตโนมัติ
     *
     * @return array{chat_posted: bool, bookings_reminded: int, already_today: int, unsigned_count: int}
     */
    public function remindRound(TripSchedule $schedule, PermitForm $form): array
    {
        $chat = $this->postRoundReminder($schedule, $form);
        $reminded = 0;
        $skipped = 0;

        Booking::query()
            ->where('schedule_id', $schedule->id)
            ->where('status', 'confirmed')
            ->whereNotNull('user_id')
            ->with(['schedule.trip', 'passengers'])
            ->get()
            ->each(function (Booking $booking) use ($form, &$reminded, &$skipped) {
                if (! $this->remindedToday($booking)) {
                    $reminded += $this->sendReminder($booking, $form, manual: true) ? 1 : 0;

                    return;
                }

                $pending = $booking->passengers->whereNull('not_going_at')
                    ->contains(fn (BookingPassenger $p) => ! $p->hasCompletedPermitForm($form));
                $skipped += $pending ? 1 : 0;
            });

        return [
            'chat_posted' => $chat,
            'bookings_reminded' => $reminded,
            'already_today' => $skipped,
            'unsigned_count' => $this->roundUnsigned($schedule, $form)->count(),
        ];
    }

    /** @return Collection<int, BookingPassenger> */
    private function roundPassengers(TripSchedule $schedule): Collection
    {
        return BookingPassenger::query()
            ->whereNull('not_going_at')
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $schedule->id)->where('status', 'confirmed'))
            ->orderBy('booking_id')
            ->orderBy('id')
            ->get();
    }

    /** ชื่อในห้องแชทกลุ่ม — ชื่อเล่น ไม่มีก็ชื่อต้น ไม่เอานามสกุลขึ้นห้อง */
    private static function chatName(BookingPassenger $passenger): string
    {
        $nickname = trim((string) $passenger->nickname);

        if ($nickname !== '') {
            return $nickname;
        }

        return $passenger->nameParts()[0] ?: 'ผู้เดินทาง';
    }

    /** เตือนไปแล้ววันนี้ (เวลาไทย) หรือยัง — ปุ่มแอดมินกดได้วันละครั้งต่อใบ */
    public function remindedToday(Booking $booking): bool
    {
        return $booking->permit_reminded_at !== null
            && $booking->permit_reminded_at->copy()->timezone('Asia/Bangkok')->isSameDay(now('Asia/Bangkok'));
    }

    /** ลิงก์เซ็นของคนหนึ่ง (/f/…/permit) — ปิดข้อมูลส่วนตัวบางส่วน ส่งต่อในไลน์ได้ */
    public function signUrl(BookingPassenger $passenger): string
    {
        return url('/f/'.$passenger->ensurePassToken().'/permit');
    }

    /** ข้อความพร้อมส่งทางไลน์ ให้ทีมงานก๊อปไปส่งลูกค้า */
    public function shareText(BookingPassenger $passenger, Booking $booking, PermitForm $form): string
    {
        $trip = $booking->schedule?->trip?->title ?? 'ทริป';

        return 'คุณ'.$passenger->displayName().' กรุณาอ่านและเซ็นแบบฟอร์มอุทยาน ('.$trip.') ทันที'
            .' ที่ลิงก์นี้ครับ ข้อมูลกรอกไว้ให้แล้ว แค่อ่านและเซ็นบนมือถือ ไม่ต้องสมัครสมาชิก '
            .$this->signUrl($passenger);
    }

    /** สถานะทั้งใบสำหรับแอดมิน — ทุกคนที่ยังไป พร้อมลิงก์และข้อความส่งต่อของคนที่ยังไม่เซ็น */
    public function adminSummary(Booking $booking): ?array
    {
        $form = $this->formNeedingSignature($booking);

        if (! $form) {
            return null;
        }

        $passengers = $booking->passengers()->whereNull('not_going_at')->orderBy('id')->get();
        // ทีมงานเห็นกำหนดจริงของรอบ (วันที่ต้องลงทะเบียนกับอุทยาน) ไม่ใช่เวลาที่ผ่อนให้ใบจองช้า
        $deadline = $this->roundDeadline($booking->schedule, $form);

        return [
            'form' => ['id' => $form->id, 'name' => $form->name],
            'open' => $this->isOpen($booking),
            'deadline_label' => $deadline ? ThaiDate::full($deadline) : null,
            'overdue' => $deadline !== null && $deadline->toDateString() < now('Asia/Bangkok')->toDateString(),
            'reminded_today' => $this->remindedToday($booking),
            'signed_count' => $passengers->filter(fn (BookingPassenger $p) => $p->hasCompletedPermitForm($form))->count(),
            'total' => $passengers->count(),
            'passengers' => $passengers->map(function (BookingPassenger $p) use ($form, $booking) {
                $signed = $p->hasCompletedPermitForm($form);

                return [
                    'id' => $p->id,
                    'name' => $p->displayName(),
                    'signed' => $signed,
                    'signed_at' => $signed ? $p->permit_signed_at?->toISOString() : null,
                    'channel' => $signed ? ($p->permit_sign_meta['channel'] ?? null) : null,
                    'url' => $signed ? null : $this->signUrl($p),
                    'share_text' => $signed ? null : $this->shareText($p, $booking, $form),
                ];
            })->values()->all(),
        ];
    }

    /** ล้างลายเซ็น (แอดมิน: คนเซ็นผิดคน / ข้อมูลเปลี่ยน ต้องเซ็นใหม่) */
    public function clear(BookingPassenger $passenger): void
    {
        $passenger->forceFill([
            'permit_signature_path' => null,
            'permit_signed_at' => null,
            'permit_signed_form_id' => null,
            'permit_sign_meta' => null,
            'permit_extra' => null,
        ])->save();
    }

    public static function deleteFile(?string $path): void
    {
        if (filled($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * ถอด data URL และตรวจว่าเป็นภาพ PNG จริง ขนาดพอเหมาะ และมีเส้นอยู่จริง
     *
     * @throws \Exception
     */
    private function decode(string $dataUrl): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=\s]+)$#', trim($dataUrl), $m)) {
            throw new \Exception('ไม่พบลายเซ็น ลองเซ็นใหม่อีกครั้ง');
        }

        $png = base64_decode(preg_replace('/\s+/', '', $m[1]), true);

        if ($png === false || strlen($png) > self::MAX_BYTES || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw new \Exception('ไฟล์ลายเซ็นไม่ถูกต้อง ลองเซ็นใหม่อีกครั้ง');
        }

        $size = @getimagesizefromstring($png);
        if (! $size || $size[0] < 20 || $size[1] < 10 || $size[0] > 3000 || $size[1] > 3000) {
            throw new \Exception('ไฟล์ลายเซ็นไม่ถูกต้อง ลองเซ็นใหม่อีกครั้ง');
        }

        return $png;
    }

    /**
     * ตัดขอบโปร่งใสรอบลายเซ็นออก — แผ่นเซ็นบนจอกว้างกว่าเส้นมาก ถ้าไม่ตัด ลายเซ็น
     * จะเล็กนิดเดียวในช่องของฟอร์ม และแผ่นเปล่า (ไม่มีเส้นเลย) ถูกปฏิเสธที่นี่
     *
     * หากรอบเส้นเอง — imagecropauto(IMG_CROP_TRANSPARENT) ไม่รู้จักความโปร่งใสแบบ
     * alpha ของภาพ truecolor จึงไม่ตัดอะไรเลย
     *
     * @throws \Exception
     */
    private function trim(string $png): string
    {
        $image = @imagecreatefromstring($png);

        if (! $image) {
            throw new \Exception('ไฟล์ลายเซ็นไม่ถูกต้อง ลองเซ็นใหม่อีกครั้ง');
        }

        $bounds = $this->inkBounds($image);

        if ($bounds === null) {
            throw new \Exception('ยังไม่ได้เซ็น วาดลายเซ็นในกรอบก่อนกดยืนยัน');
        }

        [$x0, $y0, $x1, $y1] = $bounds;
        $w = $x1 - $x0 + 1;
        $h = $y1 - $y0 + 1;

        if ($w < 8 && $h < 8) {
            throw new \Exception('ลายเซ็นสั้นเกินไป ลองเซ็นใหม่ให้ชัดขึ้น');
        }

        // เผื่อขอบนิดหน่อย ไม่ให้เส้นชิดขอบกล่องในฟอร์ม
        $pad = 6;
        $out = imagecreatetruecolor($w + $pad * 2, $h + $pad * 2);
        imagesavealpha($out, true);
        imagealphablending($out, false);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopy($out, $image, $pad, $pad, $x0, $y0, $w, $h);

        return self::encodeInked($out);
    }

    /**
     * ย้อมลายเซ็น (PNG พื้นโปร่งใส) เป็นสีหมึก — ใช้กับไฟล์ที่เก็บไว้ก่อนเปลี่ยนเป็นสีน้ำเงินด้วย
     */
    public static function ink(string $png): string
    {
        $image = @imagecreatefromstring($png);

        if (! $image) {
            return $png;
        }

        imagesavealpha($image, true);
        imagealphablending($image, false);

        return self::encodeInked($image);
    }

    /** ทุกจุดเป็นสีหมึก คงความโปร่งใสเดิมไว้ — เส้นขอบที่ลบรอยหยักจึงยังเนียน */
    private static function encodeInked(\GdImage $image): string
    {
        [$r, $g, $b] = self::INK_RGB;

        // ดำสนิทก่อน แล้วค่อยบวกสี — ได้สีเดียวกันไม่ว่าช่องเซ็นจะส่งสีอะไรมา
        imagefilter($image, IMG_FILTER_BRIGHTNESS, -255);
        imagefilter($image, IMG_FILTER_COLORIZE, $r, $g, $b);

        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * กรอบของส่วนที่มีหมึก (alpha ทึบพอ) — null = แผ่นเปล่า ภาพใหญ่สุ่มเป็นช่วง ๆ
     * ให้ไม่เกินราว 400k จุด เส้นปากกากว้างหลายพิกเซลอยู่แล้วจึงไม่หลุด
     *
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    private function inkBounds(\GdImage $image): ?array
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $step = max(1, (int) floor(sqrt(($w * $h) / 400_000)));
        $x0 = $w;
        $y0 = $h;
        $x1 = -1;
        $y1 = -1;

        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                // alpha 0 = ทึบ, 127 = ใส
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) < 100) {
                    $x0 = min($x0, $x);
                    $y0 = min($y0, $y);
                    $x1 = max($x1, $x);
                    $y1 = max($y1, $y);
                }
            }
        }

        if ($x1 < 0) {
            return null;
        }

        return [
            max(0, $x0 - $step), max(0, $y0 - $step),
            min($w - 1, $x1 + $step), min($h - 1, $y1 + $step),
        ];
    }
}
