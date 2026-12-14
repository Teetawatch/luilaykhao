<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * คำขอถอนเงินที่พาร์ทเนอร์/ครีเอเตอร์กดเอง (ดู PartnerWithdrawalService)
 *
 * เงินยังอยู่ในบัญชีเดียวคือ partner_commissions — คำขอแค่บอกทีมงานว่า "โอนให้ได้แล้ว"
 * ทีมงานโอนผ่านปุ่มบันทึกการโอนเดิม (recordPayout) ซึ่งปิดคำขอนี้ให้เอง
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            // ยอดรอโอน ณ ตอนกดขอ — ตอนโอนจริงกวาดยอดที่อนุมัติแล้วทั้งหมด ณ วันนั้น
            $table->decimal('amount', 12, 2);
            // pending | paid | rejected | cancelled
            $table->string('status', 16)->default('pending');
            $table->string('note', 300)->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->foreignId('payout_id')->nullable()->constrained('partner_payouts')->nullOnDelete();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['partner_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_withdrawal_requests');
    }
};
