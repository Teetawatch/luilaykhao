/* ข้อความของน้องนำทาง → HTML (resources/js/components/buddy/buddyText.js)
 * สิ่งที่ต้องถูก: escape ทุกอย่างก่อน (โมเดลฝัง HTML/สคริปต์ไม่ได้), **ตัวหนา**,
 * บรรทัด "- " เป็นรายการ, เคอร์เซอร์พิมพ์อยู่ท้ายข้อความล่าสุด
 * รัน: node tests/Web/buddy-text.test.mjs */
import assert from 'node:assert/strict';
import { renderBuddyText } from '../../resources/js/components/buddy/buddyText.js';

// สคริปต์/แท็กจากโมเดลกลายเป็นตัวอักษรธรรมดา
assert.equal(
  renderBuddyText('<img src=x onerror=alert(1)> **ภู**'),
  '<p>&lt;img src=x onerror=alert(1)&gt; <strong>ภู</strong></p>',
);
assert.ok(!renderBuddyText('<script>alert(1)</script>').includes('<script>'));

// ตัวหนาที่มี HTML ข้างในก็ยังถูก escape
assert.equal(renderBuddyText('**<b>x</b>**'), '<p><strong>&lt;b&gt;x&lt;/b&gt;</strong></p>');

// รายการ + ย่อหน้า
assert.equal(
  renderBuddyText('แนะนำ 2 ทริป\n- **ภูกระดึง** 3 วัน\n- เขาใหญ่\n\nสนใจไหม'),
  '<p>แนะนำ 2 ทริป</p><ul><li><strong>ภูกระดึง</strong> 3 วัน</li><li>เขาใหญ่</li></ul><p>สนใจไหม</p>',
);
assert.equal(renderBuddyText('1. แรก\n2) สอง'), '<ul><li>แรก</li><li>สอง</li></ul>');

// เคอร์เซอร์ระหว่างพิมพ์
assert.equal(renderBuddyText('สวัส', true), '<p>สวัส<span class="buddy-caret"></span></p>');
assert.equal(renderBuddyText('- ก', true), '<ul><li>ก<span class="buddy-caret"></span></li></ul>');
assert.equal(renderBuddyText('', true), '<span class="buddy-caret"></span>');
assert.equal(renderBuddyText(null), '');

console.log('buddy-text: ok');
