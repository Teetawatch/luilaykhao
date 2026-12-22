/**
 * ที่เก็บฟอร์มจองที่กรอกค้างไว้ (แยกออกมาจาก BookingPage.vue)
 *
 * มีสองชั้น:
 * - ฟอร์มของแท็บนี้ (sessionStorage) — กลับมาจากหน้าเลือกที่นั่ง/ล็อกอินแล้วข้อมูลยังอยู่ครบ
 *   ตายเมื่อปิดแท็บ
 * - ร่างข้ามการปิดแท็บ (localStorage) อยู่ได้ DRAFT_TTL_MS (7 วัน) ให้คนที่ปิดไปหาข้อมูลเพื่อน
 *   กลับมากรอกต่อได้ — แต่ "ไม่เก็บเลขบัตรประชาชนและเลขพาสปอร์ต" เพราะ localStorage
 *   อยู่ยาวข้ามเซสชันบนเครื่องที่อาจใช้ร่วมกัน
 *
 * ไม่รู้จัก Vue — ตัวหน้ารวบรวม/คืนค่าฟอร์มเอง (applyFormData) ที่นี่เก็บกับอ่านเท่านั้น
 * เทสต์: tests/Web/booking-draft.test.mjs
 */

export const DRAFT_TTL_MS = 7 * 24 * 60 * 60 * 1000;

const hasText = (value) => String(value || '').trim().length > 0;

function safeStorage(kind) {
  try {
    return typeof window !== 'undefined' ? window[kind] : null;
  } catch {
    return null;
  }
}

/** คีย์ต่อรอบ (และต่อภูมิภาคที่เลือกมาจากหน้าทริป) */
export function bookingDraftKeys(scheduleId, region = '') {
  const suffix = `${scheduleId}${region ? `_${region}` : ''}`;
  return { session: `booking_form_${suffix}`, draft: `booking_draft_${suffix}` };
}

/** ตัดเลขบัตรประชาชน/เลขพาสปอร์ตออกก่อนลง localStorage */
export function stripSensitive(data) {
  return {
    ...data,
    passengers: (data?.passengers || []).map(({ id_card, passport_no, ...rest }) => rest),
  };
}

/** ร่างที่ยังไม่ได้พิมพ์อะไรเลยไม่ต้องเสนอให้กรอกต่อ */
export function draftHasContent(data) {
  return hasText(data?.giftRecipient)
    || (data?.passengers || []).some((p) => hasText(p?.name) || hasText(p?.nickname) || hasText(p?.phone));
}

export function createBookingDraftStore(keys, {
  session = safeStorage('sessionStorage'),
  local = safeStorage('localStorage'),
  now = () => Date.now(),
} = {}) {
  return {
    /** เก็บทั้งสองชั้นพร้อมกัน — เรียกทุกครั้งที่ฟอร์มเปลี่ยน */
    save(data) {
      try { session?.setItem(keys.session, JSON.stringify(data)); } catch { /* พื้นที่เต็ม */ }
      try { local?.setItem(keys.draft, JSON.stringify({ savedAt: now(), data: stripSensitive(data) })); } catch { /* พื้นที่เต็ม */ }
    },

    /** ฟอร์มของแท็บนี้ (มีเลขบัตรครบ) — null = ไม่มี */
    readSession() {
      try {
        const raw = session?.getItem(keys.session);
        return raw ? JSON.parse(raw) : null;
      } catch {
        return null;
      }
    },

    /** ร่างข้ามแท็บที่ยังไม่หมดอายุและมีเนื้อหา — หมดอายุแล้วลบทิ้ง */
    readDraft() {
      try {
        const raw = local?.getItem(keys.draft);
        if (!raw) return null;
        const draft = JSON.parse(raw);
        if (!draft?.savedAt || now() - draft.savedAt > DRAFT_TTL_MS) {
          local.removeItem(keys.draft);
          return null;
        }
        return draftHasContent(draft.data) ? draft : null;
      } catch {
        return null;
      }
    },

    discardDraft() {
      try { local?.removeItem(keys.draft); } catch { /* ไม่มีอะไรต้องทำ */ }
    },

    /** จองเสร็จ/เริ่มใหม่: ล้างฟอร์มแท็บนี้ และร่าง (เว้นแต่ keepDraft) */
    clear({ keepDraft = false } = {}) {
      try { session?.removeItem(keys.session); } catch { /* ไม่มีอะไรต้องทำ */ }
      if (!keepDraft) this.discardDraft();
    },
  };
}
