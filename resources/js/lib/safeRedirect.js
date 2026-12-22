/**
 * หน้าที่จะพาไปต่อหลังเข้าสู่ระบบ (`?redirect=`, หน้าที่จำไว้ก่อนออกไปหน้า LINE/Google)
 *
 * ค่าพวกนี้มาจาก URL ที่ใครก็แต่งส่งมาได้ — ยอมเฉพาะ path ในเว็บเราเท่านั้น
 * ไม่งั้นลิงก์อย่าง /login?redirect=//evil.example พาลูกค้าที่เพิ่งล็อกอินไปเว็บปลอม (open redirect)
 *
 * ยอม: "/bookings/LLK-1?tab=pay", "/en/trips/x#reviews"
 * ไม่ยอม: "https://…", "//evil", "/\\evil" (เบราว์เซอร์อ่านเป็น //evil), "javascript:…",
 *         ค่าที่มีตัวอักษรควบคุม (แท็บ/ขึ้นบรรทัดใหม่ถูกตัดทิ้งก่อนเบราว์เซอร์อ่าน URL)
 *         และหน้าเข้าสู่ระบบเอง (วนกลับมาหน้าเดิมไม่จบ)
 *
 * `route.query.x` เป็น array ได้ (?redirect=a&redirect=b) — ใช้ตัวแรก
 */
const AUTH_PAGES = /^\/(?:(?:en|zh)\/)?(?:login|register)(?:[/?#]|$)/;

export function safeRedirect(value, fallback = null) {
  const raw = Array.isArray(value) ? value[0] : value;
  if (typeof raw !== 'string') return fallback;

  const path = raw.trim();
  if (!path.startsWith('/')) return fallback;
  if (path.startsWith('//') || path.includes('\\')) return fallback;
  // eslint-disable-next-line no-control-regex
  if (/[\u0000-\u001f\u007f]/.test(path)) return fallback;
  if (AUTH_PAGES.test(path)) return fallback;

  return path;
}
