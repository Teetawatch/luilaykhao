/*
 * หมวด "บริการรถตู้" ไม่ใช่หมวดทริปแล้ว — บริการรถตู้เป็นสินค้าแยก (เหมารถตู้รายวัน +
 * รถรับส่ง) เซิร์ฟเวอร์ส่ง `opens: 'van_services'` มากับหมวดนั้น (Category::VAN_SERVICE_SLUGS)
 * กดหมวดนี้จึงพาไป /van-hire แทนการกรองทริป (เคยได้ "0 ทริปที่พบ")
 * เช็ก slug ซ้ำไว้เผื่อคำตอบเก่าที่ยังไม่มี `opens`
 */
const VAN_SERVICE_SLUGS = ['van-service', 'van_service', 'van', 'van-hire', 'van-services'];

export function opensVanServices(category) {
  if (!category) return false;
  if (category.opens === 'van_services') return true;
  return VAN_SERVICE_SLUGS.includes(String(category.slug ?? category).toLowerCase());
}

/** เฉพาะหมวดที่เป็นทริปจริง — ใช้กับตัวกรองทริป */
export function tripOnlyCategories(list) {
  return (list || []).filter((c) => !opensVanServices(c));
}

/** ปลายทางเมื่อกดหมวด */
export function categoryLink(category) {
  return opensVanServices(category)
    ? '/van-hire'
    : { path: '/trips', query: { type: category.slug } };
}
