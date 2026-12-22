import api from './axios';
import { API_BASE_URL, COOKIE_AUTH } from './apiBase';
import { safeRedirect } from './safeRedirect';
import { LOCALE, isForeign, rememberLocale } from '../i18n/index.js';

/**
 * เข้าสู่ระบบด้วย LINE / Google / Apple / Facebook จากหน้าต่างเข้าสู่ระบบบนเว็บ
 *
 * คอมพิวเตอร์: เปิดหน้าของผู้ให้บริการในหน้าต่างเล็ก หน้าเดิมไม่ไปไหน (เหมือน Klook)
 * หน้าต่างเล็กกลับมาที่ /auth/social/callback?popup=1 แล้วเขียนผลลง localStorage
 * หน้าเดิมฟังจาก event "storage" — ไม่พึ่ง window.opener เพราะหน้าล็อกอินของ Google
 * ตั้ง Cross-Origin-Opener-Policy ตัดความสัมพันธ์ของสองหน้าต่างทิ้ง
 * (popup.closed จึงเป็น true ทั้งที่ยังเปิดอยู่ ห้ามใช้ตัดสินว่าลูกค้ายกเลิก)
 *
 * มือถือ / แอปในตัว LINE, Facebook: หน้าต่างเล็กกลายเป็นแท็บใหม่หรือเปิดไม่ได้
 * จึงไปทั้งหน้าแบบเดิม แต่จำหน้าที่อยู่ไว้ก่อน กลับมาแล้วพาไปที่เดิม
 */

const RESULT_KEY = 'llk_auth_popup_result';
const RETURN_KEY = 'llk_auth_return';
const RETURN_TTL_MS = 20 * 60 * 1000;

let providersPromise = null;

/** ปุ่มที่เปิดใช้ได้ — Apple แสดงเมื่อหลังบ้านตั้ง Services ID แล้วเท่านั้น */
export function loadSocialProviders() {
  providersPromise ??= api.get('/auth/providers')
    .then((res) => res.data?.data || {})
    .catch(() => {
      providersPromise = null;

      return { google: true, facebook: true, line: true, apple: false };
    });

  return providersPromise;
}

/** ลำดับปุ่ม: หน้าไทยเอา LINE ขึ้นก่อน หน้าอังกฤษ/จีนเอา Google กับ Apple ขึ้นก่อน */
export function orderedProviders(enabled = {}) {
  const order = isForeign
    ? ['google', 'apple', 'line', 'facebook']
    : ['line', 'google', 'apple', 'facebook'];

  return order.filter((p) => enabled[p] !== false && (p !== 'apple' || enabled.apple === true));
}

function inAppBrowser() {
  const ua = navigator.userAgent || '';

  return /FBAN|FBAV|FB_IAB|Instagram|Line\/|MicroMessenger|; wv\)/i.test(ua);
}

/** คอมพิวเตอร์ (เมาส์ + จอกว้าง) — ใช้หน้าต่างเล็กได้ และแสดง QR ให้มือถือสแกนได้ */
export function isDesktopPointer() {
  if (typeof window === 'undefined') return false;

  return !!window.matchMedia?.('(pointer: fine)').matches && window.innerWidth >= 768;
}

function canUsePopup() {
  if (typeof window === 'undefined' || inAppBrowser()) return false;

  return isDesktopPointer();
}

/** จำหน้าที่ลูกค้าอยู่ ก่อนออกไปหน้าผู้ให้บริการทั้งหน้า (path ไม่มี /en, /zh นำหน้า) */
export function saveReturnPath(path) {
  if (!path) return;
  try {
    localStorage.setItem(RETURN_KEY, JSON.stringify({ path, at: Date.now() }));
  } catch {
    // private mode — กลับมาหน้าแรกแทน
  }
}

