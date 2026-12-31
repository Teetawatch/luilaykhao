<?php

namespace App\Services;

use App\Models\Airline;
use App\Models\User;
use App\Support\Airlines;
use App\Support\MediaDisk;
use App\Support\Thumbnailer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** โลโก้สายการบินที่ทีมงานอัปโหลดเอง (หน้าเตรียมบิน → โลโก้สายการบิน) */
class AirlineLogoService
{
    /** แสดงสูงราว 28 จุด — เผื่อจอ 3 เท่าและโลโก้แบบมีตัวหนังสือที่กว้างกว่าสูง */
    private const MAX_EDGE = 400;

    /**
     * ทุกสายในทะเบียน + สายที่เพิ่มเอง — ที่ใส่โลโก้แล้วขึ้นก่อน
     *
     * @return list<array{code: string, name: string, logo_url: ?string, custom: bool}>
     */
    public function list(): array
    {
        $rows = Airline::get()->keyBy('code');
        $known = Airlines::all();

        return collect(array_keys($known))
            ->merge($rows->keys())
            ->map(fn ($code) => (string) $code)
            ->unique()
            ->map(fn (string $code) => [
                'code' => $code,
                'name' => $rows->get($code)?->name
                    ?? (isset($known[$code]) ? $known[$code]['th'].' ('.$known[$code]['en'].')' : $code),
                'logo_url' => Airlines::logoUrl($code),
                'custom' => ! isset($known[$code]),
            ])
            ->sortBy(fn (array $row) => [$row['logo_url'] ? 0 : 1])
            ->values()
            ->all();
    }

    /** @throws \Exception */
    public function save(string $code, ?UploadedFile $logo, ?string $name, ?User $actor): void
    {
        $code = Str::upper($code);
        if (! isset(Airlines::all()[$code]) && blank($name) && ! Airline::where('code', $code)->exists()) {
            throw new \Exception('กรอกชื่อสายการบินด้วย');
        }

        $path = $logo ? $this->store($code, $logo) : null;
        $airline = Airline::firstOrNew(['code' => $code]);
        $old = $airline->logo_path;

        $airline->fill([
            'updated_by' => $actor?->id,
            ...(filled($name) ? ['name' => trim($name)] : []),
            ...($path ? ['logo_path' => $path] : []),
        ])->save();

        if ($path && $old) {
            Storage::disk(MediaDisk::name())->delete($old);
        }
    }

    /** เอาโลโก้ออก — สายที่เพิ่มเองหายไปทั้งแถว สายในทะเบียนกลับเป็นแบบไม่มีโลโก้ */
    public function remove(string $code): void
    {
        $airline = Airline::where('code', Str::upper($code))->first();
        if (! $airline) {
            return;
        }

        $path = $airline->logo_path;
        $airline->delete();

        if ($path) {
            Storage::disk(MediaDisk::name())->delete($path);
        }
    }

    /** ชื่อไฟล์ใหม่ทุกครั้ง — เปลี่ยนโลโก้แล้วแอปและเบราว์เซอร์ต้องไม่ค้างรูปเก่าในแคช */
    private function store(string $code, UploadedFile $logo): string
    {
        $bytes = Thumbnailer::fromPath($logo->getRealPath(), self::MAX_EDGE);
        if ($bytes === null) {
            throw new \Exception('อ่านไฟล์รูปนี้ไม่ได้ ลองบันทึกเป็น PNG แล้วอัปโหลดใหม่');
        }

        $path = 'airlines/'.Str::lower($code).'-'.Str::lower(Str::random(12)).'.jpg';
        Storage::disk(MediaDisk::name())->put($path, $bytes, 'public');

        return $path;
    }
}
