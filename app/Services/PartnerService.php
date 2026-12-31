<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerPayout;
use App\Models\SmartNotification;
use App\Models\TripPost;
use App\Models\User;
use App\Support\SiteSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * พาร์ทเนอร์ช่วยขาย — คนนอกแชร์ลิงก์/โค้ดของตัวเอง แล้วได้ค่าคอมจากใบจองที่เดินทางจริง
 *
 * กติกาเงิน:
 * - ลูกค้าจ่ายเข้าบริษัทตรงทางเดิมเสมอ พาร์ทเนอร์ไม่เคยแตะเงินลูกค้า
 * - ผูกกับใบจอง ไม่ใช่ตัวลูกค้า · ใบที่ผูกแล้วไม่ถูกลิงก์ใหม่ทับ (ทีมงานเปลี่ยนได้)
 * - จองให้ตัวเองไม่ได้คอม · พาร์ทเนอร์ที่หยุดไว้ไม่รับใบใหม่
 * - คอมเกิด (pending) เมื่อใบจองยืนยัน แช่อัตรา ณ ตอนนั้นไว้ · อนุมัติหลังวันกลับของรอบ
 *   และชำระครบแล้ว โดยคิดยอดใหม่จากใบจอง ณ วันนั้น (ย้ายรอบ/ลดคน/ปรับยอดก็ตามมาเอง)
 * - ฐานคอม = ค่าทริปหลังส่วนลด ไม่รวมค่าบริการเสริม ค่าเช่าอุปกรณ์ และยอดที่ยกเว้น
 *   (บัตรของขวัญนับ เพราะเป็นเงินที่ลูกค้าจ่ายมาแล้ว)
 * - ยกเลิก/คืนเงินก่อนจ่ายคอม → ตัดทิ้ง · จ่ายไปแล้ว → แถว clawback ติดลบ หักรอบถัดไป
 */
class PartnerService
{
    /** สถานะใบจองที่ถือว่าขายได้จริง */
    public const EARNING_STATUSES = ['confirmed', 'completed'];

    public const ENDED_STATUSES = ['cancelled', 'refunded'];

    /** post = กด "ดูทริปนี้" จากโพสต์ของครีเอเตอร์ */
    public const SOURCES = ['link', 'code', 'admin', 'post'];

    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    // ── บัญชีพาร์ทเนอร์ ─────────────────────────────────────────────

    public function create(User $admin, array $data): Partner
    {
        $user = User::findOrFail($data['user_id']);

        if (Partner::where('user_id', $user->id)->exists()) {
            throw new \Exception('บัญชีนี้เป็นพาร์ทเนอร์อยู่แล้ว');
        }

        $code = filled($data['code'] ?? null) ? Partner::normalizeCode($data['code']) : $this->generateCode();
        $this->assertCodeAvailable($code);

        return Partner::create([
            'user_id' => $user->id,
            'code' => $code,
            'display_name' => $data['display_name'] ?? $user->name,
            'commission_type' => $data['commission_type'],
            'commission_rate' => $data['commission_rate'],
            'status' => Partner::STATUS_ACTIVE,
            'payout_account' => $this->cleanAccount($data['payout_account'] ?? null),
            'note' => $data['note'] ?? null,
            'created_by_id' => $admin->id,
        ]);
    }

