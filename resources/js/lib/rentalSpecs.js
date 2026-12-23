/**
 * สเปกของอุปกรณ์เช่า — อ่านจาก `trip.rental_items[]` / `catalog[]` ของ
 * `GET bookings/{ref}/rentals` (รูปร่างเดียวกัน ดู App\Support\TripRentalItems)
 *
 * ลูกค้าชอบทักถาม "เต็นท์นี้นอนได้กี่คน" "หนักไหม" — ข้อมูลพวกนี้แอดมินกรอก
 * ไว้ที่หน้าแก้ทริป ตัวช่วยตรงนี้แค่จัดให้เป็นแถวที่หน้าเว็บวาดได้ตรงกันทุกหน้า
 * (คำที่แสดงอยู่ในคอมโพเนนต์ ผ่าน $t — ที่นี่ไม่มีข้อความให้แปล)
 */

/** "นอนได้กี่คน" — ตัวเลขบวกเท่านั้น อย่างอื่น = ไม่ระบุ */
export function rentalSleeps(item) {
  const n = Math.round(Number(item?.sleeps));
  return Number.isFinite(n) && n > 0 ? n : null;
}

const text = (value) => String(value ?? '').trim();

/**
 * สเปกหลักที่โชว์เป็นป้ายบนการ์ด เรียงตามที่ลูกค้าถามบ่อย
 * @returns {Array<{type: 'sleeps'|'weight'|'size', icon: string, n?: number, value?: string}>}
 */
export function rentalHighlights(item) {
  const rows = [];
  const sleeps = rentalSleeps(item);
  if (sleeps) rows.push({ type: 'sleeps', icon: 'bed', n: sleeps });
  if (text(item?.weight)) rows.push({ type: 'weight', icon: 'scale', value: text(item.weight) });
  if (text(item?.size)) rows.push({ type: 'size', icon: 'straighten', value: text(item.size) });
  return rows;
}

/** สเปกอื่น ๆ ที่แอดมินเพิ่มเอง [{label, value}] — ตัดแถวที่ไม่มีค่า */
export function rentalExtraSpecs(item) {
  if (!Array.isArray(item?.specs)) return [];
  return item.specs
    .map((spec) => ({ label: text(spec?.label), value: text(spec?.value) }))
    .filter((spec) => spec.value);
}

/** ของในชุด [{name, quantity}] */
export function rentalParts(item) {
  if (!Array.isArray(item?.parts)) return [];
  return item.parts
    .map((part) => (typeof part === 'string'
      ? { name: text(part), quantity: 1 }
      : { name: text(part?.name), quantity: Math.max(1, Number(part?.quantity) || 1) }))
    .filter((part) => part.name);
}

/** มีอะไรให้ดูในหน้ารายละเอียดมากกว่าที่การ์ดโชว์ไหม — ไม่มี = ไม่ต้องมีปุ่ม */
export function rentalHasDetails(item) {
  return Boolean(
    text(item?.description)
    || rentalHighlights(item).length
    || rentalExtraSpecs(item).length
    || rentalParts(item).length,
  );
}
