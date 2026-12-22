/**
 * เปิดแท็บว่างไว้ก่อนตอนยังอยู่ในจังหวะคลิก (Safari/Chrome บล็อก window.open ที่เกิดหลัง await)
 * แล้วค่อยใส่ URL ทีหลัง — ตัดสายกลับมาหน้าเรา (opener) ทิ้งทันที
 *
 * window.open(..., 'noopener') ใช้ไม่ได้กับแบบนี้ เพราะคืน null จนเราใส่ URL/เขียนหน้าให้แท็บไม่ได้
 * จึงตั้ง tab.opener = null เอง: หน้าที่เปิดในแท็บนั้น (PDF, หนังสือรับรอง, หน้าพิมพ์)
 * แตะ window.opener ของเราไม่ได้ แต่เรายังถือ tab ไว้สั่ง location/document ได้ตามปกติ
 */
export function openPendingTab(features) {
  const tab = features ? window.open('', '_blank', features) : window.open('', '_blank');
  if (tab) {
    try { tab.opener = null; } catch { /* บางเบราว์เซอร์ห้ามตั้ง — ไม่เป็นไร */ }
  }
  return tab;
}
