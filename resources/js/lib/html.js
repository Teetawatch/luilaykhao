/**
 * กัน HTML injection เวลาต้องประกอบ HTML เป็นสตริงเอง (Swal html, v-html, หน้าพิมพ์)
 * — ที่เดียวทั้งเว็บ เดิมเขียนซ้ำ 4 ไฟล์ บางชุดเปลี่ยน 0 เป็นค่าว่าง
 * null/undefined = ค่าว่าง ค่าอื่นแปลงเป็นสตริงก่อน (ตัวเลข 0 ยังเป็น "0")
 */
const ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

export function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (c) => ENTITIES[c]);
}
