<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DailyPickService;
use App\Support\SiteSettings;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ตั้งค่าระบบทั่วไป — ตัวเลขที่เคยฝังไว้ในโค้ด
 *
 * เกณฑ์การันตีออกเดินทาง เกณฑ์ที่นั่งใกล้เต็ม ช่วงเวลางดยิง push และข้อมูลติดต่อ
 * เคยเป็น const ที่ต้อง deploy ใหม่ทุกครั้งที่อยากขยับ ตอนนี้อ่านผ่าน
 * [SiteSettings] ซึ่งมีค่าตั้งต้นเท่าเดิม — เว้นว่างไว้ = ใช้ค่าเดิมทุกประการ
 */
class AdminSettingsController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        return $this->success([
            'settings' => SiteSettings::all(),
            'defaults' => SiteSettings::DEFAULTS,
            // URL ที่ใช้จริงตอนนี้ — ต่างจาก settings.licence_image ตรงที่เผื่อ
            // กรณียังไม่เคยอัปโหลด แล้วระบบถอยไปใช้ไฟล์เดิม แอดมินจะได้เห็นว่า
            // ลูกค้ากำลังเห็นรูปไหนอยู่ ไม่ใช่ช่องว่าง
            'licence_image_url' => SiteSettings::licenceImageUrl(),
        ]);
    }

    /** ข่าวประจำวัน — เรื่องที่ระบบจะเลือกส่ง + ที่ส่งไปแล้ว 7 วันล่าสุด */
    public function dailyPicks(DailyPickService $picks): JsonResponse
    {
        return $this->success($picks->preview());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'guarantee_min_seats' => ['required', 'integer', 'min:1', 'max:50'],
            'low_seat_threshold' => ['required', 'integer', 'min:1', 'max:20'],
            'underfilled_min_seats' => ['required', 'integer', 'min:1', 'max:50'],
            // สั้นกว่า 5 นาทีลูกค้าแทบไม่ทันเปิดแอป ยาวเกิน 3 ชั่วโมงที่นั่งก็จมอยู่กับคนเดียว
            'waitlist_offer_ttl_minutes' => ['required', 'integer', 'min:5', 'max:180'],
            // nullable: ฟอร์มรุ่นก่อนไม่มีช่องนี้ — Setting::put เขียนทับทั้งก้อน
            // 1 วัน = สั่งได้ถึงวันก่อนออก, เกิน 14 วันก็เท่ากับปิดรับตั้งแต่จองเสร็จ
            'rental_cutoff_days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'border_pass_lock_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'quiet_hours_enabled' => ['required', 'boolean'],
            'quiet_start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'quiet_end_hour' => ['required', 'integer', 'min:0', 'max:23'],
            // ข่าวประจำวัน + เพดาน push การตลาด — nullable: ฟอร์มรุ่นก่อนไม่มีช่องนี้
            'daily_picks_enabled' => ['nullable', 'boolean'],
            'marketing_daily_cap' => ['nullable', 'integer', 'min:1', 'max:10'],
            // ไม่ required เพราะ Setting::put เขียนทับทั้งก้อน — ฟอร์มรุ่นก่อนที่ยัง
            // ไม่มีช่องนี้จึงต้องบันทึกผ่านได้โดยไม่ปิดการยิง SMS ทิ้งไปเงียบ ๆ
            'sos_sms_enabled' => ['nullable', 'boolean'],
            'support_phone' => ['nullable', 'string', 'max:40'],
            'support_line' => ['nullable', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:120'],
            // เวลาทำการและผู้ประกอบการ — nullable เพราะ Setting::put เขียนทับ
            // ทั้งก้อน ฟอร์มรุ่นก่อนที่ยังไม่มีช่องเหล่านี้ต้องบันทึกผ่านได้
            // โดยไม่ล้างค่าเดิมทิ้ง (ดูการเติมค่ากลับด้านล่าง)
            'support_hours' => ['nullable', 'string', 'max:120'],
            'support_opens' => ['nullable', 'date_format:H:i'],
            'support_closes' => ['nullable', 'date_format:H:i'],
            'operator_name' => ['nullable', 'string', 'max:160'],
            'operator_address' => ['nullable', 'string', 'max:300'],
            // เลขที่ใบอนุญาตเป็นเอกสารราชการ รูปแบบคือ เลขกลุ่ม/เลขลำดับ
            'licence_no' => ['required', 'string', 'regex:/^[0-9]{1,3}\/[0-9]{3,8}$/'],
            'licence_image' => ['nullable', 'string', 'max:2048'],
            'van_card_image' => ['nullable', 'string', 'max:2048'],
            // บัญชีทริปโหมดเข้มงวด — nullable ทุกช่องเพราะ Setting::put เขียนทับทั้งก้อน
            // ฟอร์มรุ่นก่อนที่ยังไม่มีช่องเหล่านี้จึงต้องบันทึกผ่านได้โดยไม่ปิดโหมดทิ้งเงียบ ๆ
            'finance_strict_mode' => ['nullable', 'boolean'],
            'finance_slip_required_above' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'finance_require_category' => ['nullable', 'boolean'],
            'finance_close_requires_expense' => ['nullable', 'boolean'],
            'finance_close_requires_settled' => ['nullable', 'boolean'],
            // สั้นกว่า 1 วันคือบังคับปิดงบตั้งแต่วันที่กลับถึงบ้าน ยาวเกิน 90 วันก็ไม่เหลือความหมาย
            'finance_close_grace_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'finance_block_new_rounds' => ['nullable', 'boolean'],
            'chat_auto_answer_enabled' => ['nullable', 'boolean'],
            'review_requires_approval' => ['nullable', 'boolean'],
            // กระดานงานสตาฟ — nullable เพราะฟอร์มรุ่นก่อนไม่มีช่องเหล่านี้ (เติมค่าเดิมกลับด้านล่าง)
            'staff_trusted_min_jobs' => ['nullable', 'integer', 'min:0', 'max:50'],
            'staff_trusted_min_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'staff_drop_cutoff_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'staff_strike_days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'staff_suspend_points' => ['nullable', 'integer', 'min:1', 'max:20'],
            'staff_suspend_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'staff_payout_mode' => ['nullable', 'in:per_trip,semi_monthly'],
            'staff_withholding_percent' => ['nullable', 'numeric', 'min:0', 'max:15'],
            'company_tax_id' => ['nullable', 'string', 'regex:/^[0-9]{13}$/'],
            // ครีเอเตอร์ "เล่าทริป" — โบนัสโพสต์ที่คัดเลือก + คอมจากการจอง (เจ้าของโอนเอง)
            'creator_program_enabled' => ['nullable', 'boolean'],
            'creator_bonus_moment' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'creator_bonus_story' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'creator_commission_percent' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'creator_commission_cap' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'creator_min_payout' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);

        if ($data['quiet_start_hour'] === $data['quiet_end_hour']) {
            return $this->error('ช่วงเวลางดรบกวนต้องไม่เริ่มและจบชั่วโมงเดียวกัน', 422);
        }

        $data['sos_sms_enabled'] = (bool) ($data['sos_sms_enabled'] ?? SiteSettings::bool('sos_sms_enabled'));

        // ฟอร์มรุ่นก่อนไม่ได้ส่งช่องเหล่านี้มา — เติมค่าที่ใช้อยู่กลับเข้าไป
        // ไม่งั้นการกดบันทึกจากหน้าเก่าจะล้างเวลาทำการและที่อยู่ทิ้งเงียบ ๆ
        $data['support_hours'] = $data['support_hours'] ?? SiteSettings::supportHours();
        $data['support_opens'] = $data['support_opens'] ?? SiteSettings::supportOpens();
        $data['support_closes'] = $data['support_closes'] ?? SiteSettings::supportCloses();
        $data['operator_name'] = $data['operator_name'] ?? (SiteSettings::get('operator_name') ?: null);
        $data['operator_address'] = $data['operator_address'] ?? (SiteSettings::get('operator_address') ?: null);

        // ไม่ได้ส่งมาเลย (ฟอร์มรุ่นก่อน) ต่างจากส่ง null มา (แอดมินกดเอารูปออก)
        if (! array_key_exists('van_card_image', $data)) {
            $data['van_card_image'] = SiteSettings::get('van_card_image') ?: null;
        }

        $data['rental_cutoff_days'] = (int) ($data['rental_cutoff_days'] ?? SiteSettings::int('rental_cutoff_days'));
        $data['border_pass_lock_days'] = (int) ($data['border_pass_lock_days'] ?? SiteSettings::int('border_pass_lock_days'));

        $data['finance_close_grace_days'] = (int) ($data['finance_close_grace_days'] ?? SiteSettings::financeCloseGraceDays());

        foreach (['finance_strict_mode', 'finance_require_category', 'finance_close_requires_expense', 'finance_close_requires_settled', 'finance_block_new_rounds', 'chat_auto_answer_enabled', 'review_requires_approval'] as $flag) {
            $data[$flag] = (bool) ($data[$flag] ?? SiteSettings::bool($flag));
        }

        foreach (['staff_trusted_min_jobs', 'staff_drop_cutoff_days', 'staff_strike_days', 'staff_suspend_points', 'staff_suspend_days'] as $key) {
            $data[$key] = (int) ($data[$key] ?? SiteSettings::int($key));
        }
        $data['staff_payout_mode'] = $data['staff_payout_mode'] ?? SiteSettings::get('staff_payout_mode');
        $data['staff_withholding_percent'] = round((float) ($data['staff_withholding_percent'] ?? SiteSettings::get('staff_withholding_percent')), 2);
        // ไม่ได้ส่งมา (ฟอร์มรุ่นก่อน) ต่างจากส่ง null มา (ล้างค่า)
        if (! array_key_exists('company_tax_id', $data)) {
            $data['company_tax_id'] = SiteSettings::get('company_tax_id') ?: null;
        }
        $data['staff_trusted_min_rating'] = round((float) ($data['staff_trusted_min_rating'] ?? SiteSettings::get('staff_trusted_min_rating')), 1);

        $data['creator_program_enabled'] = (bool) ($data['creator_program_enabled'] ?? SiteSettings::bool('creator_program_enabled'));
        foreach (['creator_bonus_moment', 'creator_bonus_story', 'creator_commission_percent', 'creator_commission_cap', 'creator_min_payout'] as $key) {
            $data[$key] = round((float) ($data[$key] ?? SiteSettings::get($key)), 2);
        }

        $data['daily_picks_enabled'] = (bool) ($data['daily_picks_enabled'] ?? SiteSettings::bool('daily_picks_enabled'));
        $data['marketing_daily_cap'] = (int) ($data['marketing_daily_cap'] ?? SiteSettings::int('marketing_daily_cap'));

        $data['finance_slip_required_above'] = (float) ($data['finance_slip_required_above'] ?? SiteSettings::get('finance_slip_required_above'));

        Setting::put(SiteSettings::KEY, $data);

        return $this->success([
            ...SiteSettings::all(),
            'licence_image_url' => SiteSettings::licenceImageUrl(),
        ], 'บันทึกการตั้งค่าระบบแล้ว');
    }
}
