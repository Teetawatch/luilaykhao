<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ScheduleCompensation;
use App\Models\TripSchedule;
use App\Services\TripCompensationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ชดเชยลูกค้าทั้งรอบ (รถมาช้า/รถเสีย) — TripCompensationService */
class AdminCompensationController extends Controller
{
    use ApiResponse;

    public function __construct(private TripCompensationService $compensations) {}

    /** GET admin/schedules/{id}/compensations — ใครจะได้ + ประวัติที่เคยแจกในรอบนี้ */
    public function index(int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip:id,title')->findOrFail($id);

        return $this->success([
            'schedule' => [
                'id' => $schedule->id,
                'trip_title' => $schedule->trip?->title,
                'departure_date' => $schedule->departure_date?->toDateString(),
                'status' => $schedule->status,
            ],
            ...$this->compensations->overview($schedule),
            'limits' => [
                'max_voucher_per_unit' => TripCompensationService::MAX_VOUCHER_PER_UNIT,
                'max_fixed_discount' => TripCompensationService::MAX_FIXED_DISCOUNT,
                'min_valid_days' => TripCompensationService::MIN_VALID_DAYS,
            ],
        ]);
    }

    /** POST admin/schedules/{id}/compensations — แจกบัตรแทนเงินสด/โค้ดส่วนลดเข้าบัญชีลูกค้า */
    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in([ScheduleCompensation::KIND_VOUCHER, ScheduleCompensation::KIND_DISCOUNT])],
            'basis' => ['nullable', Rule::in([ScheduleCompensation::BASIS_PER_TRAVELLER, ScheduleCompensation::BASIS_PER_BOOKING])],
            'discount_type' => ['nullable', 'required_if:kind,discount', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'max:300'],
            'expires_on' => ['required', 'date_format:Y-m-d'],
            'booking_ids' => ['nullable', 'array', 'max:500'],
            'booking_ids.*' => ['integer'],
        ], [
            'reason.required' => 'กรุณาเขียนข้อความถึงลูกค้า (เช่น ขออภัยที่รถเสียระหว่างทาง)',
            'value.required' => 'กรุณาระบุมูลค่าที่จะชดเชย',
            'expires_on.required' => 'กรุณาเลือกวันหมดอายุ',
        ]);

        $schedule = TripSchedule::findOrFail($id);

        try {
            $compensation = $this->compensations->issue($schedule, $request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $message = $compensation->kind === ScheduleCompensation::KIND_VOUCHER
            ? "ออกบัตรแทนเงินสดแล้ว {$compensation->recipients_count} ใบ รวม ฿".number_format((float) $compensation->total_value)
            : "แจกโค้ดส่วนลด {$compensation->promotion?->code} ให้ {$compensation->recipients_count} การจองแล้ว";

        return $this->success($this->compensations->present($compensation), $message, 201);
    }
}
