<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CustomerIntake;
use App\Models\CustomerIntakePerson;
use App\Models\IntakeLink;
use App\Models\SchedulePickupPoint;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Rules\ThaiIdCard;
use App\Rules\ThaiName;
use App\Services\BookingDocumentService;
use App\Services\CustomerIntakeService;
use App\Services\IntakeBookingService;
use App\Services\IntakeSeatService;
use App\Support\Countries;
use App\Support\LegalPolicy;
use App\Support\Nationalities;
use App\Support\PickupZone;
use App\Support\TripRentalItems;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * หน้าให้ลูกค้าที่ทักมาทางแชทกรอกข้อมูลของตัวเอง ก่อนจะมีการจอง
 *
 * มีสองประตู
 *  - `/r/{token}` ลิงก์ของทีมงาน ใช้ซ้ำได้ ใครเปิดก็เปิดกลุ่มใหม่ของตัวเอง
 *  - `/g/{token}` ลิงก์ของกลุ่ม คนแรกส่งต่อในแชท เพื่อนเข้ามากรอกของตัวเอง
 *
 * ทั้งสองหน้า "เขียนได้อย่างเดียว" — ไม่เคยแสดงข้อมูลที่กรอกไปแล้วกลับออกมา
 * เพราะลิงก์ถูกส่งต่อในแชทกลุ่ม ใครก็เปิดได้ หน้ากลุ่มแสดงได้แค่ชื่อเล่นว่า
 * ใครกรอกแล้วบ้าง เพื่อให้รู้ว่าเหลือรอใคร
 */
class PublicIntakeController extends Controller
{
    /** เช่าชิ้นเดียวกันได้สูงสุดกี่ชิ้นต่อคน — กันตัวเลขหลุดมือมากกว่ากันการโกง */
    public const MAX_RENTAL_QUANTITY = 10;

    /** ค่าของตัวเลือก "ปักหมุดจุดรับเอง" ในกลุ่มตัวเลือกจุดขึ้นรถ */
    public const PICKUP_PIN = 'pin';

    private const PIN_FIELDS = ['custom_pickup_label', 'custom_pickup_lat', 'custom_pickup_lng', 'custom_pickup_note'];

    private const EMERGENCY_FIELDS = ['emergency_contact', 'emergency_relation', 'emergency_phone'];

    public function __construct(
        private readonly CustomerIntakeService $intakes,
        private readonly IntakeSeatService $seats,
        private readonly IntakeBookingService $bookings,
    ) {}

