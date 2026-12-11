<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เหมารถตู้พร้อมคนขับรายวัน — บริการแยกจากทริป (ไม่ต้องมีใบจองทริป)
 *
 * van_hire_packages = แพ็กเกจที่แอดมินตั้ง (พื้นที่ ชั่วโมงต่อวัน ราคาต่อวันตามขนาดรถ)
 * van_hires = คำขอเหมาของลูกค้าหนึ่งใบ: ลูกค้าขอ → ทีมงานยืนยันรถว่าง (ปรับราคาได้)
 * → ลูกค้าจ่าย (สลิปรอตรวจ / Beam ยืนยันเอง) → ทีมงานจัดรถ+คนขับที่มีใบอนุญาต
 *
 * payments.van_hire_id ให้จ่ายผ่าน Beam ได้แบบเดียวกับที่พัก (แถวหนึ่งชี้อย่างใดอย่างหนึ่ง)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('van_hire_packages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('area', 120)->nullable();
            $table->decimal('base_lat', 10, 7)->nullable();
            $table->decimal('base_lng', 10, 7)->nullable();
            $table->json('service_zone')->nullable();
            $table->unsignedTinyInteger('hours_per_day')->default(10);
            $table->json('vehicle_tiers')->nullable();
            $table->decimal('overtime_per_hour', 10, 2)->nullable();
            $table->json('includes')->nullable();
            $table->json('excludes')->nullable();
            $table->unsignedSmallInteger('min_days')->default(1);
            $table->unsignedSmallInteger('max_days')->default(7);
            $table->unsignedSmallInteger('min_days_ahead')->default(2);
            $table->string('cover_image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('van_hires', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 32)->unique();
            $table->foreignId('van_hire_package_id')->constrained('van_hire_packages')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('days');
            $table->string('start_time', 5);
            $table->string('pickup_name');
            $table->string('pickup_address')->nullable();
            $table->decimal('pickup_lat', 10, 7)->nullable();
            $table->decimal('pickup_lng', 10, 7)->nullable();
            $table->text('itinerary')->nullable();
            $table->unsignedSmallInteger('passengers');
            $table->unsignedSmallInteger('luggage')->default(0);
            $table->string('vehicle_key', 40);
            $table->string('vehicle_label', 120);
            $table->decimal('price_per_day', 10, 2);
            $table->decimal('total_amount', 10, 2);
            $table->string('contact_name', 120);
            $table->string('contact_phone', 30);
            $table->text('note')->nullable();
            $table->string('status', 24)->default('requested');
            $table->text('quote_note')->nullable();
            $table->text('decline_reason')->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->timestamp('payment_due_at')->nullable();
            $table->string('payment_method', 40)->nullable();
            $table->string('payment_ref', 64)->nullable();
            $table->string('slip_path')->nullable();
            $table->string('slip_status', 24)->nullable();
            $table->timestamp('slip_uploaded_at')->nullable();
            $table->text('slip_reject_reason')->nullable();
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('payment_reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->string('provider_name')->nullable();
            $table->string('provider_license_no', 80)->nullable();
            $table->string('vehicle_plate', 40)->nullable();
            $table->string('vehicle_desc')->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->decimal('cost', 10, 2)->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 16)->nullable();
            $table->text('cancel_reason')->nullable();
            $table->decimal('refund_amount', 10, 2)->nullable();
            $table->string('refund_status', 16)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->text('refund_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'start_date']);
            $table->index(['vehicle_id', 'start_date']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('van_hire_id')->nullable()->after('stay_booking_id')
                ->constrained('van_hires')->cascadeOnDelete();
            $table->index(['van_hire_id', 'status']);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'van_hire_id')) {
            if (collect(Schema::getForeignKeys('payments'))->contains(fn ($fk) => $fk['columns'] === ['van_hire_id'])) {
                Schema::table('payments', fn (Blueprint $table) => $table->dropForeign(['van_hire_id']));
            }
            if (collect(Schema::getIndexes('payments'))->contains('name', 'payments_van_hire_id_status_index')) {
                Schema::table('payments', fn (Blueprint $table) => $table->dropIndex(['van_hire_id', 'status']));
            }
            Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('van_hire_id'));
        }

        Schema::dropIfExists('van_hires');
        Schema::dropIfExists('van_hire_packages');
    }
};
