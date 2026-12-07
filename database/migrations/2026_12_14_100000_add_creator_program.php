<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ครีเอเตอร์ "เล่าทริป" (เฟส 2) — คนที่โพสต์ในฟีดได้เงินจริง เจ้าของเป็นคนโอนเอง
 *
 * ครีเอเตอร์คือพาร์ทเนอร์ชนิดหนึ่ง (partners.kind = creator) จึงใช้ค่าคอม การอนุมัติ
 * การหักคืน และการบันทึกการโอนชุดเดียวกับพาร์ทเนอร์ช่วยขาย:
 * - โบนัสโพสต์ที่ทีมงานคัดเลือก = แถว partner_commissions type=bonus ผูกกับโพสต์
 * - ค่าคอมจากการจองผ่านโพสต์ = แถว commission ปกติ (+ เพดานต่อใบ rate_cap)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            // partner = พาร์ทเนอร์ช่วยขายที่ทีมงานเปิดให้ · creator = ลูกค้าสมัครเองผ่านเล่าทริป
            $table->string('kind', 16)->default('partner')->after('user_id');
            $table->timestamp('terms_accepted_at')->nullable()->after('note');
            $table->index('kind');
        });

        Schema::table('partner_commissions', function (Blueprint $table) {
            // โบนัสไม่มีใบจอง
            $table->string('booking_ref', 30)->nullable()->change();
            // โพสต์ที่ทำให้ได้เงิน (โบนัสคัดเลือก หรือการจองที่มาจากโพสต์)
            $table->foreignId('trip_post_id')->nullable()->after('booking_id')->constrained('trip_posts')->nullOnDelete();
            // เพดานค่าคอมต่อใบ ณ วันที่ยืนยัน (ครีเอเตอร์) — null = ไม่มีเพดาน (พาร์ทเนอร์)
            $table->decimal('rate_cap', 10, 2)->nullable()->after('rate');
            $table->index(['trip_post_id', 'type']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            // จองหลังกด "ดูทริปนี้" จากโพสต์ของครีเอเตอร์
            $table->foreignId('partner_post_id')->nullable()->after('partner_source')->constrained('trip_posts')->nullOnDelete();
        });

        Schema::table('trip_posts', function (Blueprint $table) {
            // ทีมงานคัดเลือกโพสต์ที่ดี → ขึ้นป้าย + โบนัสให้ครีเอเตอร์
            $table->timestamp('featured_at')->nullable()->after('status');
            $table->foreignId('featured_by')->nullable()->after('featured_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trip_posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('featured_by');
            $table->dropColumn('featured_at');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_post_id');
        });

        Schema::table('partner_commissions', function (Blueprint $table) {
            // MySQL ใช้ดัชนีนี้แทนดัชนีของ FK — ต้องปลด FK ก่อนถึงจะลบดัชนีได้
            $table->dropForeign(['trip_post_id']);
            $table->dropIndex(['trip_post_id', 'type']);
            $table->dropColumn('trip_post_id');
            $table->dropColumn('rate_cap');
            $table->string('booking_ref', 30)->nullable(false)->change();
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'terms_accepted_at']);
        });
    }
};
