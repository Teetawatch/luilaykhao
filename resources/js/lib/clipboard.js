/**
 * คัดลอกข้อความ — คืน true/false ตามที่คัดลอกได้จริง
 *
 * navigator.clipboard ใช้ไม่ได้ในเบราว์เซอร์ในแอป (LINE/Facebook) บางรุ่นและบนหน้า http
 * เดิมหน้าจ่ายเงินเรียกตรง ๆ ไม่มี catch แล้วขึ้น "คัดลอกแล้ว" ทันที ลูกค้าวางในแอปธนาคารแล้วไม่มีอะไร
 * ตอนนี้: ลอง clipboard API ก่อน ไม่ได้ก็ใช้ textarea + execCommand('copy')
 */
export async function copyText(text) {
  const value = String(text ?? '');
  if (!value) return false;
  try {
    if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText && window.isSecureContext !== false) {
      await navigator.clipboard.writeText(value);
      return true;
    }
  } catch {
    // ตกไปใช้วิธีเก่าข้างล่าง
  }
  if (typeof document === 'undefined') return false;
  const area = document.createElement('textarea');
  area.value = value;
  area.setAttribute('readonly', '');
  area.style.position = 'fixed';
  area.style.top = '-1000px';
  area.style.opacity = '0';
  document.body.appendChild(area);
  area.select();
  area.setSelectionRange(0, value.length);
  let ok = false;
  try {
    ok = document.execCommand('copy');
  } catch {
    ok = false;
  }
  area.remove();
  return ok;
}
