/**
 * ภาษาของเว็บ (ไทย / อังกฤษ / จีนตัวย่อ)
 *
 * ภาษามาจาก URL อย่างเดียว: หน้าอังกฤษอยู่ใต้ /en/… หน้าจีนอยู่ใต้ /zh/… ส่วนหน้าไทย
 * ใช้ URL เดิมทั้งหมด router ตั้ง base เป็น /en หรือ /zh ตามหน้าที่เปิด ลิงก์ภายในทุกตัว (router-link,
 * router.push('/trips')) จึงอยู่ในภาษาเดิมต่อเองโดยไม่ต้องแก้ทีละที่ การสลับภาษา
 * เป็นการโหลดหน้าใหม่ — ภาษาจึงคงที่ตลอดอายุของหน้า และข้อความที่ประกอบตอนโหลด
 * โมดูล (ค่าคงที่ ตัวเลือกในฟอร์ม) ไม่ต้องคอยฟังการเปลี่ยนภาษา
 *
 * Google เก็บหน้าแต่ละภาษาแยกกันได้ (hreflang ฝั่ง Laravel ดู App\Support\SiteLocale)
 * และลิงก์ที่ส่งต่อกันเปิดเป็นภาษาเดิมเสมอ
 *
 * คำแปลอยู่ใน en.json / zh.json (คีย์ = ข้อความไทย) โหลดเฉพาะภาษาที่เปิด — ลูกค้าไทย
 * ไม่ต้องดาวน์โหลดอะไรเพิ่ม
 *
 * หน้าจีนขอ API เป็นจีน (X-App-Language: zh ใน lib/apiBase.js) — ข้อความเซิร์ฟเวอร์
 * จาก lang/zh.json เนื้อหาทริปเป็นจีน ช่องที่ยังไม่แปลได้อังกฤษ
 * ส่วนที่ "ไม่ใช่หน้าไทย" (ปี ค.ศ., ไม่มี "น." ต่อท้ายเวลา, เงื่อนไขฉบับแปล) ใช้ isForeign
 */
import { reportError } from '../lib/errorReporting.js';
import { createTranslator } from './translate.js';

export const THAI = 'th';
export const ENGLISH = 'en';
export const CHINESE = 'zh';
export const LOCALES = [THAI, ENGLISH, CHINESE];

/** คีย์ใน localStorage ของภาษาที่ผู้ใช้เลือกเอง (กดสลับหรือปิดแถบชวน) */
export const PREF_KEY = 'llk_locale';

/** ภาษาที่มี prefix ใน URL (ไทยไม่มี) */
const PREFIX = /^\/(en|zh)(?=\/|$)/;

/** path ไม่มี /en หรือ /zh นำหน้า: "/en/trips/x" → "/trips/x", "/zh" → "/" */
export function stripLocale(path) {
  const stripped = String(path || '/').replace(PREFIX, '');

  return stripped === '' ? '/' : stripped;
}

/** path ของภาษาที่ระบุ: localePath('/trips', 'en') → "/en/trips", 'zh' → "/zh/trips" */
export function localePath(path, lang = LOCALE) {
  const clean = stripLocale(path);
  if (lang !== ENGLISH && lang !== CHINESE) return clean;

  return clean === '/' ? `/${lang}` : `/${lang}${clean}`;
}

function detectLocale() {
  if (typeof window === 'undefined') return THAI;

  return window.location.pathname.match(PREFIX)?.[1] || THAI;
}

/** ภาษาของหน้านี้ — คงที่จนกว่าจะโหลดหน้าใหม่ */
export const LOCALE = detectLocale();
export const isEnglish = LOCALE === ENGLISH;
export const isChinese = LOCALE === CHINESE;
/** หน้าไม่ใช่ภาษาไทย — ปี ค.ศ., เวลาไม่มี "น.", เนื้อหาฉบับแปล */
export const isForeign = LOCALE !== THAI;

/** base ของ vue-router */
export const ROUTER_BASE = isForeign ? `/${LOCALE}/` : '/';

/**
 * locale สำหรับ toLocaleDateString / toLocaleString / Intl
 * en-GB ได้ "5 Jan 2026" (วันก่อนเดือน แบบที่คนไทยกับยุโรปคุ้น) และปี ค.ศ.
 * zh-CN ได้ "2026年1月5日"
 */
export const DATE_LOCALE = { [ENGLISH]: 'en-GB', [CHINESE]: 'zh-CN' }[LOCALE] || 'th-TH';

/** ค่า <html lang> ของหน้า (จีนตัวย่อ = zh-Hans ให้เบราว์เซอร์เลือกฟอนต์ถูก) */
export const HTML_LANG = isChinese ? 'zh-Hans' : LOCALE;

