/**
 * งานที่ยิง API ซ้ำทุก N วินาที (แชท, ตัวเลขแจ้งเตือน, แผนที่รถ) ไม่ต้องทำตอนแท็บถูกซ่อน
 * — เปลืองแบตมือถือ เปลืองโควต้าเน็ต และกินแรงเซิร์ฟเวอร์ทั้งที่ไม่มีใครดู
 * กลับมาที่แท็บแล้วรอบถัดไปก็ดึงของใหม่เอง
 *
 * ห้ามใช้กับเรื่องที่ต้องดังแม้แท็บอยู่เบื้องหลัง เช่น SOS ของแอดมิน
 */
export function pageHidden() {
  return typeof document !== 'undefined' && document.hidden === true;
}

/** ห่อ callback ของ setInterval ให้ข้ามรอบที่แท็บถูกซ่อน */
export function whenVisible(fn) {
  return (...args) => (pageHidden() ? undefined : fn(...args));
}
