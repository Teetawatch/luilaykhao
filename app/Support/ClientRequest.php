<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * คำขอเดิมที่ส่งซ้ำต้องได้ของชิ้นเดิม — เครื่องสุ่มรหัสมาหนึ่งรหัสต่อหนึ่งครั้งที่กด
 * แล้วใช้รหัสเดิมทุกครั้งที่ลองใหม่ (เน็ตหลุดหลังเซิร์ฟเวอร์ทำเสร็จแล้ว ผู้ใช้เห็นแค่
 * "ส่งไม่สำเร็จ") ปลายทางที่ใช้ต้องมี unique index [รหัส, เจ้าของ] เป็นด่านสุดท้าย
 */
final class ClientRequest
{
    /** กฎของช่องรหัส — ไคลเอนต์รุ่นเก่าไม่ส่งมา ทำงานแบบเดิม */
    public const RULES = ['nullable', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'];

    /** คำขอซ้ำรอคำขอแรกได้นานสุดกี่วินาที */
    private const WAIT_SECONDS = 10;

    /**
     * @template T of Model
     *
     * @param  Closure(): ?T  $existing  หาของที่คำขอนี้เคยสร้างไว้
     * @param  Closure(): T  $create
     * @return array{0: T, 1: bool} ของชิ้นนั้น และเพิ่งสร้างใหม่หรือเปล่า
     */
    public static function once(string $scope, int $userId, ?string $id, Closure $existing, Closure $create): array
    {
        if ($id === null || $id === '') {
            return [$create(), true];
        }

        $lock = Cache::lock("client-request:{$scope}:{$userId}:{$id}", 60);

        try {
            $lock->block(self::WAIT_SECONDS);
        } catch (LockTimeoutException) {
            // คำขอแรกยังไม่จบ — ไปต่อได้ unique index กันชิ้นที่สองอยู่แล้ว
            $lock = null;
        } catch (\Throwable $e) {
            Log::warning('Client request continues without a lock', ['scope' => $scope, 'error' => $e->getMessage()]);
            $lock = null;
        }

        try {
            if ($found = $existing()) {
                return [$found, false];
            }

            try {
                return [$create(), true];
            } catch (UniqueConstraintViolationException $e) {
                return [$existing() ?? throw $e, false];
            }
        } finally {
            rescue(fn () => $lock?->release(), report: false);
        }
    }
}
