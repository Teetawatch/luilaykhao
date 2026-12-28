<?php

namespace App\Services;

use App\Jobs\DeleteMediaFilesJob;
use App\Models\NationalPark;
use App\Models\ParkStamp;
use App\Models\User;
use App\Support\MediaDisk;
use App\Support\ThaiProvinces;
use App\Support\TranslationStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * สมุดตราอุทยาน — ลูกค้าถ่ายหน้าสมุดจริงมาเก็บ คนละหนึ่งดวงต่ออุทยาน
 *
 * ยอดหลัก = อุทยานแห่งชาติที่ประกาศแล้ว + เตรียมการ (156) วนอุทยานนับแยก (91)
 * ตราที่เก็บไว้ไม่หายแม้แอดมินปิดอุทยานนั้นทีหลัง
 *
 * สมุดนี้เป็นของสะสมส่วนตัว ไม่มีหน้าสาธารณะ และไม่ให้แต้ม/Coins — เราพิสูจน์ไม่ได้
 * ว่ารูปเป็นของจริง
 */
class ParkStampService
{
    public const NOTE_MAX = 300;

    /** แอปย่อรูปก่อนส่งแล้ว (ราว 0.5 MB) เผื่อเครื่องที่ย่อไม่ได้ */
    public const MAX_IMAGE_KB = 10240;

    private const FOLDER = 'park-stamps';

    public function __construct(private PassportService $passport) {}

