/* ขั้นเลือกจุดรับบนเว็บ — ทริปรับที่โรงแรม (resources/js/lib/pickupZone.js)
 *
 * ทริปหมวดเดินป่า (trekking) ให้เลือก "ภูมิภาคที่ขึ้นรถ" ก่อนเลือกรอบ ภูมิภาคสร้างจาก
 * จุดรับของรอบ ทริปรับที่โรงแรมที่ไม่มีจุดรับเลยจึงค้างที่ "จุดรับผู้โดยสารจะแจ้งให้ทราบ
 * อีกครั้ง" และกดจองไม่ได้ สิ่งที่ต้องถูก:
 *   - หน้ารายละเอียดทริป: ทริปรับที่โรงแรมข้ามขั้นภูมิภาค เลือกรอบได้ทันที
 *   - หน้าจอง: ทริปรับที่โรงแรมมีขั้นปักหมุดที่พักเสมอ ไม่ว่าอยู่หมวดไหน (เซิร์ฟเวอร์
 *     ปฏิเสธการจองที่ไม่มีหมุด) ยกเว้นจอยทริปและรอบที่บินไป
 * รัน: node tests/Web/pickup-flow.test.mjs */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { hasPickupStep, picksRegionFirst } from '../../resources/js/lib/pickupZone.js';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = (path) => readFileSync(join(root, path), 'utf8');

let passed = 0;
function test(name, fn) {
  try {
    fn();
    passed++;
  } catch (error) {
    console.error(`✗ ${name}`);
    throw error;
  }
}

const trekking = { type: 'trekking', pickup_mode: 'points' };
const trekkingHotel = { type: 'trekking', pickup_mode: 'hotel' };
const dayTourHotel = { type: 'day-tour', pickup_mode: 'hotel' };
const dayTour = { type: 'day-tour', pickup_mode: 'points' };

// ── หน้ารายละเอียดทริป ─────────────────────────────────────────────────
test('ทริปเดินป่าแบบจุดรับ ยังเลือกภูมิภาคก่อนเหมือนเดิม', () => {
  assert.equal(picksRegionFirst(trekking), true);
  assert.equal(picksRegionFirst({ type: 'trekking' }), true); // ทริปเก่าที่ยังไม่มี pickup_mode
});

test('ทริปรับที่โรงแรมไม่มีขั้นเลือกภูมิภาค แม้อยู่หมวดเดินป่า', () => {
  assert.equal(picksRegionFirst(trekkingHotel), false);
  assert.equal(picksRegionFirst(dayTourHotel), false);
});

test('ทริปหมวดอื่นไม่มีขั้นเลือกภูมิภาค และข้อมูลทริปยังไม่มาก็ไม่พัง', () => {
  assert.equal(picksRegionFirst(dayTour), false);
  assert.equal(picksRegionFirst(null), false);
  assert.equal(picksRegionFirst(undefined), false);
});

test('มีรอบบิน = ไม่บังคับเลือกภูมิภาคก่อน ไม่งั้นรอบบินที่ไม่มีจุดรับจะหายไปหรือหน้าค้าง', () => {
  const van = { transport_type: 'van' };
  const flight = { transport_type: 'flight' };
  assert.equal(picksRegionFirst(trekking, [van]), true);
  assert.equal(picksRegionFirst(trekking, [van, flight]), false);
  assert.equal(picksRegionFirst(trekking, [flight]), false);
});

// ── หน้าจอง ─────────────────────────────────────────────────────────
test('ทริปรับที่โรงแรมมีขั้นปักหมุดที่พักทุกหมวด', () => {
  assert.equal(hasPickupStep(trekkingHotel), true);
  assert.equal(hasPickupStep(dayTourHotel), true);
});

test('ทริปเดินป่าแบบจุดรับมีขั้นเลือกจุดรับ ทริปหมวดอื่นแบบจุดรับไม่มี', () => {
  assert.equal(hasPickupStep(trekking), true);
  assert.equal(hasPickupStep(dayTour), false);
  assert.equal(hasPickupStep(null), false);
});

test('จอยทริปและรอบที่บินไปไม่มีขั้นเลือกจุดรับ แม้เป็นทริปรับที่โรงแรม', () => {
  for (const trip of [trekking, trekkingHotel, dayTourHotel]) {
    assert.equal(hasPickupStep(trip, { joinTrip: true }), false);
    assert.equal(hasPickupStep(trip, { flight: true }), false);
  }
});

// ── หน้าเว็บใช้กติกาเดียวกันจริง ───────────────────────────────────────
test('หน้ารายละเอียดทริปใช้ picksRegionFirst คุมขั้นภูมิภาค ขั้นเลือกรอบ และปุ่มจอง', () => {
  const page = read('resources/js/pages/TripDetailPage.vue');
  assert.match(page, /const picksRegion = computed\(\(\) => picksRegionFirst\(trip\.value, schedules\.value\)\)/);
  // ขั้นภูมิภาค (ที่มีข้อความ "จุดรับผู้โดยสารจะแจ้งให้ทราบอีกครั้ง") ขึ้นเฉพาะ picksRegion
  assert.match(page, /<!-- ── Step 1: Region Selection \(Trekking only\) ── -->\s*<div v-if="picksRegion"/);
  // ไม่เลือกภูมิภาค = ได้ปฏิทินรอบทันที
  assert.match(page, /<!-- ── Step 1b: Schedule Selection \(non-trekking\) ── -->\s*<div v-if="!picksRegion"/);
  // ปุ่มจองไม่รอจุดรับที่ไม่มีให้เลือก
  assert.match(page, /const stepDone = !picksRegion\.value/);
  assert.match(page, /v-if="canBookNow"\s*:to="\{ path: `\/booking\/\$\{selectedSchedule\.id\}`, query: bookingQuery \}"/);
  assert.match(page, /const regionOptions = computed\(\(\) => \{\s*if \(!picksRegion\.value\) return \[\];/);
});

test('หน้าจองใช้ hasPickupStep ตัดสินว่ามีขั้นเลือกจุดรับ / ปักหมุดโรงแรม', () => {
  const page = read('resources/js/pages/BookingPage.vue');
  assert.match(page, /const isTrekking = computed\(\(\) => hasPickupStep\(schedule\.value\?\.trip, \{/);
  assert.doesNotMatch(page, /schedule\.value\?\.trip\?\.type === 'trekking'/);
});

console.log(`✓ pickup-flow: ${passed} tests passed`);