/** อ่านแล้วลบทิ้ง — ใช้ครั้งเดียว และเก่ากว่า 20 นาทีไม่นับ */
export function consumeReturnPath() {
  try {
    const raw = localStorage.getItem(RETURN_KEY);
    localStorage.removeItem(RETURN_KEY);
    const saved = raw ? JSON.parse(raw) : null;
    if (!saved?.path || Date.now() - saved.at > RETURN_TTL_MS) return null;
    // กันพาไปเว็บอื่น: ต้องเป็น path ในเว็บเราเท่านั้น
    return safeRedirect(saved.path);
  } catch {
    return null;
  }
}

/** หน้าต่างเล็กส่งผลกลับ (เรียกจากหน้า callback) */
export function reportPopupResult(result) {
  try {
    localStorage.setItem(RESULT_KEY, JSON.stringify({ ...result, at: Date.now() }));
  } catch {
    // ไม่มี localStorage ก็ส่งผลไม่ได้ — หน้าเดิมยังกด "ยกเลิก" แล้วลองใหม่ได้
  }
}

function readResult(since) {
  try {
    const raw = localStorage.getItem(RESULT_KEY);
    const result = raw ? JSON.parse(raw) : null;

    return result && result.at >= since ? result : null;
  } catch {
    return null;
  }
}

function openPopup(url) {
  const width = 500;
  const height = 680;
  const left = Math.max(0, (window.screenX || 0) + (window.outerWidth - width) / 2);
  const top = Math.max(0, (window.screenY || 0) + (window.outerHeight - height) / 2);

  return window.open(url, 'llk-social-login', `width=${width},height=${height},left=${left},top=${top},resizable=yes,scrollbars=yes`);
}

/**
 * เริ่มเข้าสู่ระบบกับผู้ให้บริการ
 *
 * คืน `{ mode: 'redirect' }` เมื่อกำลังไปทั้งหน้า (ไม่ต้องทำอะไรต่อ) หรือ
 * `{ mode: 'popup', result, cancel, reopen }` — `result` resolve เป็น
 * `{ status: 'success' | 'error' | 'cancelled', message? }`
 */
export function startSocialLogin(provider, { returnTo } = {}) {
  // ผู้ให้บริการส่งกลับมาที่ URL ไทยเสมอ — จำภาษาไว้ก่อน หน้าที่กลับมาจะพาไป /en, /zh เอง
  if (isForeign) rememberLocale(LOCALE);

  // cookie=1: ขากลับได้โค้ดใช้ครั้งเดียวแทน token ใน URL (แลกเป็น cookie HttpOnly ที่หน้า callback)
  const url = `${API_BASE_URL}/auth/${provider}/redirect${COOKIE_AUTH ? '?cookie=1' : ''}`;
  const withPopup = `${url}${COOKIE_AUTH ? '&' : '?'}popup=1`;

  if (canUsePopup()) {
    const since = Date.now();
    let popup = openPopup(withPopup);

    if (popup) {
      let finish;
      let timer;
      const result = new Promise((resolve) => { finish = resolve; });

      const check = () => {
        const found = readResult(since);
        if (!found) return;
        cleanup();
        finish(found);
      };
      const onStorage = (event) => {
        if (event.key === RESULT_KEY) check();
      };
      const cleanup = () => {
        window.removeEventListener('storage', onStorage);
        clearInterval(timer);
      };

      window.addEventListener('storage', onStorage);
      // บางเบราว์เซอร์ไม่ส่ง storage event ระหว่างหน้าต่าง — อ่านซ้ำทุกครึ่งวินาทีด้วย
      timer = setInterval(check, 500);

      return {
        mode: 'popup',
        result,
        cancel() {
          cleanup();
          try { popup?.close(); } catch { /* ถูกตัดความสัมพันธ์ไปแล้ว */ }
          finish({ status: 'cancelled' });
        },
        reopen() {
          popup = openPopup(withPopup) || popup;
          popup?.focus?.();
        },
      };
    }
  }

  saveReturnPath(returnTo);
  window.location.href = url;

  return { mode: 'redirect' };
}
