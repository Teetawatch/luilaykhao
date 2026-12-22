/**
 * อ่าน error จาก axios ให้เป็นภาษาเดียวกันทุกหน้า — เดิมแต่ละหน้าเขียน
 * `e.response?.data?.message || 'ทำรายการไม่สำเร็จ'` ซ้ำเองหลายร้อยจุด
 *
 * - apiErrorMessage(e, fallback) — ข้อความจากเซิร์ฟเวอร์ (message หรือ validation ข้อแรก)
 *   ไม่มีก็ใช้ fallback
 * - apiStatus(e)                 — HTTP status (ไม่มี response = 0)
 * - isNotFound(e)                — 404 = ของไม่มีจริง ต่างจากเน็ตหลุด
 * - loadErrorKind(e)             — 'not_found' | 'forbidden' | 'network' สำหรับหน้าที่โหลดไม่ขึ้น
 *
 * ไม่พึ่ง Vue/axios จึงทดสอบตรง ๆ ได้ (tests/Web/api-error.test.mjs)
 */

export function apiStatus(error) {
  return Number(error?.response?.status) || 0;
}

export function isNotFound(error) {
  return apiStatus(error) === 404;
}

/** ข้อความ validation ข้อแรกจาก Laravel `{ errors: { field: ['…'] } }` */
export function firstValidationMessage(error) {
  const errors = error?.response?.data?.errors;
  if (!errors || typeof errors !== 'object') return '';
  for (const value of Object.values(errors)) {
    const text = Array.isArray(value) ? value[0] : value;
    if (typeof text === 'string' && text.trim()) return text.trim();
  }
  return '';
}

export function apiErrorMessage(error, fallback = '') {
  const message = error?.response?.data?.message;
  if (typeof message === 'string' && message.trim()) return message.trim();
  return firstValidationMessage(error) || fallback;
}

/** หน้าที่โหลดไม่ขึ้นควรบอกลูกค้าว่าอะไร: ไม่มีของจริง / ไม่มีสิทธิ์ / เน็ตหรือเซิร์ฟเวอร์มีปัญหา (ลองใหม่ได้) */
export function loadErrorKind(error) {
  const status = apiStatus(error);
  if (status === 404) return 'not_found';
  if (status === 403) return 'forbidden';
  return 'network';
}
