<?php

namespace App\Http\Requests\Admin;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Vehicle::TYPES)],
            'capacity' => ['required', 'integer', 'min:1'],
            'seat_layout' => ['nullable', 'array'],
            'license_plate' => ['nullable', 'string', 'max:20'],
            'color' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:100'],
            'driver_id' => ['nullable', 'integer', 'exists:drivers,id'],
            'driver_name' => ['nullable', 'string', 'max:100'],
            'driver_phone' => ['nullable', 'string', 'max:20'],
            'images' => ['nullable', 'array'],
            'images.*' => ['string'],
            'cutout_image' => ['nullable', 'string'],
            'driver_photo' => ['nullable', 'string'],
            'interior_video' => ['nullable', 'string'],
            // ใบอนุญาตประกอบการขนส่งไม่ประจำทาง (ป้ายเหลือง) + ประกัน — งานรถรับส่ง/เหมารถตู้ต้องครบ
            'transport_license_no' => ['nullable', 'string', 'max:80'],
            'transport_license_expires_at' => ['nullable', 'date'],
            'insurance_expires_at' => ['nullable', 'date'],
        ];
    }
}
