// สเปกอุปกรณ์เช่า (lib/rentalSpecs.js) — "นอนได้กี่คน" น้ำหนัก ขนาด ของในชุด
import assert from 'node:assert/strict';
import {
  rentalExtraSpecs, rentalHasDetails, rentalHighlights, rentalParts, rentalSleeps,
} from '../../resources/js/lib/rentalSpecs.js';

assert.equal(rentalSleeps({ sleeps: 2 }), 2);
assert.equal(rentalSleeps({ sleeps: '3' }), 3, 'ตัวเลขเป็นสตริงจาก API ได้');
assert.equal(rentalSleeps({ sleeps: 0 }), null, '0 = ไม่ใช่ของที่นอน');
assert.equal(rentalSleeps({ sleeps: null }), null);
assert.equal(rentalSleeps({}), null);

assert.deepEqual(rentalHighlights({ sleeps: 2, weight: ' 2.3 กก. ', size: '' }), [
  { type: 'sleeps', icon: 'bed', n: 2 },
  { type: 'weight', icon: 'scale', value: '2.3 กก.' },
]);
assert.deepEqual(rentalHighlights({ name: 'ไม้เท้า' }), [], 'ทริปเก่าที่ไม่มีสเปก');

assert.deepEqual(
  rentalExtraSpecs({ specs: [{ label: 'กันหนาว', value: 'ถึง 5°C' }, { label: 'ว่าง', value: ' ' }, null] }),
  [{ label: 'กันหนาว', value: 'ถึง 5°C' }],
);
assert.deepEqual(rentalExtraSpecs({ specs: 'x' }), []);

assert.deepEqual(rentalParts({ parts: [{ name: 'ถุงนอน', quantity: 2 }, { name: '' }, 'เต็นท์'] }), [
  { name: 'ถุงนอน', quantity: 2 },
  { name: 'เต็นท์', quantity: 1 },
]);

assert.equal(rentalHasDetails({ name: 'ไม้เท้า', price: 50 }), false, 'ไม่มีอะไรเพิ่ม = ไม่ต้องมีปุ่มดูรายละเอียด');
assert.equal(rentalHasDetails({ description: 'กางง่าย' }), true);
assert.equal(rentalHasDetails({ sleeps: 1 }), true);
assert.equal(rentalHasDetails({ parts: [{ name: 'ถุงนอน', quantity: 1 }] }), true);

console.log('rental-specs: ok');
