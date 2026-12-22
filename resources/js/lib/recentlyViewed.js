/**
 * "ทริปที่ดูล่าสุด" — เก็บในเครื่องเท่านั้น (localStorage) ไม่ส่งขึ้นเซิร์ฟเวอร์และไม่ผูกกับบัญชี
 * หน้าทริปบันทึกทุกครั้งที่เปิด หน้าแรกอ่านไปวาดแถว (components/home/RecentlyViewed.vue)
 *
 * ฟังก์ชันรับ storage เป็นพารามิเตอร์ได้ เพื่อให้เทสต์ใน Node ได้ (tests/Web/recently-viewed.test.mjs)
 */

export const RECENT_KEY = 'llk_recent_trips';
export const RECENT_MAX = 12;

function defaultStorage() {
  try {
    return typeof window !== 'undefined' ? window.localStorage : null;
  } catch {
    // Safari โหมดส่วนตัว/ปิดคุกกี้ — แตะ localStorage แล้วโยน error
    return null;
  }
}

/** เก็บเฉพาะที่การ์ดใช้ — ไม่เก็บทั้งก้อน TripResource ให้หนัก localStorage */
export function snapshotTrip(trip, now = Date.now()) {
  if (!trip || typeof trip !== 'object' || !trip.slug) return null;
  const price = Number(trip.min_price ?? trip.price_per_person);
  return {
    id: trip.id ?? null,
    slug: String(trip.slug),
    title: String(trip.title || ''),
    location: String(trip.location || ''),
    image: trip.card_image || trip.thumbnail_image || trip.cover_image || null,
    min_price: Number.isFinite(price) && price > 0 ? price : null,
    rating: Number(trip.rating) || 0,
    review_count: Number(trip.review_count) || 0,
    viewed_at: now,
  };
}

export function readRecent(storage = defaultStorage()) {
  if (!storage) return [];
  try {
    const list = JSON.parse(storage.getItem(RECENT_KEY) || '[]');
    return Array.isArray(list) ? list.filter((t) => t && typeof t.slug === 'string' && t.slug) : [];
  } catch {
    return [];
  }
}

function write(list, storage) {
  if (!storage) return;
  try {
    storage.setItem(RECENT_KEY, JSON.stringify(list));
  } catch {
    // พื้นที่เต็ม — ไม่มีก็ไม่เป็นไร
  }
}

/** ใส่ไว้หน้าสุด ตัดตัวซ้ำ (slug เดียวกัน) และเก็บไม่เกิน RECENT_MAX */
export function rememberTrip(trip, storage = defaultStorage(), now = Date.now()) {
  const snap = snapshotTrip(trip, now);
  if (!snap) return readRecent(storage);
  const list = [snap, ...readRecent(storage).filter((t) => t.slug !== snap.slug)].slice(0, RECENT_MAX);
  write(list, storage);
  return list;
}

export function forgetTrip(slug, storage = defaultStorage()) {
  const list = readRecent(storage).filter((t) => t.slug !== slug);
  write(list, storage);
  return list;
}

export function clearRecent(storage = defaultStorage()) {
  if (!storage) return [];
  try {
    storage.removeItem(RECENT_KEY);
  } catch {
    // ไม่มีอะไรต้องทำ
  }
  return [];
}

/**
 * รวมกับรายการทริปสด (หน้าแรกโหลดมาอยู่แล้ว) — ชื่อ/ราคา/รูปตามของจริงตอนนี้
 * ทริปที่ไม่อยู่ในรายการสด (เกิน 100 อันแรก) ใช้ข้อมูลที่เก็บไว้ไปก่อน
 */
export function withLiveData(recent, liveTrips = []) {
  const bySlug = new Map((liveTrips || []).filter((t) => t?.slug).map((t) => [t.slug, t]));
  return recent.map((item) => {
    const live = bySlug.get(item.slug);
    if (!live) return item;
    return { ...snapshotTrip(live, item.viewed_at), viewed_at: item.viewed_at };
  });
}
