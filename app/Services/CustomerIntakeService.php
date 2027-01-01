<?php

namespace App\Services;

use App\Jobs\NotifyStalledIntakesJob;
use App\Models\Booking;
use App\Models\BookingDocument;
use App\Models\CustomerIntake;
use App\Models\CustomerIntakePerson;
use App\Models\IntakeLink;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Support\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * รับข้อมูลที่ลูกค้ากรอกเองผ่านลิงก์ แล้วเก็บไว้จนกว่าแอดมินจะดึงไปเปิดการจอง
 *
 * ตรรกะที่สำคัญที่สุดในนี้คือ "กรอกซ้ำต้องทับของเดิม ไม่ใช่เพิ่มแถวใหม่" —
 * ลูกค้ากดลิงก์เดิมซ้ำ กรอกผิดแล้วกรอกใหม่ หรือเพื่อนคนเดียวกันส่งสองรอบ
 * ล้วนเกิดขึ้นจริง ถ้าไม่รวมให้ แอดมินจะได้รายชื่อซ้ำมานั่งไล่ลบเอง
 */
class CustomerIntakeService
{
    /** กันลิงก์กลุ่มที่หลุดออกไปถูกกรอกถล่มจนกลายเป็นถังขยะ */
    public const MAX_PEOPLE = 20;

    public function __construct(private readonly MailService $mail) {}

    /**
     * คนแรกเปิดลิงก์สาธารณะแล้วกรอก — เปิดกลุ่มใหม่ หรือกลับเข้ากลุ่มเดิมของตัวเอง
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $companions  เพื่อนที่คนนี้กรอกให้ในรอบเดียวกัน
     *
     * @throws \Exception เมื่อกลุ่มเต็มแล้ว
     */
    public function openFromLink(IntakeLink $link, array $data, ?TripSchedule $schedule, array $companions = []): CustomerIntake
    {
        $intake = DB::transaction(function () use ($link, $data, $schedule, $companions) {
            $phone = $this->normalisePhone($data['phone'] ?? '');
            $bookingType = $data['booking_type'] ?? CustomerIntake::TYPE_NORMAL;

            // เบอร์เดิม + รอบเดิม + ประเภทเดิม + ยังไม่ถูกดึงไปจอง = คนเดิมกลับมา
            // ประเภทต้องตรงด้วย เพราะคนที่กรอกไว้แบบจองปกติแล้วกลับมากรอกลิงก์จอย
            // คือคนละใบจอง (ใบจองหนึ่งใบเป็นได้ประเภทเดียว) ไม่ใช่การกรอกซ้ำ
            $intake = CustomerIntake::open()
                ->where('contact_phone', $phone)
                ->where('trip_schedule_id', $schedule?->id)
                ->where('booking_type', $bookingType)
                ->latest('id')
                ->first();

            if (! $intake) {
                $intake = new CustomerIntake([
                    'intake_link_id' => $link->id,
                    'trip_schedule_id' => $schedule?->id,
                    'booking_type' => $bookingType,
                    'contact_name' => $data['name'],
                    'contact_phone' => $phone,
                    'contact_email' => $data['email'] ?? null,
                    'party_size' => max(1, (int) ($data['party_size'] ?? 1)),
                    'source' => $data['source'] ?? null,
                    'note' => $data['note'] ?? null,
                    'status' => 'new',
                ]);
                $intake->token = CustomerIntake::mintToken();
                $intake->last_activity_at = now();
                $intake->save();

                $link->markUsed();
            } else {
                $intake->fill([
                    'contact_name' => $data['name'],
                    'contact_email' => $data['email'] ?? $intake->contact_email,
                    'party_size' => max(1, (int) ($data['party_size'] ?? $intake->party_size)),
                    // หมายเหตุที่ส่งมารอบใหม่ต่อท้ายของเดิม ไม่ทับ — ลูกค้ามักเพิ่ม
                    // เงื่อนไขทีหลัง ("ขอที่นั่งติดกันด้วย") และของเดิมยังต้องอยู่
                    'note' => $this->mergeNote($intake->note, $data['note'] ?? null),
                ])->save();
            }

            $lead = $this->upsertPerson($intake, $data, isLead: true);
            $this->addCompanions($intake, $lead, $companions);
            $this->growPartySize($intake);
            $intake->touchActivity();

            return $intake->fresh();
        });

        $this->notifyTeamIfReady($intake);

        return $intake;
    }

