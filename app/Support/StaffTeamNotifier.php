<?php

namespace App\Support;

use App\Models\SmartNotification;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * แจ้งทีมออฟฟิศ (admin + operator) เรื่องกระดานงานสตาฟ — ขอรับงาน กดรับงาน ถอนตัว แจ้งไปไม่ได้
 * แจ้งไม่สำเร็จต้องไม่ทำให้งานหลักพัง จึงกลืน error ไว้แล้วบันทึก log
 */
class StaffTeamNotifier
{
    public static function notify(string $type, string $title, string $body, array $data = []): void
    {
        try {
            $ids = User::role(['admin', 'operator'])->pluck('id')->all();
            if ($ids !== []) {
                SmartNotification::sendMany($ids, $type, $title, $body, $data + ['route' => 'admin.staff_jobs']);
            }
        } catch (\Throwable $e) {
            Log::warning("StaffTeamNotifier {$type} failed — ".$e->getMessage());
        }
    }

    /** แจ้งสตาฟคนเดียว — กลืน error เหมือนกัน */
    public static function toStaff(int $userId, string $type, string $title, string $body, array $data = []): void
    {
        try {
            SmartNotification::send($userId, $type, $title, $body, $data);
        } catch (\Throwable $e) {
            Log::warning("StaffTeamNotifier {$type} to {$userId} failed — ".$e->getMessage());
        }
    }
}