    public function show(string $token): View
    {
        $link = $this->resolveLink($token);
        $schedule = $link->schedule;
        $type = $link->booking_type;
        $closed = $schedule !== null && ! $this->roundOpenFor($schedule, $type);

        return view('intake.form', [
            'link' => $link,
            'schedule' => $schedule,
            'trip' => $schedule?->trip,
            'closed' => $closed,
            // ลิงก์บอกแล้วว่าเป็นจองปกติหรือจอยทริป ยกเว้นลิงก์แบบ ask ที่ให้
            // ลูกค้าเลือกเอง — ฟอร์มจึงต้องรู้ทั้งประเภทและว่าต้องถามไหม
            'bookingType' => $type,
            'mayChooseType' => ! $link->locksBookingType(),
            // เลือกจุดขึ้นรถได้ต่อเมื่อรู้แน่ว่าเป็นรอบไหน — จุดรับเป็นของรอบ
            // หน้าที่ยังให้เลือกรอบอยู่จึงไม่มีรายการที่ถูกต้องให้เลือก
            // (คนจอยทริปไปเอง ไม่มีรถให้ขึ้น จึงไม่ต้องเลือกเลย)
            'pickupPoints' => $closed ? collect() : $this->pickupChoices($schedule, $link->isJoinTrip()),
            'pin' => $closed ? null : $this->pinOptions($schedule, $link->isJoinTrip()),
            // ผังที่นั่งของรอบที่ผูกไว้ — เลือกได้ตั้งแต่ตอนกรอก แต่ยังไม่ล็อก
            // (รอบที่ยังไม่รู้ว่าเป็นรอบไหน ไม่มีผังที่ถูกต้องให้เลือก เหมือนจุดขึ้นรถ)
            'seatMap' => $closed ? null : $this->seats->mapFor($schedule, $link->isJoinTrip()),
            // อุปกรณ์ให้เช่าของทริปนี้ — ถามพร้อมข้อมูลผู้เดินทาง ไม่ใช่ไปไล่ถามในแชท
            // ทีหลัง (รอบที่ปิดรับแล้วยังถามได้ ทีมงานเอาไปใช้กับรอบที่เสนอให้แทน)
            'rentalItems' => $this->rentalChoices($schedule),
            // รอบที่ผูกไว้เต็ม/ผ่านไปแล้ว ยังรับข้อมูลอยู่ (ทีมงานเอาไปเสนอรอบอื่นได้)
            // แต่ต้องบอกตั้งแต่ต้นและยื่นรอบอื่นให้เลือกตรงนั้นเลย ไม่ใช่ปล่อยให้
            // กรอกจนจบแล้วค่อยรู้ตอนทีมงานตอบกลับ
            'scheduleOptions' => match (true) {
                $schedule === null => $this->openSchedules($type),
                $closed => $this->siblingRounds($schedule, $type),
                default => collect(),
            },
        ]);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $link = $this->resolveLink($token);
        $bound = $link->schedule;

        // ประเภทมาจากลิงก์เสมอ ยกเว้นลิงก์แบบ ask ที่อ่านจากที่ลูกค้าเลือก —
        // ค่าที่ส่งมาจากเบราว์เซอร์แก้ได้ จึงไม่ให้มันล้มล้างลิงก์ที่ล็อกไว้แล้ว
        $type = $link->resolveBookingType($request->input('booking_type'));
        $isJoin = $type === IntakeLink::TYPE_JOIN;

        // เลือกรอบเองได้เมื่อลิงก์ไม่ได้ผูกรอบ หรือรอบที่ผูกไว้ปิดรับไปแล้ว
        $mayChoose = $bound === null || ! $bound->acceptsBookingType($type);
        $schedule = $mayChoose
            ? ($this->pickSchedule($request->input('schedule_id'), $type) ?: $bound)
            : $bound;

        $pickupChoices = $mayChoose ? collect() : $this->pickupChoices($schedule, $isJoin);
        // เลือกที่นั่งได้เฉพาะรอบที่รู้แน่แล้วว่าเป็นรอบไหน — ผังเป็นของรอบ
        $seatSchedule = $mayChoose ? null : $schedule;

        [$data, $companions] = $this->validateParty($request, $schedule, $pickupChoices, $seatSchedule, $isJoin, [
            'party_size' => ['nullable', 'integer', 'min:1', 'max:'.CustomerIntakeService::MAX_PEOPLE],
            'note' => ['nullable', 'string', 'max:1000'],
            'source' => ['nullable', Rule::in(['line', 'facebook', 'instagram', 'other'])],
            'schedule_id' => [$mayChoose ? 'nullable' : 'prohibited', 'integer'],
            'booking_type' => $link->locksBookingType()
                ? ['nullable']
                : ['required', Rule::in([IntakeLink::TYPE_NORMAL, IntakeLink::TYPE_JOIN])],
            'consent' => ['accepted'],
        ]);

        // ลูกค้าเลือกจอยเองกับรอบที่ไม่ได้เปิดจอย = เลือกสิ่งที่ไม่มีอยู่จริง
        // ต้องบอกกลับ ไม่ใช่เงียบ ๆ เปลี่ยนให้เป็นจองปกติแทนที่เขาไม่ได้ขอ
        // (ลิงก์ที่ล็อกจอยไว้ไม่ผ่านทางนี้ — ข้อมูลลูกค้าสำคัญกว่าลิงก์ที่ออกผิด
        // ทีมงานเห็นในหน้าแอดมินแล้วโทรกลับได้)
        if ($isJoin && ! $link->locksBookingType() && $schedule && ! $schedule->join_trip_enabled) {
            return back()->withInput()->withErrors([
                'booking_type' => __('รอบที่เลือกไม่มีจอยทริป กรุณาเลือกแบบจองปกติ หรือเลือกรอบอื่น'),
            ]);
        }

        $data['booking_type'] = $type;

        try {
            $intake = $this->intakes->openFromLink($link, $data, $schedule, $companions);
        } catch (\Exception $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()]);
        }

        return redirect()
            ->route('public.intake.group.show', $intake->token)
            ->with('intake_just_filled', $this->filledNames($data, $companions));
    }

    public function groupShow(string $token): View
    {
        $intake = $this->resolveIntake($token);

        return view('intake.group', [
            'intake' => $intake,
            'schedule' => $intake->schedule,
            'trip' => $intake->schedule?->trip,
            // เพื่อนที่ตามมากรอกทีหลังควรรู้ด้วยว่าระหว่างนั้นรอบเต็มไปแล้ว —
            // ข้อมูลยังรับอยู่ เพราะทีมงานเอาไปเสนอรอบอื่นหรือคิวรอให้ได้
            'closed' => $intake->schedule !== null
                && ! $intake->schedule->acceptsBookingType($intake->booking_type),
            // เพื่อนในกลุ่มเป็นประเภทเดียวกับกลุ่มเสมอ — กลุ่มจอยทริปจึงไม่มีใคร
            // ต้องเลือกจุดขึ้นรถ
            'pickupPoints' => $this->pickupChoices($intake->schedule, $intake->isJoinTrip()),
            'pin' => $this->pinOptions($intake->schedule, $intake->isJoinTrip()),
            // ที่นั่งของเพื่อนในกลุ่มเดียวกันติดชื่อเล่นกำกับ — คนที่กลับมาแก้ข้อมูล
            // ของตัวเองจะได้รู้ว่าที่นั่งที่หายไปคือของตัวเอง ไม่ใช่คนแปลกหน้า
            'seatMap' => $this->seats->mapFor($intake->schedule, $intake->isJoinTrip(), $intake),
            // เพื่อนที่ตามมากรอกเลือกอุปกรณ์ของตัวเองได้อีกชุด — คนที่มีถุงนอนเองกับ
            // คนที่ไม่มีอยู่ในกลุ่มเดียวกันเสมอ ทีมงานรวมเป็นยอดเดียวตอนเปิดใบจอง
            'rentalItems' => $this->rentalChoices($intake->schedule),
            // ชื่อเล่นเท่านั้น — ลิงก์นี้อยู่ในแชทกลุ่ม ใครเปิดก็ได้
            'filled' => $intake->people()->get()->map->publicLabel()->all(),
            'justFilled' => session('intake_just_filled'),
            // จองและจ่ายเองได้เลยไหม — ไม่ได้ก็บอกเหตุผลที่ลูกค้าทำอะไรต่อได้
            'bookBlock' => $this->bookings->blockReason($intake),
            'estimate' => $intake->acceptsSubmissions() ? $this->bookings->estimate($intake) : null,
            'bookingTerms' => LegalPolicy::bookingTerms(),
            // ใบจองที่ยังมีชีวิตของกลุ่มนี้ (รอชำระ/จ่ายแล้ว) — ใบที่หมดเวลาไปแล้ว
            // ไม่นับ กลุ่มจะกลับมาให้กดจองใหม่เอง
            'groupBooking' => $intake->booking_id
                ? Booking::whereKey($intake->booking_id)->whereIn('status', ['pending', 'confirmed'])->first()
                : null,
        ]);
    }

    public function groupSubmit(Request $request, string $token): RedirectResponse
    {
        $intake = $this->resolveIntake($token);

        if (! $intake->acceptsSubmissions()) {
            return back()->withErrors(['name' => __('กลุ่มนี้ปิดรับข้อมูลแล้ว เพราะทีมงานเปิดการจองให้เรียบร้อยแล้ว')]);
        }

        [$data, $companions] = $this->validateParty(
            $request,
            $intake->schedule,
            $this->pickupChoices($intake->schedule, $intake->isJoinTrip()),
            $intake->schedule,
            $intake->isJoinTrip(),
            ['consent' => ['accepted']],
            $intake,
        );

        try {
            $this->intakes->addToGroup($intake, $data, $companions);
        } catch (\Exception $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()]);
        }

        return redirect()
            ->route('public.intake.group.show', $intake->token)
            ->with('intake_just_filled', $this->filledNames($data, $companions));
    }

    /**
     * ตรวจทุกคนที่ส่งมาในฟอร์มเดียว — ผู้กรอก และเพื่อนที่เขากรอกให้ (companions[i])
     *
     * รวมข้อผิดพลาดของทุกคนไว้ตอบครั้งเดียว ไม่ใช่แก้คนแรกเสร็จแล้วค่อยเจอของคนที่สอง
     *
     * @param  array<string, mixed>  $extra  กฎที่มีเฉพาะฟอร์ม ไม่ใช่ของรายคน
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}
     *
     * @throws ValidationException
     */
    private function validateParty(
        Request $request,
        ?TripSchedule $schedule,
        Collection $pickupPoints,
        ?TripSchedule $seatSchedule,
        bool $isJoin,
        array $extra,
        ?CustomerIntake $group = null,
    ): array {
        $inputs = $this->companionInputs($request);
        $text = fn (mixed $value): ?string => is_scalar($value) ? (string) $value : null;

        // ที่นั่งที่ยังเลือกได้ ณ วินาทีนี้ — ไม่ใช่ตอนที่ลูกค้าเปิดหน้าจอ ระหว่างที่
        // เขากรอกอยู่ อาจมีคนจองจริงและจ่ายเงินตัดหน้าไปแล้ว ซึ่งคนนั้นได้สิทธิ์ก่อน
        $seats = $this->seats->selectableSeatIds(
            $seatSchedule,
            $isJoin,
            [$text($request->input('phone')), ...array_map(fn (array $input) => $text($input['phone'] ?? null), array_values($inputs))],
            [$text($request->input('name')), ...array_map(fn (array $input) => $text($input['name'] ?? null), array_values($inputs))],
            $group,
        );
        $pin = $seatSchedule ? $this->pinOptions($seatSchedule, $isJoin) : null;

        if ($inputs) {
            $extra['consent_companions'] = ['accepted'];
        }

        $errors = [];
        $valid = [];
        $position = 0;

        foreach (['' => $request] + $inputs as $key => $person) {
            $prefix = $key === '' ? '' : "companions.{$key}.";

            try {
                $data = $this->validatePerson(
                    $key === '' ? $request : $this->companionRequest($request, $key, $person),
                    $schedule,
                    $pickupPoints,
                    $seatSchedule,
                    $seats,
                    // ที่ว่างน้อยกว่าจำนวนคน คนที่เกินยังส่งข้อมูลได้ ทีมงานหารอบอื่นให้
                    seatRequired: $position < count($seats),
                    pin: $pin,
                    isCompanion: $key !== '',
                    extra: $key === '' ? $extra : [],
                );

                if ($error = $this->passportWindowError($data, $schedule)) {
                    $errors["{$prefix}passport_expires_at"] = [$error];
                }

                $valid[$key] = $data;
            } catch (ValidationException $e) {
                $failed = $e->errors();

                // ใช้ค่าเดียวกับผู้กรอก — แจ้งที่ช่องของผู้กรอกที่เดียวพอ
                if ($key !== '') {
                    $failed = array_diff_key($failed, array_flip([
                        ...(! empty($person['same_pickup']) ? ['pickup_point_id', ...self::PIN_FIELDS] : []),
                        ...(! empty($person['same_emergency']) ? self::EMERGENCY_FIELDS : []),
                    ]));
                }

                foreach ($failed as $field => $messages) {
                    $errors["{$prefix}{$field}"] = $messages;
                }
            }

            $position++;
        }

        $errors += $this->clashErrors($request, $inputs);

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $lead = $valid[''];
        unset($valid['']);

        return [$lead, array_values($valid)];
    }

    /**
     * ข้อมูลเพื่อนที่ส่งมาในฟอร์ม — คีย์เป็นเลขลำดับของช่อง ไม่จำเป็นต้องเรียงติดกัน
     * (ลบคนตรงกลางออกได้) จึงคงคีย์เดิมไว้ให้ข้อผิดพลาดชี้กลับไปช่องเดิม
     *
     * @return array<int, array<string, mixed>>
     */
    private function companionInputs(Request $request): array
    {
        $inputs = array_filter(
            (array) $request->input('companions', []),
            fn (mixed $input, int|string $key) => is_int($key) && is_array($input),
            ARRAY_FILTER_USE_BOTH,
        );

        if (count($inputs) > CustomerIntakeService::MAX_PEOPLE - 1) {
            throw ValidationException::withMessages([
                'name' => __('กรอกพร้อมกันได้สูงสุด :count คนต่อครั้ง', ['count' => CustomerIntakeService::MAX_PEOPLE]),
            ]);
        }

        // ทุกช่องเป็นค่าเดี่ยว ยกเว้นจำนวนอุปกรณ์เช่า — ตัดของแปลกทิ้งก่อนถึงตัวตรวจ
        return array_map(fn (array $input) => array_filter(
            $input,
            fn (mixed $value, int|string $field) => $field === 'rentals' ? is_array($value) : ! is_array($value),
            ARRAY_FILTER_USE_BOTH,
        ), $inputs);
    }

    /**
     * คำขอย่อยของเพื่อนหนึ่งคน — ให้ใช้กฎชุดเดียวกับผู้กรอกได้ทั้งหมด
     *
     * @param  array<string, mixed>  $input
     */
    private function companionRequest(Request $request, int $key, array $input): Request
    {
        $shared = [
            ...(! empty($input['same_pickup']) ? ['pickup_point_id', ...self::PIN_FIELDS] : []),
            ...(! empty($input['same_emergency']) ? self::EMERGENCY_FIELDS : []),
        ];

        foreach ($shared as $field) {
            $input[$field] = $request->input($field);
        }

        $files = array_filter([
            'border_pass_front' => $request->file("companions.{$key}.border_pass_front"),
            'border_pass_back' => $request->file("companions.{$key}.border_pass_back"),
        ]);

        return Request::create($request->url(), 'POST', $input, [], $files, ['REMOTE_ADDR' => $request->ip()]);
    }

    /**
     * สองคนในฟอร์มเดียวกันเลือกที่นั่งเดียวกัน หรือใส่ชื่อซ้ำกัน
     *
     * @param  array<int, array<string, mixed>>  $inputs
     * @return array<string, array<int, string>>
     */
    private function clashErrors(Request $request, array $inputs): array
    {
        $errors = [];
        $seats = [];
        $names = [];

        foreach (['' => ['seat_id' => $request->input('seat_id'), 'name' => $request->input('name')]] + $inputs as $key => $input) {
            $prefix = $key === '' ? '' : "companions.{$key}.";
            $seat = is_scalar($input['seat_id'] ?? null) ? (string) $input['seat_id'] : '';
            $name = is_scalar($input['name'] ?? null) ? CustomerIntakePerson::compactName((string) $input['name']) : '';

            if ($seat !== '' && isset($seats[$seat])) {
                $errors["{$prefix}seat_id"] = [__('ที่นั่ง :seat เลือกซ้ำกันสองคน กรุณาเลือกคนละที่นั่ง', ['seat' => $seat])];
            }
            // ชื่อเดียวกัน = ระบบถือว่าเป็นคนเดียวกัน ข้อมูลคนแรกจะถูกเขียนทับหายไป
            if ($name !== '' && isset($names[$name])) {
                $errors["{$prefix}name"] = [__('ชื่อนี้ซ้ำกับคนอื่นที่กรอกไว้ในฟอร์มเดียวกัน')];
            }

            $seats[$seat] = true;
            $names[$name] = true;
        }

        return $errors;
    }

    /**
     * ชื่อที่ใช้ขอบคุณหลังส่ง — เห็นครั้งเดียวเฉพาะเบราว์เซอร์ที่เพิ่งกด
     *
     * @param  array<string, mixed>  $lead
     * @param  array<int, array<string, mixed>>  $companions
     */
    private function filledNames(array $lead, array $companions): string
    {
        return implode(', ', [$lead['name'], ...array_column($companions, 'name')]);
    }

    /**
     * ปักหมุดจุดรับเองในรอบนี้ได้ไหม และได้แบบไหน — null = ไม่มีให้ปัก
     *
     * กติกาเดียวกับขั้นเลือกจุดรับของหน้าจองปกติ (resources/js/lib/pickupZone.js
     * hasPickupStep): จอยทริปกับรอบบินไม่มีรถไปรับ ทริปที่ไม่มีจุดรับและไม่ได้รับที่
     * โรงแรมก็ไม่มีอะไรให้ปัก
     *
     * @return array{required: bool, hotel: bool, zone: array<int, array{0: float, 1: float}>|null, outside_fee: float|null, lat: float, lng: float}|null
     */
    private function pinOptions(?TripSchedule $schedule, bool $joinTrip = false): ?array
    {
        $trip = $schedule?->trip;
        if (! $trip || $joinTrip || $schedule->isFlight()) {
            return null;
        }

        $points = $this->pickupChoices($schedule);
        $hotel = $trip->isHotelPickup();
        if ($points->isEmpty() && ! $hotel && $trip->type !== 'trekking') {
            return null;
        }

        $zone = $hotel ? PickupZone::normalize($trip->pickup_zone) : null;
        $near = $points->first(fn (SchedulePickupPoint $point) => $point->latitude && $point->longitude);

        return [
            'required' => $hotel && $points->isEmpty(),
            'hotel' => $hotel,
            'zone' => $zone,
            'outside_fee' => $hotel && $trip->pickup_outside_fee !== null ? (float) $trip->pickup_outside_fee : null,
            // แผนที่เปิดมาที่เขตรับ → จุดรับแรกของรอบ → กรุงเทพฯ
            'lat' => $zone ? array_sum(array_column($zone, 0)) / count($zone) : (float) ($near?->latitude ?? 13.7563),
            'lng' => $zone ? array_sum(array_column($zone, 1)) / count($zone) : (float) ($near?->longitude ?? 100.5018),
        ];
    }

    /**
     * ชุดกฎของ "หนึ่งคน" ใช้ร่วมกันทั้งหน้าลิงก์ทีมงาน หน้ากลุ่ม และเพื่อนที่กรอกให้
     *
     * @param  array<int, string>  $selectableSeats
     * @param  array<string, mixed>|null  $pin  {@see self::pinOptions}
     * @param  bool  $isCompanion  เพื่อนที่ผู้กรอกใส่ให้ — ไม่มีเบอร์/อีเมลของเขาก็ส่งได้
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function validatePerson(
        Request $request,
        ?TripSchedule $schedule,
        Collection $pickupPoints,
        ?TripSchedule $seatSchedule,
        array $selectableSeats,
        bool $seatRequired,
        ?array $pin,
        bool $isCompanion,
        array $extra = [],
    ): array {
        $wantsPin = $pin !== null && ($request->input('pickup_point_id') === self::PICKUP_PIN
            || ($pickupPoints->isEmpty() && ($pin['required'] || $request->filled('custom_pickup_lat') || $request->filled('custom_pickup_label'))));
        // ทริปต่างประเทศต้องได้เอกสารเดินทางตั้งแต่ตอนนี้ ไม่งั้นแอดมินก็ต้อง
        // กลับไปไล่ถามในแชทอยู่ดี ซึ่งคือปัญหาเดิมที่หน้านี้ตั้งใจแก้
        // (เว้นทริปที่ใช้ฉบับจริงหน้างาน และคนที่เลือกให้ทีมงานทำ Border Pass)
        $trip = $schedule?->trip;
        $passportRule = $trip?->passportRule() ?? 'nullable';

        // คนไทยยืนยันตัวด้วยบัตรประชาชน ชาวต่างชาติไม่มีบัตรนั้น ใช้พาสปอร์ตแทน —
        // ตรงกับ CreateBookingRequest ของหน้าจองปกติ ฟอร์มเก่าที่เปิดค้างไว้ก่อนมีปุ่ม
        // สัญชาติไม่ส่ง citizenship มา = คนไทยเหมือนเดิม
        $isThai = $request->input('citizenship') !== 'foreign';
        $request->merge([
            'nationality' => $isThai
                ? Countries::HOME
                : strtoupper(trim((string) $request->input('nationality'))),
        ]);

        // Border Pass ออกจากบัตรประชาชนไทย — ชาวต่างชาติใช้พาสปอร์ตเสมอ
        $offersBorderPass = (bool) $trip?->offersBorderPass();
        if (! $isThai) {
            $request->merge(['travel_document' => $offersBorderPass ? Trip::DOC_PASSPORT : null]);
        }

        // ทริปในประเทศ (หรือยังไม่รู้รอบ): ชาวต่างชาติทำประกันจากชื่ออังกฤษ + เลข
        // พาสปอร์ต ทริปต่างประเทศใช้กฎพาสปอร์ตของทริปตามเดิม
        $foreignInsurance = ! $isThai && ! $trip?->isInternational();
        $passportIdentityRule = $foreignInsurance ? 'required' : $passportRule;

        // ทุกช่องในฟอร์มนี้บังคับกรอก — ข้อมูลชุดนี้ไปทำประกันและใช้ดูแลลูกค้า
        // ระหว่างทริป ช่องที่ปล่อยว่างได้คือช่องที่ทีมงานต้องกลับไปไล่ถามในแชท
        // ซึ่งคือปัญหาเดิมที่หน้านี้ตั้งใจแก้ ช่องที่ "ไม่มีจริง ๆ" ก็มีปุ่มให้ตอบว่า
        // ไม่มี (แพ้อาหาร/โรคประจำตัว) และกรุ๊ปเลือดตอบว่าไม่ทราบได้ แต่ต้องตอบ
        $validated = $request->validate([
            'title' => ['required', Rule::in(['นาย', 'นาง', 'นางสาว'])],
            'nationality' => ['required', 'string', Rule::in(Nationalities::codes())],
            // ชื่อไทยตามบัตรส่งทำประกันได้เฉพาะคนไทย — ชาวต่างชาติกรอกชื่อตามพาสปอร์ต
            'name' => ['required', 'string', 'max:120', ...($isThai ? [new ThaiName] : [])],
            'nickname' => ['required', 'string', 'max:50'],
            'phone' => [$isCompanion ? 'nullable' : 'required', 'string', 'max:20'],
            // อีเมลบังคับกรอก — ใบเสร็จ กำหนดการ และอีเมลยืนยันการจองส่งทางนี้ทางเดียว
            'email' => [$isCompanion ? 'nullable' : 'required', 'email', 'max:120'],
            // ชาวต่างชาติไม่มีเลขบัตรประชาชนไทย — ทิ้งค่าที่อาจค้างมาจากเบราว์เซอร์
            'id_card' => $isThai ? ['required', 'string', 'max:20', new ThaiIdCard] : ['exclude'],
            'birth_date' => ['required', 'date', 'before:today'],
            // present ไม่ใช่ required — "ไม่ทราบ" เป็นคำตอบที่ยอมรับได้ (ค่าว่าง)
            // แต่ต้องเป็นการกดเลือก ไม่ใช่การข้ามไปเฉย ๆ
            'blood_group' => ['present', Rule::in(['A', 'B', 'AB', 'O', ''])],
            'name_en' => [$passportIdentityRule, 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z\s.\'-]+$/'],
            'passport_no' => [$passportIdentityRule, 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]{5,20}$/'],
            'passport_expires_at' => [$passportRule, 'nullable', 'date', 'after:today'],
            // คนไทยเลือก Border Pass ได้ ชาวต่างชาติถูกตั้งเป็นพาสปอร์ตไว้ด้านบนแล้ว
            'travel_document' => $offersBorderPass && $isThai
                ? ['required', Rule::in([Trip::DOC_PASSPORT, Trip::DOC_BORDER_PASS])]
                : ['nullable', Rule::in([Trip::DOC_PASSPORT, Trip::DOC_BORDER_PASS])],
            // ด่านขอรูปบัตรประชาชนหน้า/หลังเป็นหลักฐานทำ Border Pass
            'border_pass_front' => [
                ...($offersBorderPass ? ['required_if:travel_document,'.Trip::DOC_BORDER_PASS] : []),
                'nullable', 'file', 'mimes:'.implode(',', BookingDocumentService::ALLOWED_MIMES), 'max:'.BookingDocumentService::MAX_SIZE_KB,
            ],
            'border_pass_back' => [
                ...($offersBorderPass ? ['required_if:travel_document,'.Trip::DOC_BORDER_PASS] : []),
                'nullable', 'file', 'mimes:'.implode(',', BookingDocumentService::ALLOWED_MIMES), 'max:'.BookingDocumentService::MAX_SIZE_KB,
            ],
            'emergency_contact' => ['required', 'string', 'max:120'],
            'emergency_relation' => ['required', 'string', 'max:50'],
            'emergency_phone' => ['required', 'string', 'max:20'],
            'allergies' => ['required', 'string', 'max:500'],
            'health_notes' => ['required', 'string', 'max:500'],
            'halal_food' => ['required', 'boolean'],
            // ที่นั่งบังคับเลือกเฉพาะตอนที่ยังมีที่ให้เลือกจริง — รอบที่ที่นั่งถูกจอง
            // ไปหมดแล้วยังต้องรับข้อมูลลูกค้าไว้ได้ (ทีมงานเอาไปเสนอคิวรอ/รอบอื่น)
            'seat_id' => empty($selectableSeats)
                ? ['nullable', 'string', 'max:10']
                : [$seatRequired ? 'required' : 'nullable', Rule::in($selectableSeats)],
            // รอบที่มีจุดรับ ต้องเลือกให้ครบทุกคน — คนที่รู้ว่าตัวเองขึ้นที่ไหนคือ
            // เจ้าตัว ไม่ใช่คนที่กดลิงก์มาก่อน และราคาต่อคนก็ผูกกับจุดที่ขึ้น
            'pickup_point_id' => match (true) {
                $wantsPin => ['exclude'],
                $pickupPoints->isEmpty() => ['nullable', 'integer'],
                default => ['required', Rule::in($pickupPoints->pluck('id')->all())],
            },
            // ปักหมุดเองแทนจุดรับของรอบ — ไม่ได้เลือกทางนี้ ค่าที่ค้างในฟอร์มต้องไม่ติดไป
            ...($wantsPin ? [
                'custom_pickup_label' => ['required', 'string', 'max:255'],
                'custom_pickup_lat' => ['required', 'numeric', 'between:-90,90', $this->insideServiceZone($request, $schedule)],
                'custom_pickup_lng' => ['required', 'numeric', 'between:-180,180'],
                'custom_pickup_note' => ['nullable', 'string', 'max:1000'],
            ] : array_fill_keys(self::PIN_FIELDS, ['exclude'])),
            // อุปกรณ์เช่าเป็นของที่ "ไม่เอาก็ได้" ต่างจากช่องอื่นในฟอร์มนี้ — ส่งมาเป็น
            // key ของรายการ → จำนวน คนที่ไม่เช่าอะไรเลยส่งศูนย์มาทั้งชุดหรือไม่ส่งเลย
            'rentals' => ['nullable', 'array'],
            'rentals.*' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_RENTAL_QUANTITY],
            ...$extra,
        ], [
            'title.required' => __('กรุณาเลือกคำนำหน้า'),
            'title.in' => __('กรุณาเลือกคำนำหน้า'),
            'name.required' => __('กรุณากรอกชื่อ-นามสกุล'),
            'nickname.required' => __('กรุณากรอกชื่อเล่น (ทีมงานใช้เรียกหน้างาน)'),
            'id_card.required' => __('กรุณากรอกเลขบัตรประชาชน (ใช้ทำประกันการเดินทาง)'),
            'nationality.required' => __('กรุณาเลือกสัญชาติ'),
            'nationality.in' => __('กรุณาเลือกสัญชาติ'),
            'birth_date.required' => __('กรุณาระบุวันเกิด (ใช้ทำประกันการเดินทาง)'),
            'blood_group.present' => __('กรุณาเลือกกรุ๊ปเลือด เลือก "ไม่ทราบ" ได้ถ้าไม่แน่ใจ'),
            'emergency_contact.required' => __('กรุณากรอกผู้ติดต่อฉุกเฉิน'),
            'emergency_relation.required' => __('กรุณาระบุว่าผู้ติดต่อเป็นอะไรกับคุณ'),
            'emergency_phone.required' => __('กรุณากรอกเบอร์ผู้ติดต่อฉุกเฉิน'),
            'allergies.required' => __('กรุณากรอกการแพ้อาหาร/ยา กดปุ่ม "ไม่มี" ได้ถ้าไม่มี'),
            'health_notes.required' => __('กรุณากรอกโรคประจำตัว/หมายเหตุสุขภาพ กดปุ่ม "ไม่มี" ได้ถ้าไม่มี'),
            'halal_food.required' => __('กรุณาเลือกว่าต้องการอาหารฮาลาลหรือไม่'),
            'seat_id.required' => __('กรุณาเลือกที่นั่งของคุณ'),
            'seat_id.in' => __('ที่นั่งที่เลือกเพิ่งถูกใช้ไปแล้ว กรุณาเลือกที่นั่งอื่น'),
            'pickup_point_id.required' => __('กรุณาเลือกจุดขึ้นรถ'),
            'pickup_point_id.in' => __('จุดขึ้นรถนี้ไม่อยู่ในรอบเดินทางนี้'),
            'custom_pickup_label.required' => $pin && $pin['hotel']
                ? __('กรุณากรอกชื่อโรงแรมหรือที่พัก')
                : __('กรุณาระบุชื่อจุดรับที่ปักหมุด'),
            'custom_pickup_lat.required' => __('กรุณาปักหมุดตำแหน่งจุดรับบนแผนที่'),
            'custom_pickup_lat.numeric' => __('ตำแหน่งที่ปักหมุดไม่ถูกต้อง กรุณาเลื่อนแผนที่แล้วปักใหม่'),
            'custom_pickup_lat.between' => __('ตำแหน่งที่ปักหมุดไม่ถูกต้อง กรุณาเลื่อนแผนที่แล้วปักใหม่'),
            'consent_companions.accepted' => __('กรุณายืนยันว่าเพื่อนอนุญาตให้ส่งข้อมูลแล้ว'),
            'rentals.*.max' => __('เช่าอุปกรณ์ชิ้นเดียวกันได้สูงสุด ').self::MAX_RENTAL_QUANTITY.__(' ชิ้น กรุณาทักทีมงานถ้าต้องการมากกว่านี้'),
            'phone.required' => __('กรุณากรอกเบอร์โทรศัพท์'),
            'email.required' => __('กรุณากรอกอีเมล'),
            'email.email' => __('รูปแบบอีเมลไม่ถูกต้อง'),
            'birth_date.before' => __('วันเกิดต้องเป็นวันในอดีต'),
            'consent.accepted' => __('กรุณายินยอมให้เก็บข้อมูลก่อนส่ง'),
            'name_en.required' => __('กรุณากรอกชื่อ-สกุลภาษาอังกฤษให้ตรงกับหน้าพาสปอร์ต'),
            'name_en.regex' => __('ชื่อ-สกุลภาษาอังกฤษต้องเป็นตัวอักษรภาษาอังกฤษเท่านั้น'),
            'passport_no.required' => $foreignInsurance
                ? __('กรุณากรอกเลขที่พาสปอร์ต (ใช้ทำประกันการเดินทาง)')
                : __('กรุณากรอกเลขที่พาสปอร์ต'),
            'passport_no.regex' => __('เลขที่พาสปอร์ตไม่ถูกต้อง'),
            'passport_expires_at.required' => __('กรุณาระบุวันหมดอายุพาสปอร์ต'),
            'passport_expires_at.after' => __('พาสปอร์ตหมดอายุแล้ว'),
            'travel_document.required' => __('กรุณาเลือกว่ามีพาสปอร์ตหรือให้ทีมงานทำ Border Pass'),
            'border_pass_front.required_if' => __('กรุณาแนบรูปบัตรประชาชนด้านหน้า ด่านใช้เป็นหลักฐานทำ Border Pass'),
            'border_pass_back.required_if' => __('กรุณาแนบรูปบัตรประชาชนด้านหลัง ด่านใช้เป็นหลักฐานทำ Border Pass'),
            'border_pass_front.mimes' => __('บัตรประชาชนรองรับไฟล์รูปภาพ และ PDF เท่านั้น'),
            'border_pass_back.mimes' => __('บัตรประชาชนรองรับไฟล์รูปภาพ และ PDF เท่านั้น'),
            'border_pass_front.max' => __('ไฟล์บัตรประชาชนต้องไม่เกิน 10 MB'),
            'border_pass_back.max' => __('ไฟล์บัตรประชาชนต้องไม่เกิน 10 MB'),
        ]);

        // ที่นั่งเป็นของ "คัน" ไม่ใช่ของรอบ — คันมาจากฝั่งเรา ไม่ใช่จากเบราว์เซอร์
        // รอบที่ไม่มีอะไรให้เลือก ค่าที่หลุดมาจากฟอร์มเก่าต้องไม่ติดไปด้วย
        if (empty($selectableSeats)) {
            unset($validated['seat_id']);
        } elseif (filled($validated['seat_id'] ?? null) && $seatSchedule) {
            $validated['seat_vehicle_option_id'] = (int) ($this->seats->defaultOption($seatSchedule)?->id ?? 0);
        }

        // แช่ราคาที่ลูกค้าเห็นตอนกรอกไว้กับตัวเลือก — แคตตาล็อกถูกแก้ทีหลังได้ และ
        // ยอดที่ทีมงานแจ้งกลับต้องอ้างได้ว่าคิดจากราคาไหน (ยอดจริงคิดใหม่ตอนเปิดใบจอง)
        $validated['selected_rentals'] = TripRentalItems::snapshotSelection(
            (array) ($validated['rentals'] ?? []),
            $this->rentalChoices($schedule),
        );
        unset($validated['rentals']);

        // ไอพีเก็บคู่กับความยินยอม ไม่ได้เอาไปทำอย่างอื่น
        return [...$validated, 'consent_ip' => $request->ip()];
    }

    /** ทริปรับที่โรงแรมที่ไม่รับนอกเขต — บอกตั้งแต่ตอนกรอก ไม่ใช่ไปตกตอนกดจอง */
    private function insideServiceZone(Request $request, ?TripSchedule $schedule): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request, $schedule) {
            $lng = $request->input('custom_pickup_lng');
            $trip = $schedule?->trip;

            if (! $trip?->isHotelPickup() || ! is_numeric($value) || ! is_numeric($lng)) {
                return;
            }

            if (! $trip->pickupZoneCheck((float) $value, (float) $lng)['allowed']) {
                $fail(__('ที่พักนี้อยู่นอกเขตรับส่งของทริปนี้ กรุณาเลือกที่พักในเขตบนแผนที่ หรือทักทีมงาน'));
            }
        };
    }

    /** เกณฑ์ 6 เดือนเดียวกับตอนจอง — ตกตั้งแต่ตอนนี้ดีกว่าไปตกตอนออกตั๋ว */
    private function passportWindowError(array $data, ?TripSchedule $schedule): ?string
    {
        if (! $schedule?->trip?->needsPassportFor($data['travel_document'] ?? null, $data['nationality'] ?? Countries::HOME)
            || blank($data['passport_expires_at'] ?? null)) {
            return null;
        }

        $departure = $schedule->departure_date;
        if ($departure && Carbon::parse($data['passport_expires_at'])->lt($departure->copy()->addMonths(6))) {
            return __('พาสปอร์ตต้องมีอายุเหลืออย่างน้อย 6 เดือนนับจากวันเดินทาง');
        }

        return null;
    }

    /**
     * อุปกรณ์ให้เช่าของทริปที่รอบนี้อยู่ — ว่างเปล่าเมื่อยังไม่รู้รอบ หรือทริปไม่มีให้เช่า
     *
     * อ่านผ่าน rentalItems() เสมอ ไม่ใช่คอลัมน์ดิบ เพื่อให้ key/ลำดับตรงกับที่
     * ฝั่งจอง (TripResource, BookingService) เห็น
     *
     * @return array<int, array<string, mixed>>
     */
    private function rentalChoices(?TripSchedule $schedule): array
    {
        return $schedule?->trip?->rentalItems() ?? [];
    }

    /**
     * จุดขึ้นรถที่เลือกได้ของรอบนี้ — ว่างเปล่าเมื่อยังไม่รู้รอบ หรือรอบนี้ไม่มีจุดรับ
     * (รอบที่บินไปใช้จุดนัดพบที่สนามบินแทน ไม่มีอะไรให้เลือก)
     *
     * @return Collection<int, SchedulePickupPoint>
     */
    private function pickupChoices(?TripSchedule $schedule, bool $joinTrip = false): Collection
    {
        // จอยทริป = เดินทางไปเอง ไม่มีรถของเราให้ขึ้น การถามจุดขึ้นรถจึงไม่ใช่แค่
        // เกินจำเป็น แต่ทำให้ลูกค้าเข้าใจผิดว่ามีรถไปรับ
        if (! $schedule || $joinTrip || $schedule->isFlight()) {
            return collect();
        }

        return $schedule->pickupPoints()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * รอบนี้ยังรับกลุ่มแบบนี้ได้ไหม
     *
     * ลิงก์แบบ ask ยังไม่รู้ว่าลูกค้าจะเลือกอะไร ผ่านถ้าทางใดทางหนึ่งยังเปิด —
     * รอบที่รถเต็มแต่โควตาจอยยังว่างคือกรณีที่ต้องไม่หายไปจากลิสต์
     */
    private function roundOpenFor(TripSchedule $schedule, string $type): bool
    {
        if ($type === IntakeLink::TYPE_ASK) {
            return $schedule->acceptsNewCustomers() || $schedule->acceptsNewCustomers(true);
        }

        return $schedule->acceptsBookingType($type);
    }

    /** รอบที่ยังรับคนได้จริง — ใช้กับลิงก์กลางที่ไม่ผูกรอบ */
    private function openSchedules(string $type = IntakeLink::TYPE_NORMAL)
    {
        return TripSchedule::with('trip')
            ->where('status', 'open')
            ->whereDate('departure_date', '>=', now('Asia/Bangkok')->toDateString())
            ->orderBy('departure_date')
            ->limit(60)
            ->get()
            // รอบที่เต็มแล้วไม่ควรอยู่ในลิสต์ให้เลือก — เลือกไปก็ได้คำตอบเดียวกัน
            // ลิงก์จอยทริปเห็นเฉพาะรอบที่เปิดจอย ด้วยเหตุผลเดียวกัน
            ->filter(fn (TripSchedule $schedule) => $schedule->trip !== null && $this->roundOpenFor($schedule, $type))
            ->values();
    }

    /** รอบอื่นของทริปเดียวกัน — ทางออกให้ลูกค้าที่เปิดลิงก์ของรอบที่เต็มไปแล้ว */
    private function siblingRounds(TripSchedule $schedule, string $type = IntakeLink::TYPE_NORMAL)
    {
        return TripSchedule::with('trip')
            ->where('trip_id', $schedule->trip_id)
            ->whereKeyNot($schedule->id)
            ->where('status', 'open')
            ->whereDate('departure_date', '>=', now('Asia/Bangkok')->toDateString())
            ->orderBy('departure_date')
            ->limit(12)
            ->get()
            ->filter(fn (TripSchedule $other) => $other->trip !== null && $this->roundOpenFor($other, $type))
            ->values();
    }

    private function pickSchedule(mixed $scheduleId, string $type = IntakeLink::TYPE_NORMAL): ?TripSchedule
    {
        if (blank($scheduleId)) {
            return null; // ลูกค้ายังไม่เลือกรอบก็รับข้อมูลไว้ก่อน แอดมินผูกรอบให้ทีหลังได้
        }

        // ถามฐานข้อมูลตรง ๆ ไม่ใช่ค้นจากลิสต์ที่ตัดมา 60 แถว ไม่งั้นรอบที่อยู่
        // ไกลออกไปจะถูกปัดทิ้งเงียบ ๆ กลายเป็นข้อมูลที่ไม่ผูกรอบโดยไม่มีใครรู้
        $schedule = TripSchedule::with('trip')
            ->where('status', 'open')
            ->whereDate('departure_date', '>=', now('Asia/Bangkok')->toDateString())
            ->find((int) $scheduleId);

        return $schedule && $this->roundOpenFor($schedule, $type) ? $schedule : null;
    }

    private function resolveLink(string $token): IntakeLink
    {
        $link = IntakeLink::with('schedule.trip')->where('token', $token)->first();

        if (! $link || ! $link->is_active) {
            throw new NotFoundHttpException(__('ลิงก์นี้ใช้ไม่ได้แล้ว'));
        }

        return $link;
    }

    private function resolveIntake(string $token): CustomerIntake
    {
        $intake = CustomerIntake::with('schedule.trip')->where('token', $token)->first();

        if (! $intake) {
            throw new NotFoundHttpException(__('ลิงก์นี้ใช้ไม่ได้แล้ว'));
        }

        return $intake;
    }
}
