// ยอดเงินของใบจองบนหน้าแอดมิน (lib/bookingPayment.js): ยอดเต็ม = จ่ายแล้ว + ยกเว้น + คงเหลือ เสมอ
import assert from 'node:assert/strict';
import {
  hasStaleBalance,
  paymentBalance,
  paymentMethodLabel,
  paymentProgress,
  paymentTypeLabel,
} from '../../resources/js/lib/bookingPayment.js';

// มัดจำปกติ — API ส่งยอดเป็นสตริงทศนิยม
const deposit = {
  payment_type: 'deposit', total_amount: '3800.00', paid_amount: '1500.00',
  deposit_amount: '1500.00', balance_amount: '2300.00', balance_paid_at: null,
};
assert.equal(paymentBalance(deposit), 2300);
assert.equal(paymentProgress(deposit), 39);
assert.equal(paymentTypeLabel(deposit), 'มัดจำ (ค้างยอดส่วนที่เหลือ)');
assert.equal(hasStaleBalance(deposit), false);

// เคสจริง 2026-12-27: จ่ายครบ 3,800 แล้ว แต่แผนมัดจำยังตั้งค้าง 2,300 ไว้
const stale = { ...deposit, paid_amount: '3800.00' };
assert.equal(paymentBalance(stale), 0, 'จ่ายครบแล้วต้องไม่ขึ้นว่าเหลือ');
assert.equal(paymentProgress(stale), 100);
assert.equal(paymentTypeLabel(stale), 'มัดจำ (ชำระครบแล้ว)');
assert.equal(hasStaleBalance(stale), true, 'ต้องเตือนว่าระบบยังทวงอยู่');

// ชำระส่วนที่เหลือแล้ว — balance_amount ยังเก็บยอดเดิมไว้ ห้ามขึ้นว่าค้าง
const settled = { ...stale, balance_paid_at: '2026-12-20T03:00:00Z' };
assert.equal(paymentBalance(settled), 0);
assert.equal(paymentTypeLabel(settled), 'มัดจำ (ชำระครบแล้ว)');
assert.equal(hasStaleBalance(settled), false);

// ชำระส่วนที่เหลือแล้ว แต่แอดมินเพิ่มของทีหลัง 500
assert.equal(paymentBalance({ ...settled, total_amount: '4300.00' }), 500);

// ยังไม่จ่ายมัดจำเลย = ค้างทั้งใบ
const unpaid = { ...deposit, paid_amount: '0.00' };
assert.equal(paymentBalance(unpaid), 3800);
assert.equal(paymentTypeLabel(unpaid), 'มัดจำ (ยังไม่ชำระ)');

// ยอดที่แอดมินยกเว้นไม่นับเป็นค้าง / เศษต่ำกว่า 1 บาทถือว่าครบ (เหมือน Booking::extraDueAmount)
assert.equal(paymentBalance({ payment_type: 'full', total_amount: 3800, paid_amount: 0, waived_amount: 3800 }), 0);
assert.equal(paymentBalance({ payment_type: 'full', total_amount: '3800.00', paid_amount: '3799.50' }), 0);
assert.equal(paymentBalance({ payment_type: 'full', total_amount: 3800, paid_amount: 3000 }), 800);

// ผ่อนชำระ
const installment = {
  payment_type: 'installment', total_amount: 3000, paid_amount: 1000, installment_count: 3,
  installment_payments: [{ status: 'paid' }, { status: 'pending' }, { status: 'pending' }],
};
assert.equal(paymentBalance(installment), 2000);
assert.equal(paymentTypeLabel(installment), 'ผ่อนชำระ 1 / 3 งวด');

assert.equal(paymentMethodLabel('beam_qr_prompt_pay'), 'QR พร้อมเพย์ (Beam)');
assert.equal(paymentMethodLabel('beam_card'), 'บัตรเครดิต/เดบิต (Beam)');
assert.equal(paymentMethodLabel('beam_something_new'), 'ชำระออนไลน์ (Beam)');
assert.equal(paymentMethodLabel('promptpay'), 'พร้อมเพย์');
assert.equal(paymentMethodLabel(null), '-');

console.log('booking-payment: ok');
