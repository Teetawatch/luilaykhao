/**
 * จัดรูปจำนวนเงินบาท — ที่เดียวทั้งเว็บ (เดิมเขียน money()/baht() ซ้ำกันเกือบ 70 ไฟล์ ผลไม่ตรงกัน)
 *
 * ทุกฟังก์ชันรับ null/undefined/'' เป็น 0 และใช้ DATE_LOCALE ของหน้า (ไทย/อังกฤษ/จีน ใช้ , คั่นหลักพัน
 * และ . ทศนิยมเหมือนกัน ตัวเลขจึงหน้าตาเดียวกันทุกภาษา) — ไม่ใช่ toLocaleString() เปล่า ๆ
 * ที่ไปตามภาษาของเบราว์เซอร์ (เครื่องตั้งภาษาเยอรมันจะได้ 1.234,5)
 *
 * เทสต์: tests/Web/money.test.mjs
 */
import { DATE_LOCALE } from '../i18n/index.js';

function toNumber(value) {
  return Number(value || 0);
}

/** 1234.5 → "1,234.5" (ทศนิยมไม่เกิน 2 ตำแหน่ง ไม่เติมศูนย์) */
export function money(value) {
  return toNumber(value).toLocaleString(DATE_LOCALE, { maximumFractionDigits: 2 });
}

/** ปัดเป็นบาทเต็ม: 1234.5 → "1,235" — ราคาบนการ์ด/ป้าย "เริ่มต้น" */
export function moneyWhole(value) {
  return Math.round(toNumber(value)).toLocaleString(DATE_LOCALE);
}

/** 1234.5 → "฿1,234.5", ติดลบ → "-฿100" (ไม่ใช่ "฿-100") */
export function baht(value) {
  const n = toNumber(value);
  return n < 0 ? `-฿${money(-n)}` : `฿${money(n)}`;
}

/** เต็มบาท → "฿300", มีสตางค์ → ทศนิยม 2 ตำแหน่งเสมอ "฿300.50" — ยอดเงินที่ต้องโอน/ถอน */
export function bahtExact(value) {
  const n = toNumber(value);
  const digits = Number.isInteger(n) ? 0 : 2;
  const text = Math.abs(n).toLocaleString(DATE_LOCALE, { minimumFractionDigits: digits, maximumFractionDigits: digits });
  return n < 0 ? `-฿${text}` : `฿${text}`;
}
