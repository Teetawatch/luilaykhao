<?php

namespace App\Http\Requests\Admin;

use App\Models\TripSchedule;
use App\Support\TripLodgingPlan;
use App\Support\TripWaterPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'trip_id' => ['required', 'exists:trips,id'],
            'departure_date' => ['required', 'date', 'after_or_equal:today'],
            'departs_at' => ['nullable', 'date', function (string $attribute, mixed $value, \Closure $fail) {
                $departureDate = $this->input('departure_date');
                if (! $departureDate) {
                    return;
                }

                $departsAt = Carbon::parse($value);
                $tripDate = Carbon::parse($departureDate);

                if ($departsAt->lt($tripDate->copy()->subDay()->startOfDay())
                    || $departsAt->gt($tripDate->copy()->endOfDay())) {
                    $fail('เวลาออกเดินทางต้องอยู่ระหว่าง 1 วันก่อนวันทริปถึงสิ้นสุดวันทริป');
                }
            }],
            'return_date' => ['required', 'date', 'after_or_equal:departure_date'],
            'total_seats' => ['required', 'integer', 'min:1'],
            'transport_type' => ['required', Rule::in(TripSchedule::TRANSPORT_TYPES)],
            'vehicle_id' => ['nullable', 'exists:vehicles,id'],
            'status' => ['nullable', 'in:open,closed,full,cancelled'],
            'price_override' => ['nullable', 'numeric', 'min:0'],
            'deposit_enabled' => ['nullable', 'boolean'],
            'deposit_type' => ['nullable', 'in:amount,percent', 'required_if:deposit_enabled,true'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'required_if:deposit_type,amount'],
            'deposit_percent' => ['nullable', 'integer', 'min:1', 'max:99', 'required_if:deposit_type,percent'],
            'join_trip_enabled' => ['nullable', 'boolean'],
            'join_trip_price' => ['nullable', 'numeric', 'min:0'],
            // เพดานคนจอยทริป — ไม่ส่ง/ส่ง null = ไม่จำกัด
            'join_trip_seats' => ['nullable', 'integer', 'min:1', 'max:500'],
            'is_charter' => ['nullable', 'boolean'],
            'flash_sale_enabled' => ['nullable', 'boolean'],
            'flash_sale_price' => ['nullable', 'numeric', 'min:0', 'required_if:flash_sale_enabled,true'],
            'flash_sale_starts_at' => ['nullable', 'date'],
            'flash_sale_ends_at' => ['nullable', 'date', 'after:now', 'after:flash_sale_starts_at'],
            ...self::flightPlanRules(),
            ...self::slotRules(),
        ];
    }

    /**
     * ทัวร์ครึ่งวัน: ขั้นต่ำที่ยอมออกรอบนี้ (ว่าง = ค่ากลางในตั้งค่าระบบ) และเวลากลับถึง
     * — ใช้ทั้งตอนสร้างและแก้รอบ (AdminController::updateSchedule) กฎต้องตรงกัน
     */
    public static function slotRules(): array
    {
        return [
            'min_seats' => ['nullable', 'integer', 'min:1', 'max:500'],
            'return_time' => ['nullable', 'date_format:H:i'],
            // น้ำดื่มเฉพาะรอบนี้ (ช่วงร้อนแจกเพิ่ม) — null = ใช้ของทริป
            ...TripWaterPlan::rules(),
            // รอบนี้พักคนละที่กับทริป — null = ใช้ของทริป
            ...TripLodgingPlan::rules(),
        ];
    }

    /**
     * จุดนัดพบที่สนามบิน + ขาบินของรอบที่บินไป
     *
     * แยกออกมาเป็น static เพราะหน้าแก้ไขรอบ (AdminController::updateSchedule)
     * ต้องรับฟิลด์ชุดเดียวกันเป๊ะ — ข้อมูลเที่ยวบินส่วนใหญ่ถูกกรอกทีหลัง หลังจาก
     * ออกตั๋วจริงแล้ว ไม่ใช่ตอนสร้างรอบ ถ้ากฎสองที่ไม่ตรงกันจะกลายเป็นว่าสร้างได้
     * แต่แก้ไม่ได้ (หรือกลับกัน)
     *
     * ทุกช่อง nullable — รอบเปิดขายได้ก่อนที่ไฟลต์จะคอนเฟิร์ม
     */
    public static function flightPlanRules(): array
    {
        return [
            'meeting_point' => ['nullable', 'string', 'max:255'],
            'meeting_map_url' => ['nullable', 'url', 'max:500'],
            'meeting_time' => ['nullable', 'date_format:H:i'],
            'baggage_allowance' => ['nullable', 'string', 'max:255'],
            'flights' => ['nullable', 'array', 'max:12'],
            'flights.*.direction' => ['required', Rule::in(['outbound', 'return'])],
            'flights.*.airline' => ['nullable', 'string', 'max:100'],
            'flights.*.flight_no' => ['nullable', 'string', 'max:20'],
            'flights.*.from' => ['nullable', 'string', 'max:100'],
            'flights.*.to' => ['nullable', 'string', 'max:100'],
            'flights.*.depart_at' => ['nullable', 'date'],
            'flights.*.arrive_at' => ['nullable', 'date'],
            'flights.*.note' => ['nullable', 'string', 'max:255'],
            // id ของขา — ฟอร์มส่งกลับมาเหมือนเดิม ขาใหม่ไม่ต้องส่ง (TripSchedule เติมให้)
            'flights.*.id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            // เวลาในขาบินเป็นเวลาท้องถิ่นของสนามบิน เขตเวลาหาจากรหัส (BKK, NRT) เอง
            // สองช่องนี้ใช้เฉพาะสนามบินที่ไม่อยู่ในทะเบียน
            'flights.*.from_timezone' => ['nullable', 'timezone'],
            'flights.*.to_timezone' => ['nullable', 'timezone'],
            'flights.*.terminal' => ['nullable', 'string', 'max:40'],
            'flights.*.checkin_counter' => ['nullable', 'string', 'max:60'],
        ];
    }
}
