<?php

namespace App\Services;

use App\Models\User;
use App\Support\MediaDisk;
use App\Support\Thumbnailer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * รูปปกโปรไฟล์ (users.cover_photo) — หนึ่งรูปต่อคน ตั้งใหม่ = แทนรูปเดิม
 *
 * รูปถูกบันทึกใหม่เป็น JPEG เสมอ พิกัดที่ถ่ายและข้อมูลกล้องในไฟล์เดิมจึงไม่ติดไปให้คนอื่น
 */
class ProfileCoverService
{
    public const FOLDER = 'profile-covers';

    /** ด้านยาวสุดของรูปที่เก็บ — พอสำหรับเต็มจอมือถือ */
    private const MAX_EDGE = 1920;

    public function set(User $user, UploadedFile $photo): string
    {
        $jpeg = Thumbnailer::fromPath($photo->getRealPath(), self::MAX_EDGE);
        if ($jpeg === null) {
            throw new \Exception('เปิดรูปนี้ไม่ได้ กรุณาเลือกรูปอื่น');
        }

        $path = self::FOLDER.'/'.Str::uuid().'.jpg';
        if (! Storage::disk(MediaDisk::name())->put($path, $jpeg)) {
            throw new \Exception('บันทึกรูปไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        $old = $user->cover_photo;
        $user->forceFill(['cover_photo' => $path])->save();
        $this->deleteFile($old);

        return (string) $user->coverPhotoUrl();
    }

    public function remove(User $user): void
    {
        $old = $user->cover_photo;
        $user->forceFill(['cover_photo' => null])->save();
        $this->deleteFile($old);
    }

    /** ลบไฟล์ไม่สำเร็จไม่ทำให้งานหลักล้ม — แค่รายงานไว้ */
    public function deleteFile(?string $path): void
    {
        if (! $path || ! str_starts_with($path, self::FOLDER.'/')) {
            return;
        }

        try {
            Storage::disk(MediaDisk::name())->delete($path);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