    public function update(Partner $partner, array $data): Partner
    {
        if (array_key_exists('code', $data) && filled($data['code'])) {
            $code = Partner::normalizeCode($data['code']);
            if ($code !== $partner->code) {
                $this->assertCodeAvailable($code);
                $partner->code = $code;
            }
        }

        foreach (['display_name', 'commission_type', 'commission_rate', 'status', 'note', 'click_rewards_enabled'] as $field) {
            if (array_key_exists($field, $data)) {
                $partner->{$field} = $data[$field];
            }
        }

        // กฎอัตราค่าคลิกเฉพาะคน (เฟส 3) — null = ใช้ตัวเลขกลาง
        $overrides = ['click_reward_override', 'click_daily_max_count_override', 'click_daily_max_amount_override'];
        foreach ($overrides as $field) {
            if (array_key_exists($field, $data)) {
                $partner->{$field} = $data[$field];
            }
        }
        $changed = collect($overrides)->filter(fn ($f) => $partner->isDirty($f))
            ->mapWithKeys(fn ($f) => [$f => ['from' => $partner->getOriginal($f), 'to' => $partner->{$f}]])
            ->all();
        if ($changed) {
            PartnerAuditLog::record('rate_override_updated', auth()->id(), $partner->id, $partner, $changed);
        }

        if ($partner->isDirty('click_rewards_enabled')) {
            PartnerAuditLog::record(
                $partner->click_rewards_enabled ? 'click_rewards_on' : 'click_rewards_off',
                auth()->id(),
                $partner->id,
                $partner,
            );
        }

        if (array_key_exists('payout_account', $data)) {
            $partner->payout_account = $this->cleanAccount($data['payout_account']);
        }

        $partner->save();

        return $partner;
    }

    /** พาร์ทเนอร์แก้บัญชีรับเงินของตัวเอง */
    public function updatePayoutAccount(Partner $partner, array $account): Partner
    {
        $partner->update(['payout_account' => $this->cleanAccount($account)]);

        return $partner;
    }

    public function generateCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (Partner::where('code', $code)->exists());

