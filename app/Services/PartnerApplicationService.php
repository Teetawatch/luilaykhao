<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\SmartNotification;
use App\Models\User;
use App\Support\PartnerTerms;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * สมัครพาร์ทเนอร์ช่วยขายเอง — ทุกการเปลี่ยนสถานะผ่านที่นี่ ตรวจสถานะใต้ lock
 *
 * อนุมัติ = ทีมงานตั้งอัตราคอม (+ โค้ด) แล้วเปิดแถว partners ผ่าน PartnerService::create
 * ที่เดียวกับปุ่ม "เปิดบัญชีพาร์ทเนอร์" ในหลังบ้าน — จากนั้นใช้ระบบลิงก์/คอม/โอนเดิมทั้งหมด
 *
 * ผู้สมัครไม่ต้องเคยเดินทางกับเรา (ต่างจากครีเอเตอร์) แต่ต้องบอกว่าจะขายที่ไหน ขายยังไง
 *
 * ต้องแนบรูปบัตรประชาชน + หน้าสมุดบัญชี + บัญชีรับเงิน (เจ้าของสั่ง 2026-12-14) และยอมรับกติกาฉบับปัจจุบัน
 * (PartnerTerms — เก็บฉบับ + สำเนาข้อความ + IP ไว้เป็นหลักฐาน) · บัญชีเก็บแบบเข้ารหัส รูปอยู่บน private disk
 * ใบที่ไม่ผ่าน/ถอน ลบบัญชีและรูปทิ้งทันที · อนุมัติ = ย้ายรูปไปอยู่ที่แถว partners
 */
class PartnerApplicationService
{
    public function __construct(private PartnerService $partners, private PartnerDocumentService $documents) {}

    // ── ผู้สมัคร ─────────────────────────────────────────────────────

    public function latestFor(User $user): ?PartnerApplication
    {
        return PartnerApplication::where('user_id', $user->id)->latest('id')->first();
    }

    /**
     * ส่งใบใหม่ได้ไหม — null = ได้ ไม่งั้นคืนเหตุผล (already_partner | creator | open | wait)
     */
    public function blockReason(User $user, ?PartnerApplication $latest = null): ?string
    {
        $partner = Partner::where('user_id', $user->id)->first(['id', 'kind']);
        if ($partner) {
            return $partner->isCreator() ? 'creator' : 'already_partner';
        }

        $latest ??= $this->latestFor($user);
        if ($latest?->isOpen()) {
            return 'open';
        }
        if ($this->reapplyAt($latest)?->isFuture()) {
            return 'wait';
        }

        return null;
    }

    public function reapplyAt(?PartnerApplication $latest): ?Carbon
    {
        if ($latest?->status !== PartnerApplication::STATUS_REJECTED || ! $latest->reviewed_at) {
            return null;
        }

        return $latest->reviewed_at->copy()->addDays(PartnerApplication::REAPPLY_AFTER_DAYS);
    }

