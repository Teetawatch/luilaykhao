<?php

namespace App\Support;

/**
 * กติกาพาร์ทเนอร์ช่วยขาย — ข้อความที่ผู้สมัคร/พาร์ทเนอร์กดยอมรับ ที่เดียว
 *
 * ฉบับ (version) = แฮชของข้อความทั้งชุด ข้อความเปลี่ยน (รวมถึงขั้นต่ำถอนเงินใน SiteSettings) = ฉบับใหม่เอง
 * ไคลเอนต์ส่ง terms_version ที่แสดงให้ผู้ใช้เห็นกลับมา ถ้าไม่ตรงฉบับปัจจุบัน = 422 ให้อ่านใหม่
 * ทุกการยอมรับเก็บสำเนาข้อความไว้ (partner_applications.terms_snapshot) เพราะฉบับเก่าไม่ได้เก็บเป็นไฟล์
 */
class PartnerTerms
{
    public static function minimumPayout(): float
    {
        return max(1.0, (float) SiteSettings::get('creator_min_payout'));
    }

    /** @return list<string> */
    public static function items(): array
    {
        $minimum = number_format(self::minimumPayout());

        return [
            'ลูกค้าจ่ายเงินเข้าบริษัทโดยตรงเสมอ ห้ามรับเงินค่าทริปแทน',
            'คอมมิชชันคิดจากค่าทริปหลังส่วนลด ไม่รวมค่าบริการเสริมและค่าเช่าอุปกรณ์ อนุมัติหลังวันเดินทางกลับเมื่อลูกค้าชำระครบ',
            'ใบจองที่ยกเลิกหรือคืนเงินไม่มีคอมมิชชัน · จองให้ตัวเองหรือคนในบ้านไม่นับคอมมิชชัน · ถ้าคืนเงินหลังโอนคอมมิชชันไปแล้ว หักคืนจากรอบโอนถัดไป',
            'ขอถอนเงินได้เมื่อยอดที่อนุมัติแล้วถึง ฿'.$minimum.' ขึ้นไป ยอดที่ยังไม่ถึงสะสมไว้ ไม่หาย',
            'โอนเข้าบัญชีชื่อเดียวกับบัตรประชาชนของคุณเท่านั้น เปลี่ยนบัญชีต้องแนบรูปหน้าสมุดบัญชีใหม่',
            'รูปบัตรประชาชนและหน้าสมุดบัญชีใช้ยืนยันตัวตนและโอนเงินเท่านั้น เก็บแบบส่วนตัว ใบสมัครที่ไม่ผ่านหรือถอน ลบทิ้งทันที',
            'ห้ามโฆษณาเกินจริง ห้ามสัญญาส่วนลดหรือของแถมที่บริษัทไม่ได้ให้ และห้ามยิงโฆษณาด้วยชื่อแบรนด์ของเรา',
            'ทีมงานหยุดบัญชีได้ถ้าพบการปั๊มคลิก การจองปลอม หรือทำผิดกติกา',
        ];
    }

    public static function version(): string
    {
        return 'p-'.substr(hash('sha256', json_encode(self::items(), JSON_UNESCAPED_UNICODE)), 0, 12);
    }

    /** @return array{version: string, items: list<string>, minimum_payout: float} */
    public static function current(): array
    {
        return [
            'version' => self::version(),
            'items' => self::items(),
            'minimum_payout' => self::minimumPayout(),
        ];
    }
}
