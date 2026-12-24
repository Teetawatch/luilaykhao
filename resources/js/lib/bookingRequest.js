/**
 * ส่งคำขอจอง "ใบเดียว" ไม่ว่าจะกดกี่ครั้ง แม้เน็ตหลุดก่อนรู้ผล
 *
 * - ข้อมูลเดิม → ส่งรหัสเดิม เซิร์ฟเวอร์คืนใบเดิมถ้าครั้งแรกทำสำเร็จไปแล้ว
 * - แก้ข้อมูลแล้ว (หรือรีเฟรชหน้า) → ถามก่อนว่าใบแรกเกิดหรือยัง: เกิดแล้วโยน
 *   AlreadyBookedError ให้หน้าเว็บบอกลูกค้า, ยังไม่เกิดจึงส่งเป็นคำขอใหม่
 *
 * คู่แฝดฝั่งแอป: `_createBookingOnce` ใน booking_flow_screen.dart
 */
import { apiStatus } from './apiError.js';
import { newRequestId } from './requestId.js';

const STORAGE_KEY = 'llk_pending_booking';

export class AlreadyBookedError extends Error {
  constructor(ref) {
    super('already booked');
    this.name = 'AlreadyBookedError';
    this.bookingRef = ref;
  }
}

/** ใบจองอาจเกิดแล้วแต่คำตอบมาไม่ถึง: เน็ตหลุด เซิร์ฟเวอร์ล้มกลางทาง หรือยังทำไม่เสร็จ (409) */
function outcomeUnknown(error) {
  const status = apiStatus(error);
  return status === 0 || status >= 500 || status === 409;
}

/**
 * @param post  (body) => Promise — ส่งคำขอจอง
 * @param ask   (requestId) => Promise<{booking_ref}|null> — คำขอนี้ได้ใบจองแล้วหรือยัง
 */
export function createBookingSender({ post, ask, storage = sessionStore(), newId = newRequestId }) {
  /** คำขอที่ยังไม่รู้ผล — data = null เมื่อมาจากก่อนรีเฟรชหน้า */
  let pending = null;

  function remember(id, data) {
    pending = { id, data };
    // เก็บแค่รหัสสุ่ม ข้อมูลผู้เดินทางไม่ลงเครื่อง
    storage.set(id);
  }

  function forget() {
    pending = null;
    storage.remove();
  }

  return async function send(payload) {
    const data = JSON.stringify(payload);
    const stored = storage.get();
    const earlier = pending ?? (stored ? { id: stored, data: null } : null);
    let id = null;

    if (earlier?.data === data) {
      id = earlier.id;
    } else if (earlier) {
      try {
        const booking = await ask(earlier.id);
        forget();
        if (booking) throw new AlreadyBookedError(booking.booking_ref);
      } catch (e) {
        // เซิร์ฟเวอร์ที่ยังไม่มีทางให้ถาม — ส่งรหัสเดิมซ้ำอย่างน้อยก็ไม่ได้สองใบ
        if (apiStatus(e) !== 404) throw e;
        id = earlier.id;
      }
    }

    id ??= newId();
    remember(id, data);
    try {
      const res = await post({ ...payload, client_request_id: id });
      forget();
      return res;
    } catch (e) {
      if (!outcomeUnknown(e)) forget();
      throw e;
    }
  };
}

function sessionStore() {
  // โหมดส่วนตัวบางเบราว์เซอร์ห้ามเขียน — ใช้รหัสในหน่วยความจำต่อไป
  const attempt = (fn) => {
    try {
      return fn();
    } catch {
      return null;
    }
  };
  return {
    get: () => attempt(() => sessionStorage.getItem(STORAGE_KEY)),
    set: (id) => attempt(() => sessionStorage.setItem(STORAGE_KEY, id)),
    remove: () => attempt(() => sessionStorage.removeItem(STORAGE_KEY)),
  };
}
