/**
 * จุดรับที่ใกล้หมุดที่ลูกค้าปักเองที่สุด — หมุดไม่มีราคาของตัวเอง จึงคิดเท่าจุดนี้
 * กติกาเดียวกับ app/Support/CustomPickupPricing.php แก้ที่หนึ่งต้องตามไปแก้อีกที่
 */
export function distanceKm(lat1, lng1, lat2, lng2) {
  const rad = (degree) => (degree * Math.PI) / 180;
  const dLat = rad(lat2 - lat1);
  const dLng = rad(lng2 - lng1);
  const a = Math.sin(dLat / 2) ** 2
    + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLng / 2) ** 2;

  return 2 * 6371 * Math.asin(Math.min(1, Math.sqrt(a)));
}

export function nearestPickupPoint(points, lat, lng) {
  let nearest = null;
  let best = null;

  for (const point of points) {
    if (point.latitude == null || point.longitude == null) continue;
    const distance = distanceKm(Number(lat), Number(lng), Number(point.latitude), Number(point.longitude));
    if (best === null || distance < best) {
      nearest = point;
      best = distance;
    }
  }

  return nearest;
}
