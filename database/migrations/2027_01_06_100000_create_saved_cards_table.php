<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * บัตรที่ลูกค้าบันทึกไว้จ่ายครั้งต่อไป (Beam card token)
 *
 * เลขบัตรไม่เคยผ่านเซิร์ฟเวอร์เรา — แอปส่งเลขบัตรไป Beam ตรง (client/v1/card-tokens
 * ด้วย publishable key) แล้วส่งแค่ token id มาเก็บที่นี่ ตอนจ่ายลูกค้ากรอก CVV ใหม่
 * ทุกครั้ง (Beam ต้องการ securityCode ทุก charge และเราห้ามเก็บ CVV)
 *
 *   card_token   token id ของ Beam — เข้ารหัสในฐานข้อมูล (encrypted cast)
 *   brand/last4/expiry_*  ไว้โชว์ "Visa •••• 4242" เท่านั้น มาจากแอป ไม่ใช่ Beam
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('card_token');
            // sha256 ของ token — กันบันทึกบัตรใบเดียวกันซ้ำโดยไม่ต้องถอดรหัสทุกแถว
            $table->string('card_token_hash', 64);
            $table->string('brand', 20);
            $table->string('last4', 4);
            $table->unsignedTinyInteger('expiry_month');
            $table->unsignedSmallInteger('expiry_year');
            $table->string('holder_name', 100)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'card_token_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_cards');
    }
};
