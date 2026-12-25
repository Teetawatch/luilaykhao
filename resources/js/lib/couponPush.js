/**
 * ร่าง push แจกคูปอง (หลังบ้าน → โปรโมชั่น → "แจ้งลูกค้า") — แอดมินแก้ได้ก่อนส่ง
 *
 * ไม่ใช้ `name` ของโปรโมชั่น: ช่องนั้นเขียนไว้ว่า "สำหรับแอดมินดู"
 *
 * เทสต์: tests/Web/coupon-push.test.mjs
 */
import { baht, money } from './money.js';
import { thaiShort } from './thaiDate.js';

export function couponPushDraft(promotion) {
  const discount = promotion.type === 'percent' ? `${money(promotion.value)}%` : baht(promotion.value);
  const until = promotion.is_flash_sale && promotion.ends_at
    ? thaiShort(new Date(promotion.ends_at))
    : thaiShort(String(promotion.end_date || '').slice(0, 10));

  const body = [`กดเก็บโค้ด ${promotion.code} ที่เมนู "คูปอง" ในแอป แล้วใช้ตอนจองทริป`];
  if (promotion.trip_ids?.length) body.push('ใช้ได้เฉพาะทริปที่ร่วมรายการ');
  if (promotion.claim_limit) body.push(`มี ${money(promotion.claim_limit)} ใบ เก็บก่อนได้ก่อน`);
  if (until) body.push(`ใช้ได้ถึง ${until}`);

  return { title: `แจกคูปองส่วนลด ${discount}`, body: body.join(' · ') };
}
