<?php

namespace App\Services;

use App\Models\Review;
use App\Models\SmartNotification;
use App\Models\User;
use App\Support\SiteSettings;

/**
 * อนุมัติรีวิวก่อนแสดง — เปิด/ปิดที่ /admin/settings (`review_requires_approval`)
 *
 * เปิดอยู่: รีวิวใหม่ของลูกค้าเก็บไว้ก่อน (`is_approved` false + `awaiting_approval` true)
 * ลูกค้าส่งได้ตามปกติ เห็นรีวิวตัวเองพร้อมป้าย "รอตรวจ" แต่หน้าทริป/คะแนนเฉลี่ยยังไม่นับ
 * Coin ของรีวิวให้ตอนอนุมัติ (CoinService ไม่ให้รีวิวที่ไม่แสดงอยู่แล้ว)
 * ปิดอยู่: แสดงทันทีแบบเดิม รีวิวที่ค้างรออยู่ยังรอแอดมินตัดสิน (มีปุ่มอนุมัติทั้งหมด)
 */
class ReviewApprovalService
{
    public function __construct(private CoinService $coins) {}

    public function required(): bool
    {
        return SiteSettings::bool('review_requires_approval');
    }

    /**
     * ค่าที่รีวิวใหม่ควรได้ — ทีมงานที่ส่งแทนลูกค้าไม่ต้องรอตัวเอง
     *
     * @return array{is_approved: bool, awaiting_approval: bool}
     */
    public function initialState(?User $author): array
    {
        $waits = $this->required() && ! $author?->hasAnyRole(['admin', 'operator']);

        return ['is_approved' => ! $waits, 'awaiting_approval' => $waits];
    }

    /**
     * ลูกค้าแก้เนื้อหา (ข้อความ/รูป/วิดีโอ) — ตอนเปิดโหมดอนุมัติ ต้องให้ทีมงานดูใหม่
     * ไม่งั้นรีวิวที่ผ่านแล้วแก้เป็นอะไรก็ได้ Coin ที่ได้ไปแล้วไม่ถอน
     */
    public function requeueAfterEdit(Review $review, User $author): void
    {
        $state = $this->initialState($author);

        if ($state['awaiting_approval'] && ! $review->awaiting_approval) {
            $review->forceFill($state)->save();
        }
    }

    public function approve(Review $review): int
    {
        $wasWaiting = (bool) $review->awaiting_approval;

        $review->forceFill(['is_approved' => true, 'awaiting_approval' => false])->save();
        $earned = $this->coins->syncReviewReward($review);

        if ($wasWaiting && $review->user_id && ! $review->reviewer_name) {
            $this->notifyApproved($review, $earned);
        }

        return $earned;
    }

    /** ไม่อนุมัติ / ซ่อน — ไม่แจ้งลูกค้า ถอน Coin ที่เคยได้จากรีวิวนี้ (ถ้ามี) */
    public function reject(Review $review): void
    {
        $review->forceFill(['is_approved' => false, 'awaiting_approval' => false])->save();
        $this->coins->revokeReviewReward($review, 'ทีมงานซ่อนรีวิวที่ไม่ตรงตามเงื่อนไข — ถอน Coin คืน');
    }

    /** อนุมัติทุกรีวิวที่ค้างอยู่ — คืนจำนวนที่อนุมัติ */
    public function approveAllPending(): int
    {
        $count = 0;

        Review::where('awaiting_approval', true)
            ->with(['trip', 'booking'])
            ->orderBy('id')
            ->chunkById(100, function ($reviews) use (&$count) {
                foreach ($reviews as $review) {
                    $this->approve($review);
                    $count++;
                }
            });

        return $count;
    }

    public function pendingCount(): int
    {
        return Review::where('awaiting_approval', true)->count();
    }

    private function notifyApproved(Review $review, int $earned): void
    {
        $trip = $review->trip?->title ?? 'ทริปของคุณ';
        $body = 'รีวิวทริป '.$trip.' ขึ้นแสดงบนหน้าทริปแล้ว ขอบคุณที่มาเล่าให้ฟังครับ'
            .($earned > 0 ? ' · ได้รับ '.$earned.' Coin' : '');

        SmartNotification::send(
            $review->user_id,
            'review_approved',
            'รีวิวของคุณขึ้นแสดงแล้ว ⭐',
            $body,
            [
                'review_id' => $review->id,
                'trip_id' => $review->trip_id,
                'trip_slug' => $review->trip?->slug,
                'coins_earned' => $earned,
                'route' => 'my_reviews',
            ],
        );
    }
}