    /**
     * เพื่อนในกลุ่มเปิดลิงก์ของกลุ่มแล้วกรอกข้อมูลของตัวเอง
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $companions  คนอื่นที่เขากรอกให้ในรอบเดียวกัน
     *
     * @throws \Exception เมื่อกลุ่มเต็มแล้ว
     */
    public function addToGroup(CustomerIntake $intake, array $data, array $companions = []): CustomerIntakePerson
    {
        $person = DB::transaction(function () use ($intake, $data, $companions) {
            $phone = $this->normalisePhone($data['phone'] ?? '');
            $existing = $this->findPerson($intake, $phone, $data['name']);

            if (! $existing) {
                $this->assertRoom($intake);
            }

            $person = $this->upsertPerson($intake, $data, isLead: false);
            $this->addCompanions($intake, $person, $companions);
            $this->growPartySize($intake);
            $intake->touchActivity();

            return $person;
        });

        $this->notifyTeamIfReady($intake->fresh());

        return $person;
    }

    /**
     * ใบจองที่ดึงกลุ่มนี้ไปเปิดไว้ตายไปทั้งที่ยังไม่เคยยืนยัน — คืนกลุ่มกลับมาให้ดึงใหม่
     *
     * กรณีที่เกิดจริงบ่อยที่สุดคือลูกค้าสแกนจ่ายไม่ทันหน้าต่างชำระเงิน ระบบยกเลิก
     * ใบจองอัตโนมัติแล้วคืนที่นั่ง แต่ตัวกลุ่มยังค้างเป็น "จองแล้ว" — ทีมงานที่กลับ
     * ไปหาข้อมูลลูกค้าคนนั้นจะเจอแค่หมวดที่ไม่มีปุ่มดึงไปจอง ทั้งที่ความจริงคือ
     * ลูกค้ายังไม่ได้จองอะไรเลย
     *
     * เฉพาะกลุ่มที่สถานะยัง "จองแล้ว" เท่านั้น — กลุ่มที่แอดมินเก็บเข้ากรุเองตั้งใจ
     * ปิดมัน ไม่ใช่หน้าที่ของการยกเลิกใบจองที่จะไปรื้อกลับมา
     *
     * @return int จำนวนกลุ่มที่กลับมารอ
     */
    public function reopenForFailedBooking(Booking $booking): int
    {
        $intakes = CustomerIntake::where('booking_id', $booking->id)
            ->where('status', 'booked')
            ->get()
            ->filter(fn (CustomerIntake $intake) => $intake->reopen());

        foreach ($intakes as $intake) {
            // ตีตราว่าบอกทีมงานแล้วสำหรับรอบการรอครั้งนี้ ก่อนส่งจริง — กลุ่มที่กลับ
            // มารอเงียบ ๆ ในหมวด "ยังไม่ได้จอง" คือกลุ่มที่ไม่มีใครรู้ว่าต้องโทรกลับ
            $intake->forceFill(['team_notified_at' => now()])->save();

            // ส่งหลังคอมมิต — การยกเลิกใบจองอยู่ในทรานแซกชัน ถ้ามันย้อนกลับ
            // ทีหลังเราจะได้ไม่ส่งเมลบอกเรื่องที่ไม่ได้เกิดขึ้น
            DB::afterCommit(fn () => $this->mail->sendAdminIntakeReady($intake, 'reopened'));
        }

        return $intakes->count();
    }

