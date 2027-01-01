/* แยกหัวข้อ/คำอธิบายและเลือกไอคอนของ "สิ่งที่ต้องเตรียม" (resources/js/lib/tripItemEntry.js)
 * ชุดเดียวกับ luilaykhao-app/test/utils/trip_item_entry_test.dart — ข้อความมาจากทริปจริง
 * รัน: node tests/Web/trip-item-entry.test.mjs */
import assert from 'node:assert/strict';
import { parseTripItem, tripItemIcon } from '../../resources/js/lib/tripItemEntry.js';

assert.deepEqual(parseTripItem('เอกสาร: หนังสือเดินทาง (Passport) อายุเกิน 6 เดือน'), {
  title: 'เอกสาร', detail: 'หนังสือเดินทาง (Passport) อายุเกิน 6 เดือน',
});
assert.deepEqual(parseTripItem('พาวเวอร์แบงก์ (Power Bank): จุดชาร์จมีจำกัด'), {
  title: 'พาวเวอร์แบงก์ (Power Bank)', detail: 'จุดชาร์จมีจำกัด',
});
assert.deepEqual(parseTripItem('ไม้โพลเดินป่า (ช่วยซัพพอร์ตหัวเข่า)'), {
  title: 'ไม้โพลเดินป่า', detail: 'ช่วยซัพพอร์ตหัวเข่า',
});

// เวลา ลิงก์ วงเล็บไม่ครบคู่ — แสดงตามที่กรอก ไม่มีอะไรหาย
for (const text of [
  'รถออก 05:30 น. ตรงเวลา',
  'ดูที่ https://example.com/a',
  'ค่าจ้างลูกหาบ (1 คนแบกได้ 15 กิโล) 1,000 บาท)',
  'ชุดแห้งสำหรับเปลี่ยน',
  'หมวก:',
]) assert.deepEqual(parseTripItem(text), { title: text, detail: '' });
assert.deepEqual(parseTripItem(null), { title: '', detail: '' });

// ราคาแยกออกมาเฉพาะเมื่อในวงเล็บเป็นราคาล้วน
for (const text of ['ซิปไลน์ (1,400 บาท)', 'ซิปไลน์ (฿1,400)', 'ซิปไลน์ (THB 1,400)', 'ซิปไลน์ (1,400 baht)', 'ซิปไลน์（1,400 泰铢）']) {
  assert.deepEqual(parseTripItem(text, { withPrice: true }), { title: 'ซิปไลน์', detail: '', price: '฿1,400' });
}
assert.deepEqual(parseTripItem('ค่าลูกหาบ (กิโลกรัมละ 30 บาท/เที่ยว)', { withPrice: true }), {
  title: 'ค่าลูกหาบ', detail: 'กิโลกรัมละ 30 บาท/เที่ยว',
});
assert.deepEqual(parseTripItem('ค่าเข้า (2)', { withPrice: true }), { title: 'ค่าเข้า', detail: '2' });
assert.deepEqual(parseTripItem('ซิปไลน์ (1,400 บาท)'), { title: 'ซิปไลน์', detail: '1,400 บาท' });

// เรื่องที่ขึ้นต้นชนะ คำที่ยาวกว่าชนะ
assert.equal(tripItemIcon('สตาฟดูแล ถ่ายรูป'), 'support_agent');
assert.equal(tripItemIcon('บริการถ่ายรูปโดยสตาฟ'), 'photo_camera');
assert.equal(tripItemIcon('เสื้อกันฝน'), 'umbrella');
assert.equal(tripItemIcon('เสื้อผ้าแห้งไว'), 'checkroom');
assert.equal(tripItemIcon('Hiking shoes'), 'hiking');
assert.equal(tripItemIcon('护照'), 'badge');
assert.equal(tripItemIcon('เงินสำหรับใช้จ่าย เตรียมไว้ซื้ออาหาร'), 'payments');
// คำอังกฤษต้องตรงทั้งคำ
assert.equal(tripItemIcon('Pay in advance'), null);
assert.equal(tripItemIcon('ค่าใช้จ่ายส่วนตัว'), null);

console.log('trip-item-entry: ok');
