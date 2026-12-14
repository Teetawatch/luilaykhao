<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerPayout;
use App\Models\PartnerWithdrawalRequest;
use App\Models\SmartNotification;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * คำขอถอนเงินที่พาร์ทเนอร์/ครีเอเตอร์กดเอง (Creator Partner เฟส 2)
 *
 * ไม่มีกระเป๋าเงินแยก — ยอดที่ถอนได้คือแถว partner_commissions ที่อนุมัติแล้วและยังไม่โอน
 * (คอม + โบนัส + ค่าคลิกที่ผ่านช่วงตรวจสอบ − ยอดหักคืน) เหมือนที่ทีมงานกวาดโอนอยู่แล้ว
 *
 * - ขอได้ทีละคำขอ · พาร์ทเนอร์ (ไม่ใช่ครีเอเตอร์) ต้องส่งบัตร+หน้าสมุดบัญชีแล้ว · ต้องมีบัญชีรับเงิน · ยอดต้องถึงขั้นต่ำ (creator_min_payout ใช้กับทั้งสองแบบ)
 * - ทีมงานโอนด้วยปุ่มบันทึกการโอนเดิม → PartnerService::recordPayout ปิดคำขอเป็น paid เอง
 * - ทีมงานปฏิเสธได้พร้อมเหตุผล (เช่น เลขบัญชีผิด) — ยอดยังอยู่ ขอใหม่ได้ทันที
 * - พาร์ทเนอร์ยกเลิกเองได้ระหว่างรอ · บัญชีที่หยุดชั่วคราวยังถอนเงินที่ได้มาแล้วได้
 */
class PartnerWithdrawalService
{
    /** ยอดขั้นต่ำที่กดขอถอนเองได้ — เจ้าของเลือก ฿300 ใช้กับทั้งพาร์ทเนอร์และครีเอเตอร์ */
    public function minimum(): float
    {
        return max(1.0, (float) SiteSettings::get('creator_min_payout'));
    }

    /** ยอดที่อนุมัติแล้วและยังไม่โอน (หักยอดคืนแล้ว) */
    public function available(Partner $partner): float
    {
        return round((float) PartnerCommission::where('partner_id', $partner->id)
            ->where('status', PartnerCommission::STATUS_APPROVED)
            ->whereNull('payout_id')
            ->sum('amount'), 2);
    }

    public function pendingFor(Partner $partner): ?PartnerWithdrawalRequest
    {
        return PartnerWithdrawalRequest::where('partner_id', $partner->id)
            ->where('status', PartnerWithdrawalRequest::STATUS_PENDING)
            ->latest('id')
            ->first();
    }

    /**
     * สิ่งที่หน้าพาร์ทเนอร์/ครีเอเตอร์ต้องใช้วาดปุ่มถอนเงิน
     *
     * block_code ให้แอปแปลข้อความเอง (หน้าครีเอเตอร์มีอังกฤษ/จีน) · block_reason = ข้อความไทยสำเร็จรูป
     *
     * @return array<string, mixed>
     */
    public function state(Partner $partner): array
    {
        $available = $this->available($partner);
        $minimum = $this->minimum();
        $pending = $this->pendingFor($partner);
        $accountReady = $partner->payoutAccountSummary() !== null;
        // พาร์ทเนอร์ช่วยขายต้องส่งบัตรประชาชน + หน้าสมุดบัญชีก่อน (ครีเอเตอร์ไม่บังคับ)
        $documentsReady = ! PartnerDocumentService::required($partner) || PartnerDocumentService::complete($partner);

        [$code, $reason] = match (true) {
            $pending !== null => ['pending', 'มีคำขอถอนเงินรอทีมงานโอนอยู่แล้ว'],
            ! $documentsReady => ['no_documents', 'ส่งรูปบัตรประชาชนและหน้าสมุดบัญชีก่อนขอถอน'],
            ! $accountReady => ['no_account', 'ใส่บัญชีรับเงินก่อนขอถอน'],
            $available <= 0 => ['nothing', 'ยังไม่มียอดที่ถอนได้ — รายได้จะถอนได้หลังผ่านช่วงตรวจสอบ/หลังเดินทาง'],
            $available < $minimum => ['below_minimum', 'ถอนได้เมื่อยอดถึง ฿'.number_format($minimum).' (อีก ฿'.number_format($minimum - $available, 2).')'],
            default => [null, null],
        };

        $last = PartnerWithdrawalRequest::where('partner_id', $partner->id)
            ->where('status', '!=', PartnerWithdrawalRequest::STATUS_PENDING)
            ->latest('id')
            ->first();

        return [
            'available' => $available,
            'minimum' => $minimum,
            'account_ready' => $accountReady,
            'documents_ready' => $documentsReady,
            'can_request' => $code === null,
            'block_code' => $code,
            'block_reason' => $reason,
            'pending' => $pending ? self::row($pending) : null,
            // คำขอล่าสุดที่ปิดไปแล้ว — ให้เห็นเหตุผลถ้าทีมงานปฏิเสธ
            'last' => $last ? self::row($last) : null,
        ];
    }

