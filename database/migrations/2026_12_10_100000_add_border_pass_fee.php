<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ค่าทำ Border Pass (ดู BorderPassFeeService)
 *
 * เดิมระบบไม่มีที่เก็บค่าทำ Border Pass เลย ทีมงานยื่นทำให้ลูกค้าแล้วยอดจองไม่เคย
 * มี +100 บาท และลูกค้าที่ทีมงานยื่นทำให้แล้วยังเปลี่ยนไปใช้พาสปอร์ตได้เองโดยไม่มี
 * อะไรขวาง
 *
 * - `trips.border_pass_fee` — ค่าทำต่อคน (null = ไม่เก็บ)
 * - `booking_passengers.border_pass_fee` — ยอดที่คิดกับคนนี้จริง (แช่ไว้ตอนคิด
 *   แอดมินแก้ราคาที่ทริปทีหลังไม่กระทบใบเก่า) อยู่ใน total_amount ของใบจองแล้ว
 * - `booking_passengers.border_pass_submitted_at|by` — ทีมงานยื่นทำแล้ว = ล็อก
 *   ลูกค้าเปลี่ยนเอกสารเองไม่ได้ และค่าทำไม่คืน
 * - `bookings.border_pass_total` — ผลรวมของค่าทำในใบนี้ (แยกออกจากค่าทริปเหมือน
 *   addons_total — ฐานคอมพาร์ทเนอร์/ใบเสร็จ/งบรอบแกะออก)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->decimal('border_pass_fee', 10, 2)->nullable()->after('travel_document_mode');
        });

        Schema::table('booking_passengers', function (Blueprint $table) {
            $table->decimal('border_pass_fee', 10, 2)->nullable()->after('travel_document');
            $table->timestamp('border_pass_submitted_at')->nullable()->after('border_pass_fee');
            $table->foreignId('border_pass_submitted_by')->nullable()->after('border_pass_submitted_at')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('border_pass_total', 10, 2)->default(0)->after('rentals_total');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('border_pass_total');
        });

        Schema::table('booking_passengers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('border_pass_submitted_by');
            $table->dropColumn(['border_pass_fee', 'border_pass_submitted_at']);
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('border_pass_fee');
        });
    }
};
