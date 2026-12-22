/**
 * รูปบนการ์ดทริป — `card_image` ที่เซิร์ฟเวอร์ย่อไว้ (ด้านยาว 1200px) ก่อน ถ้ายังไม่มี
 * (รูปอยู่นอก storage, ระหว่างรอย่อ, หรือข้อมูลทริปที่ไม่ได้มาจาก TripResource)
 * ค่อยใช้ thumbnail/รูปปกขนาดเต็มแบบเดิม — เดิมการ์ดโหลดรูปเต็มทีละหลาย MB
 */
export function tripCardImage(trip) {
  if (!trip || typeof trip !== 'object') return null;
  return trip.card_image || trip.thumbnail_image || trip.cover_image || null;
}

/**
 * srcset ของรูปปก (hero หน้าทริป, สไลด์หน้าแรก) จาก `hero_images` ที่เซิร์ฟเวอร์ย่อไว้
 * หลายความกว้าง — null = ยังไม่มี (รูปอยู่นอก storage / รอย่อ) ใช้ cover_image รูปเต็มแบบเดิม
 * ใช้คู่กับ sizes="100vw" ให้ตรงกับหน้าที่เซิร์ฟเวอร์ render (partials/boot-trip)
 */
export function tripHeroSrcset(trip) {
  const set = Array.isArray(trip?.hero_images) ? trip.hero_images : [];
  const parts = set
    .filter((image) => image && image.url && Number(image.w) > 0)
    .map((image) => `${image.url} ${Number(image.w)}w`);
  return parts.length ? parts.join(', ') : null;
}
