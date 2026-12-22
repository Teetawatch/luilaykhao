/**
 * v-dialog — ทำให้โมดัล/ชีตที่เขียนเองใช้กับคีย์บอร์ดและโปรแกรมอ่านหน้าจอได้
 * (เดิมกด Esc ไม่ปิด กด Tab แล้วโฟกัสหลุดไปหลังโมดัล ปิดแล้วโฟกัสหายไปต้นหน้า)
 *
 *   <div v-if="open" class="fixed inset-0 …">
 *     <div v-dialog="close" class="panel">…</div>      ← ใส่ที่กล่องเนื้อหา
 *   </div>
 *
 * - ค่า = ฟังก์ชันปิด (ไม่ใส่ = Esc ไม่ทำอะไร เช่นโมดัลที่ต้องตอบก่อน) ส่ง `false` ได้ถ้าห้ามปิดชั่วคราว
 * - Esc ปิดเฉพาะโมดัลบนสุด (เปิดซ้อนกันได้)
 * - Tab / Shift+Tab วนอยู่ในโมดัล
 * - เปิด: โฟกัสช่องแรกที่มี autofocus หรือตัวกล่องเอง (ไม่เด้งคีย์บอร์ดมือถือขึ้นเอง)
 * - ปิด: โฟกัสกลับไปที่ปุ่มที่กดเปิด
 * - เติม role="dialog" aria-modal="true" ให้ถ้ายังไม่มี
 *
 * ใช้กับโมดัลที่เปิดด้วย v-if (directive mount = เปิด, unmount = ปิด)
 */

const FOCUSABLE = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
  '[contenteditable="true"]',
].join(',');

const stack = [];

function focusables(el) {
  return [...el.querySelectorAll(FOCUSABLE)].filter(
    (node) => !node.closest('[inert]') && (node.offsetWidth || node.offsetHeight || node.getClientRects().length),
  );
}

function onKeydown(event) {
  const top = stack[stack.length - 1];
  if (!top) return;

  if (event.key === 'Escape' || event.key === 'Esc') {
    if (typeof top.close === 'function') {
      event.stopPropagation();
      event.preventDefault();
      top.close();
    }
    return;
  }

  if (event.key !== 'Tab') return;
  const items = focusables(top.el);
  if (!items.length) {
    event.preventDefault();
    top.el.focus({ preventScroll: true });
    return;
  }
  const first = items[0];
  const last = items[items.length - 1];
  const active = document.activeElement;
  if (event.shiftKey && (active === first || !top.el.contains(active))) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && (active === last || !top.el.contains(active))) {
    event.preventDefault();
    first.focus();
  }
}

/** โฟกัสหลุดออกไปนอกโมดัลบนสุด (เช่นคลิกพื้นที่ว่าง) — ดึงกลับ */
function onFocusIn(event) {
  const top = stack[stack.length - 1];
  if (!top || top.el.contains(event.target)) return;
  // อนุญาต SweetAlert / toast ที่เปิดทับโมดัล
  if (event.target.closest?.('.swal2-container, [data-dialog-allow-focus]')) return;
  top.el.focus({ preventScroll: true });
}

function attach() {
  if (stack.length !== 1) return;
  document.addEventListener('keydown', onKeydown, true);
  document.addEventListener('focusin', onFocusIn, true);
}

function detach() {
  if (stack.length) return;
  document.removeEventListener('keydown', onKeydown, true);
  document.removeEventListener('focusin', onFocusIn, true);
}

export const dialogDirective = {
  mounted(el, binding) {
    if (!el.hasAttribute('role')) el.setAttribute('role', 'dialog');
    if (!el.hasAttribute('aria-modal')) el.setAttribute('aria-modal', 'true');
    if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '-1');
    if (!el.style.outline) el.style.outline = 'none';

    const entry = { el, close: binding.value, returnTo: document.activeElement };
    el.__dialog = entry;
    stack.push(entry);
    attach();

    // รอให้ transition/ลูกข้างใน render ก่อน แล้วค่อยย้ายโฟกัสเข้าโมดัล
    requestAnimationFrame(() => {
      if (!el.isConnected || el.contains(document.activeElement)) return;
      const preferred = el.querySelector('[autofocus], [data-autofocus]');
      (preferred || el).focus({ preventScroll: true });
    });
  },
  updated(el, binding) {
    if (el.__dialog) el.__dialog.close = binding.value;
  },
  unmounted(el) {
    const entry = el.__dialog;
    if (!entry) return;
    const index = stack.indexOf(entry);
    if (index !== -1) stack.splice(index, 1);
    detach();
    const target = entry.returnTo;
    // คืนโฟกัสเฉพาะเมื่อโฟกัสยังอยู่ในโมดัลหรือหลุดไปที่ body (ไม่แย่งถ้าผู้ใช้ไปกดที่อื่นแล้ว)
    const active = document.activeElement;
    if (target && target.isConnected && typeof target.focus === 'function'
      && (!active || active === document.body || el.contains(active))) {
      target.focus({ preventScroll: true });
    }
  },
};

export function installDialog(app) {
  app.directive('dialog', dialogDirective);
}
