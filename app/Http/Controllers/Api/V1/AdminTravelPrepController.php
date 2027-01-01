<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FlightStatusRequest;
use App\Models\BookingPassenger;
use App\Models\CountryContact;
use App\Models\TravelFile;
use App\Models\TripSchedule;
use App\Services\FlightStatusService;
use App\Services\OnlineCheckInService;
use App\Services\TicketingService;
use App\Services\TravelHelpService;
use App\Services\TravelPrepBoardService;
use App\Services\TravelReadinessService;
use App\Services\TravelWalletService;
use App\Support\Countries;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** หน้าแอดมิน "เตรียมบิน" (/admin/travel-prep) */
class AdminTravelPrepController extends Controller
{
    use ApiResponse;

    public function __construct(
        private TravelPrepBoardService $board,
        private TravelWalletService $wallet,
        private TicketingService $ticketing,
        private TravelReadinessService $readiness,
        private TravelHelpService $help,
        private FlightStatusService $flights,
    ) {}

    public function index(): JsonResponse
    {
        return $this->success($this->board->rounds());
    }

    public function show(int $id): JsonResponse
    {
        return $this->success($this->board->round($this->schedule($id)));
    }

    /**
     * อัปโหลดหลายไฟล์ในครั้งเดียว: files[] คู่กับ passenger_ids[] ตามลำดับ
     * (ว่าง = ของทั้งรอบ)
     */
    public function storeFiles(Request $request, int $id): JsonResponse
    {
        $schedule = $this->schedule($id);
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.TravelWalletService::MAX_FILES_PER_UPLOAD],
            'files.*' => ['required', 'file', 'mimes:'.implode(',', TravelWalletService::ALLOWED_MIMES), 'max:'.TravelWalletService::MAX_SIZE_KB],
            'passenger_ids' => ['nullable', 'array'],
            'passenger_ids.*' => ['nullable', 'integer'],
            'kind' => ['required', Rule::in(array_keys(TravelFile::KINDS))],
            'title' => ['nullable', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        // ตรวจทุกคนก่อนเก็บไฟล์แรก — ผิดกลางทางแล้วค้างครึ่งชุด แอดมินจะอัปซ้ำทั้งหมด
        $ids = collect($data['passenger_ids'] ?? [])->filter()->unique();
        $valid = BookingPassenger::whereIn('id', $ids)
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $schedule->id)->whereIn('status', ['confirmed', 'completed']))
            ->count();
        if ($valid !== $ids->count()) {
            return $this->error('มีรายชื่อที่ไม่ได้อยู่ในรอบนี้แล้ว กรุณาโหลดหน้าใหม่', 422);
        }

        foreach ($data['files'] as $index => $file) {
            $passengerId = $data['passenger_ids'][$index] ?? null;
            $this->wallet->store($schedule, $file, $data, $passengerId ? (int) $passengerId : null, $request->user());
        }

        return $this->success($this->board->round($schedule), 'เก็บเอกสารแล้ว ยังไม่ได้แจ้งลูกค้า', 201);
    }

    public function destroyFile(int $fileId): JsonResponse
    {
        $file = TravelFile::with('schedule.trip')->findOrFail($fileId);
        $schedule = $file->schedule;
        $file->delete();

        return $this->success($this->board->round($schedule), 'ลบเอกสารแล้ว');
    }

    public function notifyFiles(int $id): JsonResponse
    {
        $schedule = $this->schedule($id);

        try {
            $count = $this->board->notifyNewFiles($schedule);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([...$this->board->round($schedule), 'notified' => $count], "แจ้งลูกค้าแล้ว {$count} คน");
    }

    public function ticketing(Request $request, int $id): JsonResponse
    {
        $schedule = $this->schedule($id);
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.passenger_id' => ['required', 'integer', 'distinct'],
            'rows.*.ticketed' => ['required', 'boolean'],
            'rows.*.pnr' => ['nullable', 'string', 'max:20'],
            'rows.*.ticket_no' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $this->ticketing->save($schedule, $data['rows'], $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->board->round($schedule), 'บันทึกสถานะตั๋วแล้ว');
    }

    public function readiness(Request $request, int $id): JsonResponse
    {
        $schedule = $this->schedule($id);
        $data = $request->validate([
            'passenger_id' => ['required', 'integer'],
            'item' => ['required', Rule::in(TravelReadinessService::CUSTOMER_ITEMS)],
            'status' => ['present', 'nullable', Rule::in(TravelReadinessService::TEAM_STATUSES)],
            'note' => ['nullable', 'string', 'max:300', 'required_if:status,problem'],
        ], ['note.required_if' => 'บอกลูกค้าด้วยว่ามีปัญหาอะไร']);

        $passenger = BookingPassenger::whereKey($data['passenger_id'])
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $schedule->id))
            ->firstOrFail();

        $this->readiness->setByTeam($schedule, $passenger, $data['item'], $data['status'], $data['note'] ?? null, $request->user());

        return $this->success($this->board->round($schedule), 'บันทึกแล้ว');
    }

    /** โรงแรม + กรมธรรม์ของรอบ */
    public function travelInfo(Request $request, int $id): JsonResponse
    {
        $schedule = $this->schedule($id);
        $data = $request->validate([
            'insurance' => ['nullable', 'array'],
            'insurance.company' => ['nullable', 'string', 'max:150'],
            'insurance.policy_no' => ['nullable', 'string', 'max:100'],
            'insurance.phone' => ['nullable', 'string', 'max:60'],
            'insurance.note' => ['nullable', 'string', 'max:500'],
            'hotels' => ['nullable', 'array', 'max:20'],
            'hotels.*.name' => ['required', 'string', 'max:200'],
            'hotels.*.name_local' => ['nullable', 'string', 'max:200'],
            'hotels.*.address' => ['nullable', 'string', 'max:500'],
            'hotels.*.address_local' => ['nullable', 'string', 'max:500'],
            'hotels.*.phone' => ['nullable', 'string', 'max:60'],
            'hotels.*.map_url' => ['nullable', 'url:http,https', 'max:500'],
            'hotels.*.dates' => ['nullable', 'string', 'max:100'],
            'arrival_meeting' => ['sometimes', 'nullable', 'array'],
            'arrival_meeting.point' => ['nullable', 'string', 'max:300', 'required_with:arrival_meeting.map_url,arrival_meeting.note'],
            'arrival_meeting.map_url' => ['nullable', 'url:http,https', 'max:500'],
            'arrival_meeting.note' => ['nullable', 'string', 'max:500'],
        ], ['arrival_meeting.point.required_with' => 'ใส่ว่านัดพบกันตรงไหน']);

        $this->help->save($schedule, $data);

        return $this->success($this->board->round($schedule), 'บันทึกที่พักและประกันแล้ว');
    }

    /** ทริปนี้ต้องเตรียมอะไรบ้าง — ใช้กับทุกรอบของทริป */
    public function tripPrep(Request $request, int $id): JsonResponse
    {
        $schedule = $this->schedule($id);
        $data = $request->validate([
            'visa' => ['required', 'in:auto,needed,none'],
            'visa_url' => ['nullable', 'url:https', 'max:500'],
            'insurance' => ['required', 'in:team,customer,none'],
            'arrival_card' => ['required', 'in:auto,needed,none'],
            'arrival_card_url' => ['nullable', 'url:https', 'max:500'],
            'arrival_card_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'online_checkin' => ['sometimes', Rule::in(OnlineCheckInService::TRIP_MODES)],
            'packing_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $schedule->trip->update(['travel_prep' => array_filter($data, 'filled')]);

        return $this->success($this->board->round($schedule->load('trip')), 'บันทึกแล้ว ใช้กับทุกรอบของทริปนี้');
    }

    public function flightStatus(FlightStatusRequest $request, int $id): JsonResponse
    {
        $schedule = $this->schedule($id);

        try {
            $this->flights->update($schedule, $request->validated('leg_id'), $request->status(), $request->user(), $request->boolean('notify', true));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->board->round($schedule), 'อัปเดตเที่ยวบินแล้ว');
    }

    public function contacts(): JsonResponse
    {
        $contacts = CountryContact::get()->keyBy('country_code');

        return $this->success(collect(Countries::options())
            ->reject(fn (array $country) => $country['code'] === Countries::HOME)
            ->map(fn (array $country) => [
                'code' => $country['code'],
                'name' => $country['name'],
                'flag' => $country['flag'],
                'contact' => ($contact = $contacts->get($country['code']))
                    ? [...$contact->only(['embassy_name', 'phone', 'emergency_phone', 'address', 'address_local', 'map_url', 'website']),
                        'checked_on' => $contact->checked_on?->toDateString()]
                    : null,
            ])->values());
    }

    public function saveContact(Request $request, string $code): JsonResponse
    {
        abort_unless(Countries::exists($code) && strtoupper($code) !== Countries::HOME, 404);

        $data = $request->validate([
            'embassy_name' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:60'],
            'emergency_phone' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:500'],
            'address_local' => ['nullable', 'string', 'max:500'],
            'map_url' => ['nullable', 'url:http,https', 'max:500'],
            'website' => ['nullable', 'url:http,https', 'max:300'],
        ]);

        CountryContact::updateOrCreate(
            ['country_code' => strtoupper($code)],
            // กดบันทึก = ทีมงานเพิ่งตรวจ วันที่นี้ขึ้นให้ลูกค้าเห็น
            [...$data, 'checked_on' => now('Asia/Bangkok')->toDateString(), 'updated_by' => $request->user()->id],
        );

        return $this->contacts();
    }

    private function schedule(int $id): TripSchedule
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);
        abort_unless($this->readiness->applies($schedule), 404);

        return $schedule;
    }
}
