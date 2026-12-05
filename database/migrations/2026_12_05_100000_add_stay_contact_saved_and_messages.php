<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ที่พักชุมชน รอบ 2 — ติดต่อที่พัก, กดหัวใจเก็บไว้เทียบ, ติดตามเงินคืน
 *
 * stays.public_phone            ทีมงานเลือกให้เบอร์เจ้าของโชว์ก่อนจองได้ (ปิด = โทรหาทีมงานแทน)
 * saved_stays                   ที่พักที่ลูกค้ากดหัวใจไว้ (ต่อบัญชี)
 * stay_threads / stay_messages  แชทลูกค้า ↔ ที่พัก (เจ้าของตอบจากลิงก์ลับ ทีมงานตอบแทนได้)
 * stay_bookings.refund_account_at  ลูกค้าแจ้งบัญชีรับเงินคืนเมื่อไหร่ — นับวันโอนคืนจากตรงนี้
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stays', function (Blueprint $table) {
            $table->boolean('public_phone')->default(false)->after('host_line_id');
        });

        Schema::table('stay_bookings', function (Blueprint $table) {
            $table->timestamp('refund_account_at')->nullable()->after('refund_account');
        });

        Schema::create('saved_stays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('stay_id')->constrained('stays')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'stay_id']);
        });

        Schema::create('stay_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('stays')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // ใบจองล่าสุดที่ลูกค้าคุยถึง — โชว์เป็นบริบทให้เจ้าของ/ทีมงาน
            $table->foreignId('stay_booking_id')->nullable()->constrained('stay_bookings')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_message_preview', 200)->nullable();
            // customer | host | staff — ใครพูดล่าสุด (หลังบ้านกรอง "ยังไม่มีใครตอบ")
            $table->string('last_sender_role', 10)->nullable();
            $table->unsignedBigInteger('customer_last_read_id')->default(0);
            $table->unsignedBigInteger('host_last_read_id')->default(0);
            $table->timestamps();

            $table->unique(['stay_id', 'user_id']);
            $table->index(['last_sender_role', 'last_message_at'], 'stay_threads_sender_last_idx');
        });

        Schema::create('stay_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_thread_id')->constrained('stay_threads')->cascadeOnDelete();
            // customer | host | staff
            $table->string('sender_role', 10);
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['stay_thread_id', 'id'], 'stay_messages_thread_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_messages');
        Schema::dropIfExists('stay_threads');
        Schema::dropIfExists('saved_stays');

        Schema::table('stay_bookings', function (Blueprint $table) {
            $table->dropColumn('refund_account_at');
        });

        Schema::table('stays', function (Blueprint $table) {
            $table->dropColumn('public_phone');
        });
    }
};
