// ทริปที่ดูล่าสุด (lib/recentlyViewed.js) — เก็บในเครื่อง ตัดซ้ำ จำกัดจำนวน ใช้ข้อมูลสดเมื่อมี
import assert from 'node:assert/strict';
import {
  RECENT_KEY, RECENT_MAX, clearRecent, forgetTrip, readRecent, rememberTrip, snapshotTrip, withLiveData,
} from '../../resources/js/lib/recentlyViewed.js';

function memoryStorage() {
  const data = new Map();
  return {
    getItem: (k) => (data.has(k) ? data.get(k) : null),
    setItem: (k, v) => data.set(k, String(v)),
    removeItem: (k) => data.delete(k),
    raw: data,
  };
}

const trip = (slug, extra = {}) => ({ id: slug.length, slug, title: `T ${slug}`, location: 'น่าน', min_price: 1990, card_image: `/${slug}.jpg`, ...extra });

{
  const s = memoryStorage();
  rememberTrip(trip('a'), s, 1);
  rememberTrip(trip('b'), s, 2);
  rememberTrip(trip('a'), s, 3);
  assert.deepEqual(readRecent(s).map((t) => t.slug), ['a', 'b'], 'เปิดซ้ำ = ย้ายขึ้นหน้าสุด ไม่ซ้ำ');
  assert.equal(readRecent(s)[0].viewed_at, 3);
}
{
  const s = memoryStorage();
  for (let i = 0; i < RECENT_MAX + 5; i++) rememberTrip(trip(`t${i}`), s, i);
  const list = readRecent(s);
  assert.equal(list.length, RECENT_MAX, 'เก็บไม่เกิน RECENT_MAX');
  assert.equal(list[0].slug, `t${RECENT_MAX + 4}`);
}
{
  const s = memoryStorage();
  rememberTrip({ title: 'no slug' }, s);
  assert.deepEqual(readRecent(s), [], 'ไม่มี slug ไม่เก็บ');
  s.setItem(RECENT_KEY, '{broken');
  assert.deepEqual(readRecent(s), [], 'JSON เสียไม่พัง');
  s.setItem(RECENT_KEY, JSON.stringify([{ slug: 'x' }, null, { title: 'y' }]));
  assert.deepEqual(readRecent(s).map((t) => t.slug), ['x']);
}
{
  const s = memoryStorage();
  rememberTrip(trip('a'), s);
  rememberTrip(trip('b'), s);
  assert.deepEqual(forgetTrip('a', s).map((t) => t.slug), ['b']);
  assert.deepEqual(clearRecent(s), []);
  assert.deepEqual(readRecent(s), []);
}
{
  const snap = snapshotTrip(trip('a', { card_image: null, thumbnail_image: '/t.jpg', min_price: 0, price_per_person: 0 }), 5);
  assert.equal(snap.image, '/t.jpg');
  assert.equal(snap.min_price, null, 'ราคา 0 = ไม่แสดงราคา');
  assert.equal(snapshotTrip(null), null);
}
{
  const recent = [snapshotTrip(trip('a'), 10), snapshotTrip(trip('gone'), 9)];
  const merged = withLiveData(recent, [trip('a', { title: 'ชื่อใหม่', min_price: 1500 })]);
  assert.equal(merged[0].title, 'ชื่อใหม่', 'ใช้ข้อมูลสด');
  assert.equal(merged[0].min_price, 1500);
  assert.equal(merged[0].viewed_at, 10, 'เวลาที่ดูคงเดิม');
  assert.equal(merged[1].title, 'T gone', 'ไม่มีในรายการสด ใช้ของในเครื่อง');
}
// ไม่มี storage (SSR / Safari ส่วนตัว) ไม่พัง
assert.equal(rememberTrip(trip('a'), null).length, 1, 'ไม่มีที่เก็บ = ไม่ error (แค่ไม่ได้บันทึก)');
assert.deepEqual(readRecent(null), []);

console.log('recently-viewed: ok');
