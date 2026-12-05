<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * กระดานงานสตาฟ เฟส 4 — ค่าตอบแทน: รายได้ต่อคนต่อรอบ → อนุมัติ → โอน (หัก ณ ที่จ่าย + 50 ทวิ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // พนักงานประจำที่มีเงินเดือนแล้ว — ไม่สร้างรายได้รายทริปให้ (กันจ่ายซ้ำ)
            $table->boolean('staff_paid_outside')->default(false);
            // บัญชีรับเงิน {bank, number, name, promptpay, address} — เข้ารหัส ไม่ส่งออกตรง ๆ
            $table->text('staff_payout_account')->nullable();
        });

        Schema::create('staff_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('gross_amount', 12, 2);
            $table->decimal('withholding_percent', 5, 2)->default(0);
            $table->decimal('withholding_amount', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2);
            $table->unsignedSmallInteger('earning_count')->default(0);
            $table->timestamp('paid_at');
            $table->string('reference', 100)->nullable();
            $table->string('slip_path')->nullable();
            $table->string('note', 300)->nullable();
            // เลขที่หนังสือรับรองหัก ณ ที่จ่าย (50 ทวิ) — ปี พ.ศ./ลำดับ
            $table->string('certificate_no', 30)->nullable()->unique('staff_payouts_certificate_no_unique');
            $table->foreignId('paid_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'paid_at'], 'staff_payouts_user_paid_idx');
        });

        Schema::create('staff_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            $table->string('source', 10); // board | manual
            $table->foreignId('job_request_id')->nullable()->constrained('staff_job_requests')->nullOnDelete();
            $table->unsignedSmallInteger('days')->default(1);
            $table->decimal('rate', 10, 2)->nullable();
            $table->decimal('base_amount', 12, 2)->default(0);
            $table->decimal('adjustment', 12, 2)->default(0);
            $table->string('adjustment_note', 300)->nullable();
            $table->string('status', 20)->default('awaiting_approval'); // awaiting_approval | approved | paid | void
            $table->string('void_reason', 300)->nullable();
            $table->date('due_on')->nullable();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('payout_id')->nullable()->constrained('staff_payouts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'schedule_id'], 'staff_earnings_user_schedule_unique');
            $table->index(['status', 'due_on'], 'staff_earnings_status_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_earnings');
        Schema::dropIfExists('staff_payouts');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['staff_paid_outside', 'staff_payout_account']);
        });
    }
};
