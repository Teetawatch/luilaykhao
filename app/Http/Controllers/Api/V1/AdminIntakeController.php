<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomerIntake;
use App\Models\CustomerIntakePerson;
use App\Models\IntakeLink;
use App\Models\TripSchedule;
use App\Services\IntakeBookingService;
use App\Services\IntakeSeatService;
use App\Services\QrCodeService;
use App\Support\Countries;
use App\Support\Nationalities;
use App\Support\TripRentalItems;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ฝั่งแอดมินของ "ลิงก์เก็บข้อมูลลูกค้า" — ออกลิงก์ ดูของที่กรอกเข้ามา แล้วดึงไปจอง
 *
 * ข้อมูลอ่อนไหว (เลขบัตร/แพ้อาหาร/โรคประจำตัว) ถอดรหัสให้เฉพาะตอนเปิดดูรายกลุ่ม
 * ไม่ส่งไปกับหน้ารายการ เพราะหน้ารายการโหลดทีละ 20 กลุ่มและไม่มีใครต้องใช้
 */
class AdminIntakeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly IntakeSeatService $seats,
        private readonly IntakeBookingService $bookings,
    ) {}

    // ── ลิงก์ ────────────────────────────────────────────────────────────

    public function links(): JsonResponse
    {
        $links = IntakeLink::with('schedule.trip')
            ->withCount('intakes')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->get()
            ->map(fn (IntakeLink $link) => $this->linkPayload($link));

        return $this->success($links);
    }

    public function storeLink(Request $request): JsonResponse
    {
        $data = $request->validate([
            'trip_schedule_id' => ['nullable', 'exists:trip_schedules,id'],
            'booking_type' => ['nullable', Rule::in(IntakeLink::TYPES)],
            'label' => ['nullable', 'string', 'max:100'],
        ]);

        $bookingType = $data['booking_type'] ?? IntakeLink::TYPE_NORMAL;

        // ออกลิงก์จอยทริปกับรอบที่ไม่ได้เปิดจอยไว้ = ลิงก์ที่พาลูกค้าไปสู่สิ่งที่
        // ขายไม่ได้ ปฏิเสธตั้งแต่ตอนสร้าง ดีกว่าให้รู้ตอนลูกค้ากรอกมาแล้ว
        if ($bookingType !== IntakeLink::TYPE_NORMAL && ! empty($data['trip_schedule_id'])) {
            $schedule = TripSchedule::find($data['trip_schedule_id']);
            if ($schedule && ! $schedule->join_trip_enabled) {
                return $this->error('รอบนี้ยังไม่ได้เปิดจอยทริป — เปิดที่หน้ารอบเดินทางก่อน หรือออกลิงก์แบบจองปกติ', 422);
            }
        }

        $link = new IntakeLink([
            'trip_schedule_id' => $data['trip_schedule_id'] ?? null,
            'booking_type' => $bookingType,
            'label' => $data['label'] ?? null,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);
        $link->token = IntakeLink::mintToken();
        $link->save();

        return $this->success(
            $this->linkPayload($link->load('schedule.trip')->loadCount('intakes')),
            'สร้างลิงก์แล้ว ส่งให้ลูกค้ากรอกได้เลย',
            201,
        );
    }

    public function updateLink(Request $request, int $id): JsonResponse
    {
        $link = IntakeLink::findOrFail($id);

        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // ปิดลิงก์ทำให้ลิงก์ที่ส่งไปแล้วใช้ไม่ได้ทันที แต่ข้อมูลที่กรอกมาแล้วยังอยู่
        $link->fill($data)->save();

        return $this->success($this->linkPayload($link->load('schedule.trip')->loadCount('intakes')), 'บันทึกแล้ว');
    }

    /**
     * QR ของลิงก์ — ช่องทางที่คัดลอก URL ไม่ได้ (rich menu ไลน์, สตอรี่ไอจี,
     * ป้ายหน้าบูธ, นามบัตร) ต้องการรูป ไม่ใช่ข้อความ
     */
    public function linkQr(int $id, QrCodeService $qr): JsonResponse
    {
        $link = IntakeLink::findOrFail($id);
        $url = $link->publicUrl();

        // ตัด XML declaration หัวไฟล์ออก — ฝั่งหน้าเว็บฝัง SVG นี้ลงใน HTML ตรง ๆ
        // ตัว declaration จะถูก parser มองเป็น comment เปล่า ๆ ที่ไม่มีประโยชน์
        $svg = preg_replace('/^<\?xml[^>]*>\s*/', '', $qr->svg($url, 420));

        return $this->success([
            'url' => $url,
            'label' => $link->label,
            'svg' => $svg,
        ]);
    }

    public function destroyLink(int $id): JsonResponse
    {
        $link = IntakeLink::findOrFail($id);
        // ข้อมูลลูกค้าที่เข้ามาทางลิงก์นี้ไม่ถูกลบตาม (intake_link_id เป็น null แทน)
        $link->delete();

        return $this->success(null, 'ลบลิงก์แล้ว');
    }

    // ── ข้อมูลที่ลูกค้ากรอกเข้ามา ────────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $query = CustomerIntake::with(['schedule.trip', 'link', 'booking'])
            ->withCount('people');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($scheduleId = $request->input('schedule_id')) {
            $query->where('trip_schedule_id', $scheduleId);
        }

        if ($bookingType = $request->input('booking_type')) {
            $query->where('booking_type', $bookingType);
        }

        if ($search = trim((string) $request->input('search'))) {
            $digits = preg_replace('/\D/', '', $search) ?? '';
            $query->where(function ($q) use ($search, $digits) {
                $q->where('contact_name', 'like', "%{$search}%");
                if ($digits !== '') {
                    $q->orWhere('contact_phone', 'like', "%{$digits}%");
                }
            });
        }

        $intakes = $query->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate(min((int) $request->input('per_page', 20), 100));

        $items = collect($intakes->items())->map(fn (CustomerIntake $intake) => $this->summaryPayload($intake));

        return $this->paginated(
            $intakes->setCollection($items),
            'สำเร็จ',
            ['new_count' => CustomerIntake::where('status', 'new')->count()],
        );
    }

    public function show(int $id): JsonResponse
    {
        $intake = CustomerIntake::with(['schedule.trip', 'link', 'booking', 'people.pickupPoint'])->findOrFail($id);

        // สถานะที่นั่ง ณ ตอนนี้ ไม่ใช่ตอนที่ลูกค้ากรอก — ที่นั่งในฟอร์มไม่ถูกล็อก
        // ระหว่างที่กลุ่มนี้รออยู่ อาจมีคนจองและจ่ายเงินตัดหน้าไปแล้ว ซึ่งได้สิทธิ์ก่อน
        $seatStates = collect($this->seats->mapFor($intake->schedule, $intake->isJoinTrip())['seats'] ?? [])
            ->keyBy('id');

        $taken = $intake->people
            ->filter(fn ($person) => filled($person->seat_id))
            ->filter(fn ($person) => ! in_array(
                $seatStates[$person->seat_id]['state'] ?? 'booked',
                ['available', 'claimed'],
                true,
            ));

        $rentals = TripRentalItems::mergeSelections($intake->people->map->rentals());
        $estimate = $this->bookings->estimate($intake);

        return $this->success([
            ...$this->summaryPayload($intake),
            'note' => $intake->note,
            'group_url' => $intake->groupUrl(),
            // ชุดที่หน้า "จองแทนลูกค้า" เอาไปเติมฟอร์มผู้โดยสารได้ตรง ๆ
            'passengers' => $intake->people->map->toPassengerPayload()->values(),
            // ที่นั่งเรียงตรงกับ passengers ทีละคน — หน้าจองแทนลูกค้าเอาไปติ๊กบนผัง
            // ให้เลย ไม่ใช่ให้แอดมินอ่านแล้วไล่คลิกเอง
            'seats' => $intake->people->map(fn ($person) => $person->seat_id)->values(),
            'seat_vehicle_option_id' => (int) ($intake->people
                ->firstWhere(fn ($person) => filled($person->seat_id))?->seat_vehicle_option_id ?? 0),
            // อุปกรณ์เช่าของทั้งกลุ่มรวมเป็นชุดเดียว — ใบจองมีรายการเช่าชุดเดียวต่อใบ
            // ไม่ใช่รายคน หน้าจองแทนลูกค้าจึงรับชุดนี้ไปตั้งจำนวนบนฟอร์มได้ตรง ๆ
            'rentals' => $rentals,
            'rentals_total' => round(array_sum(array_column($rentals, 'total_price')), 2),
            // โค้ดส่วนลดและค่ารับนอกเขตที่ลูกค้าเห็นบนหน้ากลุ่ม — หักและบวกให้เองเฉพาะ
            // ตอนลูกค้ากดจองเอง ทีมงานที่จองแทนต้องรู้ก่อนว่ายอดจะไม่ตรงกับที่ลูกค้าเห็น
            'promo' => $estimate['promo'] ?? null,
            'pickup_fee' => $estimate['pickup_fee'] ?? 0,
            // ที่นั่งที่ลูกค้าเลือกไว้แล้วถูกใช้ไป — ต้องเห็นก่อนกดดึงไปจอง
            'seat_conflicts' => $taken->map(fn ($person) => [
                'name' => $person->name,
                'seat_id' => $person->seat_id,
            ])->values(),
            'people' => $intake->people->map(fn ($person) => [
                'id' => $person->id,
                'is_lead' => $person->is_lead,
                'name' => $person->name,
                'nickname' => $person->nickname,
                'phone' => $person->phone,
                'filled_at' => $person->created_at?->toIso8601String(),
                // หลักฐานความยินยอม PDPA — ต้องหยิบให้ได้ตอนมีคนถาม
                'consent_at' => $person->consent_at?->toIso8601String(),
                // จุดขึ้นรถที่เจ้าตัวเลือกเอง — คนละคนในกลุ่มขึ้นคนละจุดได้
                'pickup_label' => $person->pickupPoint?->pickup_location,
                // หมุดที่เจ้าตัวปักเอง — ทีมงานเปิดแผนที่ดูได้ว่ารถเข้าถึงไหม
                'pickup_pin' => $person->pickupPin(),
                // ที่นั่งที่เจ้าตัวเลือกไว้ + ยังใช้ได้อยู่ไหม
                'seat_id' => $person->seat_id,
                'seat_lost' => filled($person->seat_id) && $taken->contains($person),
                // อุปกรณ์ที่คนนี้ขอเช่า — ยอดรวมของกลุ่มอยู่ด้านบนแล้ว ตรงนี้ไว้ตอบ
                // คำถามหน้างานว่า "ถุงนอนใบนี้ของใคร" ตอนแจกของ
                'rentals' => $person->rentals(),
                // ทริปที่ให้เลือก Border Pass — ทีมงานต้องยื่นทำให้คนนี้ไหม
                'travel_document' => $intake->schedule?->trip?->resolveTravelDocument($person->travel_document, $person->nationality ?: 'TH'),
                'has_passport' => filled($person->passport_no),
                // ชาวต่างชาติไม่มีเลขบัตรประชาชน ใช้พาสปอร์ตทำประกันแทน — ทีมงานต้องรู้
                // ก่อนดึงไปจอง (null = คนไทย)
                'nationality_label' => filled($person->nationality) && $person->nationality !== Countries::HOME
                    ? Nationalities::label($person->nationality, 'th')
                    : null,
            ])->values(),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $intake = CustomerIntake::findOrFail($id);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(['new', 'booked', 'archived'])],
            'trip_schedule_id' => ['nullable', 'exists:trip_schedules,id'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:40'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        // ดึงกลับมาเป็น "ยังไม่ได้จอง" ไม่ใช่แค่เปลี่ยนตัวอักษรในคอลัมน์ — ต้องล้าง
        // ร่องรอยการแปลงเป็นการจองและเริ่มนับอายุการเก็บใหม่ด้วย {@see CustomerIntake::reopen()}
        if (($data['status'] ?? null) === 'new') {
            $intake->reopen();
            unset($data['status']);
        }

        $intake->fill($data)->save();

        return $this->success($this->summaryPayload($intake->fresh(['schedule.trip', 'link', 'booking'])->loadCount('people')), 'บันทึกแล้ว');
    }

    public function destroy(int $id): JsonResponse
    {
        $intake = CustomerIntake::findOrFail($id);
        // cascade ลบคนให้ในฐานข้อมูล แต่ไม่ลบรูปบัตรบนดิสก์
        CustomerIntakePerson::purgeIdFilesOf([$intake->id]);
        $intake->delete();

        return $this->success(null, 'ลบข้อมูลลูกค้ากลุ่มนี้แล้ว');
    }

    public function destroyPerson(int $id, int $personId): JsonResponse
    {
        $intake = CustomerIntake::findOrFail($id);
        // ลบผ่านโมเดล — รูปบัตรประชาชนของคนนี้ (ถ้ามี) ถูกลบตามไปด้วย
        $intake->people()->where('id', $personId)->get()->each->delete();

        return $this->success(null, 'ลบผู้เดินทางคนนี้แล้ว');
    }

    /** จำนวนที่ยังไม่ได้จัดการ — ป้ายตัวเลขบนเมนูซ้าย */
    public function summary(): JsonResponse
    {
        return $this->success(['new_count' => CustomerIntake::where('status', 'new')->count()]);
    }

    /** @return array<string, mixed> */
    private function linkPayload(IntakeLink $link): array
    {
        $schedule = $link->schedule;

        return [
            'id' => $link->id,
            'token' => $link->token,
            'url' => $link->publicUrl(),
            'label' => $link->label,
            'is_active' => $link->is_active,
            'uses_count' => $link->uses_count,
            'intakes_count' => $link->intakes_count ?? 0,
            'last_used_at' => $link->last_used_at?->toIso8601String(),
            'trip_schedule_id' => $link->trip_schedule_id,
            // จองปกติ / จอยทริป / ให้ลูกค้าเลือกเอง — ตัวลิงก์เป็นคนตัดสิน ฟอร์ม
            // จึงถามหรือไม่ถามตามนี้ และข้อความที่ทีมงานก๊อปไปวางก็ต่างกัน
            'booking_type' => $link->booking_type,
            'schedule_join_trip_enabled' => (bool) $schedule?->join_trip_enabled,
            'schedule_join_trip_price' => $schedule?->join_trip_price,
            'schedule_label' => $schedule
                ? trim(($schedule->trip?->title ?? 'รอบเดินทาง').' · '.$schedule->departureLabelShort())
                : null,
            // ชิ้นส่วนแยกของป้ายเดียวกัน — หน้าแอดมินมีรอบเยอะจนอ่านเป็นบรรทัด
            // ข้อความไม่ทัน จึงวาดเป็นการ์ดรูป+วันที่แทน
            'schedule_trip_title' => $schedule?->trip?->title,
            'schedule_departure_date' => $schedule?->departure_date?->toDateString(),
            'schedule_image' => $schedule?->trip?->thumbnail_image ?: $schedule?->trip?->cover_image,
        ];
    }

    /** @return array<string, mixed> */
    private function summaryPayload(CustomerIntake $intake): array
    {
        $schedule = $intake->schedule;

        return [
            'id' => $intake->id,
            'status' => $intake->status,
            'contact_name' => $intake->contact_name,
            'contact_phone' => $intake->contact_phone,
            'contact_email' => $intake->contact_email,
            'party_size' => $intake->party_size,
            'filled_count' => $intake->people_count ?? $intake->people()->count(),
            'source' => $intake->source,
            // ใบจองหนึ่งใบเป็นได้ประเภทเดียว หน้ารายการจึงต้องแยกให้เห็นก่อนกด
            // "ดึงไปจอง" ไม่ใช่ไปรู้เอาตอนอยู่ในฟอร์มจองแล้ว
            'booking_type' => $intake->booking_type,
            'note_excerpt' => $intake->note ? mb_substr($intake->note, 0, 120) : null,
            'trip_schedule_id' => $intake->trip_schedule_id,
            'trip_id' => $schedule?->trip_id,
            'schedule_label' => $schedule
                ? trim(($schedule->trip?->title ?? 'รอบเดินทาง').' · '.$schedule->departureLabelShort())
                : null,
            'departure_date' => $schedule?->departure_date?->toDateString(),
            'link_label' => $intake->link?->label,
            'booking_id' => $intake->booking_id,
            // ใบจองที่เคยดึงกลุ่มนี้ไปเปิด — หน้ารายการต้องบอกได้ว่ามันจบยังไง
            // กลุ่มที่กลับมาอยู่ "ยังไม่ได้จอง" ทั้งที่มีเลขใบจองติดอยู่ = ใบนั้นล่ม
            'booking_ref' => $intake->booking?->booking_ref,
            'booking_status' => $intake->booking?->status,
            'reopened' => $intake->wasReopened(),
            // ใบล่าสุดลูกค้ากดจองเองจากลิงก์กลุ่ม — ทีมงานไม่ต้องดึงไปจองซ้ำ และถ้าใบนั้น
            // ล่ม แปลว่าลูกค้าตั้งใจจะจองแต่จ่ายไม่ทัน ควรโทรตาม
            'self_booked' => $intake->wasSelfBooked(),
            'self_booking_attempts' => (int) $intake->self_booking_attempts,
            'converted_at' => $intake->converted_at?->toIso8601String(),
            'last_activity_at' => $intake->last_activity_at?->toIso8601String(),
            'created_at' => $intake->created_at?->toIso8601String(),
        ];
    }
}
