<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ProfileCoverService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** รูปปกโปรไฟล์ของตัวเอง — เพื่อนในห้องแชททริปเห็นบนหน้าโปรไฟล์ */
class ProfileCoverController extends Controller
{
    use ApiResponse;

    public function __construct(private ProfileCoverService $covers) {}

    /** POST me/cover-photo (multipart `photo`) */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            // จำกัดขนาดภาพด้วย เพราะเซิร์ฟเวอร์ต้องถอดรหัสทั้งรูป (แอปย่อมาให้ก่อนแล้ว)
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=4096,max_height=4096'],
        ], [], ['photo' => 'รูปปก']);

        try {
            $url = $this->covers->set($request->user(), $request->file('photo'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['cover_url' => $url], 'เปลี่ยนรูปปกแล้ว');
    }

    /** DELETE me/cover-photo */
    public function destroy(Request $request): JsonResponse
    {
        $this->covers->remove($request->user());

        return $this->success(['cover_url' => null], 'ลบรูปปกแล้ว');
    }
}
