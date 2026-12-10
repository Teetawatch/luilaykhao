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
