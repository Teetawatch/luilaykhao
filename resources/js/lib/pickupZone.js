/**
 * โซนรับฟรีของทริปรับที่โรงแรม — กติกาเดียวกับ App\Support\PickupZone (เซิร์ฟเวอร์ตัดสินจริง)
 * และ luilaykhao-app/lib/utils/pickup_zone.dart แก้ที่หนึ่งต้องแก้ครบสามที่
 */

export function normalizeZone(raw) {
  const points = (Array.isArray(raw) ? raw : [])
    .map((p) => [Number(p?.[0] ?? p?.lat), Number(p?.[1] ?? p?.lng)])
    .filter(([lat, lng]) => Number.isFinite(lat) && Number.isFinite(lng));
  return points.length >= 3 ? points : null;
}

/** ray casting บน lat/lng */
export function zoneContains(polygon, lat, lng) {
  let inside = false;
  for (let i = 0, j = polygon.length - 1; i < polygon.length; j = i++) {
    const [latI, lngI] = polygon[i];
    const [latJ, lngJ] = polygon[j];
    const crosses = (lngI > lng) !== (lngJ > lng)
      && lat < ((latJ - latI) * (lng - lngI)) / ((lngJ - lngI) || 1e-12) + latI;
    if (crosses) inside = !inside;
  }
  return inside;
}

export function isHotelPickup(trip) {
  return trip?.pickup_mode === 'hotel';
}

/**
 * หน้ารายละเอียดทริป: ให้เลือก "ภูมิภาคที่ขึ้นรถ" ก่อนเลือกรอบไหม
 * ภูมิภาคสร้างจากจุดรับของรอบ — ทริปรับที่โรงแรมมักไม่มีจุดรับเลย ถ้าบังคับขั้นนี้
 * หน้าจะค้างที่ "จุดรับผู้โดยสารจะแจ้งให้ทราบอีกครั้ง" และกดจองไม่ได้
 * ทริปรับที่โรงแรมจึงเลือกรอบได้ทันที แล้วไปปักหมุดที่พัก (หรือเลือกจุดรับ) ในหน้าจอง
 * ทริปที่มีรอบบินก็เช่นกัน: รอบบินไม่มีจุดรับ ถ้ากรองตามภูมิภาคก่อน รอบนั้นจะหายไปจากหน้า
 */
export function picksRegionFirst(trip, schedules = []) {
  return trip?.type === 'trekking'
    && !isHotelPickup(trip)
    && !schedules.some((s) => s?.transport_type === 'flight');
}

/**
 * หน้าจอง: มีขั้น "เลือกจุดรับ / ปักหมุดโรงแรม" ไหม
 * ทริปรับที่โรงแรมต้องมีเสมอไม่ว่าอยู่หมวดไหน — เซิร์ฟเวอร์ปฏิเสธการจองที่ไม่มีหมุดที่พัก
 * (BookingService) ยกเว้นจอยทริปกับรอบที่บินไป ซึ่งไม่มีรถไปรับ (เซิร์ฟเวอร์ยกเว้นตรงกัน)
 *
 * รอบรถตู้หมวดอื่นก็เลือกจุดขึ้นรถก่อนเลือกที่นั่งเหมือนกัน เมื่อมีจุดให้เลือกตั้งแต่ 2 จุด
 * (ราคาต่างกันตามจุดรับ ลูกค้าควรเห็นก่อน) — ไม่มีจุดรับ หรือมีจุดเดียว ไม่มีอะไรให้เลือก
 * จึงข้ามไป จุดเดียวหน้าจองเลือกให้เอง
 */
export function hasPickupStep(trip, { joinTrip = false, flight = false, van = false, pickupCount = 0 } = {}) {
  if (joinTrip || flight) return false;
  return trip?.type === 'trekking' || isHotelPickup(trip) || (van && pickupCount > 1);
}

/**
 * หมุดนี้รับได้ไหม + ค่ารับนอกโซน (ต่อการจอง)
 * @returns {{ inside: boolean, allowed: boolean, fee: number }}
 */
export function pickupZoneCheck(trip, lat, lng) {
  const zone = normalizeZone(trip?.pickup_zone);
  const inside = !zone || zoneContains(zone, Number(lat), Number(lng));
  if (inside) return { inside: true, allowed: true, fee: 0 };
  const fee = trip?.pickup_outside_fee;
  const hasFee = fee !== null && fee !== undefined && fee !== '';
  return { inside: false, allowed: hasFee, fee: hasFee ? Number(fee) : 0 };
}