        return $code;
    }

    private function assertCodeAvailable(string $code): void
    {
        if (strlen($code) < 4 || strlen($code) > 20) {
            throw new \Exception('โค้ดพาร์ทเนอร์ต้องเป็นตัวอักษรอังกฤษหรือตัวเลข 4–20 ตัว');
        }

        if (Partner::where('code', $code)->exists()) {
            throw new \Exception('โค้ด '.$code.' ถูกใช้แล้ว');
        }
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

    // ── ผูกกับใบจอง ─────────────────────────────────────────────────

    /**
     * ผูกใบจองที่ลูกค้าเพิ่งสร้างกับโค้ดที่แนบมา (จากลิงก์หรือพิมพ์เอง)
     *
     * ไม่เคยทำให้การจองล้ม — โค้ดผิด/หยุดใช้/จองให้ตัวเอง แค่ไม่ผูก
     */
    public function attributeFromCode(Booking $booking, ?string $code, string $source = 'link', ?int $postId = null, ?string $linkToken = null): bool
    {
        if ($booking->partner_id || blank($code)) {
            return false;
        }

        $partner = Partner::findByCode($code);

        if (! $partner || ! $partner->isActive() || $partner->user_id === $booking->user_id) {
            return false;
        }

        // ปิดโครงการครีเอเตอร์แล้ว = ไม่มีคอมจากโพสต์ใหม่ (พาร์ทเนอร์ตามสัญญาไม่เกี่ยว)
        if ($partner->isCreator() && ! SiteSettings::bool('creator_program_enabled')) {
            return false;
        }

        // โพสต์ที่พามา ต้องเป็นโพสต์ที่แสดงอยู่ของเจ้าของโค้ดเอง — ไม่งั้นนับเป็นลิงก์ธรรมดา
        $post = $postId
            ? TripPost::published()->whereKey($postId)->where('user_id', $partner->user_id)->first()
            : null;
        if ($source === 'post' && ! $post) {
            $source = 'link';
        }

        $source = $post ? 'post' : (in_array($source, self::SOURCES, true) ? $source : 'link');
        // ลิงก์ติดตามของพาร์ทเนอร์คนนี้เท่านั้น (ลิงก์ที่ลบไปแล้วยังนับ — โพสต์เก่ายังมีคนกด)
        $link = $source === 'link' ? app(PartnerLinkTracker::class)->linkFor($partner, $linkToken) : null;

        $booking->forceFill([
            'partner_id' => $partner->id,
            'partner_source' => $source,
            'partner_post_id' => $post?->id,
            'partner_link_id' => $link?->id,
        ])->saveQuietly();

        // บัตรของขวัญจ่ายครบ = ใบยืนยันไปแล้วก่อนมาถึงตรงนี้ ไม่มีการเปลี่ยนสถานะให้จับอีก
        $this->ensureCommission($booking);

        return true;
    }

    /**
     * ไม่มีโค้ดแนบมากับการจอง แต่บัญชีนี้เพิ่งกดลิงก์พาร์ทเนอร์ (ตอนล็อกอินอยู่ ภายในช่วง attribution)
     * จากเครื่องหรือแอปอื่น — ผูกตามคลิกล่าสุดนั้น (กติกาเดียวกับ attributeFromCode)
     */
    public function attributeFromAccount(Booking $booking): bool
    {
        if ($booking->partner_id || ! $booking->user) {
            return false;
        }

        try {
            $attribution = app(PartnerRewardService::class)->attributionFor($booking->user);
            if (! $attribution) {
                return false;
            }

            return $this->attributeFromCode($booking, $attribution->partner->code, 'link', null, $attribution->link?->token);
        } catch (\Throwable $e) {
            Log::warning('Partner account attribution failed', ['message' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * ทีมงานผูก/เปลี่ยน/ถอดพาร์ทเนอร์ของใบจอง (ลูกค้าทักมาบอกว่ามาจากใคร)
     */
    public function assignByAdmin(Booking $booking, ?Partner $partner): Booking
    {
        return DB::transaction(function () use ($booking, $partner) {
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);

            if ($partner && $partner->user_id === $booking->user_id) {
                throw new \Exception('ใบจองนี้เป็นของพาร์ทเนอร์เอง ผูกคอมมิชชันให้ตัวเองไม่ได้');
            }

            if ($partner?->id === $booking->partner_id) {
                return $booking;
            }

            $current = PartnerCommission::where('booking_id', $booking->id)
                ->where('type', PartnerCommission::TYPE_COMMISSION)
                ->lockForUpdate()
                ->first();

            if ($current && $current->status === PartnerCommission::STATUS_PAID) {
                throw new \Exception('จ่ายคอมมิชชันของใบนี้ให้พาร์ทเนอร์เดิมไปแล้ว เปลี่ยนไม่ได้');
            }

            // แถวเดิมยังไม่มีใครได้เงิน ลบทิ้งเลยเพื่อให้ unique(booking_id, type) ว่างให้คนใหม่
            $current?->delete();

            $booking->forceFill([
                'partner_id' => $partner?->id,
                'partner_source' => $partner ? 'admin' : null,
                'partner_post_id' => null,
                'partner_link_id' => null,
            ])->saveQuietly();

            $this->ensureCommission($booking, notify: false);

            return $booking;
        });
    }

    // ── วงจรค่าคอม ──────────────────────────────────────────────────

    /**
     * ใบจองยืนยันแล้ว → เปิดแถวคอม (หรือชุบแถวที่เคยถูกตัดเพราะยกเลิกขึ้นมาใหม่)
     */
    public function ensureCommission(Booking $booking, bool $notify = true): ?PartnerCommission
    {
        if (! $booking->partner_id || ! in_array($booking->status, self::EARNING_STATUSES, true)) {
            return null;
        }

        $partner = Partner::find($booking->partner_id);

        if (! $partner) {
            return null;
        }

        $existing = PartnerCommission::where('booking_id', $booking->id)
            ->where('type', PartnerCommission::TYPE_COMMISSION)
            ->first();

        if ($existing && $existing->status !== PartnerCommission::STATUS_VOID) {
            return $existing;
        }

        [$rateType, $rate, $cap] = $this->rateFor($partner);
        $snapshot = $this->snapshot($booking, $rateType, $rate, $cap)
            + ['review_flag' => $this->reviewFlagFor($booking, $partner)];

        if ($existing) {
            $existing->update($snapshot + [
                'rate_type' => $rateType,
                'rate' => $rate,
                'rate_cap' => $cap,
                'status' => PartnerCommission::STATUS_PENDING,
                'voided_at' => null,
                'void_reason' => null,
                'approved_at' => null,
            ]);

            return $existing;
        }

        // แคมเปญโบนัสต่อการจองที่ใบนี้เข้าเงื่อนไข ณ ตอนยืนยัน — จ่ายจริงตอนคอมอนุมัติ
        $campaign = app(PartnerCampaignService::class)->bookingCampaignFor($partner, $booking->schedule?->trip_id);

        $commission = PartnerCommission::create($snapshot + [
            'partner_id' => $partner->id,
            'booking_id' => $booking->id,
            'partner_campaign_id' => $campaign?->id,
            'trip_post_id' => $booking->partner_post_id,
            'type' => PartnerCommission::TYPE_COMMISSION,
            'status' => PartnerCommission::STATUS_PENDING,
            'rate_type' => $rateType,
            'rate' => $rate,
            'rate_cap' => $cap,
        ]);

        // ใบที่แอดมินแยกออกมาตอนย้ายรอบ (replicate พา partner_id มาด้วย) ถูกสร้างก่อน
        // ย้ายผู้เดินทางเข้าไป — ไม่ใช่ยอดขายใหม่ ไม่ต้องแจ้ง (ยอดจริงคิดใหม่ตอนอนุมัติ)
        if ($notify && $commission->seats > 0) {
            $this->notifySale($partner, $commission);
        }

        return $commission;
    }

    /**
     * ใบจองถูกยกเลิก/คืนเงิน — ยังไม่จ่ายก็ตัดทิ้ง จ่ายไปแล้วก็ตั้งยอดหักคืน
     */
    public function handleBookingEnded(Booking $booking): void
    {
        // คอม + โบนัสแคมเปญของใบนี้ ไปด้วยกันเสมอ
        $rows = PartnerCommission::where('booking_id', $booking->id)
            ->whereIn('type', [PartnerCommission::TYPE_COMMISSION, PartnerCommission::TYPE_CAMPAIGN_BONUS])
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $reason = $booking->status === 'refunded' ? 'คืนเงินการจอง' : 'ยกเลิกการจอง';
        $paid = 0.0;

        foreach ($rows as $row) {
            if (in_array($row->status, [PartnerCommission::STATUS_PENDING, PartnerCommission::STATUS_APPROVED], true)) {
                $this->voidRow($row, $reason);

                continue;
            }

            if ($row->status === PartnerCommission::STATUS_PAID && (float) $row->amount > 0) {
                $paid += (float) $row->amount;
            }
        }

        if ($paid <= 0) {
            return;
        }

        $ref = $rows->firstWhere('type', PartnerCommission::TYPE_COMMISSION) ?? $rows->first();

        PartnerCommission::firstOrCreate(
            ['booking_id' => $booking->id, 'type' => PartnerCommission::TYPE_CLAWBACK],
            [
                'partner_id' => $ref->partner_id,
                'booking_ref' => $ref->booking_ref,
                'trip_title' => $ref->trip_title,
                'departure_date' => $ref->departure_date,
                'status' => PartnerCommission::STATUS_APPROVED,
                'seats' => 0,
                'base_amount' => 0,
                'rate_type' => $ref->rate_type,
                'rate' => $ref->rate,
                'amount' => -1 * round($paid, 2),
                'approved_at' => now(),
                'void_reason' => $reason.' หลังจ่ายคอมมิชชันแล้ว',
            ],
        );
    }

    /** ตัดแถวที่ยังไม่จ่าย — โบนัสแคมเปญคืนงบแคมเปญด้วย */
    private function voidRow(PartnerCommission $row, string $reason): void
    {
        DB::transaction(function () use ($row, $reason) {
            $row->update([
                'status' => PartnerCommission::STATUS_VOID,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            if ($row->type === PartnerCommission::TYPE_CAMPAIGN_BONUS) {
                app(PartnerCampaignService::class)->refund($row->partner_campaign_id, (int) round((float) $row->amount * 100));
            }
        });
    }

    /**
     * อนุมัติคอมของรอบที่กลับมาแล้ว (วันกลับผ่านไปแล้วอย่างน้อยหนึ่งวัน) และชำระครบ
     *
     * ใบที่ยังค้างชำระรออยู่ในสถานะเดิมจนกว่าจะจ่ายครบ ไม่ตัดทิ้ง
     */
    public function approveDue(?Carbon $today = null): int
    {
        $today = ($today ?? Carbon::now('Asia/Bangkok'))->copy()->startOfDay();
        $approved = 0;

        PartnerCommission::where('type', PartnerCommission::TYPE_COMMISSION)
            ->where('status', PartnerCommission::STATUS_PENDING)
            ->whereNotNull('booking_id')
            // ใบที่ดูเหมือนจองเอง/คนในบ้าน รอทีมงานตรวจก่อน (clearReviewFlag หรือตัดทิ้ง)
            ->whereNull('review_flag')
            ->with(['booking.schedule.trip', 'partner'])
            ->chunkById(200, function ($rows) use ($today, &$approved) {
                foreach ($rows as $commission) {
                    $booking = $commission->booking;
                    $schedule = $booking?->schedule;

                    if (! $booking || ! $schedule || $booking->awaitsNewRound()) {
                        continue;
                    }

                    if (! in_array($booking->status, self::EARNING_STATUSES, true)) {
                        continue;
                    }

                    $endDate = ($schedule->return_date ?? $schedule->departure_date)?->toDateString();

                    if (! $endDate || Carbon::parse($endDate, 'Asia/Bangkok')->startOfDay()->gte($today)) {
                        continue;
                    }

                    if ($booking->status === 'confirmed' && ! $booking->isFullyPaid()) {
                        continue;
                    }

                    $cap = $commission->rate_cap !== null ? (float) $commission->rate_cap : null;
                    $commission->update($this->snapshot($booking, $commission->rate_type, (float) $commission->rate, $cap) + [
                        'status' => PartnerCommission::STATUS_APPROVED,
                        'approved_at' => now(),
                    ]);
                    $approved++;

                    // โบนัสแคมเปญ (ถ้าใบนี้ขายระหว่างแคมเปญ และงบแคมเปญยังพอ)
                    if ($commission->partner_campaign_id && (float) $commission->amount > 0) {
                        app(PartnerCampaignService::class)->grantBookingBonus($commission);
                    }
                }
            });

        return $approved;
    }

    /**
     * ครีเอเตอร์จองเอง/ให้คนในบ้านจองเพื่อเอาคอม? — เทียบข้อมูลบัญชีครีเอเตอร์กับผู้จอง
     * และผู้เดินทาง เจอ = คืนเหตุผล (คอมนั้นรอทีมงานตรวจ ไม่อนุมัติเอง) ไม่เจอ = null
     *
     * ใช้กับครีเอเตอร์เท่านั้น — พาร์ทเนอร์ตามสัญญาทีมงานรู้จักตัวและตกลงกันเองแล้ว
     */
    public function reviewFlagFor(Booking $booking, Partner $partner): ?string
    {
        if (! $partner->isCreator()) {
            return null;
        }

        $creator = $partner->user;
        if (! $creator) {
            return null;
        }

        $phone = self::phoneKey($creator->phone);
        $idCard = preg_replace('/\D/', '', (string) $creator->id_card);
        $name = self::nameKey($creator->name);
        $lastName = self::nameKey($creator->last_name);

        $reasons = [];
        $booker = $booking->user;

        if ($phone && $booker && self::phoneKey($booker->phone) === $phone) {
            $reasons[] = 'เบอร์ของผู้จองตรงกับเบอร์ครีเอเตอร์';
        }
        if ($lastName && $booker && self::nameKey($booker->last_name) === $lastName) {
            $reasons[] = 'ผู้จองนามสกุลเดียวกับครีเอเตอร์';
        }

        foreach ($booking->passengers()->get() as $passenger) {
            $who = trim((string) $passenger->name) ?: 'ผู้เดินทาง';

            if ($idCard !== '' && preg_replace('/\D/', '', (string) $passenger->id_card) === $idCard) {
                $reasons[] = $who.' ใช้เลขบัตรเดียวกับครีเอเตอร์ (ครีเอเตอร์ไปเอง)';
            } elseif ($name && self::nameKey($passenger->name) === $name) {
                $reasons[] = $who.' ชื่อตรงกับครีเอเตอร์';
            } elseif ($lastName && self::nameKey($passenger->last_name ?: self::lastWord($passenger->name)) === $lastName) {
                $reasons[] = $who.' นามสกุลเดียวกับครีเอเตอร์';
            }

            if ($phone && self::phoneKey($passenger->phone) === $phone) {
                $reasons[] = $who.' ใช้เบอร์ของครีเอเตอร์';
            } elseif ($phone && self::phoneKey($passenger->emergency_phone) === $phone) {
                $reasons[] = $who.' ใส่เบอร์ครีเอเตอร์เป็นผู้ติดต่อฉุกเฉิน';
            }
        }

        $reasons = array_values(array_unique($reasons));

        return $reasons ? mb_substr(implode(' · ', $reasons), 0, 500) : null;
    }

    /** ทีมงานตรวจแล้วไม่ใช่การโกง — ปลดป้าย ให้คอมเดินตามปกติ (อนุมัติรอบถัดไปถ้าถึงเวลา) */
    public function clearReviewFlag(PartnerCommission $commission): PartnerCommission
    {
        $commission->update(['review_flag' => null]);

        return $commission;
    }

    /** 9 หลักท้าย — 0812345678 กับ +66812345678 เป็นเบอร์เดียวกัน */
    private static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    private static function nameKey(?string $name): ?string
    {
        $key = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $name)));

        return mb_strlen($key) >= 2 ? $key : null;
    }

    private static function lastWord(?string $name): ?string
    {
        $parts = preg_split('/\s+/u', trim((string) $name));

        return count($parts) >= 2 ? end($parts) : null;
    }

    /** ทีมงานตัดคอมทิ้งเอง (เช่น พาร์ทเนอร์ให้คนในบ้านจองเพื่อเอาคอม) */
    public function voidCommission(PartnerCommission $commission, string $reason): PartnerCommission
    {
        if (! in_array($commission->status, [PartnerCommission::STATUS_PENDING, PartnerCommission::STATUS_APPROVED], true)) {
            throw new \Exception('ตัดได้เฉพาะคอมมิชชันที่ยังไม่ได้จ่าย');
        }

        $this->voidRow($commission, $reason);

        // ตัดคอมของใบจอง = ตัดโบนัสแคมเปญของใบเดียวกันที่ยังไม่จ่ายด้วย
        if ($commission->type === PartnerCommission::TYPE_COMMISSION && $commission->booking_id) {
            PartnerCommission::where('booking_id', $commission->booking_id)
                ->where('type', PartnerCommission::TYPE_CAMPAIGN_BONUS)
                ->whereIn('status', [PartnerCommission::STATUS_PENDING, PartnerCommission::STATUS_APPROVED])
                ->get()
                ->each(fn (PartnerCommission $bonus) => $this->voidRow($bonus, $reason));
        }

        return $commission->refresh();
    }

    /**
     * บันทึกการโอนคอม — กวาดทุกแถวที่อนุมัติแล้ว (รวมยอดหักคืน) เข้าก้อนเดียว
     */
    public function recordPayout(Partner $partner, User $admin, array $data): PartnerPayout
    {
        $payout = DB::transaction(function () use ($partner, $admin, $data) {
            $rows = PartnerCommission::where('partner_id', $partner->id)
                ->where('status', PartnerCommission::STATUS_APPROVED)
                ->whereNull('payout_id')
                ->lockForUpdate()
                ->get();

            $total = round((float) $rows->sum('amount'), 2);

            if ($rows->isEmpty() || $total <= 0) {
                throw new \Exception('ยังไม่มียอดคอมมิชชันที่อนุมัติแล้วให้จ่าย');
            }

            $minimum = $this->minimumPayout($partner);
            if ($total < $minimum) {
                throw new \Exception('ยอดรอโอน ฿'.number_format($total, 2).' ยังไม่ถึงขั้นต่ำ ฿'.number_format($minimum));
            }

            $payout = PartnerPayout::create([
                'partner_id' => $partner->id,
                'amount' => $total,
                'commission_count' => $rows->whereIn('type', [PartnerCommission::TYPE_COMMISSION, PartnerCommission::TYPE_BONUS])->count(),
                'paid_at' => now(),
                'reference' => $data['reference'] ?? null,
                'slip_path' => $data['slip_path'] ?? null,
                'note' => $data['note'] ?? null,
                'paid_by_id' => $admin->id,
            ]);

            PartnerCommission::whereIn('id', $rows->pluck('id'))->update([
                'status' => PartnerCommission::STATUS_PAID,
                'payout_id' => $payout->id,
            ]);

            // คำขอถอนที่พาร์ทเนอร์กดไว้ (ถ้ามี) จบด้วยการโอนครั้งนี้
            app(PartnerWithdrawalService::class)->markPaid($partner, $payout, $admin);

            return $payout;
        });

        $this->safeNotify(
            $partner->user_id,
            'partner_payout',
            ($partner->isCreator() ? 'โอนรายได้ครีเอเตอร์แล้ว ฿' : 'โอนค่าคอมมิชชันแล้ว ฿').number_format((float) $payout->amount, 2),
            $partner->isCreator()
                ? 'รายได้จาก '.$payout->commission_count.' รายการ โอนเข้าบัญชีของคุณเรียบร้อยแล้ว ขอบคุณที่เล่าทริปให้คนอื่นได้อ่านครับ'
                : 'ค่าคอมมิชชันจาก '.$payout->commission_count.' การจอง โอนเข้าบัญชีของคุณเรียบร้อยแล้ว ขอบคุณที่ร่วมเป็นพาร์ทเนอร์กับเราครับ',
            ['route' => $partner->isCreator() ? 'creator' : 'partner', 'payout_id' => $payout->id],
        );

        return $payout;
    }

    // ── ตัวเลข ──────────────────────────────────────────────────────

    /**
     * ฐานคอม = ค่าทริปที่ลูกค้าจ่ายจริงหลังส่วนลด (รวมส่วนที่จ่ายด้วยบัตรของขวัญ)
     * ไม่รวมค่าบริการเสริม ค่าเช่าอุปกรณ์ ค่ารถรับส่ง ค่าทำ Border Pass และยอดที่ทีมงานยกเว้นให้
     */
    public function baseAmount(Booking $booking): float
    {
        $base = (float) $booking->total_amount
            + (float) $booking->voucher_amount
            - (float) $booking->waived_amount
            - (float) $booking->addons_total
            - (float) $booking->options_total
            - (float) $booking->rentals_total
            - (float) $booking->transfers_total
            - (float) $booking->border_pass_total;

        return round(max(0.0, $base), 2);
    }

    /**
     * อัตราที่ใช้กับใบจองใหม่ของพาร์ทเนอร์คนนี้: [rate_type, rate, เพดานต่อใบ|null]
     * ครีเอเตอร์ใช้ตัวเลขกลางจาก SiteSettings (แก้ที่ /admin/settings แล้วมีผลกับใบใหม่)
     *
     * @return array{0: string, 1: float, 2: float|null}
     */
    public function rateFor(Partner $partner): array
    {
        if ($partner->isCreator()) {
            $cap = (float) SiteSettings::get('creator_commission_cap');

            return [Partner::TYPE_PERCENT, (float) SiteSettings::get('creator_commission_percent'), $cap > 0 ? $cap : null];
        }

        return [$partner->commission_type, (float) $partner->commission_rate, null];
    }

    /** ยอดรอโอนขั้นต่ำ — ครีเอเตอร์ตาม SiteSettings, พาร์ทเนอร์ตามสัญญาไม่มีขั้นต่ำ */
    public function minimumPayout(Partner $partner): float
    {
        return $partner->isCreator() ? max(0.0, (float) SiteSettings::get('creator_min_payout')) : 0.0;
    }

    public function commissionFor(Booking $booking, string $type, float $rate, ?float $cap = null): array
    {
        $seats = $booking->passengers()->count();
        $base = $this->baseAmount($booking);

        $amount = $type === Partner::TYPE_PER_SEAT
            // ต่อที่นั่งต้องไม่เกินเงินที่เข้าบริษัทจริง (ใบที่ยกเว้นค่าทริปทั้งหมดได้ 0)
            ? min($seats * $rate, $base)
            : $base * $rate / 100;

        if ($cap !== null && $cap > 0) {
            $amount = min($amount, $cap);
        }

        return ['seats' => $seats, 'base_amount' => $base, 'amount' => round(max(0.0, $amount), 2)];
    }

    private function snapshot(Booking $booking, string $type, float $rate, ?float $cap = null): array
    {
        $booking->loadMissing('schedule.trip');

        return $this->commissionFor($booking, $type, $rate, $cap) + [
            'booking_ref' => $booking->booking_ref,
            'trip_title' => $booking->schedule?->trip?->title,
            'departure_date' => $booking->schedule?->departure_date,
        ];
    }

    /**
     * @return array{pending: float, approved: float, paid: float, bookings: int, seats: int}
     */
    public function summary(Partner $partner): array
    {
        $rows = PartnerCommission::where('partner_id', $partner->id)
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->selectRaw('status, type, SUM(amount) as total, COUNT(*) as n, SUM(seats) as seats')
            ->groupBy('status', 'type')
            ->get();

        $sum = fn (string $status) => round((float) $rows->where('status', $status)->sum('total'), 2);
        $commissions = $rows->where('type', PartnerCommission::TYPE_COMMISSION);
        $bonuses = $rows->whereIn('type', [PartnerCommission::TYPE_BONUS, PartnerCommission::TYPE_CAMPAIGN_BONUS]);

        return [
            'pending' => $sum(PartnerCommission::STATUS_PENDING),
            // ยอดรอโอน (หักยอดคืนแล้ว)
            'approved' => $sum(PartnerCommission::STATUS_APPROVED),
            'paid' => round((float) PartnerPayout::where('partner_id', $partner->id)->sum('amount'), 2),
            'bookings' => (int) $commissions->sum('n'),
            'seats' => (int) $commissions->sum('seats'),
            'bonuses' => (int) $bonuses->sum('n'),
            'bonus_total' => round((float) $bonuses->sum('total'), 2),
            // ยอดรอโอนต้องถึงเท่านี้ก่อน (ครีเอเตอร์) — 0 = ไม่มีขั้นต่ำ
            'min_payout' => $this->minimumPayout($partner),
        ];
    }

    // ── แจ้งเตือน ───────────────────────────────────────────────────

    private function notifySale(Partner $partner, PartnerCommission $commission): void
    {
        $this->safeNotify(
            $partner->user_id,
            'partner_sale',
            $commission->trip_post_id ? 'มีคนจองทริปจากโพสต์ของคุณ 🎉' : 'มีคนจองผ่านลิงก์ของคุณ 🎉',
            trim(($commission->trip_title ?? 'ทริป').' · '.$commission->seats.' ที่นั่ง · ค่าคอมมิชชันโดยประมาณ ฿'
                .number_format((float) $commission->amount, 2).' (ได้หลังเดินทาง)'),
            ['route' => $partner->isCreator() ? 'creator' : 'partner', 'commission_id' => $commission->id],
        );
    }

    private function safeNotify(int $userId, string $type, string $title, string $body, array $data): void
    {
        try {
            SmartNotification::send($userId, $type, $title, $body, $data);
        } catch (\Throwable $e) {
            // แจ้งเตือนพลาดต้องไม่ทำให้การยืนยันใบจอง/บันทึกการโอนล้ม
            Log::warning('Partner notification failed', ['type' => $type, 'message' => $e->getMessage()]);
        }
    }
}
