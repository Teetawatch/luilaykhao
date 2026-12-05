<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ชดเชยลูกค้าทั้งรอบ (รถมาช้า รถเสีย ทริปเลท) — TripCompensationService
 *
 * หนึ่งแถว = แอดมินกดแจกหนึ่งครั้ง ส่วน recipients = ใบจองที่ได้รับในครั้งนั้น
 * ของที่ได้จริงอยู่ในตารางเดิม: บัตรแทนเงินสด = gift_vouchers (is_complimentary)
 * โค้ดส่วนลด = promotions + saved_promotions (เก็บเข้าบัญชีให้แล้ว)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_compensations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            $table->string('kind', 20); // voucher | discount
            $table->string('basis', 20)->default('per_traveller'); // per_traveller | per_booking (voucher)
            $table->string('discount_type', 20)->nullable(); // percent | fixed (discount)
            $table->decimal('value', 10, 2); // ฿ ต่อคน/ต่อใบ (voucher) หรือ % / ฿ ของโค้ด (discount)
            $table->string('reason', 300); // ข้อความที่ลูกค้าเห็นในแจ้งเตือน/บนบัตร
            $table->date('expires_on');
            $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->decimal('total_value', 12, 2)->nullable(); // รวมมูลค่าบัตรที่ออก (voucher)
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('schedule_compensation_recipients', function (Blueprint $table) {
            $table->id();
            // ชื่อ FK ตั้งเอง — ชื่ออัตโนมัติยาวเกิน 64 ตัวอักษรของ MySQL
            $table->foreignId('schedule_compensation_id')->constrained('schedule_compensations', 'id', 'sched_comp_recipient_comp_fk')->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained('bookings', 'id', 'sched_comp_recipient_booking_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', 'id', 'sched_comp_recipient_user_fk')->cascadeOnDelete();
            $table->unsignedSmallInteger('travellers')->default(1);
            $table->decimal('amount', 10, 2)->nullable(); // มูลค่าบัตรของใบนี้ (voucher)
            $table->foreignId('gift_voucher_id')->nullable()->constrained('gift_vouchers', 'id', 'sched_comp_recipient_voucher_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['schedule_compensation_id', 'booking_id'], 'sched_comp_recipient_unique');
            $table->index('booking_id', 'sched_comp_recipient_booking');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_compensation_recipients');
        Schema::dropIfExists('schedule_compensations');
    }
};
