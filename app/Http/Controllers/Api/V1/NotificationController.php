<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FcmToken;
use App\Models\SmartNotification;
use App\Models\User;
use App\Services\NotificationPreferenceService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class NotificationController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            // หน้าถัดไปของ "เลื่อนโหลดเพิ่ม" — ต่อจาก id สุดท้ายที่มีแล้ว แทนเลขหน้า
            // แจ้งเตือนใหม่ที่เข้ามาระหว่างเลื่อนดันทุกแถวลงหนึ่งช่อง ถ้าใช้ page=2
            // จะได้แถวซ้ำ (และลบแถวหนึ่งระหว่างเลื่อนจะทำแถวหล่นหาย) ส่วน cursor ไม่
            'before_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $notifications = SmartNotification::where('user_id', $request->user()->id)
            ->when(
                isset($validated['before_id']),
                fn ($query) => $query->where('id', '<', $validated['before_id']),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20);

        return $this->paginated($notifications->through(fn ($n) => $this->present($n)));
    }

    /**
     * แจ้งเตือนใบเดียว — แอปเปิดหน้าอ่านรายละเอียดจาก push ที่แตะ (data มี
     * notification_id) ซึ่งอาจยังไม่อยู่ในหน้ารายการที่โหลดไว้
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $notification = SmartNotification::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return $this->success($this->present($notification));
    }

    private function present(SmartNotification $n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'data' => $n->data,
            'is_read' => $n->is_read,
            'read_at' => $n->read_at?->toISOString(),
            'created_at' => $n->created_at?->toISOString(),
        ];
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = SmartNotification::where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->count();

        return $this->success(['count' => $count]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $notification = SmartNotification::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $notification->update(['is_read' => true, 'read_at' => now()]);

        return $this->success(null, 'อ่านแล้ว');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        SmartNotification::where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return $this->success(null, 'อ่านทั้งหมดแล้ว');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        SmartNotification::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail()
            ->delete();

        return $this->success(null, 'ลบการแจ้งเตือนสำเร็จ');
    }

    public function destroyAll(Request $request): JsonResponse
    {
        SmartNotification::where('user_id', $request->user()->id)->delete();

        return $this->success(null, 'ลบการแจ้งเตือนทั้งหมดสำเร็จ');
    }

    public function storePushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'max:32'],
            'device_id' => ['nullable', 'string', 'max:128'],
            // แอปรุ่นที่รับสายโทรในแอปได้ (ChatCallService) — iOS ส่ง PushKit token มาด้วย
            'supports_calls' => ['nullable', 'boolean'],
        ]);

        // PushKit token ของ iOS — ของแถมเหมือน start token: ค่าเพี้ยนทิ้งเฉพาะตัวมัน
        $voipToken = $request->input('voip_token');
        if ($voipToken !== null && (! is_string($voipToken) || ! preg_match('/^[0-9a-fA-F]{32,200}$/', $voipToken))) {
            $voipToken = null;
        }

        // iOS 17.2+ เท่านั้นที่มีค่านี้ — กุญแจที่ให้เซิร์ฟเวอร์เปิดการ์ด
        // "วันเดินทาง" บนหน้าจอล็อกได้เองโดยลูกค้าไม่ต้องเปิดแอป
        //
        // เป็นของแถม ห้ามทำให้ FCM token ตกไปด้วย: เคยตรวจรวมกับข้างบนแล้ว
        // token นี้ยาวเกินเพดาน ทั้งคำขอโดน 422 เครื่องนั้นเลยไม่ได้รับแจ้งเตือน
        // อะไรเลย ค่าที่ใช้ไม่ได้จึงทิ้งเฉพาะตัวมัน แล้วบันทึก FCM token ต่อ
        $startToken = $request->input('live_activity_start_token');
        if ($startToken !== null && (! is_string($startToken) || strlen($startToken) > 512)) {
            Log::warning('Ignoring unusable live_activity_start_token', [
                'user_id' => $request->user()->id,
                'length' => is_string($startToken) ? strlen($startToken) : null,
            ]);
            $startToken = null;
        }
        $validated['live_activity_start_token'] = $startToken;

        FcmToken::updateOrCreate(
            ['token' => $validated['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $validated['platform'] ?? null,
                'device_id' => $validated['device_id'] ?? null,
                ...array_filter([
                    'live_activity_start_token' => $validated['live_activity_start_token'] ?? null,
                    'voip_token' => $voipToken,
                ]),
                // แอปรุ่นเก่าไม่ส่งช่องนี้ = รับสายไม่ได้ (โทรหาแล้วเงียบดีกว่าดังไม่ได้)
                'supports_calls' => (bool) ($validated['supports_calls'] ?? false),
                'is_active' => true,
                'last_used_at' => now(),
            ],
        );

        return $this->success(null, 'บันทึกอุปกรณ์รับแจ้งเตือนสำเร็จ');
    }

    public function destroyPushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        FcmToken::where('user_id', $request->user()->id)
            ->where('token', $validated['token'])
            ->update(['is_active' => false]);

        return $this->success(null, 'ยกเลิกอุปกรณ์รับแจ้งเตือนสำเร็จ');
    }

    /**
     * หมวดแจ้งเตือนที่เปิด/ปิด (บัญชี → การแจ้งเตือน) — `customized` = เคยตั้งแล้ว
     * แอปรุ่นก่อนเก็บค่าไว้แค่ในเครื่อง ถ้ายังไม่เคยตั้งบนเซิร์ฟเวอร์ แอปจะส่งค่าในเครื่องขึ้นมาครั้งเดียว
     */
    public function preferences(Request $request, NotificationPreferenceService $preferences): JsonResponse
    {
        return $this->success($this->preferencePayload($request->user(), $preferences));
    }

    public function updatePreferences(Request $request, NotificationPreferenceService $preferences): JsonResponse
    {
        $rules = [];
        foreach (NotificationPreferenceService::CATEGORIES as $category) {
            $rules[$category] = ['sometimes', 'boolean'];
        }
        $validated = $request->validate($rules);

        $preferences->update($request->user(), $validated);

        return $this->success(
            $this->preferencePayload($request->user()->refresh(), $preferences),
            'บันทึกการตั้งค่าการแจ้งเตือนแล้ว',
        );
    }

    /** @return array{preferences: array<string, bool>, customized: bool} */
    private function preferencePayload(User $user, NotificationPreferenceService $preferences): array
    {
        return [
            'preferences' => $preferences->forUser($user),
            'customized' => $preferences->isCustomized($user),
        ];
    }
}
