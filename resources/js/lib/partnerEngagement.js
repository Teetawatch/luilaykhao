// "คลิกคุณภาพ" ของลิงก์พาร์ทเนอร์ — ต่อแกน (partnerEngagementCore.js) เข้ากับเบราว์เซอร์จริง
//
// เปิดลิงก์ ?partner= แล้วเซิร์ฟเวอร์ให้ click_id มา (partnerRef.reportPartnerClick) — หน้าทริป
// นับเวลาตอนแท็บเปิดอยู่จริง + การเลื่อน/แตะ ครบเกณฑ์แล้วส่งสัญญาณครั้งเดียว
// ไม่เก็บอะไรเกี่ยวกับตัวคน — แค่ click_id ใน sessionStorage (ปิดแท็บก็หาย)

import api from './axios';
import { createTripEngagementTracker, rememberClickIdIn } from './partnerEngagementCore';

function storage(kind) {
  try {
    return kind === 'session' ? window.sessionStorage : window.localStorage;
  } catch {
    return null;
  }
}

export function rememberClickId(clickId, engageAfter) {
  if (typeof window === 'undefined') return;
  rememberClickIdIn(storage('session'), clickId, engageAfter);
}

/** เริ่มนับบนหน้าทริป — คืนฟังก์ชันหยุด (เรียกตอนออกจากหน้า) */
export function trackTripEngagement(tripSlug) {
  if (typeof window === 'undefined') return () => {};

  return createTripEngagementTracker({
    tripSlug,
    post: (body) => api.post('/partners/engage', body),
    session: storage('session'),
    local: storage('local'),
    target: window,
    isVisible: () => document.visibilityState === 'visible',
    isAutomated: () => navigator.webdriver === true,
  });
}
