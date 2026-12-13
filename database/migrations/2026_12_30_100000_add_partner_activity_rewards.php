<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creator Partner เฟส 1 — ค่าคลิกคุณภาพ (และหัวใจ/เริ่มจอง ที่ปิดไว้ก่อน) บนระบบพาร์ทเนอร์เดิม
 *
 * partner_link_events (+)    คลิกเดิมได้ช่องผลตรวจ: quality (null = รอ, qualified, rewarded,
 *                            review, rejected) + เหตุผล + คะแนนความเสี่ยง
 * partner_reward_events      รายได้จากกิจกรรมทีละรายการ หน่วยสตางค์ — idempotency_key กันให้ซ้ำ
 *                            ครบช่วงตรวจสอบแล้วรวมเป็นแถวเดียวต่อวันใน partner_commissions
 *                            (type click/favorite/booking_start) แล้วโอนตามรอบเดิม
 * partner_reward_budgets     งบรายเดือนทั้งระบบ — ล็อกแถวนี้ตอนให้รางวัล งบจึงไม่เกินแม้คลิกพร้อมกัน
 * partner_attributions       คลิกล่าสุดของบัญชีที่ล็อกอินอยู่ — จองจากอีกเครื่อง/แอปก็ยังผูกได้
 * partner_audit_logs         ทีมงานทำอะไรกับรายได้/การตั้งค่า
 *
 * ไม่แตะแถวรายได้เดิม — เพิ่มอย่างเดียว
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            // ทีมงานปิดค่าคลิกเป็นรายคนได้ (ค่าคอมการจองไม่เกี่ยว)
            $table->boolean('click_rewards_enabled')->default(true)->after('status');
        });

        Schema::table('partner_links', function (Blueprint $table) {
            $table->string('utm_source', 60)->nullable()->after('label');
            $table->string('utm_medium', 60)->nullable()->after('utm_source');
            $table->string('utm_campaign', 60)->nullable()->after('utm_medium');
            $table->string('utm_content', 60)->nullable()->after('utm_campaign');
        });

        Schema::table('partner_link_events', function (Blueprint $table) {
            $table->foreignId('trip_id')->nullable()->after('partner_link_id')->constrained('trips')->nullOnDelete();
            $table->string('ua_hash', 64)->nullable()->after('ip_hash');
            $table->string('quality', 10)->nullable()->after('flag');
            $table->string('quality_note', 40)->nullable()->after('quality');
            $table->unsignedTinyInteger('risk_score')->nullable()->after('quality_note');
            $table->timestamp('engaged_at')->nullable()->after('risk_score');
            $table->index(['partner_id', 'kind', 'quality', 'day'], 'ple_partner_quality_day');
            $table->index(['ip_hash', 'ua_hash', 'day'], 'ple_ip_ua_day');
            $table->index(['visitor_hash', 'kind', 'day'], 'ple_visitor_kind_day');
        });

        Schema::table('partner_commissions', function (Blueprint $table) {
            // booking_start ยาว 13 ตัว
            $table->string('type', 20)->default('commission')->change();
        });

        Schema::create('partner_reward_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('kind', 16); // click | favorite | booking_start
            // pending = รอครบช่วงตรวจสอบ · held = ความเสี่ยงสูง รอทีมงาน · approved = รวมเข้า
            // partner_commissions แล้ว · rejected = ไม่ได้รับ (คืนงบ)
            $table->string('status', 10)->default('pending');
            // สตางค์ — 0.05 บาท = 5 (ไม่ใช้ทศนิยมกับเงิน)
            $table->unsignedInteger('amount_satang');
            $table->date('day');
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->foreignId('partner_link_id')->nullable()->constrained('partner_links')->nullOnDelete();
            $table->foreignId('partner_link_event_id')->nullable()->constrained('partner_link_events')->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visitor_hash', 64)->nullable();
            $table->string('idempotency_key', 120)->unique();
            $table->unsignedTinyInteger('risk_score')->default(0);
            $table->json('risk_reasons')->nullable();
            $table->timestamp('validate_after');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reject_reason')->nullable();
            $table->foreignId('partner_commission_id')->nullable()->constrained('partner_commissions')->nullOnDelete();
            $table->timestamps();

            $table->index(['partner_id', 'kind', 'day'], 'pre_partner_kind_day');
            $table->index(['status', 'validate_after'], 'pre_status_validate');
            $table->index(['kind', 'trip_id', 'visitor_hash', 'created_at'], 'pre_kind_trip_visitor');
            $table->index(['kind', 'trip_id', 'user_id', 'created_at'], 'pre_kind_trip_user');
        });

        Schema::create('partner_reward_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique(); // YYYY-MM เวลาไทย
            $table->unsignedBigInteger('spent_satang')->default(0);
            $table->unsignedInteger('granted_count')->default(0);
            $table->timestamps();
        });

        Schema::create('partner_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('partner_link_id')->nullable()->constrained('partner_links')->nullOnDelete();
            $table->timestamp('clicked_at');
            $table->timestamps();
        });

        Schema::create('partner_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->string('action', 40);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['partner_id', 'created_at'], 'pal_partner_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_audit_logs');
        Schema::dropIfExists('partner_attributions');
        Schema::dropIfExists('partner_reward_budgets');
        Schema::dropIfExists('partner_reward_events');

        Schema::table('partner_link_events', function (Blueprint $table) {
            $table->dropIndex('ple_partner_quality_day');
            $table->dropIndex('ple_ip_ua_day');
            $table->dropIndex('ple_visitor_kind_day');
            $table->dropConstrainedForeignId('trip_id');
            $table->dropColumn(['ua_hash', 'quality', 'quality_note', 'risk_score', 'engaged_at']);
        });

        Schema::table('partner_links', function (Blueprint $table) {
            $table->dropColumn(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content']);
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('click_rewards_enabled');
        });
    }
};
