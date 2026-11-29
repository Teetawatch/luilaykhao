import { DATE_LOCALE, isChinese, isForeign } from '../i18n/index.js';
/**
 * วันที่ภาษาไทย (วัน + เดือนไทย + พ.ศ.) — ฝั่งเว็บใช้ locale th-TH ของเบราว์เซอร์
 * ซึ่งให้ปีพุทธศักราชมาเอง จึงไม่ต้องบวก 543 ซ้ำ
 *
 * ใช้คู่กับ App\Support\ThaiDate ฝั่ง PHP ให้เว็บกับ API พูดวันที่แบบเดียวกัน
 */

function toDate(value) {
  if (!value) return null;

  const date = value instanceof Date ? value : new Date(value);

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
