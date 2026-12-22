/* helper ของหน้าเว็บที่ไม่พึ่ง Vue/axios:
 * - lib/apiError.js        แยก "ไม่มีของจริง" (404) ออกจาก "เน็ต/ระบบล่ม" — หน้าจองเคยขึ้น "ไม่พบ" ตอนเน็ตหลุด
 * - lib/errorReporting.js  ตัดข้อมูลส่วนตัวก่อนส่ง Sentry และไม่รายงาน error ที่ไม่ใช่บั๊ก
 * - lib/promptpay.js       QR พร้อมเพย์ต้องได้ payload เดิมทุกตัวอักษร (ธนาคารอ่านตาม CRC)
 * รัน: node tests/Web/api-error.test.mjs */
import assert from 'node:assert/strict';
import { apiErrorMessage, apiStatus, firstValidationMessage, isNotFound, loadErrorKind } from '../../resources/js/lib/apiError.js';
import { isNoise, scrub } from '../../resources/js/lib/errorReporting.js';
import { buildPromptPayPayload, crc16, formatBankAccount } from '../../resources/js/lib/promptpay.js';

const res = (status, data = {}) => ({ isAxiosError: true, response: { status, data } });

// ── apiError ──
assert.equal(apiStatus(res(500)), 500);
assert.equal(apiStatus(new Error('x')), 0);
assert.equal(apiStatus(null), 0);
assert.equal(isNotFound(res(404)), true);
assert.equal(isNotFound(res(500)), false);

assert.equal(loadErrorKind(res(404)), 'not_found');
assert.equal(loadErrorKind(res(403)), 'forbidden');
assert.equal(loadErrorKind(res(500)), 'network');
assert.equal(loadErrorKind({ isAxiosError: true }), 'network', 'เน็ตหลุด (ไม่มี response) ต้องไม่ใช่ "ไม่พบ"');
assert.equal(loadErrorKind(undefined), 'network');

assert.equal(apiErrorMessage(res(422, { message: '  ที่นั่งเต็ม  ' }), 'fb'), 'ที่นั่งเต็ม');
assert.equal(apiErrorMessage(res(422, { message: '', errors: { phone: ['เบอร์ไม่ถูก'] } }), 'fb'), 'เบอร์ไม่ถูก');
assert.equal(apiErrorMessage(res(500, {}), 'ทำรายการไม่สำเร็จ'), 'ทำรายการไม่สำเร็จ');
assert.equal(apiErrorMessage(new Error('boom')), '');
assert.equal(firstValidationMessage(res(422, { errors: { a: [], b: 'ข้อความ' } })), 'ข้อความ');
assert.equal(firstValidationMessage(res(422, { errors: null })), '');

// ── errorReporting.scrub ──
assert.equal(scrub('/claim?token=abc123&x=1'), '/claim?token=[filtered]&x=1');
assert.equal(scrub('GET /a?secret=s3cr3t'), 'GET /a?secret=[filtered]');
assert.equal(scrub('Authorization: Bearer 12|abcDEF.xyz'), 'Authorization: Bearer [filtered]');
assert.equal(scrub('ติดต่อ someone@example.co.th'), 'ติดต่อ [email]');
assert.equal(scrub('id 1103700012345 end'), 'id [id] end');
assert.equal(scrub('โทร 0812345678'), 'โทร [phone]');
assert.equal(scrub('โทร 021234567'), 'โทร [phone]');
assert.equal(scrub('booking LLK-20261222-0001 ฿1500'), 'booking LLK-20261222-0001 ฿1500', 'เลขจอง/ราคาไม่ใช่ข้อมูลส่วนตัว');
assert.equal(scrub(''), '');
assert.equal(scrub(undefined), undefined);

// ── errorReporting.isNoise ──
assert.equal(isNoise({ name: 'CanceledError' }), true);
assert.equal(isNoise({ code: 'ERR_CANCELED' }), true);
assert.equal(isNoise({ isAxiosError: true }), true, 'เน็ตหลุด');
assert.equal(isNoise(res(422)), true, '4xx = กติกา ไม่ใช่บั๊ก');
assert.equal(isNoise(res(500)), false, '5xx ต้องรายงาน');
assert.equal(isNoise(new Error('ResizeObserver loop completed with undelivered notifications.')), true);
assert.equal(isNoise(new TypeError('Failed to fetch dynamically imported module: /build/assets/x.js')), true);
assert.equal(isNoise(new TypeError("Cannot read properties of undefined (reading 'id')")), false);

// ── promptpay ──
assert.equal(
  buildPromptPayPayload('004999239362071', 1500.5),
  '00020101021229390016A0000006770101110315004999239362071530376454071500.505802TH62140710LUILAYKHAO6304A2B9',
  'payload ต้องเหมือนเดิมทุกตัวอักษร',
);
const phonePayload = buildPromptPayPayload('0812345678', 100);
assert.ok(phonePayload.includes("01130066812345678"), "มือถือ = tag 01 + 0066 ตัดศูนย์หน้า");
assert.equal(phonePayload.slice(-4), crc16(phonePayload.slice(0, -4)), 'CRC ต้องตรงกับเนื้อหา');
assert.match(phonePayload, /5406100\.00/);

assert.equal(formatBankAccount('2301390958'), '230-1-39095-8');
assert.equal(formatBankAccount('230-1-39095-8'), '230-1-39095-8');
assert.equal(formatBankAccount('12345'), '12345', 'ไม่ใช่ 10 หลัก = ไม่จัดรูป');
assert.equal(formatBankAccount(null), '');

console.log('api-error: ok');
