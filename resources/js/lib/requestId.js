/**
 * รหัสประจำ "คำขอเดียวกัน" — ข้อมูลเดิมได้รหัสเดิม ข้อมูลเปลี่ยน = คำขอใหม่
 *
 * ใช้กับ POST ที่ห้ามเกิดซ้ำ (สร้างใบจอง): เน็ตหลุดหลังเซิร์ฟเวอร์ทำเสร็จแล้ว ผู้ใช้
 * กดใหม่ เซิร์ฟเวอร์เห็นรหัสเดิมจึงคืนของเดิมแทนการสร้างใบที่สอง
 */
export function createRequestIds(random = newRequestId) {
  let fingerprint = null;
  let id = null;

  return {
    idFor(payload) {
      const next = JSON.stringify(payload);
      if (id === null || next !== fingerprint) {
        fingerprint = next;
        id = random();
      }
      return id;
    },
    /** สำเร็จแล้ว — จองซ้ำด้วยข้อมูลเดิมหลังจากนี้คือการจองใหม่จริง ๆ */
    clear() {
      fingerprint = null;
      id = null;
    },
  };
}

/** รหัสสุ่มที่ไม่ซ้ำกับใคร — ใช้ตรง ๆ เมื่อหนึ่งฟอร์มที่เปิด = หนึ่งรหัส */
export function newRequestId() {
  // crypto.randomUUID มีเฉพาะ https — getRandomValues ใช้ได้ทุกหน้า
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}
