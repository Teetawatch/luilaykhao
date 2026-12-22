/**
 * ที่อยู่ API ของเว็บ — ที่เดียวที่อ่าน VITE_API_URL
 *
 * ค่านี้เคยถูกตีความสามแบบ: axios ใช้ตรง ๆ (ต้องมี /api/v1), ปุ่มล็อกอินโซเชียล
 * ตัด /api/v1 ทิ้งเอง และ .env ตัวอย่างไม่มี /api/v1 — build จาก .env ในเครื่อง
 * แล้ว API ยิงผิดที่ ที่นี่รับได้ทั้งสองรูป ("http://host" หรือ "http://host/api/v1")
 * และว่าง = โดเมนเดียวกับหน้าเว็บ
 */
import { LOCALE, isForeign, savedLocale } from '../i18n/index.js';

const raw = String(import.meta.env.VITE_API_URL || '').trim().replace(/\/+$/, '');

/** ต้นทางของ API ไม่มี path — '' คือโดเมนเดียวกับหน้าเว็บ */
export const API_ORIGIN = raw.replace(/\/api\/v1$/, '');

/** base URL ของ /api/v1 สำหรับ axios และการยืนยันช่อง websocket */
export const API_BASE_URL = `${API_ORIGIN}/api/v1`;

/**
 * API อยู่โดเมนเดียวกับหน้าเว็บ = เก็บ token ใน cookie HttpOnly ได้ (lib/authSession.js)
 * build ที่ชี้ API ไปโดเมนอื่นยังใช้ token ใน localStorage แบบเดิม
 */
export const COOKIE_AUTH = (() => {
  if (!API_ORIGIN) return true;
  try {
    return typeof window !== 'undefined' && new URL(API_ORIGIN).origin === window.location.origin;
  } catch {
    return false;
  }
})();

/**
 * header ที่บอกเซิร์ฟเวอร์ว่า request มาจากเว็บ — ใช้ตั้งชื่อ token ตอนล็อกอิน
 * (token เว็บหมดอายุเมื่อไม่ได้ใช้) และบันทึกช่องทางของใบจอง
 */
export const CLIENT_HEADERS = Object.freeze({
  'X-Client': 'web',
  // ขอให้เซิร์ฟเวอร์เก็บ token ไว้ใน cookie HttpOnly แทนการส่งกลับมาใน JSON (App\Support\WebAuthCookie)
  ...(COOKIE_AUTH ? { 'X-Auth-Mode': 'cookie' } : {}),
  // ภาษาของข้อความจากเซิร์ฟเวอร์ (error, อีเมล, push) — ส่งเฉพาะเมื่อเปิดหน้าอังกฤษ
  // หรือผู้ใช้เคยเลือกภาษาเอง ลูกค้าไทยที่ไม่เคยแตะปุ่มภาษาจึงไม่เขียนทับ
  // users.locale ที่ตั้งไว้จากแอป (ดู App\Http\Middleware\SetAppLocale)
  ...languageHeader(),
});

function languageHeader() {
  // หน้าจีน: ข้อความเซิร์ฟเวอร์จาก lang/zh.json เนื้อหาทริปเป็นจีน (ช่องที่ยังไม่แปล
  // เซิร์ฟเวอร์ส่งอังกฤษมา) และ push/อีเมล/SMS/LINE ถึงคนนี้เป็นจีน (users.locale = zh)
  const lang = isForeign ? LOCALE : savedLocale();

  return lang ? { 'X-App-Language': lang } : {};
}
