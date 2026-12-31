<?php

namespace App\Http\Requests;

use App\Support\FlightPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** การแจ้งไฟลต์จากแอดมินหรือสตาฟ — สิทธิ์ตรวจในคอนโทรลเลอร์ เพราะสองทางต่างกัน */
class FlightStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'leg_id' => ['required', 'string', 'max:40'],
            'state' => ['sometimes', 'nullable', Rule::in(array_keys(FlightPlan::STATES))],
            'gate' => ['sometimes', 'nullable', 'string', 'max:20'],
            'terminal' => ['sometimes', 'nullable', 'string', 'max:60'],
            'checkin_counter' => ['sometimes', 'nullable', 'string', 'max:60'],
            'belt' => ['sometimes', 'nullable', 'string', 'max:20'],
            'message' => ['sometimes', 'nullable', 'string', 'max:300'],
            'depart_at' => ['sometimes', 'nullable', 'date'],
            'arrive_at' => ['sometimes', 'nullable', 'date'],
            'notify' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, mixed> ช่องที่ส่งมาจริงเท่านั้น — ช่องที่ไม่ส่งต้องไม่ถูกล้าง */
    public function status(): array
    {
        $data = $this->safe()->except(['leg_id', 'notify']);
        if (blank($data['state'] ?? null)) {
            unset($data['state']);
        }

        return $data;
    }
}
