<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripLesson;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * แท็บ "บทเรียน" ในหน้าแก้ไขทริป — เพิ่ม แก้ ปักหมุด ซ่อน (ไม่มีลบ ใช้ซ่อนแทน)
 */
class AdminTripLessonController extends Controller
{
    use ApiResponse;

    public function index(int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);

        $lessons = TripLesson::with('createdBy:id,name')
            ->where('trip_id', $trip->id)
            ->orderBy('is_hidden')
            ->orderByDesc('is_pinned')
            ->orderByDesc('last_confirmed_at')
            ->orderByDesc('id')
            ->get();

        return $this->success($lessons->map(fn (TripLesson $lesson) => $this->present($lesson))->all());
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);
        $data = $request->validate($this->rules('required'));

        $lesson = TripLesson::create([
            ...$data,
            'trip_id' => $trip->id,
            'last_confirmed_at' => now(),
            'created_by_id' => $request->user()->id,
        ]);

        return $this->success($this->present($lesson), 'เพิ่มบทเรียนแล้ว', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $lesson = TripLesson::findOrFail($id);
        $lesson->fill($request->validate($this->rules('sometimes')));

        // ปักหมุด/ซ่อนไม่ใช่การยืนยันว่ายังจริง แต่การเขียนข้อความใหม่ใช่
        if ($lesson->isDirty('body')) {
            $lesson->last_confirmed_at = now();
        }
        $lesson->save();

        return $this->success($this->present($lesson), 'บันทึกบทเรียนแล้ว');
    }

    /** @return array<string, mixed> */
    private function rules(string $presence): array
    {
        return [
            'category' => [$presence, 'required', Rule::in(TripLesson::CATEGORIES)],
            'body' => [$presence, 'required', 'string', 'max:'.TripLesson::MAX_LENGTH],
            'is_pinned' => ['sometimes', 'boolean'],
            'is_hidden' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function present(TripLesson $lesson): array
    {
        return [
            'id' => $lesson->id,
            'category' => $lesson->category,
            'body' => $lesson->body,
            'is_pinned' => $lesson->is_pinned,
            'is_hidden' => $lesson->is_hidden,
            'confirmed_on' => $lesson->confirmedOn(),
            'created_by_name' => $lesson->createdBy?->name,
        ];
    }
}
