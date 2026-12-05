<?php

namespace App\Services;

use App\Models\ScheduleStaffAssignment;
use App\Models\StaffEarning;
use App\Models\StaffJobRequest;
use App\Models\StaffPayout;
use App\Models\StaffStrike;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\SiteSettings;
use App\Support\StaffTeamNotifier;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * ค่าตอบแทนสตาฟ (เฟส 4 ของระบบสตาฟฟรีแลนซ์)
 *
 * ทริปจบ → syncEnded() สร้างรายได้ต่อคนต่อรอบ (รออนุมัติ) จากทุกคนที่อยู่ในทีมของรอบ
 * (ยกเว้นพนักงานประจำที่จ่ายนอกระบบ) · งานจากกระดาน = ยอดที่บันทึกตอนได้งาน · ใส่ชื่อเอง =
 * ค่าแรงต่อวันในโปรไฟล์ × จำนวนวัน (ไม่มีเรต = 0 ให้แอดมินใส่ยอด) · ใบเตือน "ไม่มา" = ตัดทิ้ง
 *
 * แอดมิน/การเงินอนุมัติ → ถึงกำหนดจ่ายตาม staff_payout_mode (per_trip = ทันที,
 * semi_monthly = วันที่ 15 / สิ้นเดือน) → โอนเองแล้วบันทึก payout: กวาดรายการที่อนุมัติ
 * หัก ณ ที่จ่าย staff_withholding_percent เมื่อจ่ายครั้งละ ≥ WITHHOLDING_MIN และออกเลข 50 ทวิ
 */
class StaffPayService
{
    /** หัก ณ ที่จ่ายเมื่อจ่ายครั้งละตั้งแต่ 1,000 บาท (เกณฑ์ค่าบริการตามมาตรา 3 เตรส) */
    public const WITHHOLDING_MIN = 1000;

    /** รอบที่จบไปแล้วไม่เกินกี่วันจึงสร้างรายได้ให้ — ไม่ย้อนไปสร้างให้ทริปเก่าก่อนเปิดระบบ */
    public const LOOKBACK_DAYS = 30;

    public function __construct(private ScheduleFinanceService $finance) {}

    // ── สร้างรายได้เมื่อทริปจบ ────────────────────────────────────────

    public function syncEnded(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now('Asia/Bangkok'))->toDateString();
        $from = Carbon::parse($today)->subDays(self::LOOKBACK_DAYS)->toDateString();

        $created = 0;
        TripSchedule::query()
            ->where('status', '!=', 'cancelled')
            ->whereRaw('COALESCE(return_date, departure_date) < ?', [$today])
            ->whereRaw('COALESCE(return_date, departure_date) >= ?', [$from])
            ->whereIn('id', ScheduleStaffAssignment::query()->select('schedule_id'))
            ->with('trip')
            ->each(function (TripSchedule $schedule) use (&$created) {
                $created += $this->syncSchedule($schedule);
            });

