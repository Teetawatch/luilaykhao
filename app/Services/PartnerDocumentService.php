<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\SmartNotification;
use App\Models\User;
use App\Support\MediaDisk;
use App\Support\PartnerTerms;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * เอกสารพาร์ทเนอร์ช่วยขาย: รูปบัตรประชาชน + หน้าสมุดบัญชี (เจ้าของสั่ง 2026-12-14)
 *
 * ไฟล์อยู่บน private disk ใต้ partner-documents/ เปิดได้ด้วยลิงก์ลงชื่ออายุสั้นของทีมงานเท่านั้น
 * พาร์ทเนอร์ (ไม่ใช่ครีเอเตอร์) ต้องมีครบสองรูปก่อนขอถอนเงินเอง — คนที่ทีมงานเปิดให้ก่อนมีกติกานี้
 * ส่งเพิ่มได้จากหน้าพาร์ทเนอร์ (submitForPartner) พร้อมบัญชีรับเงินและกดยอมรับกติกาฉบับปัจจุบัน
 */
class PartnerDocumentService
{
    public const FOLDER = 'partner-documents';

    /** ครีเอเตอร์ใช้ระบบถอนเงินเดียวกันแต่ไม่ถูกบังคับเอกสาร (เจ้าของสั่งเฉพาะพาร์ทเนอร์ช่วยขาย) */
    public static function required(Partner $partner): bool
    {
        return ! $partner->isCreator();
    }

    public static function complete(Partner $partner): bool
    {
        return filled($partner->id_card_image) && filled($partner->bank_book_image);
    }

    /** ที่หน้าพาร์ทเนอร์เห็น — ไม่มีลิงก์รูป บอกแค่ว่าส่งอะไรแล้วบ้าง */
    public static function statusFor(Partner $partner): array
    {
        return [
            'required' => self::required($partner),
            'id_card' => filled($partner->id_card_image),
            'bank_book' => filled($partner->bank_book_image),
            'complete' => self::complete($partner),
            'submitted_at' => $partner->documents_submitted_at?->toISOString(),
            'terms_accepted_at' => $partner->terms_accepted_at?->toISOString(),
            'terms_version' => $partner->terms_version,
            'terms_current' => $partner->terms_version === PartnerTerms::version(),
        ];
    }

    /** ที่ทีมงานเห็น — ลิงก์รูปอายุสั้น */
    public static function adminView(?string $idCard, ?string $bankBook): array
    {
        return [
            'id_card_image_url' => MediaDisk::privateUrl($idCard),
            'bank_book_image_url' => MediaDisk::privateUrl($bankBook),
        ];
    }

    /**
     * พาร์ทเนอร์ส่ง/เปลี่ยนเอกสาร + บัญชีรับเงิน + ยอมรับกติกาฉบับปัจจุบัน
     *
     * เปลี่ยนเลขบัญชีหรือชื่อบัญชี = ต้องแนบหน้าสมุดบัญชีใหม่ · ยังไม่มีรูปบัตร = ต้องแนบ
     *
     * @param  array{bank: string, number: string, name: string}  $account
     */
    public function submitForPartner(Partner $partner, array $account, ?UploadedFile $idCard, ?UploadedFile $bankBook): Partner
    {
        $account = [
            'bank' => trim((string) ($account['bank'] ?? '')),
            'number' => trim((string) ($account['number'] ?? '')),
            'name' => trim((string) ($account['name'] ?? '')),
        ];
        $partner = $partner->fresh() ?? $partner;
        $current = is_array($partner->payout_account) ? $partner->payout_account : null;
        $accountChanged = ! $current
            || self::digits($current['number'] ?? '') !== self::digits($account['number'])
            || trim((string) ($current['name'] ?? '')) !== $account['name'];

        if (! $idCard && blank($partner->id_card_image)) {
            throw new \Exception('กรุณาแนบรูปบัตรประชาชน');
        }
        if (! $bankBook && (blank($partner->bank_book_image) || $accountChanged)) {
            throw new \Exception('กรุณาแนบรูปหน้าสมุดบัญชีของบัญชีที่จะรับเงิน');
        }

        // เก็บไฟล์ก่อนเปิด transaction — อัปโหลดขึ้น R2 ช้า ไม่ควรถือ lock ไว้ระหว่างนั้น
        $newIdCard = $idCard ? $this->store($idCard) : null;
        $newBankBook = $bankBook ? $this->store($bankBook) : null;

        try {
            [$saved, $replaced] = DB::transaction(function () use ($partner, $account, $newIdCard, $newBankBook) {
                $locked = Partner::lockForUpdate()->findOrFail($partner->id);
                $replaced = [];
                $fields = [
                    'payout_account' => $account,
                    'documents_submitted_at' => now(),
                    'terms_accepted_at' => now(),
                    'terms_version' => PartnerTerms::version(),
                ];
                if ($newIdCard) {
                    $replaced[] = $locked->id_card_image;
                    $fields['id_card_image'] = $newIdCard;
                }
                if ($newBankBook) {
                    $replaced[] = $locked->bank_book_image;
                    $fields['bank_book_image'] = $newBankBook;
                }
                $locked->forceFill($fields)->save();

                return [$locked, $replaced];
            });
        } catch (\Throwable $e) {
            $this->delete([$newIdCard, $newBankBook]);
            throw $e;
        }

        $this->delete($replaced);
        $this->notifyTeam($saved);

        return $saved;
    }

    public function store(UploadedFile $file): string
    {
        $path = $file->store(self::FOLDER.'/'.date('Y/m'), MediaDisk::slipDisk());
        if (! $path) {
            throw new \Exception('อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return $path;
    }

    /** @param  array<int, string|null>  $paths */
    public function delete(array $paths): void
    {
        $paths = array_values(array_filter(
            $paths,
            fn ($p) => is_string($p) && str_starts_with($p, self::FOLDER.'/'),
        ));
        if ($paths === []) {
            return;
        }

        try {
            Storage::disk(MediaDisk::slipDisk())->delete($paths);
        } catch (\Throwable $e) {
            Log::warning('PartnerDocumentService delete failed — '.$e->getMessage());
        }
    }

    private function notifyTeam(Partner $partner): void
    {
        try {
            User::whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'finance']))->each(fn (User $admin) => SmartNotification::send(
                $admin->id,
                'partner_documents_submitted',
                'พาร์ทเนอร์ส่งเอกสารรับเงินแล้ว',
                $partner->display_name.' ('.$partner->code.') ส่งบัตรประชาชน/หน้าสมุดบัญชี — ตรวจชื่อบัญชีให้ตรงบัตรก่อนโอน',
                ['partner_id' => $partner->id, 'route' => 'admin.partners'],
            ));
        } catch (\Throwable $e) {
            Log::warning('PartnerDocumentService notifyTeam failed — '.$e->getMessage());
        }
    }

    private static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }
}
