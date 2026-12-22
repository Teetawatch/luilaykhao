/**
 * สถานะเข้าสู่ระบบของเว็บ — token ไม่อยู่ใน localStorage แล้ว
 *
 * เซิร์ฟเวอร์เก็บ token ไว้ใน cookie HttpOnly (App\Support\WebAuthCookie) ที่ JavaScript อ่านไม่ได้
 * สคริปต์แปลกปลอมที่หลุดเข้าหน้าเว็บ (XSS) จึงขโมย token ไปใช้ที่อื่นไม่ได้อีก
 * ในเครื่องเหลือแค่:
 *   auth_user          — ข้อมูลโปรไฟล์ไว้วาดหน้าเว็บทันทีที่เปิด (เหมือนเดิม)
 *   llk_auth_session   — เลขสุ่มของการเข้าสู่ระบบครั้งนี้ ไม่ใช่ความลับ ใช้แค่ตัดสินว่า
 *                        "ล็อกอินอยู่ไหม" และ 401 ที่ได้เป็นของเซสชันปัจจุบันหรือเซสชันเก่า
 *                        (อีกแท็บเพิ่งเข้าสู่ระบบใหม่)
 *
 * โหมด cookie ใช้ได้เฉพาะตอน API อยู่โดเมนเดียวกับหน้าเว็บ (cookie ข้ามโดเมนต้องเปิด CORS
 * credentials ซึ่งเราไม่เปิด) — build ที่ชี้ API ไปโดเมนอื่นยังเก็บ token ใน localStorage แบบเดิม
 *
 * auth_token เก่าใน localStorage (ล็อกอินไว้ก่อนเปลี่ยน) ยังถูกส่งเป็น Bearer จนกว่า
 * migrateLegacyToken() จะย้ายเข้า cookie สำเร็จแล้วลบทิ้ง
 */
import { COOKIE_AUTH } from './apiBase';

export const LEGACY_TOKEN_KEY = 'auth_token';
export const USER_KEY = 'auth_user';
export const SESSION_KEY = 'llk_auth_session';

/** API อยู่โดเมนเดียวกับหน้าเว็บ = ใช้ cookie HttpOnly ได้ */
export const COOKIE_MODE = COOKIE_AUTH;

function read(key) {
  try {
    return localStorage.getItem(key);
  } catch {
    return null;
  }
}

function write(key, value) {
  try {
    if (value === null || value === undefined) localStorage.removeItem(key);
    else localStorage.setItem(key, value);
  } catch {
    // private mode / พื้นที่เต็ม — หน้านี้ยังใช้ได้ แค่จำข้ามการเปิดหน้าไม่ได้
  }
}

function randomId() {
  try {
    return crypto.randomUUID();
  } catch {
    return `${Date.now().toString(36)}${Math.random().toString(36).slice(2)}`;
  }
}

// ล็อกอินไว้ก่อนมีเลขเซสชัน (มีแต่ auth_token) — ให้เลขไว้เลย สถานะ "ล็อกอินอยู่" จะไม่กระพริบ
if (read(LEGACY_TOKEN_KEY) && !read(SESSION_KEY)) write(SESSION_KEY, randomId());

/** เลขของการเข้าสู่ระบบปัจจุบัน — null = ไม่ได้ล็อกอิน */
export function sessionId() {
  return read(SESSION_KEY);
}

export function hasSession() {
  return !!read(SESSION_KEY);
}

/** token เก่าที่ยังไม่ได้ย้ายเข้า cookie (หรือ build ที่ API อยู่โดเมนอื่น) */
export function legacyToken() {
  return read(LEGACY_TOKEN_KEY);
}

export function storedUser() {
  try {
    return JSON.parse(read(USER_KEY) || 'null');
  } catch {
    return null;
  }
}

/**
 * บันทึกการเข้าสู่ระบบ — token มาเฉพาะตอนเซิร์ฟเวอร์ไม่ได้ตั้ง cookie ให้
 * (build ที่ API อยู่โดเมนอื่น หรือเซิร์ฟเวอร์รุ่นก่อนในช่วง deploy)
 */
export function saveSession({ user, token } = {}) {
  write(SESSION_KEY, randomId());
  if (user !== undefined) write(USER_KEY, JSON.stringify(user ?? null));
  write(LEGACY_TOKEN_KEY, token || null);
}

export function saveUser(user) {
  write(USER_KEY, JSON.stringify(user ?? null));
}

export function clearSession() {
  write(SESSION_KEY, null);
  write(USER_KEY, null);
  write(LEGACY_TOKEN_KEY, null);
}

/**
 * header เข้าสู่ระบบของคำขอหนึ่ง (lib/axios ใส่ให้ทุกคำขอ, Echo ใส่ตอนยืนยันช่อง websocket)
 *   X-Signed-In: 1 — หน้าเว็บยังล็อกอินอยู่ เซิร์ฟเวอร์จึงยอมใช้ cookie (ออกจากระบบตอนเน็ตหลุด
 *                    cookie ค้าง แต่หยุดส่ง header นี้ = ไม่ถูกนับว่าล็อกอินอีก)
 *   Authorization — เฉพาะ token เก่าที่ยังไม่ได้ย้าย / build ที่ API อยู่โดเมนอื่น
 */
export function authHeaders() {
  const headers = {};
  if (hasSession()) headers['X-Signed-In'] = '1';
  const token = legacyToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  return headers;
}

let migrating = null;

/**
 * ย้าย auth_token เก่าเข้า cookie HttpOnly ครั้งเดียว (POST auth/web-session)
 *   สำเร็จ        → ลบ auth_token ออกจาก localStorage
 *   401           → token ตายแล้ว เรียก onExpired
 *   เน็ตหลุด/429   → ไม่ทำอะไร ยังส่ง Bearer แบบเดิมไปก่อน เปิดหน้าครั้งหน้าลองใหม่
 */
export function migrateLegacyToken(api, { onExpired } = {}) {
  const token = legacyToken();
  if (!COOKIE_MODE || !token) return Promise.resolve(false);

  migrating ??= api
    .post('/auth/web-session', null, { headers: { Authorization: `Bearer ${token}` }, skipSessionExpiry: true })
    .then((res) => {
      // ระหว่างนั้นมีการเข้าสู่ระบบใหม่/ออกจากระบบ — อย่าไปยุ่งกับเซสชันใหม่
      if (legacyToken() !== token) return false;
      write(LEGACY_TOKEN_KEY, null);
      const user = res.data?.data?.user;
      if (user) write(USER_KEY, JSON.stringify(user));
      return true;
    })
    .catch((error) => {
      if (error?.response?.status === 401 && legacyToken() === token) onExpired?.();
      return false;
    })
    .finally(() => { migrating = null; });

  return migrating;
}
