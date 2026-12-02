/**
 * ย่อไฟล์เอกสารในเครื่องลูกค้าก่อนอัปโหลด (บัตรประชาชน พาสปอร์ต ใบรับรองแพทย์ ...)
 *
 * PDF บัตรประชาชนที่ลูกค้าส่งมาเกือบ 10 MB คือรูปสแกนความละเอียดเต็มที่ห่อไว้ใน PDF
 * เนื้อหาจริงคือรูปใบเดียว วาดออกมาเป็น JPEG ด้านยาว ~2200px ยังอ่านเลขบัตรได้ชัด
 * และเหลือแค่หลักร้อย KB — ลูกค้าเน็ตมือถืออัปโหลดเสร็จเร็ว ทีมงานเปิดดูไว
 *
 *   - PDF หน้าเดียว → JPEG (ไฟล์บัตรที่ส่งให้สคริปต์ form-fill ก็เป็นรูปด้วย)
 *   - PDF หลายหน้า → PDF ใหม่ที่ทุกหน้าเป็น JPEG ลำดับหน้าเดิม
 *   - รูปใหญ่ → JPEG ด้านยาวไม่เกิน 2000px
 *
 * ทำไม่ได้ (PDF ติดรหัส, เบราว์เซอร์อ่าน HEIC ไม่ออก, หน่วยความจำไม่พอ) หรือย่อแล้ว
 * ไม่เล็กลง = คืนไฟล์เดิม ไม่เคยทำให้ลูกค้าแนบไม่ได้ เซิร์ฟเวอร์ยังรับได้ถึง 10 MB
 */
import { loadPdfjs } from './pdfjs';

/** ไฟล์ต้นฉบับใหญ่สุดที่ยอมลองย่อ — ใหญ่กว่านี้เสี่ยงเบราว์เซอร์มือถือหน่วยความจำหมด */
export const MAX_SOURCE_MB = 40;

const IMAGE_MIN_BYTES = 1024 * 1024;
const PDF_MIN_BYTES = 1.5 * 1024 * 1024;
const IMAGE_MAX_EDGE = 2000;
// หน้า PDF มักเป็น A4 ที่บัตรอยู่แค่มุมเดียว — ให้ละเอียดกว่ารูปถ่ายหน่อย
const PDF_PAGE_EDGE = 2200;
// หน้าเล็กมาก (เช่นสแกนขนาดบัตรพอดี) ไม่ขยายเกิน 300 dpi
const PDF_MAX_SCALE = 300 / 72;
const PDF_MAX_PAGES = 10;
const JPEG_QUALITY = 0.82;

export function isPdfFile(file) {
  return file?.type === 'application/pdf' || /\.pdf$/i.test(file?.name || '');
}

/** @returns {Promise<File>} ไฟล์ที่ย่อแล้ว หรือไฟล์เดิมถ้าไม่ต้อง/ย่อไม่ได้ */
export async function shrinkDocument(file) {
  if (!file) return file;
  try {
    let smaller = null;
    if (isPdfFile(file) && file.size > PDF_MIN_BYTES) smaller = await shrinkPdf(file);
    else if (file.type.startsWith('image/') && file.size > IMAGE_MIN_BYTES) smaller = await shrinkImage(file);
    if (smaller && smaller.size < file.size) return smaller;
  } catch {
    // ย่อไม่ได้ก็ส่งไฟล์เดิม
  }
  return file;
}

function renamed(name, ext) {
  const base = (name || 'document').replace(/\.[^.]+$/, '') || 'document';
  return `${base}.${ext}`;
}

function canvasToJpeg(canvas) {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('toBlob'))), 'image/jpeg', JPEG_QUALITY);
  });
}

function whiteCanvas(width, height) {
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  // PNG/หน้า PDF ที่โปร่งใสจะกลายเป็นดำใน JPEG ถ้าไม่ปูขาวก่อน
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, width, height);
  return { canvas, ctx };
}

// คืนหน่วยความจำทันที — Safari บน iPhone จำกัดรวมทุก canvas ไว้ไม่กี่ร้อย MB
function release(canvas) {
  canvas.width = 0;
  canvas.height = 0;
}

async function decodeImage(file) {
  if (typeof createImageBitmap === 'function') {
    try {
      // หมุนตาม EXIF ให้ตรงกับที่ลูกค้าเห็นในอัลบั้ม
      return await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
      // บางเบราว์เซอร์ไม่รับตัวเลือก — ลองด้วย <img> ต่อ
    }
  }
  const url = URL.createObjectURL(file);
  try {
    const img = new Image();
    img.src = url;
    await img.decode();
    return img;
  } finally {
    URL.revokeObjectURL(url);
  }
}

async function shrinkImage(file) {
  const source = await decodeImage(file);
  const width = source.width || source.naturalWidth;
  const height = source.height || source.naturalHeight;
  if (!width || !height) return null;

  const scale = Math.min(1, IMAGE_MAX_EDGE / Math.max(width, height));
  const { canvas, ctx } = whiteCanvas(Math.round(width * scale), Math.round(height * scale));
  ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
  source.close?.();
  const blob = await canvasToJpeg(canvas);
  release(canvas);
  return new File([blob], renamed(file.name, 'jpg'), { type: 'image/jpeg', lastModified: Date.now() });
}

