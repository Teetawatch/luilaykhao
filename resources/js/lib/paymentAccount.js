import { reactive } from 'vue';
import api from './axios';
import { formatBankAccount } from './promptpay';

export { formatBankAccount };

/**
 * บัญชีรับเงินของบริษัท (พร้อมเพย์ + บัญชีธนาคาร) — เดิมฝังเลขไว้ในโค้ดหน้าจ่ายเงิน
 * เปลี่ยนบัญชีต้อง build ใหม่ ตอนนี้มาจาก config/payment.php ผ่าน GET /payments/receiving-account
 * (PROMPTPAY_ID, PAYMENT_BANK_* ใน .env) โหลดครั้งเดียวต่อการเปิดเว็บ
 */

export const paymentAccount = reactive({
  loaded: false,
  failed: false,
  promptpay_id: '',
  promptpay_id_display: '',
  merchant_name: 'LUILAYKHAO',
  bank_name: '',
  bank_short: '',
  bank_account: '',
  bank_account_digits: '',
  account_label: '',
});

let pending = null;


export function applyPaymentAccount(data) {
  const digits = String(data?.bank_account || '').replace(/\D/g, '');
  Object.assign(paymentAccount, {
    loaded: true,
    failed: false,
    promptpay_id: String(data?.promptpay_id || '').replace(/\D/g, ''),
    promptpay_id_display: data?.promptpay_id_display || data?.promptpay_id || '',
    merchant_name: data?.merchant_name || 'LUILAYKHAO',
    bank_name: data?.bank_name || '',
    bank_short: data?.bank_short || '',
    bank_account: formatBankAccount(digits),
    bank_account_digits: digits,
    account_label: data?.account_label || '',
  });
  return paymentAccount;
}

/** เรียกซ้ำได้ — ยิงจริงครั้งเดียว ล้มแล้วเรียกใหม่จะลองอีกรอบ */
export function loadPaymentAccount() {
  if (paymentAccount.loaded) return Promise.resolve(paymentAccount);
  if (!pending) {
    pending = api.get('/payments/receiving-account')
      .then((res) => applyPaymentAccount(res.data?.data))
      .catch((error) => {
        paymentAccount.failed = true;
        throw error;
      })
      .finally(() => { pending = null; });
  }
  return pending;
}
