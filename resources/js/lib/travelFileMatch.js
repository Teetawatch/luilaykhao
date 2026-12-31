/**
 * จับคู่ไฟล์ตั๋ว/กรมธรรม์กับผู้เดินทางจากชื่อไฟล์ — เอเจนซีส่งมาเป็น
 * "JAIDEE_SOMCHAI MR.pdf" หรือ "217-1234567890.pdf" แอดมินไม่ต้องเลือกเองทีละคน
 *
 * คืน id เฉพาะเมื่อตรงกับคนเดียว ชื่อซ้ำหรือไม่แน่ใจ = null ให้แอดมินเลือก
 * ส่งตั๋วผิดคนแย่กว่าต้องเลือกเอง
 */
const words = (text) => String(text || '').toUpperCase().split(/[^A-Z\u0E00-\u0E7F]+/).filter(Boolean);
const digits = (text) => String(text || '').replace(/\D+/g, '');

const TITLES = new Set(['MR', 'MRS', 'MS', 'MISS', 'MSTR', 'นาย', 'นาง', 'นางสาว']);

const nameMatches = (fileWords, name) => {
  const parts = words(name).filter((part) => !TITLES.has(part));
  if (!parts.length) return false;
  // ตั๋วบางใบเขียนชื่อสกุลติดกัน (JAIDEESOMCHAI)
  const joined = fileWords.join('');
  return parts.every((part) => fileWords.includes(part) || (part.length >= 4 && joined.includes(part)));
};

export function matchTraveller(fileName, people) {
  const stem = String(fileName || '').replace(/\.[^.]+$/, '');
  const fileWords = words(stem);
  const fileDigits = digits(stem);

  const byTicket = people.filter((p) => {
    const no = digits(p.ticket_no);
    return no.length >= 8 && fileDigits.includes(no);
  });
  if (byTicket.length === 1) return byTicket[0].id;

  const byName = people.filter((p) => nameMatches(fileWords, p.name_en) || nameMatches(fileWords, p.name));
  return byName.length === 1 ? byName[0].id : null;
}
