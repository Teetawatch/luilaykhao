<?php

namespace App\Http\Controllers;

use App\Models\StaffPayout;
use App\Support\SiteSettings;
use Illuminate\Http\Response;

/**
 * หนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ) ของการโอนค่าตอบแทนสตาฟ
 * เปิดได้เฉพาะผ่านลิงก์ลงนามที่มีอายุ (StaffPayService::certificateUrl) — หน้า HTML พิมพ์/บันทึก PDF ได้
 */
class StaffTaxCertificateController extends Controller
{
    public function show(int $payout): Response
    {
        $model = StaffPayout::with('user')->findOrFail($payout);
        abort_unless($model->certificate_no, 404);

        $user = $model->user;
        $account = is_array($user?->staff_payout_account) ? $user->staff_payout_account : [];

        return response()->view('staff.tax-certificate', [
            'payout' => $model,
            'payer' => [
                'name' => SiteSettings::operatorName() ?: config('app.name'),
                'address' => SiteSettings::operatorAddress(),
                'tax_id' => (string) (SiteSettings::get('company_tax_id') ?: config('company.tax_id')),
            ],
            'payee' => [
                'name' => ($account['name'] ?? '') ?: $user?->name,
                'address' => $account['address'] ?? '',
                'tax_id' => preg_replace('/\D/', '', (string) $user?->id_card),
            ],
            'paidAt' => $model->paid_at?->timezone('Asia/Bangkok'),
        ])->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store');
    }
}