    /**
     * กลุ่มไหน "พร้อมให้ทีมงานหยิบ" แล้วก็บอกเลย ไม่ต้องรอให้ใครเปิดหน้าแอดมินเจอ
     *
     * เกณฑ์คือ "กรอกครบตามที่แจ้งไว้" ไม่ใช่ทุกครั้งที่มีคนกรอก — กลุ่ม 5 คน
     * ที่ทยอยกรอกคนละเวลาจะกลายเป็นเมล 5 ฉบับที่ไม่มีใครทำอะไรได้กับ 4 ฉบับแรก
     * ส่วนกลุ่มที่กรอกค้างแล้วเงียบไป มี {@see NotifyStalledIntakesJob}
     * ตามเก็บให้อีกชั้น
     */
    private function notifyTeamIfReady(?CustomerIntake $intake): void
    {
        if (! $intake || $intake->team_notified_at !== null || ! $intake->acceptsSubmissions()) {
            return;
        }

        if (! $intake->isComplete()) {
            return;
        }

        // ตีตราก่อนส่ง — สองคนกดส่งพร้อมกันแล้วได้เมลซ้ำเป็นเรื่องที่เกิดขึ้นได้จริง
        $intake->forceFill(['team_notified_at' => now()])->save();

        $this->mail->sendAdminIntakeReady($intake, 'complete');
    }

    /** @throws \Exception เมื่อกลุ่มเต็มแล้ว */
    private function assertRoom(CustomerIntake $intake): void
    {
        if ($intake->people()->count() >= self::MAX_PEOPLE) {
            throw new \Exception(__('กลุ่มนี้กรอกครบจำนวนสูงสุดแล้ว กรุณาติดต่อทีมงาน'));
        }
    }

    /** มากันเกินที่แจ้งไว้ตอนแรกก็ขยายให้เอง ไม่ต้องให้แอดมินมาแก้ตัวเลข */
    private function growPartySize(CustomerIntake $intake): void
    {
        $filled = $intake->people()->count();

        if ($filled > $intake->party_size) {
            $intake->forceFill(['party_size' => $filled])->save();
        }
    }

    /**
     * เพื่อนที่ผู้กรอกใส่ข้อมูลให้ในฟอร์มเดียวกัน
     *
     * @param  array<int, array<string, mixed>>  $companions
     *
     * @throws \Exception เมื่อกลุ่มเต็มแล้ว
     */
    private function addCompanions(CustomerIntake $intake, CustomerIntakePerson $submitter, array $companions): void
    {
        $written = [$submitter->id];
        $phones = collect([$submitter->phone, ...array_map(
            fn (array $data) => $this->normalisePhone($data['phone'] ?? ''),
            $companions,
        )])->filter()->countBy();

        foreach ($companions as $data) {
            $person = $this->findCompanion($intake, $data, $written, $phones);

            if (! $person) {
                $this->assertRoom($intake);
                $person = new CustomerIntakePerson(['customer_intake_id' => $intake->id]);
            }

            $written[] = $this->upsertPerson($intake, $data, isLead: false, person: $person, onBehalf: true)->id;
        }
    }

