<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ผู้เดินทางคนนี้ไม่ให้ถามเรื่องรีวิวของใบจองนี้อีก (ปุ่ม "ไม่ต้องถามอีก" ในแอป)
 * มีผลกับข้อความเตือนซ้ำของ SendReviewRemindersJob เท่านั้น ยังเขียนรีวิวเองได้ตามปกติ
 */
class ReviewReminderOptOut extends Model
{
    protected $fillable = ['booking_id', 'user_id'];
}
