<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รถรับส่ง — ขายเป็นส่วนเสริมของใบจองทริปที่ยืนยันแล้ว (อยู่ใต้ใบอนุญาตนำเที่ยว)
 *
 * transfer_services: บริการที่แอดมินตั้ง หนึ่งแถว = ปลายทางคงที่หนึ่งจุด
 * - kind `place`   = โรงแรม/ที่พัก ↔ สถานที่ท่องเที่ยวหรือจุดนัดของทริป
 * - kind `airport` = โรงแรม/ที่พัก ↔ สนามบิน (ต้องมีเลขเที่ยวบิน) — โครงเดียวกันทุกอย่าง
 *   ต่างแค่ช่องเที่ยวบิน เวลารอฟรีหลังเครื่องลง และคำแนะนำจุดนัดตามกติกาของแต่ละสนามบิน
 * - pickup_zone: เขตฝั่งโรงแรมที่รับ-ส่งได้ (polygon แบบเดียวกับ trips.pickup_zone) null = ทุกที่
 * - vehicle_tiers: ราคาต่อคันตามขนาดรถ [{key, label, max_passengers, max_luggage, price}]
 *
 * transfer_service_trip: ขายคู่กับทริปไหนบ้าง
 *
 * transfer_bookings: งานรถรับส่งหนึ่งเที่ยว ผูกกับใบจองทริปเสมอ ยอดถูกรวมเข้า
 * bookings.transfers_total + total_amount ทันที แล้วจ่ายผ่าน "ยอดเพิ่มเติม" ทางเดิม
 *
 * vehicles: ใบอนุญาตประกอบการขนส่งไม่ประจำทาง + ประกัน — งานรับส่ง/เหมารถจัดได้เฉพาะรถที่ครบ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_services', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->default('place');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('area', 120)->nullable();
            $table->string('destination_name');
            $table->decimal('destination_lat', 10, 7)->nullable();
            $table->decimal('destination_lng', 10, 7)->nullable();
            $table->string('airport_code', 8)->nullable();
            $table->text('meeting_instructions')->nullable();
            $table->json('directions')->nullable();
            $table->json('pickup_zone')->nullable();
            $table->json('vehicle_tiers')->nullable();
            $table->unsignedSmallInteger('free_wait_minutes')->default(15);
            $table->unsignedSmallInteger('min_hours_ahead')->default(24);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('transfer_service_trip', function (Blueprint $table) {
            $table->foreignId('transfer_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->primary(['transfer_service_id', 'trip_id']);
        });

        Schema::create('transfer_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 32)->unique();
            $table->foreignId('transfer_service_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 10);
            $table->date('service_date');
            $table->string('pickup_time', 5);
            $table->string('place_name');
            $table->string('place_address')->nullable();
            $table->decimal('place_lat', 10, 7);
            $table->decimal('place_lng', 10, 7);
            $table->string('flight_number', 12)->nullable();
            $table->string('flight_time', 5)->nullable();
            $table->unsignedTinyInteger('passengers');
            $table->unsignedTinyInteger('luggage')->default(0);
            $table->string('vehicle_key', 40);
            $table->string('vehicle_label', 120);
            $table->decimal('price', 10, 2);
            $table->string('contact_name', 120);
            $table->string('contact_phone', 30);
            $table->text('note')->nullable();
            $table->string('status', 20)->default('awaiting_payment');
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_name', 160)->nullable();
            $table->string('provider_license_no', 80)->nullable();
            $table->string('vehicle_plate', 40)->nullable();
            $table->string('vehicle_desc', 120)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->decimal('cost', 10, 2)->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['service_date', 'status']);
            $table->index(['booking_id', 'status']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('transfers_total', 10, 2)->default(0)->after('rentals_total');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('transport_license_no', 80)->nullable()->after('model');
            $table->date('transport_license_expires_at')->nullable()->after('transport_license_no');
            $table->date('insurance_expires_at')->nullable()->after('transport_license_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['transport_license_no', 'transport_license_expires_at', 'insurance_expires_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('transfers_total');
        });

        Schema::dropIfExists('transfer_bookings');
        Schema::dropIfExists('transfer_service_trip');
        Schema::dropIfExists('transfer_services');
    }
};