    /** ทั้งสมุดในคำตอบเดียว — แอปเก็บไว้เปิดดูตอนไม่มีเน็ตได้ */
    public function bookFor(int $userId): array
    {
        $stamps = ParkStamp::where('user_id', $userId)
            ->with('trip:id,title,slug')
            ->orderByDesc('stamped_on')
            ->orderByDesc('id')
            ->get();

        $parks = NationalPark::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $stamps->pluck('national_park_id')))
            ->orderBy('code')
            ->get();
        app(TranslationStore::class)->primeTree($parks);

        return [
            'summary' => $this->summary($parks, $stamps->pluck('national_park_id')),
            'parks' => $parks->map(fn (NationalPark $park) => $this->presentPark($park))->values()->all(),
            'stamps' => $stamps->map(fn (ParkStamp $stamp) => $this->present($stamp))->values()->all(),
        ];
    }

    /** ยอดสำหรับการ์ดทางเข้าในหน้า Passport */
    public function summaryFor(int $userId): array
    {
        $ids = ParkStamp::where('user_id', $userId)->pluck('national_park_id');

        return $this->summary(
            NationalPark::where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $ids))->get(['id', 'kind']),
            $ids,
        );
    }

    private function summary(Collection $parks, Collection $stampedIds): array
    {
        [$forest, $main] = $parks->partition(fn (NationalPark $park) => $park->isForest());

        return [
            'collected' => $main->whereIn('id', $stampedIds)->count(),
            'total' => $main->count(),
            'forest_collected' => $forest->whereIn('id', $stampedIds)->count(),
            'forest_total' => $forest->count(),
        ];
    }

    /**
     * เก็บตราใหม่ หรือแทนที่ตราเดิมของอุทยานเดียวกัน — ส่งซ้ำจากเน็ตหลุดจึงไม่เกิดสองดวง
     *
     * @throws \Exception ข้อความภาษาไทยเมื่อทำไม่ได้
     */
    public function save(User $user, array $data, UploadedFile $page, UploadedFile $stampImage): ParkStamp
    {
        $park = NationalPark::active()->find($data['national_park_id'])
            ?? throw new \Exception('ไม่พบอุทยานนี้ในสมุด ลองเลือกใหม่อีกครั้ง');
        $attrs = $this->details($user->id, $data) + ['stamp_kind' => $data['stamp_kind'] ?? 'ink'];

        // ไฟล์ขึ้นที่เก็บก่อน ธุรกรรมทีหลัง — ไม่ถือ transaction ค้างระหว่างอัปโหลด
        $disk = MediaDisk::slipDisk();
        $paths = $this->storeFiles($user->id, $disk, $page, $stampImage);

        try {
            [$stamp, $old] = DB::transaction(function () use ($user, $park, $attrs, $disk, $paths) {
                // ล็อกแถวผู้ใช้ ไม่ใช่แถวตรา — ดวงแรกยังไม่มีแถวให้ล็อก
                User::whereKey($user->id)->lockForUpdate()->first();
                $stamp = ParkStamp::firstOrNew(['user_id' => $user->id, 'national_park_id' => $park->id]);
                $old = $stamp->exists ? [$stamp->disk, [$stamp->page_path, $stamp->stamp_path]] : null;
                $stamp->fill($attrs + ['disk' => $disk] + $paths)->save();

                return [$stamp, $old];
            });
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete(array_values($paths));

            throw $e;
        }

        if ($old) {
            DeleteMediaFilesJob::dispatch($old[0], $old[1]);
        }

        return $stamp->load('trip:id,title,slug');
    }

    /**
     * แก้วันที่ ทริป บันทึก หรือเปลี่ยนอุทยานที่เลือกผิด — รูปเดิมไม่เปลี่ยน
     *
     * @throws \Exception
     */
    public function update(ParkStamp $stamp, array $data): ParkStamp
    {
        $attrs = $this->details($stamp->user_id, $data);

        if (isset($data['national_park_id']) && (int) $data['national_park_id'] !== $stamp->national_park_id) {
            $park = NationalPark::active()->find($data['national_park_id'])
                ?? throw new \Exception('ไม่พบอุทยานนี้ในสมุด ลองเลือกใหม่อีกครั้ง');
            $taken = ParkStamp::where('user_id', $stamp->user_id)->where('national_park_id', $park->id)->exists();
            if ($taken) {
                throw new \Exception('คุณมีตราของอุทยานนี้อยู่แล้ว');
            }
            $attrs['national_park_id'] = $park->id;
        }

        $stamp->fill($attrs)->save();

        return $stamp->load('trip:id,title,slug');
    }

    /** ลบแล้วไฟล์ถูกกวาดตามผ่าน ParkStamp::deleted */
    public function delete(ParkStamp $stamp): void
    {
        $stamp->delete();
    }

    /** ทริปที่ผู้ใช้เดินจบแล้ว — ตัวเลือกเดียวที่ตราผูกได้ */
    public function linkableTripIds(int $userId): array
    {
        return $this->passport->completedTripsFor($userId)
            ->map(fn (array $t) => $t['trip']->id)
            ->unique()
            ->values()
            ->all();
    }

    public function present(ParkStamp $stamp): array
    {
        return [
            'id' => $stamp->id,
            'park_id' => $stamp->national_park_id,
            'stamped_on' => $stamp->stamped_on?->toDateString(),
            'note' => $stamp->note,
            'stamp_kind' => $stamp->stamp_kind,
            // ลิงก์หมดอายุใน 30 นาที — แอปแคชรูปด้วย image_key ไม่ใช่ URL
            'stamp_url' => MediaDisk::privateUrl($stamp->stamp_path),
            'page_url' => MediaDisk::privateUrl($stamp->page_path),
            'image_key' => 'park-stamp-'.$stamp->id.'-'.substr(md5($stamp->stamp_path), 0, 8),
            'trip' => $stamp->trip ? [
                'id' => $stamp->trip->id,
                'title' => $stamp->trip->title,
                'slug' => $stamp->trip->slug,
            ] : null,
            'created_at' => $stamp->created_at?->toIso8601String(),
        ];
    }

    private function presentPark(NationalPark $park): array
    {
        return [
            'id' => $park->id,
            'code' => $park->code,
            'name' => $park->tr('name'),
            // ค้นด้วยชื่อไทยได้เสมอแม้แอปเป็นภาษาอื่น — ตราในสมุดเขียนไทย
            'name_th' => $park->name,
            'aliases' => $park->aliases ?? [],
            'kind' => $park->kind,
            'region' => $park->region,
            'provinces' => array_map(fn (string $key) => ThaiProvinces::label($key), $park->provinces ?? []),
        ];
    }

    /** @throws \Exception เมื่อผูกกับทริปที่ยังไม่เคยเดินจบ */
    private function details(int $userId, array $data): array
    {
        $attrs = array_intersect_key($data, array_flip(['stamped_on', 'note', 'trip_id']));

        if (array_key_exists('note', $attrs)) {
            $attrs['note'] = trim((string) $attrs['note']) ?: null;
        }
        if (array_key_exists('trip_id', $attrs)) {
            $attrs['trip_id'] = $attrs['trip_id'] ? (int) $attrs['trip_id'] : null;
            if ($attrs['trip_id'] && ! in_array($attrs['trip_id'], $this->linkableTripIds($userId), true)) {
                throw new \Exception('ผูกตราได้เฉพาะทริปที่คุณเดินทางจบแล้ว');
            }
        }

        return $attrs;
    }

    /** @return array{page_path: string, stamp_path: string} */
    private function storeFiles(int $userId, string $disk, UploadedFile $page, UploadedFile $stampImage): array
    {
        $stored = [];
        foreach (['page_path' => $page, 'stamp_path' => $stampImage] as $column => $file) {
            $path = $file->store(self::FOLDER."/{$userId}", $disk);
            if (! $path) {
                Storage::disk($disk)->delete(array_values($stored));

                throw new \Exception('อัปโหลดรูปไม่สำเร็จ ลองใหม่อีกครั้ง');
            }
            $stored[$column] = $path;
        }

        return $stored;
    }
}