    /**
     * ส่งใบสมัคร — ใบใหม่ หรือแก้ใบที่ทีมงานขอข้อมูลเพิ่ม (กลับไปรอพิจารณา)
     *
     * ใบใหม่ต้องแนบรูปทั้งสองรูป · ใบที่แก้ แนบเฉพาะรูปที่อยากเปลี่ยน (ไม่แนบ = ใช้รูปเดิม)
     *
     * @param  array<string, mixed>  $data  ผ่าน validation ของ controller แล้ว
     */
    public function submit(User $user, array $data, ?UploadedFile $idCard = null, ?UploadedFile $bankBook = null, ?string $ip = null): PartnerApplication
    {
        if (filled($data['terms_version'] ?? null) && $data['terms_version'] !== PartnerTerms::version()) {
            throw new \Exception('กติกาพาร์ทเนอร์เพิ่งปรับปรุง กรุณาอ่านกติกาฉบับล่าสุดแล้วกดยอมรับอีกครั้ง');
        }

        // เก็บไฟล์ก่อนเปิด transaction — อัปโหลดขึ้น R2 ช้า ไม่ควรถือ lock ไว้ระหว่างนั้น
        $newIdCard = $idCard ? $this->documents->store($idCard) : null;
        $newBankBook = $bankBook ? $this->documents->store($bankBook) : null;

        try {
            [$application, $resubmitted, $replaced] = DB::transaction(function () use ($user, $data, $newIdCard, $newBankBook, $ip) {
                $user = User::lockForUpdate()->findOrFail($user->id);
                $latest = PartnerApplication::where('user_id', $user->id)->latest('id')->lockForUpdate()->first();
                $editing = $latest?->status === PartnerApplication::STATUS_NEEDS_INFO ? $latest : null;

                if (! $editing && ($reason = $this->blockReason($user, $latest))) {
                    throw new \Exception(self::blockMessage($reason, $this->reapplyAt($latest)));
                }

                if (! $newIdCard && blank($editing?->id_card_image)) {
                    throw new \Exception('กรุณาแนบรูปบัตรประชาชน');
                }
                // แก้ใบที่ขอข้อมูลเพิ่ม: ไม่กรอกบัญชีมา = ใช้บัญชีเดิม · เปลี่ยนบัญชี = ต้องแนบหน้าสมุดบัญชีใหม่
                $account = $this->cleanAccount($data['payout_account'] ?? null) ?? $editing?->payout_account;
                if (! $account) {
                    throw new \Exception('กรุณากรอกบัญชีรับเงิน');
                }
                $accountChanged = $editing && self::accountKey($editing->payout_account) !== self::accountKey($account);
                if (! $newBankBook && (blank($editing?->bank_book_image) || $accountChanged)) {
                    throw new \Exception('กรุณาแนบรูปหน้าสมุดบัญชีของบัญชีที่จะรับเงิน');
                }

                $terms = PartnerTerms::current();
                $fields = [
                    'display_name' => trim($data['display_name']),
                    'phone' => trim($data['phone']),
                    'desired_code' => filled($data['desired_code'] ?? null) ? Partner::normalizeCode($data['desired_code']) ?: null : null,
                    'channels' => $this->cleanChannels($data['channels'] ?? []),
                    'plan' => trim($data['plan']),
                    'experience' => self::clean($data['experience'] ?? null),
                    'payout_account' => $account,
                    'terms_accepted_at' => now(),
                    'terms_version' => $terms['version'],
                    'terms_snapshot' => $terms,
                    'terms_ip' => $ip,
                    'status' => PartnerApplication::STATUS_PENDING,
                ];

                $replaced = [];
                if ($newIdCard) {
                    $replaced[] = $editing?->id_card_image;
                    $fields['id_card_image'] = $newIdCard;
                }
                if ($newBankBook) {
                    $replaced[] = $editing?->bank_book_image;
                    $fields['bank_book_image'] = $newBankBook;
                }

                if ($editing) {
                    $editing->update($fields);

                    return [$editing, true, $replaced];
                }

                return [PartnerApplication::create($fields + ['user_id' => $user->id]), false, []];
            });
        } catch (\Throwable $e) {
            $this->documents->delete([$newIdCard, $newBankBook]);
            throw $e;
        }

        $this->documents->delete($replaced);

        $this->notifyTeam(
            $application,
            $resubmitted ? 'ผู้สมัครพาร์ทเนอร์ส่งข้อมูลเพิ่มแล้ว' : 'มีคนสมัครพาร์ทเนอร์ช่วยขาย',
            $application->display_name.' · '.$this->channelSummary($application),
        );

        return $application->fresh();
    }

    public function withdraw(PartnerApplication $application): PartnerApplication
    {
        [$withdrawn, $files] = DB::transaction(function () use ($application) {
            $locked = PartnerApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception('ใบสมัครนี้พิจารณาเสร็จแล้ว ถอนไม่ได้');
            }

            $files = [$locked->id_card_image, $locked->bank_book_image];
            $locked->update([
                'status' => PartnerApplication::STATUS_WITHDRAWN,
                'payout_account' => null,
                'id_card_image' => null,
                'bank_book_image' => null,
            ]);

            return [$locked->fresh(), $files];
        });

        $this->documents->delete($files);