    /**
     * เพื่อนคนนี้เคยอยู่ในกลุ่มแล้วหรือยัง
     *
     * ต่างจาก {@see self::findPerson} ตรงที่เบอร์ชี้ขาดไม่ได้ — คนที่กรอกแทนเพื่อน
     * มักใส่เบอร์ตัวเองให้ทุกคน จึงเทียบชื่อก่อน เบอร์ใช้ได้เฉพาะเมื่อไม่ซ้ำใคร
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $written  แถวที่เพิ่งเขียนในรอบนี้ — ห้ามเขียนทับกันเอง
     * @param  Collection<string, int>  $phones  เบอร์ที่ส่งมารอบนี้ → กี่คนใช้
     */
    private function findCompanion(CustomerIntake $intake, array $data, array $written, Collection $phones): ?CustomerIntakePerson
    {
        $people = $intake->people()->whereNotIn('id', $written)->get();
        $name = CustomerIntakePerson::compactName($data['name']);
        $phone = $this->normalisePhone($data['phone'] ?? '');

        $sameName = $people->filter(fn (CustomerIntakePerson $p) => CustomerIntakePerson::compactName($p->name) === $name);
        $match = ($phone !== '' ? $sameName->firstWhere('phone', $phone) : null) ?? $sameName->first();

        if ($match || $phone === '' || $phones->get($phone, 0) > 1) {
            return $match;
        }

        // พิมพ์ชื่อผิดแล้วกรอกใหม่ด้วยเบอร์เดิม — แต่หัวหน้ากลุ่มไม่ถูกเปลี่ยนชื่อด้วยทางนี้
        $samePhone = $people->where('phone', $phone);

        return $samePhone->count() === 1 && ! $samePhone->first()->is_lead ? $samePhone->first() : null;
    }

