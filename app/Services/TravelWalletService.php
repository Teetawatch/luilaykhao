<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\TravelFile;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * กระเป๋าเอกสารเดินทาง — ไฟล์ที่ทีมงานส่งให้ลูกค้า (ตั๋ว ประกัน วีซ่า ใบจองที่พัก)
 *
 * ใครเห็นอะไร: คนจองเห็นของทุกคนในใบ เพื่อนที่ผูกชื่อแล้วเห็นของตัวเอง เพื่อนที่
 * ยังไม่บอกว่าเป็นใครเห็นเฉพาะของทั้งรอบ (กติกาเดียวกับ CheckInPassService)
 * และเห็นเฉพาะไฟล์ของรอบที่ใบจองอยู่ตอนนี้ ใบที่ยังไม่ยืนยันหรือยกเลิกแล้วไม่เห็น
 */
class TravelWalletService
{
    public const FOLDER = 'travel-files';

    public const ALLOWED_MIMES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];

    public const MAX_SIZE_KB = 10240;

    public const MAX_FILES_PER_UPLOAD = 20;

    /**
     * ผู้เดินทางที่ผู้ใช้คนนี้ดูเอกสารให้ได้
     *
     * @return Collection<int, BookingPassenger>
     */
    public function visiblePassengers(Booking $booking, ?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        $booking->loadMissing('passengers');
        $passengers = $booking->passengers->sortBy('id')->values();

        if ((int) $booking->user_id === (int) $user->id) {
            return $passengers;
        }

        $mine = $booking->activeMembershipOf((int) $user->id)?->passenger_id;

        return $mine ? $passengers->where('id', (int) $mine)->values() : collect();
    }

    /**
     * ไฟล์ที่ผู้ใช้คนนี้เห็นในใบจองนี้
     *
     * @return Collection<int, TravelFile>
     */
    public function filesFor(Booking $booking, ?User $user): Collection
    {
        if (! $user || ! in_array($booking->status, ['confirmed', 'completed'], true)) {
            return collect();
        }

        $ids = $this->visiblePassengers($booking, $user)->pluck('id');

        return TravelFile::where('schedule_id', $booking->schedule_id)
            ->where(fn ($q) => $q
                ->whereNull('booking_passenger_id')
                ->orWhereIn('booking_passenger_id', $ids))
            ->orderBy('id')
            ->get();
    }

    /** @return array<string, mixed> */
    public function present(TravelFile $file): array
    {
        return [
            'id' => $file->id,
            'passenger_id' => $file->booking_passenger_id,
            'kind' => $file->kind,
            'kind_label' => $file->kindLabel(),
            'title' => $file->title ?: $file->kindLabel(),
            'reference' => $file->reference,
            'note' => $file->note,
            'name' => $file->original_name,
            'mime' => $file->mime,
            'is_pdf' => $file->mime === 'application/pdf',
            'size' => $file->size,
            'url' => $file->url(),
            // เครื่องลูกค้าเทียบค่านี้เพื่อรู้ว่าสำเนาที่เก็บไว้ยังเป็นไฟล์เดิม
            'version' => $file->updated_at?->timestamp,
            'uploaded_at' => $file->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{kind: string, title?: ?string, reference?: ?string, note?: ?string}  $data
     *
     * @throws \Exception
     */
    public function store(TripSchedule $schedule, UploadedFile $upload, array $data, ?int $passengerId, ?User $actor): TravelFile
    {
        $passenger = null;
        if ($passengerId !== null) {
            $passenger = BookingPassenger::whereKey($passengerId)
                ->whereHas('booking', fn ($q) => $q
                    ->where('schedule_id', $schedule->id)
                    ->whereIn('status', ['confirmed', 'completed']))
                ->first();

            if (! $passenger) {
                throw new \Exception('ผู้เดินทางคนนี้ไม่ได้อยู่ในรอบนี้แล้ว กรุณาโหลดหน้าใหม่');
            }
        }

        $path = $upload->store(self::FOLDER.'/'.$schedule->id, MediaDisk::slipDisk());
        if (! $path) {
            throw new \Exception('เก็บไฟล์ไม่สำเร็จ กรุณาลองใหม่');
        }

        return TravelFile::create([
            'schedule_id' => $schedule->id,
            'booking_id' => $passenger?->booking_id,
            'booking_passenger_id' => $passenger?->id,
            'kind' => $data['kind'],
            'title' => $data['title'] ?? null,
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'file_path' => $path,
            'original_name' => mb_substr((string) $upload->getClientOriginalName(), 0, 255),
            'mime' => $upload->getMimeType(),
            'size' => (int) $upload->getSize(),
            'uploaded_by' => $actor?->id,
        ]);
    }

    /** ที่นั่งเปลี่ยนมือหรือย้ายรอบ — เอกสารของคนเดิมต้องไม่ตกถึงคนใหม่ */
    public function purgePassenger(int $passengerId): void
    {
        TravelFile::where('booking_passenger_id', $passengerId)->get()->each->delete();
    }

    public function purgeBooking(Booking $booking): void
    {
        TravelFile::where('booking_id', $booking->id)->get()->each->delete();
    }
}