        return $withdrawn;
    }

    // ── ทีมงาน ──────────────────────────────────────────────────────

    /**
     * อนุมัติ — เปิดบัญชีพาร์ทเนอร์ด้วยอัตราที่ทีมงานตั้ง
     *
     * @param  array{commission_type: string, commission_rate: float|int|string, code?: ?string, display_name?: ?string, message?: ?string}  $data
     */
    public function approve(PartnerApplication $application, User $admin, array $data): PartnerApplication
    {
        $approved = DB::transaction(function () use ($application, $admin, $data) {
            $locked = PartnerApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception('ใบสมัครนี้พิจารณาไปแล้ว');
            }

            $partner = $this->partners->create($admin, [
                'user_id' => $locked->user_id,
                'code' => filled($data['code'] ?? null) ? $data['code'] : $locked->desired_code,
                'display_name' => filled($data['display_name'] ?? null) ? trim($data['display_name']) : $locked->display_name,
                'commission_type' => $data['commission_type'],
                'commission_rate' => $data['commission_rate'],
                'payout_account' => $locked->payout_account,
                'note' => 'สมัครเองผ่านหน้าสมัครพาร์ทเนอร์ (ใบสมัคร #'.$locked->id.')',
            ]);
            // เอกสารย้ายไปอยู่ที่บัญชีพาร์ทเนอร์ (ไฟล์เดิม ไม่คัดลอก) — ใบสมัครไม่ถือซ้ำ
            $partner->forceFill([
                'terms_accepted_at' => $locked->terms_accepted_at,
                'terms_version' => $locked->terms_version,
                'id_card_image' => $locked->id_card_image,
                'bank_book_image' => $locked->bank_book_image,
                'documents_submitted_at' => $locked->id_card_image && $locked->bank_book_image ? $locked->updated_at : null,
            ])->save();

            $user = User::lockForUpdate()->find($locked->user_id);
            if ($user && blank($user->phone)) {
                $user->forceFill(['phone' => $locked->phone])->save();
            }

            $locked->update([
                'status' => PartnerApplication::STATUS_APPROVED,
                'partner_id' => $partner->id,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'review_message' => self::clean($data['message'] ?? null),
                // อยู่ในบัญชีพาร์ทเนอร์แล้ว ไม่ต้องเก็บซ้ำ
                'payout_account' => null,
                'id_card_image' => null,
                'bank_book_image' => null,
            ]);

            return $locked;
        });

        $partner = $approved->partner;
        $this->notifyApplicant(
            $approved,
            'partner_application_approved',
            'ยินดีต้อนรับสู่พาร์ทเนอร์ช่วยขาย 🎉',
            'ใบสมัครผ่านแล้ว โค้ดของคุณคือ '.$partner?->code.' · คอมมิชชัน '.$partner?->rateLabel().' — แตะเพื่อเอาลิงก์ไปแชร์ได้เลย',
        );

        return $approved->fresh(['partner']);
    }

    public function requestInfo(PartnerApplication $application, User $admin, string $message): PartnerApplication
    {
        $updated = DB::transaction(function () use ($application, $admin, $message) {
            $locked = PartnerApplication::lockForUpdate()->findOrFail($application->id);
            if ($locked->status !== PartnerApplication::STATUS_PENDING) {
                throw new \Exception('ขอข้อมูลเพิ่มได้เฉพาะใบที่รอพิจารณาอยู่');
            }

            $locked->update([
                'status' => PartnerApplication::STATUS_NEEDS_INFO,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'review_message' => trim($message),
            ]);

            return $locked;
        });

        $this->notifyApplicant(
            $updated,
            'partner_application_info_needed',
            'ทีมงานขอข้อมูลเพิ่มสำหรับใบสมัครพาร์ทเนอร์',
            trim($message).' — แตะเพื่อแก้ใบสมัครแล้วส่งอีกครั้ง',
        );

        return $updated->fresh();
    }

    public function reject(PartnerApplication $application, User $admin, string $reason): PartnerApplication
    {
        [$rejected, $files] = DB::transaction(function () use ($application, $admin, $reason) {
            $locked = PartnerApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception('ใบสมัครนี้พิจารณาไปแล้ว');
            }

            $files = [$locked->id_card_image, $locked->bank_book_image];
            $locked->update([
                'status' => PartnerApplication::STATUS_REJECTED,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'review_message' => trim($reason),
                'payout_account' => null,
                'id_card_image' => null,
                'bank_book_image' => null,
            ]);

            return [$locked, $files];
        });

        $this->documents->delete($files);

        $this->notifyApplicant(
            $rejected,
            'partner_application_rejected',
            'ผลการสมัครพาร์ทเนอร์ช่วยขาย',
            'ขอบคุณที่สนใจ รอบนี้ยังไม่ผ่าน: '.trim($reason),
        );

        return $rejected->fresh();
    }

    public function updateNote(PartnerApplication $application, ?string $note): PartnerApplication
    {
        $application->update(['admin_note' => self::clean($note)]);

        return $application->fresh();
    }

    // ── หน้าตาข้อมูล ────────────────────────────────────────────────

    public function options(): array
    {
        return [
            'channel_types' => collect(PartnerApplication::CHANNEL_TYPES)
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'max_channels' => PartnerApplication::MAX_CHANNELS,
            'reapply_after_days' => PartnerApplication::REAPPLY_AFTER_DAYS,
            'benefits' => [
                'ได้ค่าคอมมิชชันจากทุกใบจองที่มาจากลิงก์หรือโค้ดของคุณ เมื่อลูกค้าเดินทางจริง',
                'ไม่ต้องรับเงินลูกค้า ไม่ต้องตอบคำถามทริป — ลูกค้าจองและจ่ายกับเราโดยตรง',
                'เห็นตัวเลขจริง: แชร์กี่ครั้ง มีคนกดกี่คน จองกี่ใบ แยกตามที่โพสต์',
                'ลิงก์จำลูกค้าไว้ 30 วัน กลับมาจองทีหลังก็ยังได้คอมมิชชัน',
            ],
            // กติกาที่ต้องกดยอมรับ — ส่ง terms_version กลับมาตอนส่งใบสมัคร (ไม่ตรงฉบับปัจจุบัน = ให้อ่านใหม่)
            'terms' => PartnerTerms::items(),
            'terms_version' => PartnerTerms::version(),
            'minimum_payout' => PartnerTerms::minimumPayout(),
            'documents' => [
                'id_card' => 'รูปบัตรประชาชน (ด้านหน้า เห็นชื่อและเลขบัตรชัด)',
                'bank_book' => 'รูปหน้าสมุดบัญชี (หน้าที่มีชื่อและเลขบัญชี ชื่อเดียวกับบัตร)',
            ],
        ];
    }

    /** ที่ผู้สมัครเห็น — ไม่มีบันทึกภายใน บัญชีรับเงินเห็นแบบปิดเลข */
    public function applicantPayload(PartnerApplication $a): array
    {
        return [
            'id' => $a->id,
            'status' => $a->status,
            'display_name' => $a->display_name,
            'phone' => $a->phone,
            'desired_code' => $a->desired_code,
            'channels' => $a->channels ?? [],
            'plan' => $a->plan,
            'experience' => $a->experience,
            'payout_account' => self::maskedAccount($a->payout_account),
            // ผู้สมัครไม่ได้ลิงก์รูปกลับ — บอกแค่ว่าแนบแล้ว (แก้ใบสมัครไม่ต้องแนบซ้ำ)
            'has_id_card_image' => filled($a->id_card_image),
            'has_bank_book_image' => filled($a->bank_book_image),
            'terms_version' => $a->terms_version,
            'submitted_at' => ($a->updated_at ?? $a->created_at)?->toISOString(),
            'reviewed_at' => $a->reviewed_at?->toISOString(),
            'review_message' => $a->review_message,
        ];
    }

    public function adminRow(PartnerApplication $a, bool $detail = false): array
    {
        $user = $a->user;
        $row = [
            'id' => $a->id,
            'status' => $a->status,
            'display_name' => $a->display_name,
            'phone' => $a->phone,
            'desired_code' => $a->desired_code,
            'channels' => collect($a->channels ?? [])->map(fn ($c) => $c + [
                'label' => PartnerApplication::CHANNEL_TYPES[$c['type'] ?? ''] ?? ($c['type'] ?? ''),
            ])->values()->all(),
            'channel_summary' => $this->channelSummary($a),
            // แนบบัตร + หน้าสมุดบัญชีครบไหม (ใบเก่าก่อนมีกติกานี้ไม่มี — ขอเพิ่มก่อนอนุมัติ)
            'has_documents' => filled($a->id_card_image) && filled($a->bank_book_image)
                || ($a->status === PartnerApplication::STATUS_APPROVED && $a->partner && PartnerDocumentService::complete($a->partner)),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                // ลูกค้าที่เคยเดินทางกับเราแล้วกี่ใบ — ช่วยตัดสินใจ
                'trips' => $user->bookings()->whereIn('status', ['confirmed', 'completed'])->count(),
                'joined_at' => $user->created_at?->toISOString(),
            ] : null,
            'partner_id' => $a->partner_id,
            'created_at' => $a->created_at?->toISOString(),
            'updated_at' => $a->updated_at?->toISOString(),
            'reviewed_at' => $a->reviewed_at?->toISOString(),
            'reviewed_by' => $a->reviewedBy?->name,
            'review_message' => $a->review_message,
        ];

        if (! $detail) {
            return $row;
        }

        $account = $a->payout_account;

        return $row + [
            'plan' => $a->plan,
            'experience' => $a->experience,
            'admin_note' => $a->admin_note,
            'payout_account' => is_array($account) && filled($account['number'] ?? null) ? $account : null,
            'terms_accepted_at' => $a->terms_accepted_at?->toISOString(),
            'terms_version' => $a->terms_version,
            'terms_snapshot' => $a->terms_snapshot,
            'terms_ip' => $a->terms_ip,
            // อนุมัติแล้วรูปย้ายไปอยู่ที่บัญชีพาร์ทเนอร์ — ดูจากที่นั่นแทน
            'documents' => $a->status === PartnerApplication::STATUS_APPROVED && $a->partner
                ? PartnerDocumentService::adminView($a->partner->id_card_image, $a->partner->bank_book_image)
                : PartnerDocumentService::adminView($a->id_card_image, $a->bank_book_image),
        ];
    }

    public static function blockMessage(string $reason, ?Carbon $reapplyAt = null): string
    {
        return match ($reason) {
            'already_partner' => 'บัญชีนี้เป็นพาร์ทเนอร์อยู่แล้ว',
            'creator' => 'บัญชีนี้มีโค้ดครีเอเตอร์อยู่แล้ว ถ้าอยากเปลี่ยนเป็นพาร์ทเนอร์ช่วยขาย ทักทีมงานได้เลย',
            'open' => 'คุณมีใบสมัครที่รอพิจารณาอยู่แล้ว',
            'wait' => 'สมัครใหม่ได้ตั้งแต่ '.($reapplyAt?->timezone('Asia/Bangkok')->format('j/n/Y') ?? 'ภายหลัง'),
            default => 'ตอนนี้ยังสมัครไม่ได้',
        };
    }

    private function channelSummary(PartnerApplication $a): string
    {
        $parts = collect($a->channels ?? [])->map(function ($c) {
            $label = PartnerApplication::CHANNEL_TYPES[$c['type'] ?? ''] ?? 'อื่น ๆ';
            $label = Str::before($label, ' (');

            return filled($c['followers'] ?? null) ? $label.' '.number_format((int) $c['followers']) : $label;
        });

        return $parts->isEmpty() ? '—' : $parts->implode(' · ');
    }

    /** @return list<array{type: string, url: ?string, followers: ?int}> */
    private function cleanChannels(array $channels): array
    {
        return collect($channels)
            ->filter(fn ($c) => is_array($c) && isset(PartnerApplication::CHANNEL_TYPES[$c['type'] ?? '']))
            ->take(PartnerApplication::MAX_CHANNELS)
            ->map(fn ($c) => [
                'type' => $c['type'],
                'url' => self::clean($c['url'] ?? null),
                'followers' => filled($c['followers'] ?? null) ? max(0, (int) $c['followers']) : null,
            ])
            ->values()
            ->all();
    }

    private function cleanAccount(?array $account): ?array
    {
        if (! $account || blank($account['number'] ?? null)) {
            return null;
        }

        return [
            'bank' => trim((string) ($account['bank'] ?? '')),
            'number' => trim((string) $account['number']),
            'name' => trim((string) ($account['name'] ?? '')),
        ];
    }

    private static function accountKey(?array $account): string
    {
        return preg_replace('/\D/', '', (string) ($account['number'] ?? '')).'|'.trim((string) ($account['name'] ?? ''));
    }

    private static function maskedAccount(?array $account): ?array
    {
        if (! is_array($account) || blank($account['number'] ?? null)) {
            return null;
        }

        return [
            'bank' => $account['bank'] ?? '',
            'number_masked' => 'xxx-'.substr(preg_replace('/\D/', '', (string) $account['number']), -4),
            'name' => $account['name'] ?? '',
        ];
    }

    private function notifyTeam(PartnerApplication $application, string $title, string $body): void
    {
        try {
            User::role(['admin', 'operator'])->each(fn (User $admin) => SmartNotification::send(
                $admin->id,
                'partner_application_new',
                $title,
                $body,
                ['partner_application_id' => $application->id, 'route' => 'admin.partners'],
            ));
        } catch (\Throwable $e) {
            Log::warning('PartnerApplicationService notifyTeam failed — '.$e->getMessage());
        }
    }

    private function notifyApplicant(PartnerApplication $application, string $type, string $title, string $body): void
    {
        try {
            SmartNotification::send(
                $application->user_id,
                $type,
                $title,
                $body,
                ['partner_application_id' => $application->id, 'route' => 'partner'],
            );
        } catch (\Throwable $e) {
            Log::warning('PartnerApplicationService notifyApplicant failed — '.$e->getMessage());
        }
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
