/**
 * PromptPay QR payload (EMVCo) — เดิมเขียนซ้ำไว้ใน PaymentPage กับ InstallmentPaymentPage
 * ฝั่งเซิร์ฟเวอร์มีตัวเดียวกันที่ App\Services\PromptPayService (ต้องได้ payload ตรงกัน —
 * tests/Web/api-error.test.mjs ล็อก payload ไว้)
 */

export function crc16(str) {
  let crc = 0xffff;
  for (let i = 0; i < str.length; i++) {
    crc ^= str.charCodeAt(i) << 8;
    for (let j = 0; j < 8; j++) {
      crc = crc & 0x8000 ? (crc << 1) ^ 0x1021 : crc << 1;
    }
  }
  return (crc & 0xffff).toString(16).toUpperCase().padStart(4, '0');
}

/**
 * @param {string} identifier เบอร์มือถือ 10 หลัก / เลขบัตร-เลขภาษี 13 หลัก / e-Wallet 15 หลัก (มีขีดได้)
 * @param {number} amount บาท
 * @param {string} merchantName ชื่อใน tag 62 (config payment.merchant_name)
 */
export function buildPromptPayPayload(identifier, amount, merchantName = 'LUILAYKHAO') {
  const cleanId = String(identifier || '').replace(/\D/g, '');
  let normalized = cleanId;
  let typeTag = '03'; // e-Wallet (15 หลัก)
  if (cleanId.length === 10 && cleanId.startsWith('0')) {
    normalized = '0066' + cleanId.slice(1);
    typeTag = '01'; // มือถือ
  } else if (cleanId.length === 13) {
    typeTag = '02'; // บัตรประชาชน / เลขผู้เสียภาษี
  }

  const tag = (id, value) => `${id}${value.length.toString().padStart(2, '0')}${value}`;
  const merchantInfo = tag('29', tag('00', 'A000000677010111') + tag(typeTag, normalized));
  const payload =
    tag('00', '01') +
    tag('01', '12') +
    merchantInfo +
    tag('53', '764') +
    tag('54', Number(amount || 0).toFixed(2)) +
    tag('58', 'TH') +
    tag('62', tag('07', String(merchantName || 'LUILAYKHAO'))) +
    '6304';
  return payload + crc16(payload);
}

/** เลขบัญชี 10 หลักแบบที่ธนาคารไทยพิมพ์บนสมุด: 230-1-39095-8 */
export function formatBankAccount(digits) {
  const d = String(digits || '').replace(/\D/g, '');
  if (d.length === 10) return `${d.slice(0, 3)}-${d.slice(3, 4)}-${d.slice(4, 9)}-${d.slice(9)}`;
  return d;
}
