/**
 * ย่อไฟล์บัตรประชาชนในหน้าลิงก์ Blade (/p/, ลิงก์รับข้อมูล, หน้าพาสปอร์ต) ก่อนส่งฟอร์ม
 *
 * หน้าเหล่านี้เป็นฟอร์ม HTML ธรรมดา ไม่ใช่ SPA — สคริปต์จึงสลับไฟล์ใน <input> เป็นไฟล์
 * ที่ย่อแล้ว (DataTransfer) และถ้ากดส่งระหว่างที่ยังย่อไม่เสร็จ จะรอให้เสร็จก่อนแล้วค่อย
 * ส่งฟอร์มเอง เบราว์เซอร์ที่ทำไม่ได้ก็ส่งไฟล์เดิมไปตามปกติ (เซิร์ฟเวอร์รับถึง 10 MB)
 *
 * มาร์กอัป: `input[type=file][data-shrink-doc]` + `[data-shrink-status]` ใน label เดียวกัน
 * ข้อความมาจาก data-shrinking-text / data-ready-text (แปลจาก Blade แล้ว)
 */
import { shrinkDocument } from './lib/shrinkDocument';

const pending = new Set();

function sizeLabel(bytes) {
  const mb = bytes / (1024 * 1024);
  return mb >= 1 ? `${mb.toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function onChange(input) {
  const status = input.closest('label')?.querySelector('[data-shrink-status]');
  const say = (text) => {
    if (status) status.textContent = text;
  };

  const file = input.files?.[0];
  say('');
  if (!file) return;

  const job = (async () => {
    say(input.dataset.shrinkingText || '…');
    const small = await shrinkDocument(file);
    // ลูกค้าเลือกไฟล์ใหม่ระหว่างที่ย่ออยู่ — ไม่เอาผลเก่าไปทับ
    if (input.files?.[0] !== file) return;
    if (small !== file) {
      try {
        const dt = new DataTransfer();
        dt.items.add(small);
        input.files = dt.files;
      } catch {
        // เบราว์เซอร์เก่าตั้ง files เองไม่ได้ — ส่งไฟล์เดิม
      }
    }
    const sent = input.files?.[0] || file;
    say(`${input.dataset.readyText || ''} ${sizeLabel(sent.size)}`.trim());
  })().catch(() => say(''));

  pending.add(job);
  job.finally(() => pending.delete(job));
}

// ดักที่ document — หน้ากลุ่มเพิ่มช่องของคนใหม่ทีหลังได้ ไม่ต้องผูกใหม่ทุกครั้ง
// (ตั้ง input.files ใหม่ไม่ยิง change ซ้ำ จึงไม่วนกลับมาย่อไฟล์ที่ย่อแล้ว)
document.addEventListener('change', (event) => {
  const input = event.target;
  if (input instanceof HTMLInputElement && input.type === 'file' && input.hasAttribute('data-shrink-doc')) {
    onChange(input);
  }
});

// capture ที่ document ทำงานก่อนสคริปต์อื่นของฟอร์ม (เช่นปิดปุ่มส่ง) — หยุดไว้ก่อน
// แล้วส่งใหม่ทั้งชุดเมื่อย่อเสร็จ ให้สคริปต์เหล่านั้นทำงานตามปกติแค่รอบเดียว
document.addEventListener('submit', (event) => {
  if (!pending.size) return;
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || !form.querySelector('input[data-shrink-doc]')) return;

  event.preventDefault();
  event.stopImmediatePropagation();
  const submitter = event.submitter && event.submitter.form === form ? event.submitter : undefined;
  Promise.allSettled([...pending]).then(() => {
    if (typeof form.requestSubmit === 'function') form.requestSubmit(submitter);
    else form.submit();
  });
}, true);
