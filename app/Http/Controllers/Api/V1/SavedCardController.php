<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SavedCard;
use App\Support\PaymentGateway;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * บัตรที่บันทึกไว้ของลูกค้า — GET/POST/DELETE me/saved-cards
 *
 * แอปแลกเลขบัตรเป็น token กับ Beam เอง (PaymentGateway::cardTokenConfig) แล้วส่งมา
 * แค่ token + ข้อมูลไว้โชว์ — endpoint นี้ไม่รับและไม่เคยเห็นเลขบัตรเต็มหรือ CVV
 */
class SavedCardController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $cards = SavedCard::where('user_id', $request->user()->id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get();

        return $this->success([
            'enabled' => PaymentGateway::cardTokens(),
            'max' => SavedCard::MAX_PER_USER,
            'cards' => $cards->map->toClientArray()->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! PaymentGateway::cardTokens()) {
            return $this->error('ยังไม่เปิดให้บันทึกบัตร', 503);
        }

        $year = (int) now('Asia/Bangkok')->year;
        $validated = $request->validate([
            'card_token_id' => ['required', 'string', 'max:200'],
            'brand' => ['required', 'string', Rule::in(SavedCard::BRANDS)],
            'last4' => ['required', 'string', 'regex:/^\d{4}$/'],
            'expiry_month' => ['required', 'integer', 'between:1,12'],
            'expiry_year' => ['required', 'integer', 'between:'.$year.','.($year + 20)],
            'holder_name' => ['nullable', 'string', 'max:100'],
        ]);

        $userId = $request->user()->id;
        $hash = SavedCard::hashToken($validated['card_token_id']);

        $existing = SavedCard::where('user_id', $userId)->where('card_token_hash', $hash)->first();
        if ($existing) {
            return $this->success($existing->toClientArray(), 'บันทึกบัตรแล้ว');
        }

        if (SavedCard::where('user_id', $userId)->count() >= SavedCard::MAX_PER_USER) {
            return $this->error('บันทึกบัตรได้สูงสุด '.SavedCard::MAX_PER_USER.' ใบ กรุณาลบบัตรใบเก่าก่อน', 422);
        }

        $card = SavedCard::create([
            'user_id' => $userId,
            'card_token' => $validated['card_token_id'],
            'card_token_hash' => $hash,
            'brand' => $validated['brand'],
            'last4' => $validated['last4'],
            'expiry_month' => $validated['expiry_month'],
            'expiry_year' => $validated['expiry_year'],
            'holder_name' => filled($validated['holder_name'] ?? null) ? trim($validated['holder_name']) : null,
        ]);

        if ($card->isExpired()) {
            $card->delete();

            return $this->error('บัตรใบนี้หมดอายุแล้ว', 422);
        }

        return $this->success($card->toClientArray(), 'บันทึกบัตรแล้ว', 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $deleted = SavedCard::whereKey($id)->where('user_id', $request->user()->id)->delete();

        if (! $deleted) {
            return $this->error('ไม่พบบัตรนี้', 404);
        }

        return $this->success(null, 'ลบบัตรแล้ว');
    }
}
