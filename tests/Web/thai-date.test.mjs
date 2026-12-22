// วันที่ (lib/thaiDate.js) — Node ไม่มี window = หน้าไทย (th-TH, พ.ศ.)
// รันด้วย TZ=America/New_York เพื่อพิสูจน์ว่า "2026-12-22" ไม่เลื่อนเป็นวันก่อนหน้า
import assert from 'node:assert/strict';
import { thaiDateTime, thaiDateTimeYY, thaiLong, thaiShort, thaiShortYY } from '../../resources/js/lib/thaiDate.js';

const norm = (s) => s.replace(/\s+/g, ' ');

assert.equal(norm(thaiShort('2026-12-22')), '22 ธ.ค. 2569', 'วันที่เปล่าไม่เลื่อนตามโซนเวลาของเครื่อง');
assert.equal(norm(thaiLong('2026-01-05')), '5 มกราคม 2569');
assert.equal(norm(thaiShortYY('2026-12-22')), '22 ธ.ค. 69');
assert.match(norm(thaiDateTime(new Date(2026, 11, 22, 14, 30))), /^22 ธ\.ค\. 14:30/);
assert.match(norm(thaiDateTimeYY(new Date(2026, 11, 22, 9, 5))), /^22 ธ\.ค\. 69 09:05/);

for (const fn of [thaiShort, thaiLong, thaiShortYY, thaiDateTime, thaiDateTimeYY]) {
  assert.equal(fn(null), '');
  assert.equal(fn(''), '');
  assert.equal(fn('not a date'), '', 'แปลงไม่ได้ = ค่าว่าง ไม่ใช่ "Invalid Date"');
}

console.log('thai-date: ok');
