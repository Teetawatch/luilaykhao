<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\SmartNotification;
use App\Models\User;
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
 * บัญชีรับเงินในใบสมัครไม่บังคับ เก็บแบบเข้ารหัส ใบที่ไม่ผ่าน/ถอน ลบทิ้งทันที
 */
class PartnerApplicationService
{
    public function __construct(private PartnerService $partners) {}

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
     * @param  array<string, mixed>  $data  ผ่าน validation ของ controller แล้ว
     */
    public function submit(User $user, array $data): PartnerApplication
    {
        [$application, $resubmitted] = DB::transaction(function () use ($user, $data) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $latest = PartnerApplication::where('user_id', $user->id)->latest('id')->lockForUpdate()->first();

            $fields = [
                'display_name' => trim($data['display_name']),
                'phone' => trim($data['phone']),
                'desired_code' => filled($data['desired_code'] ?? null) ? Partner::normalizeCode($data['desired_code']) ?: null : null,
                'channels' => $this->cleanChannels($data['channels'] ?? []),
                'plan' => trim($data['plan']),
                'experience' => self::clean($data['experience'] ?? null),
                'payout_account' => $this->cleanAccount($data['payout_account'] ?? null),
                'terms_accepted_at' => now(),
                'status' => PartnerApplication::STATUS_PENDING,
            ];

            if ($latest?->status === PartnerApplication::STATUS_NEEDS_INFO) {
                $latest->update($fields);

                return [$latest, true];
            }

            if ($reason = $this->blockReason($user, $latest)) {
                throw new \Exception(self::blockMessage($reason, $this->reapplyAt($latest)));
            }

            return [PartnerApplication::create($fields + ['user_id' => $user->id]), false];
        });

        $this->notifyTeam(
            $application,
            $resubmitted ? 'ผู้สมัครพาร์ทเนอร์ส่งข้อมูลเพิ่มแล้ว' : 'มีคนสมัครพาร์ทเนอร์ช่วยขาย',
            $application->display_name.' · '.$this->channelSummary($application),
        );

        return $application->fresh();
    }

    public function withdraw(PartnerApplication $application): PartnerApplication
    {
        return DB::transaction(function () use ($application) {
            $locked = PartnerApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception('ใบสมัครนี้พิจารณาเสร็จแล้ว ถอนไม่ได้');
            }

            $locked->update(['status' => PartnerApplication::STATUS_WITHDRAWN, 'payout_account' => null]);

            return $locked->fresh();
        });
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
            $partner->forceFill(['terms_accepted_at' => $locked->terms_accepted_at])->save();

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
            ]);

            return $locked;
        });

        $partner = $approved->partner;
        $this->notifyApplicant(
            $approved,
            'partner_application_approved',
            'ยินดีต้อนรับสู่พาร์ทเนอร์ช่วยขาย 🎉',
            'ใบสมัครผ่านแล้ว โค้ดของคุณคือ '.$partner?->code.' · คอม '.$partner?->rateLabel().' — แตะเพื่อเอาลิงก์ไปแชร์ได้เลย',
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
        $rejected = DB::transaction(function () use ($application, $admin, $reason) {
            $locked = PartnerApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception('ใบสมัครนี้พิจารณาไปแล้ว');
            }

            $locked->update([
                'status' => PartnerApplication::STATUS_REJECTED,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'review_message' => trim($reason),
                'payout_account' => null,
            ]);

            return $locked;
        });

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
                'ได้ค่าคอมจากทุกใบจองที่มาจากลิงก์หรือโค้ดของคุณ เมื่อลูกค้าเดินทางจริง',
                'ไม่ต้องรับเงินลูกค้า ไม่ต้องตอบคำถามทริป — ลูกค้าจองและจ่ายกับเราโดยตรง',
                'เห็นตัวเลขจริง: แชร์กี่ครั้ง มีคนกดกี่คน จองกี่ใบ แยกตามที่โพสต์',
                'ลิงก์จำลูกค้าไว้ 30 วัน กลับมาจองทีหลังก็ยังได้คอม',
            ],
            'terms' => [
                'ลูกค้าจ่ายเงินเข้าบริษัทโดยตรงเสมอ ห้ามรับเงินค่าทริปแทน',
                'คอมคิดจากค่าทริปหลังส่วนลด ไม่รวมค่าบริการเสริมและค่าเช่าอุปกรณ์ อนุมัติหลังวันเดินทางกลับเมื่อลูกค้าชำระครบ',
                'ใบจองที่ยกเลิกหรือคืนเงินไม่มีคอม · จองให้ตัวเองหรือคนในบ้านไม่นับคอม',
                'ห้ามโฆษณาเกินจริง ห้ามสัญญาส่วนลดหรือของแถมที่บริษัทไม่ได้ให้ และห้ามยิงโฆษณาด้วยชื่อแบรนด์ของเรา',
                'ทีมงานหยุดบัญชีได้ถ้าพบการปั๊มคลิก การจองปลอม หรือทำผิดกติกา',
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