    /**
     * เขียนข้อมูลคนหนึ่งคนลงกลุ่ม — ทับแถวเดิมถ้าเป็นคนเดียวกัน
     *
     * @param  array<string, mixed>  $data
     * @param  CustomerIntakePerson|null  $person  แถวที่หาไว้แล้ว (null = หาเองจากเบอร์/ชื่อ)
     * @param  bool  $onBehalf  เพื่อนกรอกให้ ไม่ได้กรอกเอง
     */
    private function upsertPerson(
        CustomerIntake $intake,
        array $data,
        bool $isLead,
        ?CustomerIntakePerson $person = null,
        bool $onBehalf = false,
    ): CustomerIntakePerson {
        $phone = $this->normalisePhone($data['phone'] ?? '');
        $person ??= $isLead
            ? $intake->people()->where('is_lead', true)->first()
            : $this->findPerson($intake, $phone, $data['name']);

        $person ??= new CustomerIntakePerson(['customer_intake_id' => $intake->id]);

        // ขึ้นที่จุดรับของรอบ หรือปักหมุดเอง — อย่างใดอย่างหนึ่งเท่านั้น ส่งมาอย่างไหน
        // อีกอย่างต้องหายไป ไม่ส่งมาเลย = ของเดิมอยู่ต่อ
        $pin = filled($data['custom_pickup_lat'] ?? null) && filled($data['custom_pickup_lng'] ?? null);
        $point = filled($data['pickup_point_id'] ?? null);
        $pickup = match (true) {
            $intake->isJoinTrip(), $point => array_fill_keys(
                ['custom_pickup_label', 'custom_pickup_lat', 'custom_pickup_lng', 'custom_pickup_note'],
                null,
            ),
            $pin => [
                'custom_pickup_label' => $data['custom_pickup_label'] ?? null,
                'custom_pickup_lat' => (float) $data['custom_pickup_lat'],
                'custom_pickup_lng' => (float) $data['custom_pickup_lng'],
                'custom_pickup_note' => $data['custom_pickup_note'] ?? null,
            ],
            default => [],
        };

        $person->fill([
            ...$pickup,
            'customer_intake_id' => $intake->id,
            'is_lead' => $isLead || $person->is_lead,
            // จุดขึ้นรถของคนนี้ — คนละคนขึ้นคนละจุดได้ในกลุ่มเดียวกัน
            //
            // กลุ่มจอยทริปไม่มีรถให้ขึ้น ฟอร์มจึงไม่ถาม แต่ค่าที่ส่งมาจากเบราว์เซอร์
            // แก้ได้ (หรือ JS ไม่ทำงานจนช่องเดิมยังถูกส่งมา) — ตัดทิ้งตรงนี้ที่เดียว
            // ทั้งประตูลิงก์ทีมงานและลิงก์กลุ่มจะได้ผลเหมือนกันเสมอ
            'pickup_point_id' => match (true) {
                $intake->isJoinTrip() => null,
                $point => $data['pickup_point_id'],
                $pin => null,
                default => $person->pickup_point_id,
            },
            // ที่นั่งที่เจ้าตัวเลือกเอง — เป็นความตั้งใจ ไม่ใช่การล็อก ที่นั่งจริงถูกกัน
            // ตอนแอดมินเปิดใบจอง ({@see \App\Services\IntakeSeatService})
            // กรอกใหม่ = ย้ายที่นั่ง ที่เดิมจึงต้องว่างทันที ไม่ใช่ค้างชื่อเดิมไว้
            'seat_id' => $intake->isJoinTrip() ? null : (($data['seat_id'] ?? null) ?: null),
            'seat_vehicle_option_id' => $intake->isJoinTrip() ? 0 : (int) ($data['seat_vehicle_option_id'] ?? 0),
            // อุปกรณ์ที่เจ้าตัวเลือกเช่า — กรอกใหม่ = แก้รายการของตัวเอง ไม่ใช่เพิ่มทับ
            // ของเดิม (คนที่กลับมาเอาถุงนอนออกต้องได้ผลตามที่เขาตั้งใจ) ส่วนกลุ่มจอย
            // ทริปยังเช่าได้เหมือนกัน เพราะเต็นท์กับถุงนอนไม่เกี่ยวกับการมีรถไปรับ
            'selected_rentals' => array_key_exists('selected_rentals', $data)
                ? $data['selected_rentals']
                : $person->selected_rentals,
            'title' => $data['title'] ?? null,
            'name' => $data['name'],
            'nickname' => $data['nickname'] ?? null,
            // กรอกแทนเพื่อนเว้นสองช่องนี้ได้ — ของที่เจ้าตัวเคยกรอกเองต้องไม่หาย
            'phone' => $phone ?: $person->phone,
            'email' => ($data['email'] ?? null) ?: $person->email,
            'id_card' => $this->digits($data['id_card'] ?? null),
            'birth_date' => $data['birth_date'] ?? null,
            'blood_group' => ($data['blood_group'] ?? null) ?: null,
            'name_en' => filled($data['name_en'] ?? null) ? mb_strtoupper($data['name_en']) : null,
            'nationality' => $data['nationality'] ?? null,
            'passport_no' => filled($data['passport_no'] ?? null) ? mb_strtoupper($data['passport_no']) : null,
            'passport_expires_at' => $data['passport_expires_at'] ?? null,
            // คำตอบ "มีพาสปอร์ตไหม" — ตอนเปิดใบจอง Trip::applyTravelDocument ตัดสินอีกที
            // ตามโหมดของทริป (ทริปที่ไม่ได้ให้เลือก Border Pass จะไม่เก็บค่านี้)
            'travel_document' => in_array($data['travel_document'] ?? null, [Trip::DOC_PASSPORT, Trip::DOC_BORDER_PASS], true)
                ? $data['travel_document']
                : null,
            'emergency_contact' => $data['emergency_contact'] ?? null,
            'emergency_relation' => $data['emergency_relation'] ?? null,
            'emergency_phone' => $this->normalisePhone($data['emergency_phone'] ?? '') ?: null,
            'allergies' => $data['allergies'] ?? null,
            'health_notes' => $data['health_notes'] ?? null,
            'halal_food' => (bool) ($data['halal_food'] ?? false),
            // ทุกครั้งที่กรอกคือการยินยอมครั้งใหม่ — เก็บครั้งล่าสุดไว้พร้อมข้อความ
            // ที่แสดงตอนนั้น ข้อมูลอ่อนไหวตาม PDPA ต้องพิสูจน์ความยินยอมย้อนหลังได้
            'consent_at' => now(),
            'consent_ip' => $data['consent_ip'] ?? null,
            'consent_text' => $onBehalf
                ? CustomerIntakePerson::CONSENT_TEXT.' — '.CustomerIntakePerson::CONSENT_ON_BEHALF_TEXT
                : CustomerIntakePerson::CONSENT_TEXT,
        ])->save();

        $this->syncIdFiles($person, $data);

        return $person;
    }

