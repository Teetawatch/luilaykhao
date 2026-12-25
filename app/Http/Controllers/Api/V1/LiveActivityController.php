<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\LiveActivity;
use App\Services\TripActivityService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ทะเบียนการ์ด "วันเดินทาง" ที่กำลังอยู่บนหน้าจอล็อกของลูกค้า
 *
 * แอปเป็นคนเปิด Activity (ระบบ iOS ไม่ให้เซิร์ฟเวอร์เปิดโดยไม่มี token) แล้วส่ง
 * token ที่ได้มาฝากไว้ที่นี่ จากนั้นทุกอย่างที่เหลือเกิดฝั่งเซิร์ฟเวอร์ — แอปจะถูก
 * ปิด ถูก swipe ทิ้ง หรือแบตหมดแล้วเสียบชาร์จใหม่ก็ตาม การ์ดยังอัปเดตต่อ
 */
class LiveActivityController extends Controller
{
    use ApiResponse;

    public function __construct(private TripActivityService $activities) {}

    /**
     * ฝาก push token ของ Activity ที่แอปเพิ่งเปิด แล้วรับ state ปัจจุบันกลับไป
     * วาดทันที (ไม่ต้องรอรอบซิงก์นาทีถัดไป)
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_ref' => ['required', 'string', 'max:40'],
            'push_token' => ['required', 'string', 'max:512'],
            'activity_id' => ['nullable', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'in:ios,android'],
        ]);

        $booking = $this->resolveBooking($request, $validated['booking_ref']);
        if (! $booking) {
            return $this->error('ไม่พบการจองนี้ในบัญชีของคุณ', 404);
        }

        $activity = $this->activities->register(
            $booking,
            (int) $request->user()->id,
            $validated['push_token'],
            $validated['activity_id'] ?? null,
            $validated['platform'] ?? 'ios',
        );

        return $this->success([
            'id' => $activity->id,
            'state' => $activity->state,
            'attributes' => $this->activities->attributesFor($booking, (int) $request->user()->id),
        ], 'เปิดการ์ดวันเดินทางแล้ว');
    }

    /**
     * state ปัจจุบันของใบจอง — Android ใช้เส้นนี้วาด ongoing notification ตอนเปิด
     * แอป และ iOS ใช้ตอนอยากรู้ว่าควรเปิด Activity หรือยัง
     */
    public function show(Request $request, string $ref): JsonResponse
    {
        $booking = $this->resolveBooking($request, $ref);
        if (! $booking) {
            return $this->error('ไม่พบการจองนี้ในบัญชีของคุณ', 404);
        }

        // การ์ดของคนที่ถามเอง — เพื่อนที่ขึ้นจุดอื่นเห็นจุดและการขึ้นรถของตัวเอง
        $state = $this->activities->stateFor($booking, (int) $request->user()->id);

        return $this->success([
            'state' => $state,
            'attributes' => $this->activities->attributesFor($booking, (int) $request->user()->id),
            // iOS: ยังเร็วไป เปิดตอนนี้การ์ดจะหมดอายุก่อนรถมารับ (Android ไม่สนค่านี้)
            'open_on_ios' => $state !== null && $this->activities->shouldOpenOnIos($state),
        ]);
    }

    /**
     * ผู้ใช้ปัดการ์ดทิ้ง / แอปปิด Activity เอง / iOS เก็บไปเอง — เลิกยิงไปหา token นี้
     *
     * ไม่ต้องส่ง end push กลับไป เพราะฝั่งเครื่องปิดไปแล้ว การยิงซ้ำมีแต่จะได้
     * BadDeviceToken กลับมา
     *
     * `reason`:
     *   dismissed  ผู้ใช้ปัดทิ้งเอง → ไม่เปิดใบใหม่ให้เองจนจบวัน
     *   ended      ระบบปิด (ครบ 8 ชม. ฯลฯ) → เปิดใบใหม่ได้ตามปกติ
     *   (ไม่ส่ง)   แอปเวอร์ชันเก่า / ออกจากระบบ — ทำแบบเดิม
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'push_token' => ['required', 'string', 'max:512'],
            'reason' => ['nullable', 'string', 'in:dismissed,ended'],
        ]);

        $userId = (int) $request->user()->id;
        $rows = LiveActivity::live()
            ->where('user_id', $userId)
            ->where('push_token', $validated['push_token'])
            ->get(['id', 'booking_id']);

        if (($validated['reason'] ?? null) === 'dismissed') {
            foreach ($rows->pluck('booking_id')->unique() as $bookingId) {
                $this->activities->markDismissed((int) $bookingId, $userId);
            }
        }

        LiveActivity::whereIn('id', $rows->pluck('id'))->update(['ended_at' => now()]);

        return $this->success(null, 'ปิดการ์ดวันเดินทางแล้ว');
    }

    /**
     * ใบจองที่ผู้ใช้คนนี้ "เห็นในแอป" — เจ้าของใบจอง หรือเพื่อนร่วมใบจองที่ตอบรับ
     * คำเชิญแล้ว (เกณฑ์เดียวกับที่ใช้ตัดสินสิทธิ์ SOS และห้องแชท)
     */
    private function resolveBooking(Request $request, string $ref): ?Booking
    {
        $booking = Booking::with($this->activities->relations())
            ->where('booking_ref', $ref)
            ->first();

        if (! $booking) {
            return null;
        }

        $userId = (int) $request->user()->id;

        if ((int) $booking->user_id === $userId) {
            return $booking;
        }

        $isMember = BookingMember::where('booking_id', $booking->id)
            ->where('user_id', $userId)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->exists();

        return $isMember ? $booking : null;
    }
}
