/**
 * ประวัติการค้นหาบนเครื่องนี้ (แผงค้นหาบนหัวเว็บ) — เก็บแค่ในเบราว์เซอร์
 * ไม่ส่งขึ้นเซิร์ฟเวอร์ ล่าสุดอยู่หน้าสุด คำเดิมค้นซ้ำย้ายขึ้นมาหน้าแทนการซ้ำ
 */
const KEY = 'llk_search_history';
const MAX = 10;

export function readSearchHistory() {
  try {
    const list = JSON.parse(localStorage.getItem(KEY) || '[]');
    return Array.isArray(list) ? list.filter((t) => typeof t === 'string' && t.trim()).slice(0, MAX) : [];
  } catch {
    return [];
  }
}

export function addSearchHistory(term) {
  const clean = String(term || '').trim().replace(/\s+/g, ' ');
  if (!clean) return readSearchHistory();
  const key = clean.toLowerCase();
  const list = [clean, ...readSearchHistory().filter((t) => t.toLowerCase() !== key)].slice(0, MAX);
  try {
    localStorage.setItem(KEY, JSON.stringify(list));
  } catch {
    /* โหมดส่วนตัว/พื้นที่เต็ม — ไม่จำก็ได้ */
  }
  return list;
}

export function clearSearchHistory() {
  try {
    localStorage.removeItem(KEY);
  } catch {
    /* ignore */
  }
}