    /**
     * คนเดิมหรือคนใหม่ — เบอร์คือตัวชี้ขาด เพราะไม่ซ้ำกันจริงในกลุ่มขนาดนี้
     * ไม่มีเบอร์ค่อยถอยไปเทียบชื่อเต็มแบบตัดช่องว่าง (บางคนไม่กรอกเบอร์)
     */
    private function findPerson(CustomerIntake $intake, string $phone, string $name): ?CustomerIntakePerson
    {
        if ($phone !== '') {
            $match = $intake->people()->where('phone', $phone)->first();
            if ($match) {
                return $match;
            }
        }

        $needle = CustomerIntakePerson::compactName($name);

        return $intake->people()->get()
            ->first(fn (CustomerIntakePerson $p) => CustomerIntakePerson::compactName($p->name) === $needle);
    }

    /** เก็บเบอร์เป็นตัวเลขล้วนเสมอ ไม่งั้น 08x-xxx-xxxx กับ 08xxxxxxxx จะไม่ตรงกัน */
    private function normalisePhone(?string $phone): string
    {
        return preg_replace('/\D/', '', (string) $phone) ?? '';
    }

    private function digits(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        return $digits === '' ? null : $digits;
    }

    private function mergeNote(?string $existing, ?string $incoming): ?string
    {
        if (blank($incoming)) {
            return $existing;
        }

        if (blank($existing) || str_contains($existing, trim($incoming))) {
            return blank($existing) ? trim($incoming) : $existing;
        }

        return $existing."\n".trim($incoming);
    }

    /**
     * รูปบัตรประชาชนหน้า/หลังของคนทำ Border Pass — ด่านบังคับใช้เป็นหลักฐาน
     *
     * กรอกซ้ำโดยไม่แนบใหม่ = ใช้ไฟล์เดิม แนบใหม่ = แทนที่ เปลี่ยนไปใช้พาสปอร์ต = ลบทิ้ง
     * (ไม่ถือสำเนาบัตรของคนที่ไม่ต้องใช้) ไฟล์อยู่ใต้ booking-documents/ บนดิสก์
     * ส่วนตัว เปิดได้ผ่าน signed URL อายุสั้นเท่านั้น
     *
     * @param  array<string, mixed>  $data
     */
    private function syncIdFiles(CustomerIntakePerson $person, array $data): void
    {
        $borderPass = ($data['travel_document'] ?? null) === Trip::DOC_BORDER_PASS;
        $fields = [
            'border_pass_front' => 'border_pass_front_path',
            'border_pass_back' => 'border_pass_back_path',
        ];
        $stale = [];

        foreach ($fields as $field => $column) {
            $old = $person->{$column};
            $file = $data[$field] ?? null;

            $new = match (true) {
                ! $borderPass => null,
                $file instanceof UploadedFile => $file->store('booking-documents/intake/'.date('Y/m'), MediaDisk::slipDisk()) ?: $old,
                default => $old,
            };

            if ($new !== $old) {
                $person->forceFill([$column => $new]);
                if ($old) {
                    $stale[] = $old;
                }
            }
        }

        if ($person->isDirty()) {
            $person->save();
        }

        foreach ($stale as $path) {
            // ไฟล์ที่ผูกเข้าใบจองไปแล้วให้ใบจองถือต่อ
            if (BookingDocument::where('file_path', $path)->exists()) {
                continue;
            }

            try {
                Storage::disk(MediaDisk::slipDisk())->delete($path);
            } catch (\Throwable) {
                // ไฟล์ค้างไม่ควรทำให้ลูกค้ากรอกไม่ผ่าน
            }
        }
    }
}