        return $created;
    }

    /** สร้างรายได้ให้คนในทีมของรอบที่ยังไม่มี — เรียกซ้ำได้ไม่สร้างซ้ำ */
    public function syncSchedule(TripSchedule $schedule): int
    {
        $assignments = ScheduleStaffAssignment::where('schedule_id', $schedule->id)->get();
        if ($assignments->isEmpty()) {
            return 0;
        }
        $existing = StaffEarning::where('schedule_id', $schedule->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $users = User::whereIn('id', $assignments->pluck('user_id'))->get()->keyBy('id');
        $boardRequests = StaffJobRequest::where('status', StaffJobRequest::STATUS_CONFIRMED)
            ->whereHas('opening', fn ($q) => $q->where('schedule_id', $schedule->id))
            ->get()
            ->keyBy('user_id');
        $noShows = StaffStrike::active()
            ->where('schedule_id', $schedule->id)
            ->where('reason', StaffStrike::REASON_NO_SHOW)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $days = $this->finance->tripDays($schedule);

        $created = 0;
        foreach ($assignments as $assignment) {
            $user = $users->get($assignment->user_id);
            if (! $user || in_array((int) $user->id, $existing, true) || $user->staff_paid_outside) {
                continue;
            }

            $request = $boardRequests->get($user->id);
            if ($request) {
                $rowDays = (int) ($request->pay_days ?: $days);
                $fields = [
                    'source' => StaffEarning::SOURCE_BOARD,
                    'job_request_id' => $request->id,
                    'days' => $rowDays,
                    'rate' => $request->pay_days ? round((float) $request->pay_total / $request->pay_days, 2) : null,
                    'base_amount' => (float) $request->pay_total,
                ];
            } else {
                $rate = $user->staff_day_rate !== null ? (float) $user->staff_day_rate : null;
                $fields = [
                    'source' => StaffEarning::SOURCE_MANUAL,
                    'days' => $days,
                    'rate' => $rate,
                    'base_amount' => $rate !== null ? round($rate * $days, 2) : 0,
                ];
            }

            $noShow = in_array((int) $user->id, $noShows, true);
            StaffEarning::create($fields + [
                'user_id' => $user->id,
                'schedule_id' => $schedule->id,
                'status' => $noShow ? StaffEarning::STATUS_VOID : StaffEarning::STATUS_AWAITING,
                'void_reason' => $noShow ? 'ไม่มาทำงาน (ใบเตือน)' : null,
            ]);
            $created++;
        }

        return $created;
    }

    // ── แอดมิน / การเงิน ────────────────────────────────────────────

    /**
     * อนุมัติหลายรายการพร้อมกัน — รายการยอด 0 (ยังไม่มีเรต) ต้องใส่ยอดก่อน
     *
     * @param  array<int>  $ids
     */
    public function approve(array $ids, User $admin): int
    {
        $rows = StaffEarning::whereIn('id', $ids)->where('status', StaffEarning::STATUS_AWAITING)->get();
        $zero = $rows->filter(fn (StaffEarning $e) => $e->amount() <= 0);
        if ($zero->isNotEmpty()) {
            throw new \Exception('มี '.$zero->count().' รายการที่ยังไม่มียอด — ใส่ยอดหรือตัดรายการก่อนอนุมัติ');
        }

        $due = $this->dueDate(now('Asia/Bangkok'));
        foreach ($rows as $row) {
            $row->update([
                'status' => StaffEarning::STATUS_APPROVED,
                'approved_by_id' => $admin->id,
                'approved_at' => now(),
                'due_on' => $due,
            ]);
        }

        return $rows->count();
    }

    /** วันกำหนดจ่ายของรายการที่อนุมัติวันนี้ */
    public function dueDate(CarbonInterface $approvedOn): string
    {
        $date = Carbon::parse($approvedOn->toDateString());
        if (SiteSettings::get('staff_payout_mode') !== 'semi_monthly') {
            return $date->toDateString();
        }

        return ($date->day <= 15 ? $date->copy()->day(15) : $date->copy()->endOfMonth())->toDateString();
    }

    /** แก้ยอด — ยอดตั้งต้นแก้ได้เฉพาะงานที่ใส่ชื่อเอง (กระดานงานใช้ยอดตอนได้งาน) ส่วนปรับเพิ่ม/ลดได้ทุกรายการ */
    public function adjust(StaffEarning $earning, array $data): StaffEarning
    {
        if (! in_array($earning->status, [StaffEarning::STATUS_AWAITING, StaffEarning::STATUS_APPROVED], true)) {
            throw new \Exception('รายการนี้จ่ายแล้วหรือถูกตัดแล้ว แก้ยอดไม่ได้');
        }

        $fields = [];
        if (array_key_exists('base_amount', $data) && $data['base_amount'] !== null) {
            if ($earning->source === StaffEarning::SOURCE_BOARD && (float) $data['base_amount'] !== (float) $earning->base_amount) {
                throw new \Exception('งานจากกระดานใช้ยอดที่ตกลงตอนได้งาน — ปรับเพิ่ม/ลดในช่องปรับยอดแทน');
            }
            $fields['base_amount'] = round((float) $data['base_amount'], 2);
        }
        if (array_key_exists('adjustment', $data)) {
            $fields['adjustment'] = round((float) ($data['adjustment'] ?? 0), 2);
            $fields['adjustment_note'] = trim((string) ($data['adjustment_note'] ?? '')) ?: null;
            if ((float) $fields['adjustment'] !== 0.0 && ! $fields['adjustment_note']) {
                throw new \Exception('ปรับยอดแล้วต้องบอกเหตุผล — สตาฟจะเห็นข้อความนี้');
            }
        }

        $earning->fill($fields);
        if ($earning->amount() < 0) {
            throw new \Exception('ยอดรวมติดลบไม่ได้');
        }
        $earning->save();

        return $earning;
    }

    public function void(StaffEarning $earning, string $reason): StaffEarning
    {
        if ($earning->status === StaffEarning::STATUS_PAID) {
            throw new \Exception('รายการนี้จ่ายแล้ว');
        }
        $earning->update([
            'status' => StaffEarning::STATUS_VOID,
            'void_reason' => trim($reason),
            'approved_by_id' => null,
            'approved_at' => null,
            'due_on' => null,
        ]);

        return $earning;
    }

    public function restore(StaffEarning $earning): StaffEarning
    {
        if ($earning->status !== StaffEarning::STATUS_VOID) {
            throw new \Exception('รายการนี้ไม่ได้ถูกตัด');
        }
        $earning->update(['status' => StaffEarning::STATUS_AWAITING, 'void_reason' => null]);

        return $earning;
    }

    /** ใบเตือน "ไม่มา" — ตัดรายได้รอบนั้น (ถ้ายังไม่ได้จ่าย) */
    public function voidForNoShow(User $user, TripSchedule $schedule): void
    {
        StaffEarning::where('user_id', $user->id)
            ->where('schedule_id', $schedule->id)
            ->whereIn('status', [StaffEarning::STATUS_AWAITING, StaffEarning::STATUS_APPROVED])
            ->get()
            ->each(fn (StaffEarning $e) => $this->void($e, 'ไม่มาทำงาน (ใบเตือน)'));
    }

    /** ยกเลิกใบเตือน "ไม่มา" — คืนรายได้ที่ถูกตัดเพราะใบนั้น */
    public function restoreAfterNoShowRevoked(int $userId, int $scheduleId): void
    {
        StaffEarning::where('user_id', $userId)
            ->where('schedule_id', $scheduleId)
            ->where('status', StaffEarning::STATUS_VOID)
            ->where('void_reason', 'ไม่มาทำงาน (ใบเตือน)')
            ->get()
            ->each(fn (StaffEarning $e) => $this->restore($e));
    }

    /** พนักงานประจำที่มีเงินเดือน — ไม่สร้างรายได้รายทริป และตัดรายการที่ยังไม่จ่าย */
    public function setPaidOutside(User $user, bool $value): void
    {
        $user->forceFill(['staff_paid_outside' => $value])->save();
        if ($value) {
            StaffEarning::where('user_id', $user->id)
                ->whereIn('status', [StaffEarning::STATUS_AWAITING, StaffEarning::STATUS_APPROVED])
                ->get()
                ->each(fn (StaffEarning $e) => $this->void($e, 'จ่ายนอกระบบ (พนักงานประจำ)'));
        }
    }

    /**
     * บันทึกการโอน — กวาดรายการที่อนุมัติแล้วของคนนี้ (หรือเฉพาะที่เลือก) เข้าก้อนเดียว
     *
     * @param  array{earning_ids?: ?array<int>, reference?: ?string, note?: ?string, slip_path?: ?string}  $data
     */
    public function payout(User $user, User $admin, array $data): StaffPayout
    {
        $payout = DB::transaction(function () use ($user, $admin, $data) {
            $rows = StaffEarning::where('user_id', $user->id)
                ->where('status', StaffEarning::STATUS_APPROVED)
                ->whereNull('payout_id')
                ->when(! empty($data['earning_ids']), fn ($q) => $q->whereIn('id', $data['earning_ids']))
                ->lockForUpdate()
                ->get();

            $gross = round((float) $rows->sum(fn (StaffEarning $e) => $e->amount()), 2);
            if ($rows->isEmpty() || $gross <= 0) {
                throw new \Exception('ยังไม่มียอดที่อนุมัติแล้วให้จ่าย');
            }

            $percent = $gross >= self::WITHHOLDING_MIN ? max(0, (float) SiteSettings::get('staff_withholding_percent')) : 0;
            $withholding = round($gross * $percent / 100, 2);

            $payout = StaffPayout::create([
                'user_id' => $user->id,
                'gross_amount' => $gross,
                'withholding_percent' => $percent,
                'withholding_amount' => $withholding,
                'net_amount' => round($gross - $withholding, 2),
                'earning_count' => $rows->count(),
                'paid_at' => now(),
                'reference' => $data['reference'] ?? null,
                'slip_path' => $data['slip_path'] ?? null,
                'note' => $data['note'] ?? null,
                'certificate_no' => $withholding > 0 ? $this->nextCertificateNo() : null,
                'paid_by_id' => $admin->id,
            ]);

            StaffEarning::whereIn('id', $rows->pluck('id'))->update([
                'status' => StaffEarning::STATUS_PAID,
                'payout_id' => $payout->id,
            ]);

            return $payout;
        });

        StaffTeamNotifier::toStaff(
            $user->id,
            'staff_payout',
            'โอนค่าตอบแทนแล้ว '.number_format((float) $payout->net_amount, 2).' บาท',
            $payout->earning_count.' งาน · ยอดก่อนหัก '.number_format((float) $payout->gross_amount, 2).' บาท'
                .((float) $payout->withholding_amount > 0
                    ? ' · หัก ณ ที่จ่าย '.number_format((float) $payout->withholding_amount, 2).' บาท (ดาวน์โหลดหนังสือรับรองได้ในหน้ารายได้)'
                    : ''),
            ['route' => 'staff_earnings', 'payout_id' => $payout->id],
        );

        return $payout;
    }

    /**
     * เลขที่ 50 ทวิ = ปี พ.ศ./ลำดับในปี (เรียกใต้ transaction) — คอลัมน์เป็น unique
     * ถ้าสองคนโอนพร้อมกันได้เลขซ้ำ อีกฝั่งจะล้มทั้ง transaction แทนที่จะออกเลขซ้ำ
     * (ไม่ใช้ lockForUpdate()->count() — Postgres ไม่ยอมให้ FOR UPDATE คู่กับ aggregate)
     */
    private function nextCertificateNo(): string
    {
        $year = now('Asia/Bangkok')->year + 543;
        $last = StaffPayout::where('certificate_no', 'like', $year.'/%')
            ->pluck('certificate_no')
            ->map(fn ($no) => (int) substr((string) $no, strlen($year.'/')))
            ->max() ?? 0;

        return $year.'/'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    public function certificateUrl(StaffPayout $payout): ?string
    {
        if (! $payout->certificate_no) {
            return null;
        }

        return URL::temporarySignedRoute('staff.tax-certificate', now()->addMinutes(30), ['payout' => $payout->id]);
    }

    // ── บัญชีรับเงิน ────────────────────────────────────────────────

    public function updateAccount(User $user, array $data): User
    {
        $account = [
            'bank' => trim((string) ($data['bank'] ?? '')),
            'number' => preg_replace('/\D/', '', (string) ($data['number'] ?? '')),
            'name' => trim((string) ($data['name'] ?? '')),
            'promptpay' => preg_replace('/\D/', '', (string) ($data['promptpay'] ?? '')),
            'address' => trim((string) ($data['address'] ?? '')),
        ];
        if ($account['number'] === '' && $account['promptpay'] === '') {
            throw new \Exception('กรอกเลขบัญชีหรือพร้อมเพย์อย่างน้อยหนึ่งอย่าง');
        }
        $user->forceFill(['staff_payout_account' => $account])->save();

        return $user;
    }

    /** บัญชีแบบปิดบางส่วน — สตาฟเห็นของตัวเองแบบนี้ (เต็มเฉพาะฝั่งการเงิน) */
    public function maskedAccount(User $user): ?array
    {
        $a = $user->staff_payout_account;
        if (! is_array($a) || (($a['number'] ?? '') === '' && ($a['promptpay'] ?? '') === '')) {
            return null;
        }
        $mask = fn (string $v) => $v === '' ? '' : str_repeat('•', max(0, strlen($v) - 4)).substr($v, -4);

        return [
            'bank' => $a['bank'] ?? '',
            'number_masked' => $mask((string) ($a['number'] ?? '')),
            'name' => $a['name'] ?? '',
            'promptpay_masked' => $mask((string) ($a['promptpay'] ?? '')),
            'has_address' => trim((string) ($a['address'] ?? '')) !== '',
        ];
    }

    // ── หน้าตาข้อมูล ────────────────────────────────────────────────

    public function earningPayload(StaffEarning $e): array
    {
        $schedule = $e->schedule;

        return [
            'id' => $e->id,
            'status' => $e->status,
            'source' => $e->source,
            'days' => $e->days,
            'rate' => $e->rate !== null ? (float) $e->rate : null,
            'base_amount' => (float) $e->base_amount,
            'adjustment' => (float) $e->adjustment,
            'adjustment_note' => $e->adjustment_note,
            'amount' => $e->amount(),
            'void_reason' => $e->void_reason,
            'due_on' => $e->due_on?->toDateString(),
            'approved_at' => $e->approved_at?->toISOString(),
            'payout_id' => $e->payout_id,
            'schedule' => $schedule ? [
                'id' => $schedule->id,
                'trip_title' => $schedule->trip?->title,
                'date_label' => $schedule->dateRangeLabelThai(),
                'return_date' => ($schedule->return_date ?? $schedule->departure_date)?->toDateString(),
            ] : null,
        ];
    }

    public function payoutPayload(StaffPayout $p): array
    {
        return [
            'id' => $p->id,
            'gross_amount' => (float) $p->gross_amount,
            'withholding_percent' => (float) $p->withholding_percent,
            'withholding_amount' => (float) $p->withholding_amount,
            'net_amount' => (float) $p->net_amount,
            'earning_count' => $p->earning_count,
            'paid_at' => $p->paid_at?->toISOString(),
            'reference' => $p->reference,
            'note' => $p->note,
            'certificate_no' => $p->certificate_no,
            'certificate_url' => $this->certificateUrl($p),
        ];
    }

    /** หน้า "รายได้ของฉัน" — งานที่จะถึง (ประมาณการ) + รายได้แต่ละรอบ + ประวัติการโอน */
    public function statement(User $user): array
    {
        $earnings = StaffEarning::with('schedule.trip')
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(100)
            ->get();
        $payouts = StaffPayout::where('user_id', $user->id)->latest('paid_at')->limit(50)->get();

        $upcoming = TripSchedule::with('trip:id,title')
            ->whereHas('activeStaff', fn ($q) => $q->where('users.id', $user->id))
            ->where('status', '!=', 'cancelled')
            ->whereRaw('COALESCE(return_date, departure_date) >= ?', [now('Asia/Bangkok')->toDateString()])
            ->orderBy('departure_date')
            ->get();
        $boardPay = StaffJobRequest::where('user_id', $user->id)
            ->where('status', StaffJobRequest::STATUS_CONFIRMED)
            ->with('opening:id,schedule_id')
            ->get()
            ->mapWithKeys(fn (StaffJobRequest $r) => [$r->opening?->schedule_id => (float) $r->pay_total]);

        $sum = fn (string $status) => round((float) $earnings->where('status', $status)->sum(fn (StaffEarning $e) => $e->amount()), 2);
        $yearStart = now('Asia/Bangkok')->startOfYear();

        return [
            'paid_outside' => (bool) $user->staff_paid_outside,
            'payout_mode' => SiteSettings::get('staff_payout_mode'),
            'withholding_percent' => (float) SiteSettings::get('staff_withholding_percent'),
            'withholding_min' => self::WITHHOLDING_MIN,
            'account' => $this->maskedAccount($user),
            'totals' => [
                'awaiting' => $sum(StaffEarning::STATUS_AWAITING),
                'approved' => $sum(StaffEarning::STATUS_APPROVED),
                'paid_this_year' => round((float) $payouts->filter(fn ($p) => $p->paid_at && $p->paid_at->gte($yearStart))->sum('net_amount'), 2),
            ],
            'upcoming' => $user->staff_paid_outside ? [] : $upcoming->map(function (TripSchedule $s) use ($user, $boardPay) {
                $days = $this->finance->tripDays($s);
                $estimate = $boardPay->get($s->id)
                    ?? ($user->staff_day_rate !== null ? round((float) $user->staff_day_rate * $days, 2) : null);

                return [
                    'schedule_id' => $s->id,
                    'trip_title' => $s->trip?->title,
                    'date_label' => $s->dateRangeLabelThai(),
                    'estimate' => $estimate,
                    'from_board' => $boardPay->has($s->id),
                ];
            })->values()->all(),
            'earnings' => $earnings->map(fn (StaffEarning $e) => $this->earningPayload($e))->all(),
            'payouts' => $payouts->map(fn (StaffPayout $p) => $this->payoutPayload($p))->all(),
        ];
    }

    /**
     * หน้าแอดมิน — รายการรออนุมัติ (แยกตามรอบ) + ยอดรอจ่ายต่อคน + โอนล่าสุด
     */
    public function overview(): array
    {
        $this->syncEnded();
        $today = now('Asia/Bangkok')->toDateString();

        $awaiting = StaffEarning::with(['schedule.trip', 'user'])
            ->where('status', StaffEarning::STATUS_AWAITING)
            ->get()
            ->groupBy('schedule_id')
            ->map(fn (Collection $rows) => [
                'schedule' => $this->earningPayload($rows->first())['schedule'],
                'total' => round((float) $rows->sum(fn (StaffEarning $e) => $e->amount()), 2),
                'rows' => $rows->map(fn (StaffEarning $e) => $this->earningPayload($e) + [
                    'user' => ['id' => $e->user?->id, 'name' => $e->user?->name, 'nickname' => $e->user?->nickname],
                ])->values()->all(),
            ])
            ->sortBy(fn ($g) => $g['schedule']['return_date'] ?? '')
            ->values()
            ->all();

        $approved = StaffEarning::with('user')
            ->where('status', StaffEarning::STATUS_APPROVED)
            ->get()
            ->groupBy('user_id')
            ->map(function (Collection $rows) use ($today) {
                $user = $rows->first()->user;
                $gross = round((float) $rows->sum(fn (StaffEarning $e) => $e->amount()), 2);

                return [
                    'user' => ['id' => $user?->id, 'name' => $user?->name, 'nickname' => $user?->nickname, 'avatar_url' => $user?->avatar_url],
                    'count' => $rows->count(),
                    'gross' => $gross,
                    'due_count' => $rows->filter(fn (StaffEarning $e) => $e->due_on && $e->due_on->toDateString() <= $today)->count(),
                    'next_due' => $rows->pluck('due_on')->filter()->min()?->toDateString(),
                    'has_account' => $user ? $this->maskedAccount($user) !== null : false,
                ];
            })
            ->sortByDesc('due_count')
            ->values()
            ->all();

        $recent = StaffPayout::with('user')->latest('paid_at')->limit(30)->get();
        // รายการที่ถูกตัดใน 60 วัน — คืนกลับได้ถ้าตัดผิด
        $voided = StaffEarning::with(['schedule.trip', 'user'])
            ->where('status', StaffEarning::STATUS_VOID)
            ->where('updated_at', '>=', now()->subDays(60))
            ->latest('updated_at')
            ->limit(50)
            ->get();

        return [
            'payout_mode' => SiteSettings::get('staff_payout_mode'),
            'withholding_percent' => (float) SiteSettings::get('staff_withholding_percent'),
            'withholding_min' => self::WITHHOLDING_MIN,
            'awaiting' => $awaiting,
            'approved' => $approved,
            'payouts' => $recent->map(fn (StaffPayout $p) => $this->payoutPayload($p) + [
                'user' => ['id' => $p->user?->id, 'name' => $p->user?->name],
            ])->all(),
            'voided' => $voided->map(fn (StaffEarning $e) => $this->earningPayload($e) + [
                'user' => ['id' => $e->user?->id, 'name' => $e->user?->name, 'nickname' => $e->user?->nickname],
            ])->all(),
        ];
    }

    /** รายคนสำหรับหน้าโอน — บัญชีเต็ม (เฉพาะการเงิน) + รายการที่อนุมัติแล้ว */
    public function payeeDetail(User $user): array
    {
        $rows = StaffEarning::with('schedule.trip')
            ->where('user_id', $user->id)
            ->where('status', StaffEarning::STATUS_APPROVED)
            ->orderBy('due_on')
            ->get();
        $account = is_array($user->staff_payout_account) ? $user->staff_payout_account : null;

        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'nickname' => $user->nickname, 'phone' => $user->phone],
            'account' => $account,
            'has_tax_id' => filled($user->id_card),
            'earnings' => $rows->map(fn (StaffEarning $e) => $this->earningPayload($e))->all(),
            'payouts' => StaffPayout::where('user_id', $user->id)->latest('paid_at')->limit(20)->get()
                ->map(fn (StaffPayout $p) => $this->payoutPayload($p))->all(),
        ];
    }

    /** จำนวนที่ต้องจัดการ — ป้ายเมนูแอดมิน: รออนุมัติ + ถึงกำหนดจ่าย */
    public function attentionCount(): int
    {
        return StaffEarning::where('status', StaffEarning::STATUS_AWAITING)->count()
            + StaffEarning::where('status', StaffEarning::STATUS_APPROVED)
                ->whereDate('due_on', '<=', now('Asia/Bangkok')->toDateString())
                ->distinct('user_id')
                ->count('user_id');
    }
}
