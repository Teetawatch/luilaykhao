<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SearchInsightService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * แผงค้นหาบนหัวเว็บ — ดู SearchInsightService
 */
class SearchController extends Controller
{
    use ApiResponse;

    public function __construct(private SearchInsightService $insights) {}

    public function discover(): JsonResponse
    {
        return $this->success($this->insights->discover());
    }

    /** ลูกค้ากดค้นหา/แตะคำ — นับเข้า "สิ่งที่คนอื่น ๆ ค้นหา" */
    public function log(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'max:200']]);

        $user = $request->user('sanctum');
        $visitor = $user
            ? 'u:'.$user->id
            : 'v:'.sha1($request->ip().'|'.$request->userAgent());

        $this->insights->record($validated['q'], $visitor);

        return $this->success(null);
    }
}
