/**
 * ยอดเงินของใบจองบนหน้าแอดมิน — ที่เดียว ให้ ยอดเต็ม = จ่ายแล้ว + ยกเว้น + คงเหลือ เสมอ
 *
 * เดิมใบมัดจำหยิบ balance_amount มาโชว์เป็น "คงเหลือ" ตรง ๆ ใบที่จ่ายครบแล้วแต่แผนมัดจำยังค้าง
 * จึงขึ้น "จ่ายแล้ว 3,800 / คงเหลือ 2,300" ทั้งที่ยอดเต็ม 3,800 (เคสจริง 2026-12-27)
 *
 * เทสต์: tests/Web/booking-payment.test.mjs
 */
function toNumber(value) {
  const number = Number(value);
  return Number.isFinite(number) ? number : 0;
}

/** ต่ำกว่า 1 บาทถือว่าครบ — กติกาเดียวกับ Booking::extraDueAmount() */
function dropSatang(amount) {
  return amount < 1 ? 0 : Math.round(amount * 100) / 100;
}

/** ยอดที่ยังไม่ได้รับ = ยอดเต็ม − จ่ายแล้ว − ที่แอดมินยกเว้น */
export function paymentBalance(booking) {
  return dropSatang(
    toNumber(booking?.total_amount) - toNumber(booking?.paid_amount) - toNumber(booking?.waived_amount),
  );
}

/** ใบมัดจำที่ระบบยังตั้งทวงส่วนที่เหลือ มากกว่ายอดที่ค้างจริง — ลูกค้าจะถูกทวงเงินเกิน */
export function hasStaleBalance(booking) {
  if (booking?.payment_type !== 'deposit' || booking.balance_paid_at) return false;
  if (toNumber(booking.paid_amount) <= 0) return false;

  return toNumber(booking.balance_amount) - paymentBalance(booking) >= 1;
}

export function paymentProgress(booking) {
  const total = toNumber(booking?.total_amount);
  if (!total) return 0;
  return Math.min(100, Math.round((toNumber(booking?.paid_amount) / total) * 100));
}

export function paidInstallmentCount(booking) {
  return (booking?.installment_payments || []).filter((payment) => payment.status === 'paid').length;
}

export function installmentSummary(booking) {
  if (booking?.payment_type !== 'installment') return '-';
  return `${paidInstallmentCount(booking)} / ${booking.installment_count || booking.installment_payments?.length || 0} งวด`;
}

export function paymentTypeLabel(booking) {
  if (booking?.payment_type === 'installment') {
    return `ผ่อนชำระ ${installmentSummary(booking)}`;
  }
  if (booking?.payment_type === 'deposit') {
    if (paymentBalance(booking) <= 0) return 'มัดจำ (ชำระครบแล้ว)';
    return toNumber(booking.paid_amount) > 0 ? 'มัดจำ (ค้างยอดส่วนที่เหลือ)' : 'มัดจำ (ยังไม่ชำระ)';
  }

  return 'ชำระเต็มจำนวน';
}

const METHOD_LABELS = {
  promptpay: 'พร้อมเพย์',
  mobile_banking: 'Mobile Banking',
  bank_transfer: 'โอนผ่านธนาคาร',
  credit_card: 'บัตรเครดิต',
  card: 'บัตรเครดิต',
  cash: 'เงินสด',
  manual: 'แอดมินสร้างให้',
  admin_skip: 'แอดมินข้ามการชำระเงิน',
  gift_voucher: 'บัตรของขวัญ',
  // ค่าที่ BeamPaymentService::paymentMethodLabel() บันทึก = 'beam_' + ช่องทางที่ลูกค้าจ่ายจริง
  beam_qr_prompt_pay: 'QR พร้อมเพย์ (Beam)',
  beam_card: 'บัตรเครดิต/เดบิต (Beam)',
  beam_card_token: 'บัตรเครดิต/เดบิต (Beam)',
  beam_line_pay: 'LINE Pay (Beam)',
};

export function paymentMethodLabel(method) {
  if (!method) return '-';
  if (METHOD_LABELS[method]) return METHOD_LABELS[method];
  return String(method).startsWith('beam') ? 'ชำระออนไลน์ (Beam)' : method;
}