    public function request(Partner $partner, ?string $note = null): PartnerWithdrawalRequest
    {
        $request = DB::transaction(function () use ($partner, $note) {
            // ล็อกแถวพาร์ทเนอร์ กันกดสองครั้งพร้อมกันแล้วได้สองคำขอ
            $partner = Partner::lockForUpdate()->findOrFail($partner->id);
            $state = $this->state($partner);

            if (! $state['can_request']) {
                throw new \Exception($state['block_reason']);
            }

            return PartnerWithdrawalRequest::create([
                'partner_id' => $partner->id,
                'amount' => $state['available'],
                'status' => PartnerWithdrawalRequest::STATUS_PENDING,
                'note' => filled($note) ? mb_substr(trim($note), 0, 300) : null,
            ]);
        });

        $this->notifyTeam($partner, $request);

        return $request;
    }

    public function cancel(Partner $partner): PartnerWithdrawalRequest
    {
        return DB::transaction(function () use ($partner) {
            $request = PartnerWithdrawalRequest::where('partner_id', $partner->id)
                ->where('status', PartnerWithdrawalRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            if (! $request) {
                throw new \Exception('ไม่มีคำขอถอนเงินที่รออยู่');
            }

            $request->update([
                'status' => PartnerWithdrawalRequest::STATUS_CANCELLED,
                'decided_at' => now(),
            ]);

            return $request;
        });
    }

    /** ทีมงานยังโอนให้ไม่ได้ — ยอดยังอยู่ พาร์ทเนอร์แก้แล้วขอใหม่ได้ */
    public function reject(PartnerWithdrawalRequest $request, User $admin, string $reason): PartnerWithdrawalRequest
    {
        $request = DB::transaction(function () use ($request, $admin, $reason) {
            $request = PartnerWithdrawalRequest::lockForUpdate()->findOrFail($request->id);

            if (! $request->isPending()) {
                throw new \Exception('คำขอนี้ปิดไปแล้ว');
            }

            $request->update([
                'status' => PartnerWithdrawalRequest::STATUS_REJECTED,
                'reject_reason' => mb_substr(trim($reason), 0, 300),
                'decided_by_id' => $admin->id,
                'decided_at' => now(),
            ]);

            return $request;
        });

        $partner = $request->partner;
        if ($partner) {
            $this->safeNotify(
                $partner->user_id,
                'partner_withdrawal_rejected',
                'ทีมงานยังโอนเงินให้ไม่ได้',
                $request->reject_reason.' — ยอดของคุณยังอยู่ครบ แก้ไขแล้วกดขอถอนใหม่ได้เลย',
                ['route' => $partner->isCreator() ? 'creator' : 'partner', 'withdrawal_id' => $request->id],
            );
        }

        return $request;
    }

    /** เรียกจากในทรานแซกชันของ recordPayout — โอนแล้วคือจบคำขอที่รออยู่ */
    public function markPaid(Partner $partner, PartnerPayout $payout, User $admin): void
    {
        PartnerWithdrawalRequest::where('partner_id', $partner->id)
            ->where('status', PartnerWithdrawalRequest::STATUS_PENDING)
            ->update([
                'status' => PartnerWithdrawalRequest::STATUS_PAID,
                'payout_id' => $payout->id,
                'decided_by_id' => $admin->id,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /** @return array<string, mixed> */
    public static function row(PartnerWithdrawalRequest $request): array
    {
        return [
            'id' => $request->id,
            'amount' => (float) $request->amount,
            'status' => $request->status,
            'note' => $request->note,
            'reject_reason' => $request->reject_reason,
            'payout_id' => $request->payout_id,
            'requested_at' => $request->created_at?->toISOString(),
            'decided_at' => $request->decided_at?->toISOString(),
        ];
    }

    private function notifyTeam(Partner $partner, PartnerWithdrawalRequest $request): void
    {
        try {
            $title = 'คำขอถอนเงิน ฿'.number_format((float) $request->amount, 2);
            $body = ($partner->display_name ?: $partner->code).' ('.($partner->isCreator() ? 'ครีเอเตอร์' : 'พาร์ทเนอร์').') ขอถอนยอดรอโอน — โอนแล้วกดบันทึกการโอนที่หน้าพาร์ทเนอร์';

            User::whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'finance']))
                ->each(fn (User $admin) => SmartNotification::send(
                    $admin->id,
                    'partner_withdrawal_requested',
                    $title,
                    $body,
                    ['partner_id' => $partner->id, 'withdrawal_id' => $request->id, 'route' => 'admin.partners'],
                ));
        } catch (\Throwable $e) {
            Log::warning('PartnerWithdrawalService notifyTeam failed — '.$e->getMessage());
        }
    }

    private function safeNotify(int $userId, string $type, string $title, string $body, array $data): void
    {
        try {
            SmartNotification::send($userId, $type, $title, $body, $data);
        } catch (\Throwable $e) {
            Log::warning('Partner withdrawal notification failed', ['type' => $type, 'message' => $e->getMessage()]);
        }
    }
}
