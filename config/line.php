<?php

// การส่งข้อความหาลูกค้าทาง LINE OA (Messaging API)
//
// คนละเรื่องกับ services.line ซึ่งเป็น "ลูกค้าล็อกอินด้วย LINE ยังไง" — ไฟล์นี้คือ
// "เราส่งข้อความหาเขายังไง" หลังจากเขาล็อกอินแล้ว
//
// **ข้อควรระวังที่ทำให้ไม่ทำงานเงียบ ๆ**: userId ที่ได้จาก LINE Login / LIFF จะ
// ใช้กับ Messaging API ได้ก็ต่อเมื่อทั้งสอง channel อยู่ภายใต้ provider เดียวกัน
// ถ้าคนละ provider LINE จะตอบ 400 ว่า property 'to' ไม่ถูกต้อง (ดู LineMessagingService)
return [
    // Channel access token (long-lived) ของ Messaging API channel
    // ว่าง = ปิดทั้งฟีเจอร์ ไม่มีการยิงออกไปเลย
    'channel_token' => env('LINE_CHANNEL_TOKEN'),

    // LIFF ID สำหรับทำลิงก์กลับเข้าหน้าที่เกี่ยวข้อง (ตัวเดียวกับใน public/liff/config.js)
    // ว่าง = ข้อความยังส่ง แต่ไม่มีปุ่มลิงก์ให้กด
    'liff_id' => env('LINE_LIFF_ID'),

    /*
     * ประเภทการแจ้งเตือนที่คุ้มค่าจะส่งเข้า LINE
     *
     * LINE คิดเงินรายข้อความเมื่อเกินโควตาของแพ็กเกจ การส่งทุกประเภทที่ระบบมี
     * (~55 ประเภท) จึงไม่ใช่ทั้งของฟรีและของดี — รายการนี้คัดเฉพาะเรื่องที่
     * "ไม่รู้แล้วเสียหาย": เงิน ที่นั่ง และเส้นตาย
     *
     * ที่จงใจไม่ใส่: แชท (ไม่ได้ผ่าน SmartNotification อยู่แล้ว), เรื่องของทีมงาน/
     * คนขับ, การรายงานเนื้อหา, ตำแหน่งรถแบบเรียลไทม์ (ถี่เกินกว่าจะเป็นข้อความ),
     * การตลาด (ชวนกลับมาจอง/ชวนรีวิว — LINE OA มี broadcast ของตัวเองสำหรับงานนั้น)
     * และ SOS ซึ่งต้องไม่ไปพึ่งช่องทางที่บล็อกเราได้
     */
    'notify_types' => [
        // การจองและที่นั่ง
        'booking_created',
        'booking_confirmed',
        'booking_cancelled',
        'booking_expired',
        'booking_rescheduled',
        // รอบถูกเลื่อนเพราะเหตุสุดวิสัย — ลูกค้าจาก LINE ต้องรู้ก่อนมายืนรอรถที่ไม่มา
        'trip_postponed',
        'trip_postponed_reminder',
        'trip_postponed_new_round',
        'trip_resumed',
        // รอบไม่ได้ออกเพราะคนไม่ครบ — ลูกค้าขอคืนเงิน/เลยกำหนดแล้วระบบคืนให้
        'trip_refund_requested',
        'booking_transferred',
        'booking_refunded',
        // ติดตามการคืนเงิน (RefundService) — คนไม่มีแอปตอบกลับใน LINE OA เพื่อแจ้งบัญชีได้
        'refund_account_needed',
        'refund_requested',
        'refund_processing',
        'refund_account_rejected',
        // ทีมงานชดเชยทริปที่มีปัญหา (บัตรแทนเงินสด/โค้ดส่วนลดเข้าบัญชี) — คนจอง LINE ต้องรู้ว่ามีของรออยู่
        'trip_compensation',
        // ทีมงานเพิ่มค่าทำ Border Pass เข้ายอดจอง (BorderPassFeeService) — คนจอง LINE ต้องรู้ว่ามียอดค้าง
        'border_pass_fee_added',
        // ที่พักชุมชน — ลูกค้า (ยืนยันห้อง/ต้องจ่าย/สลิปไม่ผ่าน/ยกเลิก/คืนเงิน) และเจ้าของที่พัก
        // (เจ้าของส่วนใหญ่ไม่ลงแอป ข้อความ LINE พร้อมลิงก์หน้าเจ้าของคือช่องทางหลัก)
        'stay_request_approved',
        'stay_request_declined',
        'stay_booking_confirmed',
        'stay_payment_rejected',
        'stay_booking_cancelled',
        'stay_refunded',
        // เจ้าของ/ทีมงานย้ายห้องบนผัง — แขกต้องรู้ว่าห้องที่ต้องไปคือห้องไหน
        'stay_rooms_moved',
        'stay_host_new_request',
        'stay_host_new_booking',
        'stay_host_cancelled',
        'stay_payout',
        // แชทกับที่พัก — แขกที่จองผ่านเว็บได้รู้ว่าที่พักตอบแล้ว · เจ้าของได้รู้ว่ามีข้อความจากแขก
        'stay_message',
        'stay_host_message',
        // รถรับส่งสนามบิน/โรงแรม — ทะเบียนรถกับเบอร์คนขับคือสิ่งที่ลูกค้าต้องมีตอนลงเครื่อง
        'transfer_confirmed',
        'transfer_assigned',
        'transfer_cancelled',
        // เหมารถตู้รายวัน — ลูกค้าส่วนมากขอผ่านเว็บ/LIFF ไม่มีแอป
        'van_hire_quoted',
        'van_hire_declined',
        'van_hire_slip_rejected',
        'van_hire_confirmed',
        'van_hire_assigned',
        'van_hire_cancelled',
        'van_hire_refunded',
        'van_hire_expired',
        // ผลใบสมัครสตาฟฟรีแลนซ์ — หลายคนสมัครจากเว็บ/LINE และไม่มีแอป
        'staff_application_approved',
        'staff_application_info_needed',
        'staff_application_rejected',
        // ผลใบสมัครพาร์ทเนอร์ช่วยขาย — สมัครจากเว็บได้ ไม่ต้องมีแอป
        'partner_application_approved',
        'partner_application_info_needed',
        'partner_application_rejected',
        // ทีมงานยังโอนเงินตามคำขอถอนไม่ได้ (เช่น บัญชีผิด) — พาร์ทเนอร์ต้องแก้แล้วขอใหม่
        'partner_withdrawal_rejected',
        // เงิน
        'payment_confirmed',
        'deposit_paid',
        'balance_paid',
        'balance_due_reminder',
        'boarding_payment_due',
        'installment_due_soon',
        'installment_due_today',
        'installment_overdue',
        'slip_rejected',
        'payment_needs_refund',
        'split_share_created',
        'split_share_reminder',
        // เส้นตายที่ตอบช้าแล้วเสียสิทธิ์
        'waitlist_offered',
        'waitlist_expired',
        'flexi_offer',
        // ก่อนเดินทาง
        'trip_reminder',
        'trip_departure_soon',
        'checkin_reminder',
        // "พรุ่งนี้ไปครบไหม" — ลิงก์ไปใบเดินทางที่มีปุ่มตอบ (LIFF ยังไม่มีหน้านี้)
        'attendance_check',
        // "พรุ่งนี้รอรถตรงนี้" — ลิงก์ใบเดินทางที่มีรูปทางเดินไปจุดรอรถทีละขั้น
        'meeting_spot_reminder',
        // เตือนเซ็นแบบฟอร์มอุทยานก่อนกำหนดลงทะเบียน — ลิงก์ไปใบเดินทาง #permit
        'permit_sign_reminder',
        // รอบยังมีคนไม่ครบขั้นต่ำ (D-7) — คนจองผ่าน LIFF ไม่มีแอปและมักไม่เปิดอีเมล
        // ถ้าไม่รู้ก็เสียสิทธิ์ย้ายรอบ/ขอคืนเงินเต็มจำนวนในช่วงนี้
        'trip_underfilled_warning',
        // ทีมงานยืนยันว่ารอบที่เคยแจ้งว่า "คนยังไม่ครบ" ออกเดินทางแน่ — คู่กับข้างบน
        'trip_departure_confirmed',
        // รถถึงจุดรับแล้ว — คนที่จองผ่าน LIFF ยืนรออยู่ตรงนั้นพอดี และรูปจุดจอด
        // มีค่ากับเขามากที่สุดในบรรดาข้อความทั้งหมด ยิงอย่างมากจุดละครั้ง
        'pickup_arrived',
        // รถจะถึงจุดรับช้ากว่านัด (วันหยุดยาวรถติด) — คนจองผ่าน LIFF ไม่มีแอปให้ดูรถสด
        // ถ้าไม่บอกก็ยืนรอข้างถนนเปล่า ๆ ยิงอย่างมาก 3 ครั้งต่อจุดต่อวัน
        'pickup_running_late',
        // กติการถรอได้ไม่เกิน N นาที — "อีก 5 นาทีรถออก" และ "รถออกจากจุดรับแล้ว"
        // คนจองผ่าน LIFF ไม่มีการ์ดหน้าจอล็อกนับถอยหลังให้ LINE คือช่องเดียวที่ถึงเขา
        'pickup_last_call',
        'pickup_missed',
        // มีเพื่อนร่วมทริปถึงจุดรับเดียวกันแล้ว — ยิงจุดละครั้ง เฉพาะคนที่บอกว่ากำลัง
        // ไป/อาจสาย (กดได้จากใบเดินทาง /t/ ด้วย) ข้อความอ่านจบในตัวไม่ต้องมีแอป
        'pickup_mate_arrived',
        'schedule_announcement',
        // เที่ยวบินดีเลย์/เปลี่ยนเกต เอกสารเดินทางมาแล้ว และเรื่องที่ต้องทำก่อนบิน —
        // คนที่ไม่มีแอปไม่มีการ์ดหน้าจอล็อกและไม่เห็นหน้าเอกสาร LINE คือช่องเดียวที่ถึงเขา
        'flight_update',
        'travel_docs_ready',
        'travel_readiness_reminder',
        'online_checkin_open',
        // ของขวัญ
        'gift_received',
        // ส่งต่อที่นั่ง — คนรับ/คนส่ง/คนที่ถูกถอดออก ทุกคนต้องรู้ว่าที่นั่งเปลี่ยนมือแล้ว
        'seat_handover_received',
        'seat_handover_claimed',
        'seat_handover_removed',
    ],
];
