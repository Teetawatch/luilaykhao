/**
 * โหลดสไตล์ชีตฟอนต์เพิ่มเฉพาะหน้าที่ใช้ — ไม่ใส่ใน shell (app.blade.php) ทุกหน้า
 * เช่น Playfair Display ใช้แค่ชื่อแบรนด์บนแถบแอดมิน เดิมลูกค้าทุกคนต้องโหลด
 */
const loaded = new Set();

export function ensureStylesheet(href) {
  if (typeof document === 'undefined' || loaded.has(href)) return;
  loaded.add(href);
  if (document.querySelector(`link[rel="stylesheet"][href="${href}"]`)) return;
  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = href;
  document.head.appendChild(link);
}

export const PLAYFAIR_CSS = 'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&display=swap';
