<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เอกสารพาร์ทเนอร์ช่วยขาย (เจ้าของสั่ง 2026-12-14): รูปบัตรประชาชน + หน้าสมุดบัญชี + หลักฐานยอมรับกติกา
 *
 * ไฟล์อยู่บน private disk ใต้ partner-documents/ เปิดผ่าน MediaDisk::privateUrl เท่านั้น
 * ใบสมัครถือไฟล์ไว้ระหว่างพิจารณา อนุมัติแล้วย้ายไปอยู่ที่แถว partners (ใบสมัครไม่ถือซ้ำ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_applications', function (Blueprint $table) {
            $table->string('id_card_image')->nullable()->after('payout_account');
            $table->string('bank_book_image')->nullable()->after('id_card_image');
            // ฉบับกติกาที่ผู้สมัครเห็นตอนกดยอมรับ + สำเนาข้อความ (หลักฐาน — ฉบับเดียวหมายถึงข้อความชุดเดียว)
            $table->string('terms_version', 20)->nullable()->after('terms_accepted_at');
            $table->json('terms_snapshot')->nullable()->after('terms_version');
            $table->string('terms_ip', 45)->nullable()->after('terms_snapshot');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->string('id_card_image')->nullable()->after('payout_account');
            $table->string('bank_book_image')->nullable()->after('id_card_image');
            $table->timestamp('documents_submitted_at')->nullable()->after('bank_book_image');
            $table->string('terms_version', 20)->nullable()->after('terms_accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('partner_applications', function (Blueprint $table) {
            $table->dropColumn(['id_card_image', 'bank_book_image', 'terms_version', 'terms_snapshot', 'terms_ip']);
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['id_card_image', 'bank_book_image', 'documents_submitted_at', 'terms_version']);
        });
    }
};
