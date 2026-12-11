import { $t } from '@/i18n';

/** ป้ายสถานะใบเหมารถตู้ — ใช้ทั้งหน้าลูกค้าและหลังบ้าน (VanHire::STATUS_*) */
export function vanHireStatusLabel(status) {
  return {
    requested: $t('รอทีมงานยืนยัน'),
    awaiting_payment: $t('รอชำระเงิน'),
    payment_review: $t('ตรวจสลิป'),
    confirmed: $t('ยืนยันแล้ว'),
    completed: $t('เสร็จแล้ว'),
    declined: $t('รถไม่ว่าง'),
    expired: $t('หมดเวลา'),
    cancelled: $t('ยกเลิกแล้ว'),
  }[status] || status;
}

export function vanHireStatusClass(status) {
  return {
    requested: 'bg-sky-100 text-sky-800',
    awaiting_payment: 'bg-amber-100 text-amber-800',
    payment_review: 'bg-amber-100 text-amber-800',
    confirmed: 'bg-green-100 text-green-700',
    completed: 'bg-gray-100 text-gray-600',
  }[status] || 'bg-red-50 text-red-700';
}

/**
 * ราคาเหมารถตู้ — ราคาเดียว "฿2,500" หรือช่วง "฿2,000–2,500" (ขนาดรถที่แอดมินใส่ "ถึง ฿")
 * ช่วงราคา = ทีมงานยืนยันราคาสุดท้ายตอนรับคำขอ
 */
export function vanPriceText(min, max, locale) {
  const fmt = (n) => Number(n || 0).toLocaleString(locale);
  return max != null && Number(max) > Number(min) ? `฿${fmt(min)}–${fmt(max)}` : `฿${fmt(min)}`;
}
