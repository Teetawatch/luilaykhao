// จำนวนเงิน (lib/money.js) — ใน Node ไม่มี window จึงเป็นหน้าไทย (th-TH)
import assert from 'node:assert/strict';
import { baht, bahtExact, money, moneyWhole } from '../../resources/js/lib/money.js';

assert.equal(money(1234.5), '1,234.5');
assert.equal(money(1234.567), '1,234.57', 'ทศนิยมไม่เกิน 2');
assert.equal(money('2500'), '2,500', 'สตริงตัวเลขจาก API');
assert.equal(money(null), '0');
assert.equal(money(undefined), '0');
assert.equal(money(''), '0');

assert.equal(moneyWhole(1234.5), '1,235');
assert.equal(moneyWhole(null), '0');

assert.equal(baht(1990), '฿1,990');
assert.equal(baht(-100), '-฿100', 'ติดลบ: เครื่องหมายอยู่หน้า ฿');
assert.equal(baht(0), '฿0');

assert.equal(bahtExact(300), '฿300');
assert.equal(bahtExact(300.5), '฿300.50');
assert.equal(bahtExact(-12.3), '-฿12.30');

console.log('money: ok');
