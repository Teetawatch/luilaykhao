// โค้ดพาร์ทเนอร์ช่วยขายที่ลูกค้าเปิดลิงก์เข้ามา (?partner=CODE)
//
// เก็บไว้ในเครื่อง 30 วัน — ลูกค้ามักเปิดลิงก์วันนี้ แล้วกลับมาจองอีกหลายวันต่อมา
// ลิงก์ล่าสุดชนะ ส่งไปกับ POST /bookings เป็น partner_code (เซิร์ฟเวอร์ตัดสินว่า
// ผูกได้หรือไม่ — โค้ดผิด/หยุดใช้/จองให้ตัวเอง แค่ไม่ผูก การจองไม่ล้ม)
//
// ครีเอเตอร์ "เล่าทริป": กด "ดูทริปนี้" จากโพสต์ = จำโค้ดผู้เขียน + เลขโพสต์ (source post)
// แต่ไม่ทับลิงก์/รหัสพาร์ทเนอร์ที่จำไว้แล้ว — คนที่พาลูกค้ามาก่อนได้คอม

import api from './axios';
import { rememberClickId } from './partnerEngagement';

const KEY = 'llk_partner_ref';
const VISITOR_KEY = 'llk_vid';
const TTL_MS = 30 * 24 * 60 * 60 * 1000;

export function normalizePartnerCode(code) {
  return String(code || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 20);
}

export function normalizeLinkToken(token) {
  return String(token || '').replace(/[^A-Za-z0-9]/g, '').toLowerCase().slice(0, 16);
}

/** link = ลิงก์ติดตามของพาร์ทเนอร์ (?pl=) — มีเฉพาะตอนเปิดจากลิงก์ */
export function rememberPartnerCode(code, source = 'link', link = null) {
  const normalized = normalizePartnerCode(code);
  if (!normalized) return;
  const token = source === 'link' ? normalizeLinkToken(link) : '';
  try {
    localStorage.setItem(KEY, JSON.stringify({ code: normalized, source, at: Date.now(), ...(token ? { link: token } : {}) }));
  } catch {
    // โหมดส่วนตัว/ปิดที่เก็บข้อมูล — ไม่จำก็ไม่เป็นไร
  }
}

/** จากโพสต์ครีเอเตอร์ — จำเฉพาะเมื่อยังไม่มีโค้ดอื่นจำไว้ (โพสต์ใหม่ทับโพสต์เก่าได้) */
export function rememberFromPost(code, postId) {
  const normalized = normalizePartnerCode(code);
  const id = Number(postId);
  if (!normalized || !Number.isInteger(id) || id <= 0) return;
  const current = storedPartnerRef();
  if (current && current.source !== 'post') return;
  try {
    localStorage.setItem(KEY, JSON.stringify({ code: normalized, source: 'post', post: id, at: Date.now() }));
  } catch {
    // ignore
  }
}

/** @returns {{ code: string, source: string, post: number | null, link: string | null } | null} */
export function storedPartnerRef() {
  try {
    const raw = JSON.parse(localStorage.getItem(KEY) || 'null');
    if (!raw?.code) return null;
    if (Date.now() - Number(raw.at || 0) > TTL_MS) {
      localStorage.removeItem(KEY);
      return null;
    }
    const source = ['code', 'post'].includes(raw.source) ? raw.source : 'link';
    const post = source === 'post' && Number.isInteger(raw.post) ? raw.post : null;
    const finalSource = post ? 'post' : (source === 'post' ? 'link' : source);
    const link = finalSource === 'link' && raw.link ? normalizeLinkToken(raw.link) || null : null;
    return { code: raw.code, source: finalSource, post, link };
  } catch {
    return null;
  }
}

export function forgetPartnerCode() {
  try {
    localStorage.removeItem(KEY);
  } catch {
    // ignore
  }
}

// ── นับคนกดลิงก์ (App\Services\PartnerLinkTracker) ─────────────────────────
//
// เลขประจำเครื่องแบบสุ่ม ไม่ผูกตัวตน — ใช้แค่ให้เซิร์ฟเวอร์นับ "คน" ไม่ใช่ "ครั้ง"
// (เปิดซ้ำในวันเดียวกันนับคนเดิม) พาร์ทเนอร์เห็นแค่ยอดรวม

function visitorId() {
  try {
    let id = localStorage.getItem(VISITOR_KEY);
    if (!id || !/^[A-Za-z0-9_-]{8,64}$/.test(id)) {
      id = (globalThis.crypto?.randomUUID?.() || `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`);
      localStorage.setItem(VISITOR_KEY, id);
    }
    return id;
  } catch {
    return null;
  }
}

const reported = new Set();

/** มีคนเปิดหน้าเว็บด้วย ?partner= — แจ้งเซิร์ฟเวอร์ครั้งเดียวต่อการเปิดหน้า ไม่รอผล ไม่โชว์ error */
export function reportPartnerClick(code, link = null) {
  const normalized = normalizePartnerCode(code);
  if (!normalized) return;
  const token = normalizeLinkToken(link);
  const key = `${normalized}|${token}`;
  if (reported.has(key)) return;
  reported.add(key);

  const body = { code: normalized, client: 'web' };
  if (token) body.link = token;
  const vid = visitorId();
  if (vid) body.visitor_id = vid;
  try {
    if (typeof document !== 'undefined' && document.referrer) body.referrer = document.referrer.slice(0, 500);
  } catch {
    // ignore
  }
  // click_id = ให้หน้าทริปส่งสัญญาณ "ดูจริง" กลับไป (คลิกคุณภาพ — lib/partnerEngagement.js)
  api.post('/partners/click', body)
    .then((res) => rememberClickId(res?.data?.data?.click_id, res?.data?.data?.engage_after))
    .catch(() => {});
}
