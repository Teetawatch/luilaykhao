// ร่าง push แจกคูปอง (lib/couponPush.js)
import assert from 'node:assert/strict';
import { couponPushDraft } from '../../resources/js/lib/couponPush.js';

const norm = (s) => s.replace(/\s+/g, ' ');

const limited = couponPushDraft({ code: 'MERRYCHRIST50', name: 'ชื่อภายใน', type: 'fixed', value: '50.00', claim_limit: 50, trip_ids: null, end_date: null });
assert.equal(limited.title, 'แจกคูปองส่วนลด ฿50');
assert.equal(limited.body, 'กดเก็บโค้ด MERRYCHRIST50 ที่เมนู "คูปอง" ในแอป แล้วใช้ตอนจองทริป · มี 50 ใบ เก็บก่อนได้ก่อน');
assert.ok(!limited.body.includes('ชื่อภายใน'), 'ชื่อสำหรับแอดมินไม่หลุดไปถึงลูกค้า');

const scoped = couponPushDraft({ code: 'TEN', type: 'percent', value: '10.00', trip_ids: [3], end_date: '2026-12-31T00:00:00.000000Z' });
assert.equal(scoped.title, 'แจกคูปองส่วนลด 10%');
assert.ok(scoped.body.includes('ใช้ได้เฉพาะทริปที่ร่วมรายการ'));
assert.ok(norm(scoped.body).endsWith('ใช้ได้ถึง 31 ธ.ค. 2569'), 'วันสุดท้ายไม่เลื่อนตามโซนเวลา');

console.log('coupon-push: ok');
