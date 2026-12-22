import { DATE_LOCALE, isChinese, isForeign } from '../i18n/index.js';
/**
 * วันที่ภาษาไทย (วัน + เดือนไทย + พ.ศ.) — ฝั่งเว็บใช้ locale th-TH ของเบราว์เซอร์
 * ซึ่งให้ปีพุทธศักราชมาเอง จึงไม่ต้องบวก 543 ซ้ำ
 *
 * ใช้คู่กับ App\Support\ThaiDate ฝั่ง PHP ให้เว็บกับ API พูดวันที่แบบเดียวกัน
 */

function toDate(value) {
  if (!value) return null;

  // "2026-12-22" เปล่า ๆ = วันนั้นตามปฏิทิน — new Date() จะอ่านเป็นเที่ยงคืน UTC
  // คนที่เปิดจากโซนเวลาหลัง UTC (อเมริกา) จะเห็นเป็นวันก่อนหน้า จึงอ่านเป็นเวลาเครื่องแทน
  const date = value instanceof Date
    ? value
    : new Date(/^\d{4}-\d{2}-\d{2}$/.test(String(value)) ? `${value}T00:00:00` : value);

  return Number.isNaN(date.getTime()) ? null : date;
}

/** 5 ม.ค. 2569 */
export function thaiShort(value) {
  const date = toDate(value);

  return date
    ? date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short', year: 'numeric' })
    : '';
}

/** 5 มกราคม 2569 */
export function thaiLong(value) {
  const date = toDate(value);

  return date
    ? date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'long', year: 'numeric' })
    : '';
}

/** 5 ม.ค. — ไม่มีปี ใช้เมื่อบริบทบอกปีอยู่แล้ว */
export function thaiDayMonth(value) {
  const date = toDate(value);

  return date
    ? date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short' })
    : '';
}

/** 5 ม.ค. 69 — ปีสองหลัก สำหรับตารางแอดมินที่คอลัมน์แคบ */
export function thaiShortYY(value) {
  const date = toDate(value);

  return date
    ? date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short', year: '2-digit' })
    : '';
}

/** 5 ม.ค. 14:30 — วันที่ + เวลา ไม่มีปี */
export function thaiDateTime(value) {
  const date = toDate(value);

  return date
    ? date.toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
    : '';
}

/** 5 ม.ค. 69 14:30 — วันที่ + เวลา ปีสองหลัก */
export function thaiDateTimeYY(value) {
  const date = toDate(value);

  return date
    ? date.toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit' })
    : '';
}

/** ชื่อเดือนไทยแบบย่อทั้ง 12 เดือน เรียงตามลำดับปฏิทิน */
export const THAI_MONTHS_SHORT = [
  'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.',
  'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.',
];

/** ชื่อเดือนไทยเต็มทั้ง 12 เดือน */
export const THAI_MONTHS_LONG = [
  'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
  'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
];

const EN_MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const EN_MONTHS_LONG = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

const ZH_MONTHS = ['1月', '2月', '3月', '4月', '5月', '6月', '7月', '8月', '9月', '10月', '11月', '12月'];

/** ชื่อเดือนย่อตามภาษาของหน้า (หน้า /en ได้ Jan…Dec, /zh ได้ 1月…12月) */
export const MONTHS_SHORT = isChinese ? ZH_MONTHS : isForeign ? EN_MONTHS_SHORT : THAI_MONTHS_SHORT;

/** ชื่อเดือนเต็มตามภาษาของหน้า */
export const MONTHS_LONG = isChinese ? ZH_MONTHS : isForeign ? EN_MONTHS_LONG : THAI_MONTHS_LONG;

/** ปีที่พิมพ์ให้คนอ่าน: หน้าไทย พ.ศ. หน้าอังกฤษ/จีน ค.ศ. (รับปี ค.ศ.) */
export function displayYear(year) {
  return isForeign ? Number(year) : Number(year) + 543;
}
