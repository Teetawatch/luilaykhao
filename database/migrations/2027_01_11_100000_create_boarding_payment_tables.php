<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "จ่ายครบก่อนขึ้นรถ" — คำขอ/การอนุญาตให้ขึ้นรถทั้งที่ยังค้าง และเงินที่สตาฟรับหน้างาน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boarding_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            // อนุญาตเฉพาะรอบนี้ — ย้ายรอบแล้วต้องขอใหม่
            $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            // requested | allowed | denied | revoked
            $table->string('status', 20)->default('requested');
            // ยอดค้างตอนขอ/ตอนอนุญาต — ค้างเพิ่มกว่านี้ถือว่าไม่ได้อนุญาต
            $table->decimal('amount', 10, 2);
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->string('request_note', 300)->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('reason', 300)->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'schedule_id', 'status'], 'boarding_allow_booking_idx');
            $table->index(['status', 'schedule_id'], 'boarding_allow_status_idx');
        });

        Schema::create('onsite_booking_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            // cash = เงินอยู่กับสตาฟ, transfer = โอนเข้าบัญชีบริษัท (มีสลิป)
            $table->string('method', 20);
            $table->string('slip_path')->nullable();
            $table->string('note', 300)->nullable();
            // เงินก้อนนี้ปิดยอดอะไรบ้าง [{kind, label, amount, payment_ref, ...}] — ใช้ตอนยกเลิกรายการ
            $table->json('breakdown');
            $table->foreignId('collected_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('collected_at');
            $table->string('client_request_id', 64)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->timestamps();

            $table->unique(['client_request_id', 'collected_by_id'], 'onsite_pay_request_unique');
            $table->index(['schedule_id', 'voided_at'], 'onsite_pay_schedule_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onsite_booking_payments');
        Schema::dropIfExists('boarding_allowances');
    }
};