const reportedMissing = new Set();

/** ค่าที่จะเติมในข้อความว่าง = ข้อมูลจาก API ขาด แจ้งทีมงานครั้งเดียวต่อข้อความ */
function reportMissingValue(text, name) {
  const key = `${text}|${name}`;
  if (reportedMissing.has(key)) return;
  reportedMissing.add(key);
  console.warn(`[i18n] missing value "${name}" in: ${text}`);
  reportError(new Error(`Missing text value "${name}" in "${text}"`));
}

let translate = createTranslator({}, reportMissingValue);

/** แปลข้อความไทยเป็นภาษาของหน้า (ไม่มีคำแปล = ข้อความไทยเดิม) */
export function $t(text, params) {
  return translate(text, params);
}

/** โหลดคำแปลก่อน mount — หน้าไทยคืนทันที */
export async function loadMessages() {
  if (!isForeign) return;

  try {
    if (isChinese) {
      // zh.json ครบทุกคีย์ของ en.json (tests/Web/i18n.test.mjs บังคับ) จึงโหลดไฟล์เดียว —
      // เดิมโหลด en.json คู่ไว้เป็นตัวสำรองอีก ~135 kB gzip ทุกครั้งที่เปิดหน้าจีน
      translate = createTranslator(withoutEmpty((await import('./zh.json')).default), reportMissingValue);
    } else {
      translate = createTranslator((await import('./en.json')).default, reportMissingValue);
    }
  } catch (error) {
    // โหลดคำแปลไม่ได้ก็ยังใช้เว็บได้ เป็นภาษาไทย ดีกว่าหน้าขาว
    console.error(`Failed to load ${LOCALE} messages`, error);
  }
}

function withoutEmpty(messages) {
  return Object.fromEntries(Object.entries(messages).filter(([, value]) => typeof value === 'string' && value !== ''));
}

function readPref() {
  try {
    const value = window.localStorage.getItem(PREF_KEY);

    return LOCALES.includes(value) ? value : null;
  } catch {
    return null;
  }
}

function writePref(lang) {
  try {
    window.localStorage.setItem(PREF_KEY, lang);
  } catch {
    // private mode — ไม่จำก็ไม่เป็นไร URL ยังบอกภาษาอยู่
  }
}

/** ผู้ใช้เคยเลือกภาษาเองแล้วหรือยัง (null = ยังไม่เคย) */
export function savedLocale() {
  return typeof window === 'undefined' ? null : readPref();
}

export function rememberLocale(lang) {
  if (LOCALES.includes(lang)) writePref(lang);
}

/** สลับภาษา — โหลดหน้าเดิมในภาษาใหม่ (query/hash ไปด้วย) */
export function switchLocale(lang) {
  if (!LOCALES.includes(lang)) return;
  rememberLocale(lang);
  if (lang === LOCALE) return;

  const { pathname, search, hash } = window.location;
  window.location.assign(`${localePath(pathname, lang)}${search}${hash}`);
}

/**
 * คนที่เคยเลือกภาษาอังกฤษ/จีนไว้ แล้วเปิดลิงก์ภาษาไทย (เพื่อนส่งมา, กดจากอีเมล)
 * พาไปหน้าเดียวกันในภาษานั้น — คืน true เมื่อกำลังเปลี่ยนหน้า (ไม่ต้อง mount)
 * หลังบ้าน (/admin) เป็นภาษาไทยเสมอ ไม่พาไป
 */
export function applySavedLocale() {
  if (typeof window === 'undefined' || isForeign) return false;
  const pref = readPref();
  if (pref !== ENGLISH && pref !== CHINESE) return false;

  const { pathname, search, hash } = window.location;
  if (pathname.startsWith('/admin')) return false;

  window.location.replace(`${localePath(pathname, pref)}${search}${hash}`);

  return true;
}

/** URL เต็มของหน้านี้ในภาษาที่ระบุ — canonical / og:url / hreflang */
export function absoluteUrl(path, lang = LOCALE) {
  return `${window.location.origin}${localePath(path, lang)}`;
}

/** ใส่ $t, $locale, $isEnglish, $isForeign ให้ทุก template */
export function installI18n(app) {
  app.config.globalProperties.$t = $t;
  app.config.globalProperties.$locale = LOCALE;
  app.config.globalProperties.$isEnglish = isEnglish;
  app.config.globalProperties.$isChinese = isChinese;
  app.config.globalProperties.$isForeign = isForeign;
  app.config.globalProperties.$dateLocale = DATE_LOCALE;

  if (typeof document !== 'undefined') {
    document.documentElement.lang = HTML_LANG;
  }
}
