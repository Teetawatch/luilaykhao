/**
 * ข้อความของน้องนำทาง → HTML แบบปลอดภัย
 *
 * โมเดลได้รับอนุญาตแค่ **ตัวหนา** และบรรทัดที่ขึ้นต้นด้วย "- " — เรา escape ทุกอย่าง
 * ก่อน แล้วค่อยเปลี่ยนสองอย่างนี้เป็นแท็ก จึงไม่มีทางที่ข้อความจะฝัง HTML/สคริปต์ได้
 */
function escapeHtml(text) {
  return text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function inline(text) {
  return escapeHtml(text).replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
}

export function renderBuddyText(text, withCaret = false) {
  const lines = String(text || '').split('\n');
  const out = [];
  let list = [];

  const flushList = () => {
    if (list.length) {
      out.push(`<ul>${list.map((item) => `<li>${item}</li>`).join('')}</ul>`);
      list = [];
    }
  };

  for (const raw of lines) {
    const line = raw.trimEnd();
    const bullet = line.match(/^\s*(?:[-•*]|\d+[.)])\s+(.*)$/);
    if (bullet) {
      list.push(inline(bullet[1]));
      continue;
    }
    flushList();
    if (line.trim() === '') continue;
    out.push(`<p>${inline(line)}</p>`);
  }
  flushList();

  let html = out.join('');
  if (withCaret) {
    const caret = '<span class="buddy-caret"></span>';
    html = html.replace(/(<\/(?:p|li)>)(<\/ul>)?$/, `${caret}$1$2`) || caret;
  }
  return html;
}
