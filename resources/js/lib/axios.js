import axios from 'axios';
import { API_BASE_URL, CLIENT_HEADERS } from './apiBase';
import { localePath, stripLocale } from '../i18n/index.js';
import { authHeaders, clearSession, sessionId } from './authSession';

// ไม่มี timeout = เน็ตค้าง (สัญญาณมือถือบนดอย) แล้วปุ่ม "กำลังส่ง…" หมุนไม่จบ ลูกค้ากดอะไรต่อไม่ได้
// อัปโหลดสลิป/เอกสาร และดาวน์โหลดไฟล์ (blob) ใช้เวลานานกว่าได้
export const DEFAULT_TIMEOUT_MS = 60_000;
export const TRANSFER_TIMEOUT_MS = 180_000;

const api = axios.create({
  baseURL: API_BASE_URL,
  timeout: DEFAULT_TIMEOUT_MS,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    ...CLIENT_HEADERS,
  },
});

api.interceptors.request.use((config) => {
  // token ปกติอยู่ใน cookie HttpOnly ที่เบราว์เซอร์แนบให้เอง (lib/authSession.js — authHeaders)
  for (const [name, value] of Object.entries(authHeaders())) {
    if (!config.headers[name]) config.headers[name] = value;
  }
  // จำเซสชันที่ส่งคำขอนี้ — ตอบ 401 กลับมาจะได้รู้ว่าเซสชันนี้หมดอายุจริง
  // หรือระหว่างนั้นมีการเข้าสู่ระบบใหม่ไปแล้ว (อีกแท็บ/หน้าต่าง LINE) ซึ่งห้ามลบทิ้ง
  config.sentAuthSession = sessionId();
  if (config.data instanceof FormData) {
    delete config.headers['Content-Type'];
  }
  // ผู้เรียกไม่ได้ตั้ง timeout เอง + เป็นการส่ง/รับไฟล์ = ให้เวลามากขึ้น
  if (config.timeout === DEFAULT_TIMEOUT_MS && (config.data instanceof FormData || config.responseType === 'blob')) {
    config.timeout = TRANSFER_TIMEOUT_MS;
  }
  return config;
});

// endpoint เข้าสู่ระบบเอง — 401 ที่นี่คือ "รหัสผิด"/"QR หมดอายุ" ให้หน้านั้นแสดงเอง ไม่ใช่ "หมดเซสชัน"
const AUTH_ENDPOINT = /\/auth\/(login|register|check-email|qr-login|web-session|social|google|facebook|apple|line|forgot-password|reset-password)(\/|\?|$)/;

let sessionExpiredHandler = null;
let handlingSessionExpiry = false;

/**
 * ตั้งตัวจัดการ "เซสชันหมดอายุ" (app.js ตั้งหลังมี router/pinia แล้ว)
 *
 * handler({ expired }) — expired = คำขอถูกส่งในเซสชันปัจจุบันและถูกปฏิเสธ ต้องออกจากระบบ
 * ส่วน 401 ที่ไม่ได้ล็อกอินอยู่ ส่งมาด้วย expired = false
 *
 * แทนการสั่ง window.location ไปหน้า /login ที่โหลดเว็บใหม่ทั้งหน้า — ข้อมูลที่ลูกค้ากรอกค้างไว้
 * (ฟอร์มจอง รายชื่อผู้เดินทาง) หายหมด ตอนนี้หน้าเดิมอยู่ต่อแล้วเด้งหน้าต่างเข้าสู่ระบบทับแทน
 */
export function onSessionExpired(handler) {
  sessionExpiredHandler = handler;
}

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const config = error.config || {};
    if (error.response?.status === 401 && !config.skipSessionExpiry && !AUTH_ENDPOINT.test(config.url || '')) {
      const sent = config.sentAuthSession || null;
      const expired = !!sent && sessionId() === sent;

      if (sessionExpiredHandler) {
        // คำขอหลายตัวตอบ 401 พร้อมกัน — จัดการรอบเดียว (หน้าต่างเข้าสู่ระบบเด้งครั้งเดียว)
        if (!handlingSessionExpiry) {
          handlingSessionExpiry = true;
          Promise.resolve()
            .then(() => sessionExpiredHandler({ expired }))
            .catch(() => {})
            .finally(() => { handlingSessionExpiry = false; });
        }
      } else if (expired) {
        // ยังไม่มีตัวจัดการ (ก่อน app mount) — ทำแบบเดิม
        clearSession();
        if (stripLocale(window.location.pathname) !== '/login') {
          window.location.href = localePath('/login');
        }
      }
    }
    return Promise.reject(error);
  }
);

export default api;