async function shrinkPdf(file) {
  const pdfjs = await loadPdfjs();
  const doc = await pdfjs.getDocument({ data: await file.arrayBuffer() }).promise;
  try {
    // เอกสารยาวกว่านี้ไม่ใช่รูปบัตร ตัดหน้าทิ้งไม่ได้ — ส่งไฟล์เดิม
    if (doc.numPages < 1 || doc.numPages > PDF_MAX_PAGES) return null;

    const pages = [];
    for (let i = 1; i <= doc.numPages; i++) {
      const page = await doc.getPage(i);
      const base = page.getViewport({ scale: 1 });
      const scale = Math.min(PDF_MAX_SCALE, PDF_PAGE_EDGE / Math.max(base.width, base.height));
      const viewport = page.getViewport({ scale });
      const { canvas, ctx } = whiteCanvas(Math.round(viewport.width), Math.round(viewport.height));
      await page.render({ canvasContext: ctx, viewport }).promise;
      pages.push({
        blob: await canvasToJpeg(canvas),
        widthPx: canvas.width,
        heightPx: canvas.height,
        widthPt: base.width,
        heightPt: base.height,
      });
      release(canvas);
      page.cleanup();
    }

    if (pages.length === 1) {
      return new File([pages[0].blob], renamed(file.name, 'jpg'), { type: 'image/jpeg', lastModified: Date.now() });
    }
    const pdf = await jpegPagesToPdf(pages);
    return new File([pdf], renamed(file.name, 'pdf'), { type: 'application/pdf', lastModified: Date.now() });
  } finally {
    doc.destroy();
  }
}

/**
 * ประกอบ PDF จาก JPEG ทีละหน้า — PDF ที่มีแต่รูป JPEG เขียนเองได้ไม่กี่บรรทัด
 * (รูปฝังแบบ DCTDecode ตรง ๆ ไม่ต้องเข้ารหัสใหม่) ไม่ต้องเพิ่มไลบรารีสร้าง PDF
 *
 * @param {{blob: Blob, widthPx: number, heightPx: number, widthPt: number, heightPt: number}[]} pages
 */
export async function jpegPagesToPdf(pages) {
  const encoder = new TextEncoder();
  const chunks = [];
  const offsets = [];
  let offset = 0;
  const push = (part) => {
    const bytes = typeof part === 'string' ? encoder.encode(part) : part;
    chunks.push(bytes);
    offset += bytes.length;
  };
  const begin = (num) => {
    offsets[num] = offset;
    push(`${num} 0 obj\n`);
  };
  const pt = (n) => Number(n.toFixed(2));

  // บรรทัดที่สองมีไบต์เกิน 127 ตามธรรมเนียม ให้โปรแกรมรู้ว่าเป็นไฟล์ไบนารี
  push(new Uint8Array([...encoder.encode('%PDF-1.4\n%'), 0xe2, 0xe3, 0xcf, 0xd3, 0x0a]));

  // วัตถุ 1 = catalog, 2 = pages, แต่ละหน้าใช้ 3 ตัว: page, image, content
  begin(1);
  push('<< /Type /Catalog /Pages 2 0 R >>\nendobj\n');
  const kids = pages.map((_, k) => `${3 + k * 3} 0 R`).join(' ');
  begin(2);
  push(`<< /Type /Pages /Kids [${kids}] /Count ${pages.length} >>\nendobj\n`);

  for (let k = 0; k < pages.length; k++) {
    const page = pages[k];
    const [pageNum, imageNum, contentNum] = [3 + k * 3, 4 + k * 3, 5 + k * 3];
    const w = pt(page.widthPt);
    const h = pt(page.heightPt);

    begin(pageNum);
    push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${w} ${h}] `
      + `/Resources << /XObject << /Im0 ${imageNum} 0 R >> >> /Contents ${contentNum} 0 R >>\nendobj\n`);

    const jpeg = new Uint8Array(await page.blob.arrayBuffer());
    begin(imageNum);
    push(`<< /Type /XObject /Subtype /Image /Width ${page.widthPx} /Height ${page.heightPx} `
      + `/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>\nstream\n`);
    push(jpeg);
    push('\nendstream\nendobj\n');

    const content = `q ${w} 0 0 ${h} 0 0 cm /Im0 Do Q`;
    begin(contentNum);
    push(`<< /Length ${content.length} >>\nstream\n${content}\nendstream\nendobj\n`);
  }

  const size = 3 + pages.length * 3;
  const xref = offset;
  push(`xref\n0 ${size}\n0000000000 65535 f \n`);
  for (let i = 1; i < size; i++) push(`${String(offsets[i]).padStart(10, '0')} 00000 n \n`);
  push(`trailer\n<< /Size ${size} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`);

  return new Blob(chunks, { type: 'application/pdf' });
}
