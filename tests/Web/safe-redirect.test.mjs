// node tests/Web/safe-redirect.test.mjs — กันพาลูกค้าไปเว็บอื่นหลังเข้าสู่ระบบ (open redirect)
import assert from 'node:assert/strict';
import { safeRedirect } from '../../resources/js/lib/safeRedirect.js';

// path ในเว็บเรา — ผ่าน
assert.equal(safeRedirect('/bookings/LLK-1?tab=pay'), '/bookings/LLK-1?tab=pay');
assert.equal(safeRedirect('/en/trips/doi-luang#reviews'), '/en/trips/doi-luang#reviews');
assert.equal(safeRedirect('/'), '/');
assert.equal(safeRedirect('  /profile  '), '/profile');
assert.equal(safeRedirect(['/a', '/b']), '/a');

// พาไปเว็บอื่น — ไม่ผ่าน
for (const bad of [
  'https://evil.example',
  'http://evil.example/x',
  '//evil.example',
  '///evil.example',
  '/\\evil.example',
  '\\\\evil.example',
  'javascript:alert(1)',
  'evil.example',
  '/\t/evil.example',
  '/\n/evil.example',
  '',
  null,
  undefined,
  42,
  {},
]) {
  assert.equal(safeRedirect(bad), null, `should refuse ${JSON.stringify(bad)}`);
}

// หน้าเข้าสู่ระบบเอง — วนไม่จบ
assert.equal(safeRedirect('/login'), null);
assert.equal(safeRedirect('/register?x=1'), null);
assert.equal(safeRedirect('/en/login'), null);
assert.equal(safeRedirect('/zh/register'), null);
assert.equal(safeRedirect('/login-help'), '/login-help');

// ค่าสำรอง
assert.equal(safeRedirect('//evil', '/'), '/');
assert.equal(safeRedirect(undefined, '/'), '/');

console.log('safe-redirect: ok');
