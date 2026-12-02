/**
 * pdf.js รุ่น legacy (มี polyfill — รุ่นปกติต้องใช้ Safari 17.4+/Chrome 119+) และให้ Vite
 * รวม worker เป็นไฟล์ .js เอง: ถ้าชี้ workerSrc ไปที่ไฟล์ .mjs nginx ค่าเริ่มต้นส่ง
 * MIME เป็น octet-stream เบราว์เซอร์ไม่ยอมรัน แล้วเปิด PDF ไม่ได้สักไฟล์
 *
 * import แบบ lazy เสมอ — ก้อนนี้ใหญ่ โหลดเฉพาะตอนมีคนเลือก PDF จริง ๆ
 */
export async function loadPdfjs() {
  const [pdfjs, { default: PdfWorker }] = await Promise.all([
    import('pdfjs-dist/legacy/build/pdf.min.mjs'),
    import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker'),
  ]);
  pdfjs.GlobalWorkerOptions.workerPort ??= new PdfWorker();
  return pdfjs;
}
