/**
 * ทัวร์ส่วนตัว — ราคาต่อคนตามขนาดกลุ่ม กติกาเดียวกับ Trip::privatePricePerPerson() ฝั่ง Laravel
 * (ตัวตัดสินจริงตอนกันคิว) และ utils/private_tour.dart ในแอป
 *
 * @param {{tiers: Array<{min_people:number, price:number}>, min_people:number, max_people:number}} tour
 * @param {number} people
 * @returns {number|null} null = จำนวนคนอยู่นอกช่วงที่ขาย
 */
export function privateTourPricePerPerson(tour, people) {
  if (!tour) return null;
  const n = Number(people);
  if (!(n >= Number(tour.min_people)) || n > Number(tour.max_people)) return null;
  let price = null;
  for (const tier of [...(tour.tiers || [])].sort((a, b) => a.min_people - b.min_people)) {
    if (n >= Number(tier.min_people)) price = Number(tier.price);
  }
  return price;
}
