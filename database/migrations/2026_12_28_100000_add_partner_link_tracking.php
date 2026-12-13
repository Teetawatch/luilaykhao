<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ติดตามลิงก์พาร์ทเนอร์ — แชร์จริงไหม มีคนกดจริงไหม จองจากลิงก์จริงไหม (ดู PartnerLinkTracker)
 *
 * partner_links         ลิงก์ติดตามที่พาร์ทเนอร์ทำเอง (ทริปไหน โพสต์ไว้ที่ไหน) ?pl=TOKEN
 * partner_link_events   share = พาร์ทเนอร์กดแชร์ · preview = เซิร์ฟเวอร์ LINE/Facebook ดึงพรีวิว
 *                       (ลิงก์ถูกวางในแชท/โพสต์จริง) · click = คนเปิดลิงก์ หนึ่งแถวต่อคนต่อวัน
 * bookings.partner_link_id  ใบจองมาจากลิงก์ติดตามไหน
 *
 * ไม่เก็บ IP ตรง ๆ — เก็บแค่ hash ไว้จับคลิกปั๊ม
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('token', 16)->unique();
            // หน้าที่ลิงก์พาไป เช่น / หรือ /trips/doi-luang
            $table->string('path', 255)->default('/');
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            // ชื่อที่พาร์ทเนอร์ตั้งเอง เช่น "กลุ่มเฟซบุ๊กเดินป่า"
            $table->string('label', 80)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['partner_id', 'archived_at']);
        });

        Schema::create('partner_link_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('partner_link_id')->nullable()->constrained('partner_links')->nullOnDelete();
            $table->string('kind', 10); // share | preview | click
            $table->date('day');
            // แพลตฟอร์มที่แชร์ไป / ที่ดึงพรีวิว / ที่คนกดมา (line, facebook, instagram, …)
            $table->string('platform', 16)->nullable();
            $table->string('visitor_hash', 64)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('referrer_host', 100)->nullable();
            $table->string('client', 8)->nullable(); // web | app | liff
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // self = พาร์ทเนอร์กดเอง · suspect = IP เดียวกันเปิดซ้ำผิดปกติ — ไม่นับเป็นคลิก
            $table->string('flag', 10)->nullable();
            $table->unsignedInteger('hits')->default(1);
            $table->timestamps();
            $table->index(['partner_id', 'day', 'kind']);
            $table->index(['partner_id', 'kind', 'visitor_hash', 'day'], 'ple_partner_visitor_day');
            $table->index(['partner_link_id', 'kind']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('partner_link_id')->nullable()->after('partner_post_id')->constrained('partner_links')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_link_id');
        });
        Schema::dropIfExists('partner_link_events');
        Schema::dropIfExists('partner_links');
    }
};
