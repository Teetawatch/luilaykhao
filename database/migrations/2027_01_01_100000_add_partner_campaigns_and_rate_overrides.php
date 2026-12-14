<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creator Partner เฟส 3 (หลังบ้าน)
 *
 * partners.*_override      กฎอัตราเฉพาะคน — null = ใช้ตัวเลขกลางใน PartnerRewardSettings
 * partner_campaigns        แคมเปญช่วงเวลา: คูณค่าคลิก และ/หรือ โบนัสต่อการจองที่เดินทางจริง
 *                          จำกัดทริป/คน/ชนิดพาร์ทเนอร์ได้ มีงบของตัวเอง (ส่วนที่เพิ่มจากปกติ)
 * partner_reward_events    จำว่าแคมเปญไหนจ่ายส่วนเพิ่มเท่าไร (คืนงบได้ถ้าปฏิเสธทีหลัง)
 * partner_commissions      คอมที่ขายระหว่างแคมเปญ → โบนัสแคมเปญตอนอนุมัติ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->decimal('click_reward_override', 6, 2)->nullable()->after('click_rewards_enabled');
            $table->unsignedInteger('click_daily_max_count_override')->nullable()->after('click_reward_override');
            $table->decimal('click_daily_max_amount_override', 8, 2)->nullable()->after('click_daily_max_count_override');
        });

        Schema::create('partner_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // ข้อความที่พาร์ทเนอร์เห็นบนแดชบอร์ด
            $table->string('note', 500)->nullable();
            // วันที่เวลาไทย นับทั้งวันทั้งสองปลาย
            $table->date('starts_on');
            $table->date('ends_on');
            // active | paused
            $table->string('status', 10)->default('active');
            // null = ทุกคน · partner | creator
            $table->string('partner_kind', 10)->nullable();
            // null = ทุกคน/ทุกทริป
            $table->json('partner_ids')->nullable();
            $table->json('trip_ids')->nullable();
            // ค่าคลิก × เท่านี้ (1 = ไม่เพิ่ม)
            $table->decimal('click_multiplier', 4, 2)->default(1);
            // โบนัสต่อใบจองที่เดินทางจริง (บาท) — จ่ายตอนคอมอนุมัติ
            $table->decimal('booking_bonus', 10, 2)->default(0);
            // งบของแคมเปญ (บาท) นับเฉพาะส่วนที่เพิ่มจากปกติ · null = ไม่จำกัด (ยังติดงบรายเดือนของค่าคลิก)
            $table->decimal('budget', 12, 2)->nullable();
            $table->unsignedBigInteger('spent_satang')->default(0);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_on', 'ends_on']);
        });

        Schema::table('partner_reward_events', function (Blueprint $table) {
            $table->foreignId('partner_campaign_id')->nullable()->after('partner_commission_id')->constrained('partner_campaigns')->nullOnDelete();
            $table->unsignedInteger('campaign_extra_satang')->default(0)->after('partner_campaign_id');
        });

        Schema::table('partner_commissions', function (Blueprint $table) {
            $table->foreignId('partner_campaign_id')->nullable()->after('payout_id')->constrained('partner_campaigns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('partner_commissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_campaign_id');
        });
        Schema::table('partner_reward_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_campaign_id');
            $table->dropColumn('campaign_extra_satang');
        });
        Schema::dropIfExists('partner_campaigns');
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['click_reward_override', 'click_daily_max_count_override', 'click_daily_max_amount_override']);
        });
    }
};
