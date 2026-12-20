<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Buddy\TravelBuddyMeter;
use App\Services\Buddy\TravelBuddyService;
use App\Services\SupportService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * น้องนำทาง — ผู้ช่วย AI บนปุ่มลอยของเว็บและในแอป
 *
 * hello/ask เปิดให้คนยังไม่ล็อกอินใช้ได้ (ถ้าส่ง token มาด้วยก็รู้ว่าเป็นใคร) ส่วน
 * handoff ต้องล็อกอิน เพราะต้องมีห้องศูนย์ช่วยเหลือของคนนั้นให้ส่งบทสนทนาเข้าไป
 */
class TravelBuddyController extends Controller
{
    use ApiResponse;

    public function __construct(private TravelBuddyService $buddy) {}

    /** คำทักทาย + คำถามแนะนำตามหน้า — ไม่เรียกโมเดล */
    public function hello(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'string', 'max:20'],
            'trip_slug' => ['nullable', 'string', 'max:200'],
        ]);

        return $this->success($this->buddy->hello(
            auth('sanctum')->user(),
            (string) ($data['page'] ?? 'other'),
            $data['trip_slug'] ?? null,
        ));
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:500'],
            'history' => ['nullable', 'array', 'max:24'],
            'history.*.role' => ['required', 'string', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:4000'],
            'page' => ['nullable', 'string', Rule::in(TravelBuddyService::PAGES)],
            'trip_slug' => ['nullable', 'string', 'max:200'],
            'booking_ref' => ['nullable', 'string', 'max:40'],
        ], [], [
            'message' => __('คำถาม'),
        ]);

        try {
            $answer = $this->buddy->ask(
                auth('sanctum')->user(),
                trim($data['message']),
                $data['history'] ?? [],
                [
                    'page' => $data['page'] ?? null,
                    'trip_slug' => $data['trip_slug'] ?? null,
                    'booking_ref' => $data['booking_ref'] ?? null,
                ],
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($answer);
    }

    /**
     * "คุยกับทีมงาน" — ส่งบทสนทนาล่าสุดเข้าห้องศูนย์ช่วยเหลือของลูกค้าเป็นข้อความเดียว
     * ทีมงานเห็นว่าคุยอะไรกับน้องนำทางมาแล้ว ลูกค้าไม่ต้องเล่าใหม่
     */
    public function handoff(Request $request, SupportService $support, TravelBuddyMeter $meter): JsonResponse
    {
        $data = $request->validate([
            'transcript' => ['nullable', 'array', 'max:24'],
            'transcript.*.role' => ['required', 'string', 'in:user,assistant'],
            'transcript.*.content' => ['required', 'string', 'max:4000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $conversation = $support->conversationFor($user);
        $message = $support->postMessage($conversation, $user, 'customer', $this->handoffBody($data), null);
        $support->announce($message, $conversation);
        $meter->handoff();

        return $this->success([
            'conversation_id' => $conversation->id,
            'message' => $support->presentMessage($message, 'customer'),
        ], __('ส่งเรื่องถึงทีมงานแล้ว'), 201);
    }

    public function adminUsage(TravelBuddyMeter $meter): JsonResponse
    {
        return $this->success($meter->summary());
    }

    /**
     * ข้อความที่ทีมงานอ่าน — ภาษาไทย หัวเรื่องชัด ตัดให้พอดีกล่องข้อความ (2000 ตัวอักษร)
     *
     * @param  array<string, mixed>  $data
     */
    private function handoffBody(array $data): string
    {
        $note = trim((string) ($data['note'] ?? ''));
        $lines = collect($data['transcript'] ?? [])
            ->take(-8)
            ->map(fn ($turn) => ($turn['role'] === 'user' ? 'ลูกค้า: ' : 'น้องนำทาง: ')
                .mb_substr(preg_replace('/\s+/u', ' ', trim((string) $turn['content'])), 0, 300))
            ->all();

        $body = '🤖 ส่งต่อจากน้องนำทาง (ผู้ช่วย AI) — ลูกค้าอยากคุยกับทีมงาน';
        if ($note !== '') {
            $body .= "\n\n".$note;
        }
        if ($lines !== []) {
            $body .= "\n\nบทสนทนาก่อนหน้า:\n".implode("\n", $lines);
        }

        return mb_substr($body, 0, 2000);
    }
}
