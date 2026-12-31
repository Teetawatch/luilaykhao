import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

// lib/flightPlan.js ดึง i18n ที่ผูกกับเบราว์เซอร์มาด้วย จึงแทนด้วยตัวเปล่าแล้วรันจากซอร์สจริง
const source = readFileSync(new URL('../../resources/js/lib/flightPlan.js', import.meta.url), 'utf8')
  .replace(/^import .*$/m, "const DATE_LOCALE = 'en-GB'; const $t = (key, v = {}) => key.replace(/\\{(\\w+)\\}/g, (_, k) => v[k]);");
const { clockOf, dayOf, durationText, flightGroups, hasFlightPlan, liveValue } = await import(
  `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`
);

test('เวลาหน้าปัดอ่านได้ทั้งแบบมีและไม่มีวินาที ไม่ถูกแปลงโซน', () => {
  assert.equal(clockOf('2027-03-10 08:00'), '08:00');
  assert.equal(clockOf('2027-03-10T08:00:00'), '08:00');
  assert.equal(clockOf(null), '');
  assert.equal(dayOf('2027-03-10 23:50'), dayOf('2027-03-10 00:05'));
});

test('ระยะเวลา', () => {
  assert.equal(durationText(135), '2 ชม. 15 นาที');
  assert.equal(durationText(120), '2 ชม.');
  assert.equal(durationText(45), '45 นาที');
  assert.equal(durationText(null), '');
});

test('สถานะล่าสุดทับค่าตามแผน', () => {
  assert.equal(liveValue({ terminal: '1', status: { terminal: '2' } }, 'terminal'), '2');
  assert.equal(liveValue({ terminal: '1', status: { terminal: null } }, 'terminal'), '1');
  assert.equal(liveValue({ terminal: null }, 'terminal'), '');
});

test('รอบบินที่ยังไม่กรอกอะไรไม่ต้องขึ้นการ์ดเปล่า', () => {
  assert.equal(hasFlightPlan(null), false);
  assert.equal(hasFlightPlan({ legs: { outbound: [], return: [] } }), false);
  assert.equal(hasFlightPlan({ legs: { outbound: [], return: [{}] } }), true);
  assert.deepEqual(flightGroups({ legs: { return: [{ id: 'a' }] } }).map((g) => g.key), ['return']);
});
