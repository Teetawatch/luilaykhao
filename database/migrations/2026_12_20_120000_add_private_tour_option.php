<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ทัวร์ส่วนตัว (เฟส 3 ของทัวร์ครึ่งวัน) — ลูกค้าเลือกวัน เวลา จำนวนคน แล้วจองได้ทันที
 * ไม่ต้องรอใบเสนอราคาแบบคำขอเหมาทริป
 *
 * trips
 * - private_enabled: เปิดขายแบบส่วนตัวไหม
 * - private_price_tiers: ราคาต่อคนตามขนาดกลุ่ม [{min_people, price}] — กลุ่มใหญ่ได้ราคาต่อคนถูกลง
 * - private_max_people: รถหนึ่งคันรับได้กี่คน
 * - private_departure_times: เวลาออกที่ให้เลือก ["05:30", "12:30"]
 * - private_daily_limit: รับกลุ่มส่วนตัวได้กี่กลุ่มต่อวัน (ตามจำนวนรถ/ไกด์ที่มี)
 * - private_min_days_ahead: ต้องจองล่วงหน้าอย่างน้อยกี่วัน
 *
 * trip_schedules — รอบส่วนตัวเป็นรอบเหมา (is_charter) ที่ระบบสร้างให้ลูกค้าคนเดียว
 * - private_user_id: เจ้าของรอบ คนอื่นจองไม่ได้
 * - private_hold_until: ยังไม่มีการจอง = กันคิวไว้ถึงเวลานี้ แล้วระบบลบรอบทิ้ง
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->boolean('private_enabled')->default(false)->after('pickup_outside_fee');
            $table->json('private_price_tiers')->nullable()->after('private_enabled');
            $table->unsignedSmallInteger('private_max_people')->nullable()->after('private_price_tiers');
            $table->json('private_departure_times')->nullable()->after('private_max_people');
            $table->unsignedTinyInteger('private_daily_limit')->default(1)->after('private_departure_times');
            $table->unsignedTinyInteger('private_min_days_ahead')->default(1)->after('private_daily_limit');
        });

        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->foreignId('private_user_id')->nullable()->after('is_charter')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('private_hold_until')->nullable()->after('private_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('private_user_id');
            $table->dropColumn('private_hold_until');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn([
                'private_enabled', 'private_price_tiers', 'private_max_people',
                'private_departure_times', 'private_daily_limit', 'private_min_days_ahead',
            ]);
        });
    }
};
