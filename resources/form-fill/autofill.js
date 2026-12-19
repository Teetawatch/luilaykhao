// กรอกแบบฟอร์มลงทะเบียนอัตโนมัติจาก data.json ที่ดาวน์โหลดจากหลังบ้าน
// (ตารางที่นั่งว่าง → เอกสาร → ข้อมูลกรอกฟอร์ม) วิธีใช้อยู่ใน README.txt
//
// ใช้ได้ทุกเว็บ ไม่ใช่แค่ Google Form: เปิดหน้าลงทะเบียนในหน้าต่าง Chrome ของสคริปต์
// แล้วพิมพ์เลขคน — สคริปต์กรอกลงหน้าที่เปิดอยู่ตรงนั้นเลย ไม่เปิดหน้าใหม่
//
// หา data.json แบบนี้ (โฟลเดอร์ที่รัน / โฟลเดอร์ของ exe / โฟลเดอร์ของสคริปต์):
//   - มี data.json อยู่ตรงนั้น  → ใช้ไฟล์นั้น (ชั้นบนสุดของ ZIP = ทั้งรอบ, ในโฟลเดอร์คน = คนเดียว)
//   - ไม่มี                     → รวม data.json จากทุกโฟลเดอร์ย่อย (ให้คนช่วยหลายคนในครั้งเดียว)

// เริ่มกรอกฟอร์ม.bat ติดตั้ง playwright-core ให้เอง · เครื่องที่ติดตั้ง playwright ตัวเต็มไว้แล้วก็ใช้ได้
const { chromium } = (() => {
  try {
    return require('playwright-core');
  } catch {
    return require('playwright');
  }
})();
const { spawn, spawnSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

// ====== ตั้งค่า ======
// พยายามอัปโหลดรูปบัตร/แบบฟอร์มอุทยานให้เอง (Google Form ต้องล็อกอิน Google ใน Chrome ก่อน)
// ถ้าอัปโหลดไม่ได้ สคริปต์จะบอกให้ลากวางเองในหน้านั้น
const AUTO_UPLOAD = true;
const DEBUG_PORT = 9222;
// 127.0.0.1 ไม่ใช่ localhost — บางเครื่องแปล localhost เป็น IPv6 (::1) แต่ Chrome ฟังแค่ IPv4
const CHROME_URL = `http://127.0.0.1:${DEBUG_PORT}`;
// โปรไฟล์ Chrome แยกของสคริปต์ ล็อกอินครั้งเดียวแล้วจำไว้ — Chrome ไม่ยอมเปิดพอร์ต
// 9222 กับโปรไฟล์หลักของเครื่อง · ที่เดียวกับคำสั่งเปิด Chrome เองใน README รุ่นก่อน
// เครื่องที่บริษัทล็อกไว้สร้างโฟลเดอร์ที่ C:\ ไม่ได้ → ใช้โฟลเดอร์ของผู้ใช้แทน (เครื่องที่เคยใช้
// C:\chrome-autofill อยู่แล้วใช้ที่เดิมต่อ ล็อกอินไม่หาย)
function profileDir() {
  if (process.env.AUTOFILL_PROFILE_DIR) return process.env.AUTOFILL_PROFILE_DIR;
  if (process.platform !== 'win32') return path.join(os.homedir(), '.chrome-autofill');
  const classic = 'C:\\chrome-autofill';
  try {
    fs.mkdirSync(classic, { recursive: true });
    fs.accessSync(classic, fs.constants.W_OK);
    return classic;
  } catch {
    return path.join(process.env.LOCALAPPDATA || os.homedir(), 'luilaykhao-autofill', 'chrome-profile');
  }
}
const PROFILE_DIR = profileDir();
const LAST_FORM_FILE = path.join(PROFILE_DIR, 'last-form-url.txt');

// คำในหัวข้อคำถาม — ลองทีละคำตามลำดับ เจอคำไหนก่อนใช้คำนั้น (คำเจาะจงไว้หน้า คำกว้างไว้ท้าย)
const UPLOAD_KEYWORDS = {
  idCard: ['บัตรประชาชน', 'บัตรประจำตัว', 'บัตรประจําตัว', 'สำเนาบัตร', 'สําเนาบัตร', 'id card'],
  permit: ['แบบฟอร์มอุทยาน', 'แบบคำขอ', 'แบบคําขอ', 'แบบฟอร์ม', 'คำขอ', 'คําขอ', 'อุทยาน'],
};
const PHONE_KEYWORDS = ['เบอร์โทร', 'เบอร์มือถือ', 'โทรศัพท์', 'มือถือ', 'เบอร์ติดต่อ', 'หมายเลขโทร', 'เบอร์', 'phone', 'mobile', 'telephone'];
const BIRTH_KEYWORDS = [
  'วันเกิด', 'วันเดือนปีเกิด', 'วัน เดือน ปี เกิด', 'วัน/เดือน/ปีเกิด', 'วัน/เดือน/ปี เกิด', 'ว/ด/ป เกิด',
  'ว/ด/ปเกิด', 'ปีเกิด', 'เกิด', 'date of birth', 'birth date', 'birthday', 'birth', 'dob',
];
const BIRTH_EXCLUDE = ['สถานที่', 'จังหวัด', 'place'];

const TH_MONTHS = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
const TH_MON = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const EN_MONTHS = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

// คำเดียวกันที่ตัวเลือกบนเว็บอาจเขียนต่างกัน
const ALIASES = [
  ['นาย', 'mr', 'mister'],
  ['นาง', 'mrs'],
  ['นางสาว', 'น.ส.', 'นส', 'miss', 'ms'],
  ['เด็กชาย', 'ด.ช.', 'ดช', 'master'],
  ['เด็กหญิง', 'ด.ญ.', 'ดญ'],
  ['ชาย', 'ผู้ชาย', 'male', 'm'],
  ['หญิง', 'ผู้หญิง', 'female', 'f'],
  ['ไทย', 'thai', 'thailand', 'สัญชาติไทย'],
];

// ====== อ่าน data.json ======

function readJson(file) {
  // Notepad บางรุ่นเซฟเป็น UTF-8 มี BOM ซึ่ง JSON.parse ไม่รับ
  const text = fs.readFileSync(file, 'utf8').replace(/^\uFEFF/, '');
  const rows = JSON.parse(text);
  if (!Array.isArray(rows)) throw new Error(`${file} ไม่ใช่รายชื่อ (ต้องขึ้นต้นด้วย [ )`);
  return rows;
}

function candidateDirs() {
  const dirs = [process.cwd(), path.dirname(process.execPath), __dirname];
  return [...new Set(dirs.map((d) => path.resolve(d)))].filter((d) => {
    try {
      return fs.statSync(d).isDirectory();
    } catch {
      return false;
    }
  });
}

/** @returns {{ source: string, people: Array<object & { _dir: string }> } | null} */
function loadPeople() {
  for (const dir of candidateDirs()) {
    const own = path.join(dir, 'data.json');
    if (fs.existsSync(own)) {
      return { source: own, people: readJson(own).map((p) => ({ ...p, _dir: dir })) };
    }
  }

  // ไม่มี data.json ตรงนี้ — รวมจากโฟลเดอร์ย่อยชั้นเดียว เรียงตามชื่อโฟลเดอร์ (01-, 02-, ...)
  for (const dir of candidateDirs()) {
    let entries;
    try {
      entries = fs.readdirSync(dir, { withFileTypes: true });
    } catch {
      continue;
    }
    const subs = entries
      .filter((e) => e.isDirectory() && fs.existsSync(path.join(dir, e.name, 'data.json')))
      .map((e) => e.name)
      .sort((a, b) => a.localeCompare(b, 'th', { numeric: true }));
    if (subs.length === 0) continue;

    const people = subs.flatMap((name) => {
      const sub = path.join(dir, name);
      return readJson(path.join(sub, 'data.json')).map((p) => ({ ...p, _dir: sub }));
    });
    return { source: `${subs.length} โฟลเดอร์ใน ${dir}`, people };
  }

  return null;
}

// ====== อ่านหน้าเว็บ ======

/**
 * รันในหน้าเว็บ (ห้ามอ้างตัวแปรข้างนอกฟังก์ชันนี้) — หาทุกข้อที่ตอบได้ในหน้า แล้วติดป้าย
 * data-llk-* ให้ฝั่งสคริปต์ชี้ช่องได้ถูกตัว คืน [{ id, title, kind, upload, done, options }]
 *
 *   Google Form  กล่องคำถามละกล่อง หัวข้อจาก role=heading (แบบเดิมที่ใช้มาแล้ว)
 *   เว็บอื่น      ทีละช่อง (radio/checkbox ชื่อเดียวกันรวมเป็นข้อเดียว) หัวข้อหาตามลำดับ:
 *                aria-labelledby / aria-label → <label> → <legend> → ข้อความในกรอบของช่อง
 *                → ข้อความก่อนหน้าช่อง (ฟอร์มแบบตาราง) → placeholder → name
 */
function scanForm() {
  const Q = 'data-llk-q';
  const C = 'data-llk-c';
  const O = 'data-llk-o';
  const DONE = 'data-llk-done';
  for (const a of [Q, C, O]) document.querySelectorAll(`[${a}]`).forEach((el) => el.removeAttribute(a));

  const clean = (s) => String(s || '').replace(/[*＊]/g, '').replace(/\s+/g, ' ').trim();
  const out = [];
  let seq = 0;

  if (/docs\.google\.com\/forms\//.test(location.href)) {
    for (const item of document.querySelectorAll('div[role="listitem"]')) {
      const heading = item.querySelector('[role="heading"]');
      if (!heading) continue;
      const answerable = !!item.querySelector(
        'input:not([type="hidden"]), textarea, [role="radio"], [role="checkbox"], [role="listbox"]'
      );
      const upload = !answerable && /เพิ่มไฟล์|add file|อัปโหลด|upload/i.test(item.innerText);
      if (!answerable && !upload) continue;
      const label = (e) => clean(e.getAttribute('aria-label') || e.getAttribute('data-value') || e.innerText);
      // ช่องติ๊ก "บันทึก xxx@gmail.com เป็นอีเมลที่จะรวมไว้กับคำตอบ" ของ Google เอง ไม่ใช่คำถามของฟอร์ม
      // (ติ๊กให้แยกใน tickEmailConsent) — ไม่งั้นข้อ "อีเมล" ของลูกทริปจะไปลงที่ช่องนี้
      const boxes = item.querySelectorAll('[role="checkbox"]');
      const typed = item.querySelector('input:not([type="hidden"]):not([type="checkbox"]), textarea, [role="radio"], [role="listbox"]');
      if (!typed && boxes.length === 1 && /(บันทึก|record)\s+\S+@\S+/i.test(item.innerText)) continue;
      const id = String(seq++);
      item.setAttribute(Q, id);
      // ตัวเลือกของข้อ (วงกลม/ติ๊ก หรือรายการใน dropdown) — ใช้หาข้อคำนำหน้า/เพศที่หัวข้อไม่ได้เขียนตรง ๆ
      let options = [...item.querySelectorAll('[role="radio"], [role="checkbox"]')].map(label);
      // dropdown: ตัวแรก "เลือก" (data-value ว่าง) ไม่ใช่ตัวเลือก
      if (!options.length) options = [...item.querySelectorAll('[role="option"]:not([data-value=""])')].map(label).filter(Boolean);
      out.push({ id, title: clean(heading.innerText), kind: 'gform', upload, done: item.hasAttribute(DONE), options: options.slice(0, 80) });
    }
    return out;
  }

  // ปุ่ม dropdown ของ Bootstrap / MUI (ปุ่ม + รายการ ไม่มีป้าย role) นับเป็นช่องเลือกด้วย
  const DROP = '.dropdown-toggle, [data-toggle="dropdown"], [data-bs-toggle="dropdown"], [role="button"][aria-haspopup="listbox"], button[aria-haspopup="listbox"]';
  const SEL = `input, textarea, select, [role="radio"], [role="checkbox"], [role="combobox"], [role="listbox"], ${DROP}`;
  const SKIP_TYPES = new Set(['hidden', 'submit', 'button', 'image', 'reset', 'password', 'search', 'color', 'range']);
  const SKIP_TEXT = 'select, option, textarea, script, style, noscript, button';
  const typeOf = (el) => (el.tagName === 'INPUT' ? (el.getAttribute('type') || 'text').toLowerCase() : '');
  const shown = (el) => {
    if (!el) return false;
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden') return false;
    const r = el.getBoundingClientRect();
    return r.width > 0 || r.height > 0;
  };
  const labelOf = (el) => (el.labels && el.labels[0]) || el.closest('label');

  let controls = [...document.querySelectorAll(SEL)].filter((el) => {
    if (el.disabled || el.getAttribute('aria-disabled') === 'true') return false;
    const t = typeOf(el);
    if (el.tagName === 'INPUT' && SKIP_TYPES.has(t)) {
      // ช่องค้นหาในกล่องเลือกของ Ant Design / vue-select (type=search role=combobox) คือตัวช่องเลือก ไม่ใช่ช่องค้นหาของเว็บ
      const comboSearch =
        t === 'search' && (el.getAttribute('role') === 'combobox' || el.hasAttribute('aria-autocomplete') || el.hasAttribute('aria-controls'));
      if (!comboSearch) return false;
      return shown(el) || shown(el.parentElement);
    }
    // ปุ่มอัปโหลดมักซ่อน input ตัวจริงไว้หลังปุ่มสวย ๆ
    if (t === 'file') return true;
    // radio/checkbox ที่แต่งหน้าตาเองซ่อน input ไว้ แต่ป้ายยังเห็น
    if (t === 'radio' || t === 'checkbox') return shown(el) || shown(labelOf(el));
    // ช่องเลือกที่ทำด้วย select2/choices ซ่อน select ตัวจริงไว้ข้างกล่องที่เห็น
    // (select hidden ที่ไม่มีข้อความตัวเลือกเลย = ของภายในของ Vuetify ไม่ใช่ช่องที่คนเลือก — เลือกตรงนั้นเว็บไม่รู้เรื่อง)
    if (el.tagName === 'SELECT') {
      if (el.hidden && ![...el.options].some((o) => clean(o.text))) return false;
      return shown(el) || shown(el.parentElement);
    }
    if (el.getAttribute('role') === 'listbox' && el.closest('[role="combobox"]')) return false;
    // ปุ่ม dropdown ในแถบเมนู/หัวเว็บ (เมนูผู้ใช้ เปลี่ยนภาษา) ไม่ใช่ช่องของฟอร์ม
    if (el.matches(DROP) && el.closest('nav, header, footer, [role="navigation"], [role="menubar"], .navbar')) return false;
    return shown(el);
  });
  // กล่องหน้าตาของ select2 — ใช้ select ตัวจริงข้างกันแทน ไม่นับซ้ำเป็นอีกข้อ
  const selects = controls.filter((el) => el.tagName === 'SELECT');
  controls = controls.filter((el) => {
    if (['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return true;
    // (bootstrap-select ก็เหมือนกัน: select ตัวจริงซ่อนอยู่ข้างปุ่ม dropdown)
    if (!['combobox', 'listbox'].includes(el.getAttribute('role')) && !el.matches(DROP)) return true;
    let p = el.parentElement;
    for (let i = 0; i < 4 && p; i++, p = p.parentElement) {
      if (selects.some((s) => p.contains(s))) return false;
    }
    return true;
  });
  // กรอบ role=combobox ที่มีช่องพิมพ์อยู่ข้างใน (Vuetify / vue-select) — ใช้ช่องข้างในข้อเดียว ไม่นับกรอบซ้ำ
  const kept = new Set(controls);
  controls = controls.filter(
    (el) =>
      el.tagName === 'INPUT' ||
      !['combobox', 'listbox'].includes(el.getAttribute('role')) ||
      ![...el.querySelectorAll(SEL)].some((c) => c !== el && kept.has(c))
  );
  // ฟอร์มในหน้าต่างเด้ง (modal) ที่เปิดอยู่ — กรอกเฉพาะในนั้น ไม่ไปโดนช่องค้นหา/ช่องของหน้าข้างหลัง
  // (นับเฉพาะหน้าต่างที่มีช่องพิมพ์/ช่องเลือก — แถบยอมรับคุกกี้มีแต่ checkbox ไม่นับ)
  const dialogs = [...document.querySelectorAll('dialog[open], [role="dialog"], [aria-modal="true"], .modal.show, .modal.in')].filter(shown);
  if (dialogs.length) {
    const inDialog = controls.filter((el) => dialogs.some((d) => d.contains(el)));
    const typing = (el) =>
      el.tagName === 'SELECT' || el.tagName === 'TEXTAREA' || ['text', 'email', 'tel', 'number', 'date'].includes(typeOf(el));
    if (inDialog.some(typing)) controls = inDialog;
  }
  const set = new Set(controls);

  // รวม radio ชื่อเดียวกัน / checkbox ชื่อเดียวกันเป็นข้อเดียว
  const groups = [];
  const byKey = new Map();
  const formNo = (el) => (el.form ? [...document.forms].indexOf(el.form) : -1);
  // วงกลมที่ไม่มี name (เว็บ React/Vue มักไม่ใส่) — รวมตัวที่อยู่ในกรอบเดียวกันเป็นข้อเดียว:
  // กรอบเล็กสุดที่มีวงกลมไม่มีชื่อมากกว่าหนึ่งตัวและไม่มีช่องชนิดอื่นปน
  const unnamedRadioBox = (el) => {
    let a = el.parentElement;
    for (let up = 0; up < 4 && a && a !== document.body; up++, a = a.parentElement) {
      const inside = [...a.querySelectorAll(SEL)].filter((c) => set.has(c));
      if (inside.some((c) => typeOf(c) !== 'radio' || c.name)) return el;
      if (inside.length > 1) return a;
    }
    return el;
  };
  for (const el of controls) {
    const t = typeOf(el);
    const role = el.tagName === 'INPUT' ? '' : el.getAttribute('role') || '';
    let kind;
    let key = null;
    if (t === 'radio' || role === 'radio') {
      kind = 'radio';
      key = t === 'radio' ? (el.name ? `r${formNo(el)}:${el.name}` : unnamedRadioBox(el)) : el.closest('[role="radiogroup"]') || el.parentElement;
    } else if (t === 'checkbox' || role === 'checkbox') {
      kind = 'checkbox';
      key = t === 'checkbox' && el.name ? `c${formNo(el)}:${el.name}` : el.closest('[role="group"], fieldset') || el;
    } else if (t === 'file') kind = 'file';
    else if (t === 'date') kind = 'date';
    else if (el.tagName === 'SELECT') kind = 'select';
    else if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') kind = 'text';
    else kind = 'combobox';

    if (key === null) {
      groups.push({ kind, els: [el] });
    } else if (byKey.has(key)) {
      byKey.get(key).els.push(el);
    } else {
      const g = { kind, els: [el] };
      byKey.set(key, g);
      groups.push(g);
    }
  }

  const ownText = (root) => {
    if (!root) return '';
    if (root.nodeType === 3) return clean(root.textContent);
    const parts = [];
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let n;
    while ((n = walker.nextNode())) {
      const p = n.parentElement;
      if (!p) continue;
      const skip = p.closest(SKIP_TEXT);
      if (skip && root.contains(skip)) continue;
      // ข้อความเตือนที่ซ่อนอยู่ ("กรุณากรอก...") ไม่ใช่หัวข้อ
      if (p.checkVisibility && !p.checkVisibility()) continue;
      parts.push(n.textContent);
    }
    return clean(parts.join(' '));
  };
  const byIds = (ids) =>
    clean(
      String(ids || '')
        .split(/\s+/)
        .filter(Boolean)
        .map((id) => {
          const e = document.getElementById(id);
          return e ? e.innerText || e.textContent : '';
        })
        .join(' ')
    );
  const nextText = (el) => {
    let s = '';
    for (let n = el.nextSibling; n && s.length < 60; n = n.nextSibling) {
      if (n.nodeType === 1 && (n.matches(SEL) || n.querySelector(SEL) || n.tagName === 'BR')) break;
      s += ' ' + (n.nodeType === 3 ? n.textContent : n.innerText || '');
    }
    return clean(s);
  };
  const optionLabel = (el) =>
    clean(
      byIds(el.getAttribute('aria-labelledby')) ||
        el.getAttribute('aria-label') ||
        (el.labels && el.labels[0] ? ownText(el.labels[0]) : '') ||
        (el.tagName !== 'INPUT' ? ownText(el) : '') ||
        nextText(el) ||
        (el.closest('label') ? ownText(el.closest('label')) : '') ||
        el.value ||
        ''
    );

  // กรอบของช่อง = ขยายขึ้นไปเรื่อย ๆ ตราบที่ยังไม่มีช่องของข้ออื่นปน
  const common = (els) => {
    let a = els[0];
    while (a && !els.every((e) => a.contains(e))) a = a.parentElement;
    return a || document.body;
  };
  const wrapperOf = (els) => {
    let w = els.length === 1 ? els[0] : common(els);
    for (let i = 0; i < 6; i++) {
      const p = w.parentElement;
      if (!p || p === document.body || p.tagName === 'FORM') break;
      if ([...p.querySelectorAll(SEL)].some((c) => set.has(c) && !els.includes(c))) break;
      if ((p.textContent || '').length > 400) break;
      w = p;
    }
    return w;
  };
  // ข้อความหลังช่องสุดท้ายในก้อนนี้ — null = ก้อนนี้จบด้วยช่องของข้ออื่น (หยุดหา)
  // ยกเว้น dropdown ล้วน: แถว "ชื่อ [นาย▾] [______]" ป้ายเดียวใช้ทั้งแถว — ข้าม dropdown คำนำหน้า
  // ไปเอาป้ายข้างหน้า ช่องชื่อจึงได้หัวข้อ "ชื่อ" ด้วย ("" = ไปต่อ)
  const textAfterLastControl = (el) => {
    if (set.has(el)) return el.tagName === 'SELECT' ? '' : null;
    const inner = [...el.querySelectorAll(SEL)].filter((c) => set.has(c));
    if (!inner.length) return ownText(el);
    const range = document.createRange();
    range.setStartAfter(inner[inner.length - 1]);
    range.setEnd(el, el.childNodes.length);
    const after = clean(range.cloneContents().textContent);
    if (after) return after;
    return inner.every((c) => c.tagName === 'SELECT') ? '' : null;
  };
  const precedingText = (w) => {
    let node = w;
    for (let up = 0; up < 4 && node && node !== document.body; up++) {
      for (let s = node.previousSibling; s; s = s.previousSibling) {
        if (s.nodeType === 3) {
          const t = clean(s.textContent);
          if (t) return t.slice(-100);
          continue;
        }
        if (s.nodeType !== 1) continue;
        const t = textAfterLastControl(s);
        if (t === null) return '';
        if (t) return t.slice(-100);
      }
      node = node.parentElement;
    }
    return '';
  };

  // รายการของช่องเลือกที่ทำเอง (ซ่อนอยู่จนกว่าจะกดเปิด) — aria-controls/aria-owns หรือ .dropdown-menu ข้าง ๆ
  const listOptions = (el) => {
    let list = null;
    for (const id of String(el.getAttribute('aria-controls') || el.getAttribute('aria-owns') || '').split(/\s+/).filter(Boolean)) {
      list = list || document.getElementById(id);
    }
    if (!list && el.parentElement) list = el.parentElement.querySelector('.dropdown-menu');
    if (!list) return [];
    return [...list.querySelectorAll('[role="option"], .dropdown-item, li')]
      .map((o) => clean(o.textContent))
      .filter(Boolean);
  };
  // ช่องพิมพ์ที่จริง ๆ เป็นช่องเลือก/ปฏิทิน — เว็บ Vue/React มักวาดเป็น input ห้ามพิมพ์ แล้วเด้งรายการ/ปฏิทินตอนกด
  // ใส่ข้อความลงไปตรง ๆ หน้าจอเปลี่ยนแต่เว็บไม่รับค่า (ส่งแล้วข้อมูลไม่มา) ต้องกดเลือกเหมือนคน
  const textTraits = (el) => {
    const around = [el, el.parentElement, el.parentElement?.parentElement, el.parentElement?.parentElement?.parentElement].filter(Boolean);
    const cls = around.map((e) => (typeof e.className === 'string' ? e.className : '')).join(' ');
    const hints = `${cls} ${el.getAttribute('placeholder') || ''} ${el.name || ''} ${el.id || ''}`;
    const pop = String(el.getAttribute('aria-haspopup') || '').toLowerCase();
    const date =
      pop === 'dialog' || pop === 'grid' ||
      /date|picker|calendar|flatpickr|dp__|mx-input|vdp|birth|วัน|dd\s*[/-]\s*mm|วว\s*[/-]\s*ดด/i.test(hints);
    const selectish = /(^|[\s_-])(el-select|ant-select|v-select|vs__|multiselect|ng-select|p-dropdown|choices|mat-select|q-select|v-autocomplete|react-select|select__|select2|dropdown)/i.test(cls);
    const readOnly = !!el.readOnly;
    const popup = !date && (el.getAttribute('role') === 'combobox' || ['listbox', 'true', 'menu', 'tree'].includes(pop) || selectish || readOnly);
    return { readOnly, popup, date };
  };

  // ชื่อที่ชุดเครื่องมือตั้งให้ช่องเอง ("Search for option", "Datepicker input", "เลือก") ไม่ใช่หัวข้อคำถาม
  // — ใช้เป็นตัวสุดท้ายเมื่อหาป้ายจริงไม่เจอ
  const weakName = (s) =>
    !s ||
    /^[\s\-–—:]*(กรุณา|โปรด)?\s*เลือก\s*(ข้อมูล|รายการ)?[\s\-–—:.…]*$/.test(s) ||
    (!/[\u0E00-\u0E7F]/.test(s) && s.length <= 40 && /\b(search|select|choose|options?|datepicker|picker|calendar|input|dropdown|combobox|toggle|open|loading)\b/i.test(s));
  const labelFor = (el) => {
    if (el.labels && el.labels.length) return ownText(el.labels[0]);
    if (!el.id || el.tagName === 'INPUT') return '';
    const l = document.querySelector(`label[for="${CSS.escape(el.id)}"]`);
    return l ? ownText(l) : '';
  };
  const titleOf = (g, w) => {
    const el = g.els[0];
    const grouped = g.kind === 'radio' || g.kind === 'checkbox';
    const holder = grouped ? el.closest('[role="radiogroup"], [role="group"]') : el;
    let t = holder ? byIds(holder.getAttribute('aria-labelledby')) : '';
    let weak = '';
    // aria-labelledby ที่ชี้ไปกล่องของชุดเครื่องมือเอง (vue-select ชี้ไปกล่องที่มีแค่ "Loading...")
    if (weakName(t)) {
      weak = t;
      t = '';
    }
    // ป้าย <label> ของช่องก่อน aria-label — ชุดเครื่องมือมักใส่ aria-label เป็นคำกว้าง ๆ ของมันเอง
    if (!t && !grouped) t = labelFor(el);
    const aria = holder ? clean(holder.getAttribute('aria-label')) : '';
    if (!t && aria) {
      if (weakName(aria)) weak = aria;
      else t = aria;
    }
    if (!t && grouped) {
      const fs = el.closest('fieldset');
      const legend = fs && fs.querySelector('legend');
      if (legend && [...fs.querySelectorAll(SEL)].every((c) => !set.has(c) || g.els.includes(c))) t = ownText(legend);
    }
    if (!t) {
      let text = ownText(w);
      for (const o of g.options) if (o) text = text.split(o).join(' ');
      t = clean(text);
      // ในกรอบมีแค่คำของช่องเอง ("เลือก") — ป้ายจริงอยู่ไกลออกไป (Ant Design ห่างหลายชั้น) ไปหาข้างหน้าต่อ
      if (weakName(t)) {
        weak = weak || t;
        t = '';
      }
    }
    if (!t) t = precedingText(w);
    if (!t && !grouped) {
      const ph = clean(el.getAttribute('placeholder') || el.getAttribute('title'));
      if (weakName(ph)) weak = weak || ph;
      else t = ph;
    }
    if (!t) t = weak;
    if (!t) t = clean(String(el.getAttribute('name') || el.id || '').replace(/[_\-[\]]+/g, ' '));
    return t;
  };

  for (const g of groups) {
    const id = String(seq++);
    if (g.kind === 'radio' || g.kind === 'checkbox') g.options = g.els.map(optionLabel);
    else if (g.kind === 'select') g.options = [...g.els[0].options].map((o) => clean(o.text));
    else if (g.kind === 'combobox') g.options = listOptions(g.els[0]);
    else g.options = [];
    g.els.forEach((el, i) => {
      el.setAttribute(C, id);
      el.setAttribute(O, `${id}:${i}`);
    });
    out.push({
      id,
      title: titleOf(g, wrapperOf(g.els)).slice(0, 200),
      kind: g.kind,
      upload: g.kind === 'file',
      done: g.els.some((el) => el.hasAttribute(DONE)),
      options: g.options.slice(0, 80),
      ...(g.kind === 'text' ? textTraits(g.els[0]) : {}),
    });
  }
  return out;
}

/**
 * รอไม่เกิน ms แล้วใช้ fallback — evaluate ของ Playwright ไม่มี timeout ของมันเอง เฟรมที่
 * โหลดค้าง (โฆษณา/แผนที่/วิดีโอ ที่เซิร์ฟเวอร์ไม่ตอบ) ทำให้สคริปต์ค้างทั้งหน้าไม่รู้จบ
 */
function within(promise, ms, fallback) {
  let timer;
  return Promise.race([
    Promise.resolve(promise).catch(() => fallback),
    new Promise((resolve) => {
      timer = setTimeout(() => resolve(fallback), ms);
    }),
  ]).finally(() => clearTimeout(timer));
}

const FRAME_MS = 2500;
const TIMED_OUT = Symbol('timed-out');
// iframe ที่ค้างไปแล้วครั้งหนึ่ง → ข้าม 1 นาที หรือจนกว่าจะเปลี่ยนหน้า (url เปลี่ยน) ไม่งั้นทุกช่อง
// ต้องรอมันใหม่ · หน้าหลักไม่เคยถูกข้าม (เว็บหนัก ๆ อาจช้าแค่ตอนเพิ่งโหลด)
const stuckFrames = new WeakMap();
const STUCK_SKIP_MS = 60000;

/** เฟรมที่ถามได้ — ไม่ปิดไปแล้ว และไม่ใช่ iframe ที่เพิ่งค้างอยู่ที่หน้าเดิม */
function liveFrames(page) {
  return page.frames().filter((f) => {
    if (f.isDetached()) return false;
    const s = stuckFrames.get(f);
    return !s || s.url !== f.url() || Date.now() > s.until;
  });
}

/** evaluate ในเฟรม รอไม่เกิน FRAME_MS — iframe ที่ค้างถูกจำไว้ แล้วคืน fallback */
async function inFrame(frame, fn, arg, fallback) {
  const r = await within(frame.evaluate(fn, arg), FRAME_MS, TIMED_OUT);
  if (r !== TIMED_OUT) return r;
  if (frame.parentFrame()) stuckFrames.set(frame, { url: frame.url(), until: Date.now() + STUCK_SKIP_MS });
  return fallback;
}

/** ทุกข้อในทุกเฟรมของหน้า (บางเว็บวางฟอร์มไว้ใน iframe) — ทุกเฟรมพร้อมกัน เฟรมที่ค้างถูกข้าม */
async function scanAll(page) {
  const frames = liveFrames(page);
  // เฟรมที่กำลังโหลด/ปิดไปแล้ว/ค้าง = ไม่มีข้อ
  const found = await Promise.all(frames.map((frame) => inFrame(frame, scanForm, undefined, [])));
  const out = [];
  frames.forEach((frame, i) => {
    for (const q of found[i] || []) out.push({ ...q, frame, page });
  });
  return out;
}

const asList = (v) => (Array.isArray(v) ? v : v ? [v] : []);

// เทียบหัวข้อคำถามแบบไม่สนตัวพิมพ์เล็ก/ใหญ่ (Email/email) และให้ "ํา" (นิคหิต+สระอา) เท่ากับ "ำ"
// — สองแบบนี้หน้าตาเหมือนกันแต่คนละตัวอักษร ฟอร์มที่พิมพ์จากบางเครื่องเป็นแบบแรก
const norm = (s) => String(s).replace(/\u0E4D\u0E32/g, '\u0E33').toLowerCase();
const titleHas = (title, k) => title.includes(norm(k));

/**
 * เลือกข้อที่ตรงที่สุดจากหัวข้อคำถาม
 *   keywords  ลองทีละคำตามลำดับ — คำแรกที่เจอชนะ ในคำเดียวกันเอาหัวข้อสั้นที่สุด (= ตรงที่สุด)
 *   require   ต้องมีทุกคำ (เช่น เบอร์ฉุกเฉิน = คำว่าเบอร์ + "ฉุกเฉิน")
 *   exclude   ห้ามมีคำเหล่านี้
 *   upload    true = เฉพาะข้ออัปโหลดไฟล์ · false = เฉพาะข้อที่มีช่องให้ตอบ
 *   kinds     เฉพาะข้อชนิดเหล่านี้ (ช่องพิมพ์ / ช่องเลือก) — null = ทุกชนิด
 * ข้ามข้อที่กรอกไปแล้วในรอบนี้ — คนถัดไปในหน้าเดียวกันจึงลงช่องชุดถัดไป
 */
function pick(questions, keywords, { require = [], exclude = [], upload = false, includeDone = false, kinds = null } = {}) {
  for (const k of asList(keywords)) {
    let best = null;
    for (const q of questions) {
      if ((q.done && !includeDone) || !q.title) continue;
      if (upload ? !q.upload : q.upload) continue;
      if (kinds && !kinds.includes(q.kind)) continue;
      const title = norm(q.title);
      if (!titleHas(title, k)) continue;
      if (!asList(require).every((w) => titleHas(title, w))) continue;
      if (asList(exclude).some((w) => titleHas(title, w))) continue;
      if (!best || title.length < norm(best.title).length) best = q;
    }
    if (best) return best;
  }
  return null;
}

async function markDone(q) {
  await within(
    q.frame.evaluate((id) => {
      document
        .querySelectorAll(`[data-llk-q="${id}"], [data-llk-c="${id}"]`)
        .forEach((el) => el.setAttribute('data-llk-done', '1'));
    }, q.id),
    FRAME_MS
  );
}

/**
 * ก่อนกรอกรอบใหม่บนหน้าเดิม
 *   all = false  ลืมเฉพาะช่องที่ว่างแล้ว (ส่งแล้วเว็บล้างฟอร์มให้ลงคนต่อไป) — ช่องที่ยังมีค่า
 *                ของคนก่อนถูกข้าม คนถัดไปจึงลงชุดช่องถัดไปในเว็บที่มีหลายคนในหน้าเดียว
 *   all = true   ลืมทั้งหมด กรอกทับของเดิม (พิมพ์เลขตามด้วย !)
 */
async function clearDone(page, all = true) {
  const forget = (all) => {
    const hasValue = (el) => {
      if (el.matches('input[type="radio"], input[type="checkbox"]')) return el.checked;
      if (el.tagName === 'SELECT') return el.selectedIndex > 0;
      if (el.matches('input, textarea')) return el.value !== '' || (el.type === 'file' && el.files.length > 0);
      if (el.getAttribute('aria-checked') === 'true') return true;
      // กล่องคำถามของ Google Form / ช่องเลือกที่ทำเอง — ดูว่าข้างในมีอะไรกรอกไว้ไหม
      return [...el.querySelectorAll('input, textarea')].some((i) => i.type !== 'hidden' && i.value !== '') ||
        !!el.querySelector('[aria-checked="true"], [role="listbox"] [role="option"][aria-selected="true"]:not([data-value=""])');
    };
    document.querySelectorAll('[data-llk-done]').forEach((el) => {
      if (all || !hasValue(el)) el.removeAttribute('data-llk-done');
    });
  };
  await Promise.all(liveFrames(page).map((frame) => inFrame(frame, forget, all)));
}

// ====== เทียบตัวเลือก ======

const squash = (s) =>
  norm(String(s || ''))
    .normalize('NFC')
    .replace(/[\s.()（）\-_/:]/g, '');
const isThai = (s) => /[\u0E00-\u0E7F]/.test(s);

function variantsOf(value) {
  const v = squash(value);
  const out = new Set([v]);
  for (const group of ALIASES) {
    if (group.map(squash).includes(v)) group.forEach((g) => out.add(squash(g)));
  }
  return [...out].filter(Boolean);
}

/** ตำแหน่งตัวเลือกที่ตรงกับค่า: ตรงทั้งคำก่อน แล้วค่อยตัวเลือกที่สั้นที่สุดที่มีคำนั้นอยู่ ("ไทย (Thai)") */
function optionIndex(labels, value) {
  const want = variantsOf(value);
  const list = labels.map((l) => squash(l));
  const exact = list.findIndex((l) => l && want.includes(l));
  if (exact !== -1) return exact;
  let best = -1;
  list.forEach((l, i) => {
    if (!l) return;
    // คำอังกฤษสั้น ๆ (mr, m, f) ห้ามหาแบบ "มีอยู่ในคำ" — mr อยู่ใน mrs
    if (!want.some((w) => (w.length >= 3 || isThai(w)) && l.includes(w))) return;
    if (best === -1 || l.length < list[best].length) best = i;
  });
  return best;
}

// ชุดตัวเลือกที่บอกได้ว่าเป็นข้อไหน แม้หัวข้อจะไม่ได้เขียนไว้ (เช่น dropdown นาย/นาง/นางสาว หน้าช่องชื่อ)
const FAMILIES = [ALIASES.slice(0, 5), ALIASES.slice(5, 7)]; // คำนำหน้า · เพศ

/** ตัวเลือกนี้คือค่านี้ — ตรงทั้งคำ หรือขึ้นต้นด้วยคำนั้น ("นาย (Mr.)") แต่ "เด็กชาย" ไม่นับเป็น "ชาย" */
function optionHit(label, value) {
  const l = squash(label);
  return variantsOf(value).some((w) => l === w || ((isThai(w) || w.length >= 3) && l.startsWith(w)));
}

/**
 * หาข้อจากตัวเลือกแทนหัวข้อ — ใช้กับคำนำหน้า/เพศที่หัวข้อไม่ตรงคำที่หา (ไม่มีป้าย, เขียนว่า "ชื่อ")
 * ต้องมีตัวเลือกในชุดเดียวกันอย่างน้อย 2 ตัว (นาย + นาง) และมีตัวที่ตรงกับค่าของคนนี้
 */
function pickByOptions(questions, value) {
  const family = FAMILIES.find((f) => f.some((g) => g.map(squash).includes(squash(value))));
  if (!family) return null;
  for (const q of questions) {
    if (q.done || q.upload || !q.options || q.options.length < 2) continue;
    const hits = family.filter((g) => q.options.some((o) => optionHit(o, g[0]))).length;
    if (hits >= 2 && q.options.some((o) => optionHit(o, value))) return q;
  }
  return null;
}

function monthIndex(text) {
  const t = squash(text);
  if (!t) return -1;
  for (let i = 0; i < 12; i++) {
    if ([TH_MONTHS[i], TH_MON[i], EN_MONTHS[i], EN_MONTHS[i].slice(0, 3)].map(squash).includes(t)) return i;
  }
  return -1;
}

// ====== วันเดินทาง (ตัวเลือกวันที่ในฟอร์ม) ======

// ชื่อเดือนทุกแบบ ยาวก่อนสั้น (มีนาคม ก่อน มี.ค. · december ก่อน dec) — ตัวย่อไทยจุดหาย/มีวรรคก็ได้ (ธ.ค. ธค ธ. ค.)
const MONTH_NAMES = (() => {
  const out = [];
  for (let i = 0; i < 12; i++) {
    const thShort = TH_MON[i].replace(/\./g, '').split('').map(escapeRegex).join('\\.?\\s?') + '\\.?';
    out.push([escapeRegex(TH_MONTHS[i]), i], [thShort, i], [EN_MONTHS[i], i], [`${EN_MONTHS[i].slice(0, 3)}\\.?`, i]);
  }
  out.push(['sept\\.?', 8]);
  return out.sort((a, b) => b[0].length - a[0].length);
})();
const MONTH_RE = MONTH_NAMES.map(([re]) => `(?:${re})`).join('|');
// เดือนขึ้นก่อนวัน (December 13) มีแต่ภาษาอังกฤษ — ตัวย่อไทยสั้น ๆ ไปโดนคำธรรมดาที่มีเลขต่อท้ายได้
const MONTH_RE_EN = MONTH_NAMES.filter(([re]) => /^[a-z]/.test(re)).map(([re]) => `(?:${re})`).join('|');

function monthOf(word) {
  const w = String(word).toLowerCase();
  const hit = MONTH_NAMES.find(([re]) => new RegExp(`^(?:${re})$`, 'i').test(w));
  return hit ? hit[1] + 1 : 0;
}

/**
 * วันที่ทุกตัวในข้อความ ตามลำดับที่เขียน → [{ d, m, y }] (y = ตัวเลขปีตามที่เขียน 2/4 หลัก หรือ null)
 * รองรับ: 13 ธันวาคม 2569 · 13 ธ.ค. 69 · ส. 13 ธ.ค. · 13-14 ธ.ค. 69 · 31 ธ.ค. 69 - 1 ม.ค. 70
 *         13/12/2569 · 13/12/69 · 13-14/12/69 · 2026-12-13 · 13 Dec 2026 · December 13, 2026 · Dec 13-14
 * เลขไทย (๑๓) ก็ได้ · เวลา (08:00 / 8.00 น.) ไม่นับเป็นปี
 */
function datesIn(text) {
  const t = norm(String(text || '')).replace(/[๐-๙]/g, (c) => String(c.charCodeAt(0) - 0x0e50));
  const year = '(?:\\s*,?\\s*(?:พ\\.?\\s?ศ\\.?|ค\\.?\\s?ศ\\.?)?\\s*(\\d{4}|\\d{2})(?![\\d:.]))?';
  const dash = '\\s*(?:-|–|—|~|ถึง|to)\\s*';
  const num = (v) => (v === undefined ? null : Number(v));
  const patterns = [
    // 2026-12-13
    [new RegExp('(?<!\\d)(\\d{4})[-/.](\\d{1,2})[-/.](\\d{1,2})(?!\\d)', 'g'), (m) => [{ d: num(m[3]), m: num(m[2]), y: m[1] }]],
    // 13/12/69 · 13-14/12/2569
    [
      new RegExp(`(?<![\\d/.])(\\d{1,2})(?:${dash}(\\d{1,2}))?\\s*[/.](\\d{1,2})[/.](\\d{4}|\\d{2})(?![\\d:])`, 'g'),
      (m) => [m[1], m[2]].filter(Boolean).map((d) => ({ d: num(d), m: num(m[3]), y: m[4] })),
    ],
    // 13 ธ.ค. 69 · 13-14 ธันวาคม 2569 · 13 Dec 2026
    [
      new RegExp(`(?<!\\d)(\\d{1,2})(?:${dash}(\\d{1,2}))?\\s*(${MONTH_RE})(?![a-z])${year}`, 'gi'),
      (m) => [m[1], m[2]].filter(Boolean).map((d) => ({ d: num(d), m: monthOf(m[3]), y: m[4] || null })),
    ],
    // December 13, 2026 · Dec 13-14
    [
      new RegExp(`(?<![a-z])(${MONTH_RE_EN})\\s*(\\d{1,2})(?:st|nd|rd|th)?(?!\\d)(?:${dash}(\\d{1,2})(?!\\d))?${year}`, 'gi'),
      (m) => [m[2], m[3]].filter(Boolean).map((d) => ({ d: num(d), m: monthOf(m[1]), y: m[4] || null })),
    ],
  ];
  const found = [];
  for (const [re, build] of patterns) {
    for (const m of t.matchAll(re)) found.push({ at: m.index, end: m.index + m[0].length, dates: build(m) });
  }
  // ตำแหน่งเดียวกันหลายแบบ → เอาแบบที่มาก่อนในรายการ (sort คงลำดับเดิม) · ทับกันข้ามตัวหลัง
  found.sort((a, b) => a.at - b.at);
  const out = [];
  let until = -1;
  for (const f of found) {
    if (f.at < until) continue;
    until = f.end;
    out.push(...f.dates.filter((x) => x.m >= 1 && x.m <= 12 && x.d >= 1 && x.d <= 31));
  }
  return out;
}

/** ปีที่เขียนไว้ตรงกับปีนี้ไหม — ค.ศ./พ.ศ. 4 หลัก หรือ 2 หลักท้าย · ไม่ได้เขียนปี = ตรง */
function yearMatches(written, ceYear) {
  if (written === null || written === undefined) return true;
  const w = Number(written);
  if (String(written).length === 2) return w === ceYear % 100 || w === (ceYear + 543) % 100;
  return w === ceYear || w === ceYear + 543;
}

const sameDay = (x, [y, m, d]) => x.d === d && x.m === m && yearMatches(x.y, y);

/**
 * ตัวเลือกวันที่ของวันเดินทาง — ตัวเลือกที่ขึ้นต้นด้วยวันออกเดินทาง (ช่วง 13-14 ธ.ค. ก็นับที่วันแรก)
 * หลายตัวตรง → เอาตัวที่วันกลับตรงด้วย · ยังเหลือหลายตัว = ไม่เดา
 * @returns {{ index: number, reason?: string }} index -1 = เลือกให้ไม่ได้ (reason บอกเหตุ)
 */
function tripDateOption(options, tripDate, returnDate = null) {
  const start = tripDate.split('-').map(Number);
  const end = returnDate ? returnDate.split('-').map(Number) : null;
  const hits = [];
  options.forEach((label, i) => {
    const dates = datesIn(label);
    if (dates.length && sameDay(dates[0], start)) hits.push({ i, dates, label });
  });
  let pickList = hits;
  if (hits.length > 1 && end) {
    const both = hits.filter((h) => h.dates.slice(1).some((x) => sameDay(x, end)));
    if (both.length) pickList = both;
  }
  if (pickList.length === 0) return { index: -1, reason: 'none' };
  if (pickList.length > 1) return { index: -1, reason: 'many' };
  if (/เต็ม|ปิดรับ|\bfull\b|closed|sold out/i.test(pickList[0].label)) return { index: -1, reason: 'full' };
  return { index: pickList[0].i };
}

/** ข้อนี้เป็นข้อเลือกวันที่ไหม — ตัวเลือกส่วนใหญ่เป็นวันที่ (ไม่นับ "อื่น ๆ") และไม่ใช่ข้อวันเกิด */
function isDateChoice(q) {
  if (q.upload || !q.options || q.options.length === 0) return false;
  if (/เกิด|birth|dob/i.test(q.title || '')) return false;
  const real = q.options.filter((o) => o && !/^(อื่น|other)/i.test(o.trim()));
  const dated = real.filter((o) => datesIn(o).length > 0).length;
  return dated > 0 && dated * 2 >= real.length;
}

// ====== ใส่ค่าลงช่อง (เว็บทั่วไป) ======

const ctl = (q) => q.frame.locator(`[data-llk-c="${q.id}"]`).first();
const optionAt = (q, i) => q.frame.locator(`[data-llk-o="${q.id}:${i}"]`);

/** พิมพ์ลงช่อง — ช่องที่ล็อกให้เลือกจากปฏิทินเท่านั้น (readonly) ใส่ค่าตรง ๆ แล้วบอกหน้าเว็บว่าเปลี่ยนแล้ว */
async function setValue(loc, value) {
  // ช่อง readonly — fill() รอจนหมดเวลาก่อนยอมแพ้ (ช้าไปช่องละหลายวินาที) ใส่ค่าตรง ๆ เลย
  const typable = await within(loc.evaluate((el) => !el.readOnly && !el.disabled), FRAME_MS, true);
  try {
    if (!typable) throw new Error('readonly');
    await loc.fill(value, { timeout: 4000 });
    return true;
  } catch {
    try {
      await loc.evaluate((el, v) => {
        const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, v);
        for (const type of ['input', 'change', 'blur']) el.dispatchEvent(new Event(type, { bubbles: true }));
      }, value);
      return true;
    } catch {
      return false;
    }
  }
}

/** ช่องพิมพ์ที่มีรายการให้เลือกเด้งขึ้นมา (เช่น จังหวัด) — เลือกตัวที่ตรงให้ */
async function pickSuggestion(q, value) {
  const el = ctl(q);
  const isAuto = await el
    .evaluate((e) => e.getAttribute('role') === 'combobox' || e.hasAttribute('aria-autocomplete') || e.hasAttribute('list'))
    .catch(() => false);
  if (!isAuto) return;
  const options = q.frame.locator('[role="option"]:visible');
  await options.first().waitFor({ state: 'visible', timeout: 1500 }).catch(() => {});
  const texts = await options.allInnerTexts().catch(() => []);
  const i = optionIndex(texts, value);
  if (i !== -1) await options.nth(i).click({ timeout: 3000 }).catch(() => {});
}

async function selectIndex(loc, index) {
  if (await loc.isVisible().catch(() => false)) {
    try {
      await loc.selectOption({ index }, { timeout: 3000 });
      return true;
    } catch {
      // ตกไปใส่ค่าตรง ๆ ด้านล่าง
    }
  }
  try {
    return await loc.evaluate((el, i) => {
      el.selectedIndex = i;
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
      // select ตัวจริงที่ซ่อนอยู่หลังกล่องสวย ๆ — สั่งให้กล่องที่เห็นวาดค่าใหม่
      const $ = window.jQuery;
      if ($ && $.fn) {
        try {
          if ($.fn.selectpicker && $(el).data('selectpicker')) $(el).selectpicker('refresh');
          if ($.fn.chosen && $(el).data('chosen')) $(el).trigger('chosen:updated');
        } catch {
          // ปลั๊กอินรุ่นที่ API ไม่ตรง — ค่าของ select ตัวจริงเปลี่ยนแล้วก็พอ
        }
      }
      return el.selectedIndex === i;
    }, index);
  } catch {
    return false;
  }
}

async function chooseSelect(loc, value) {
  const options = await loc.evaluate((el) => [...el.options].map((o) => ({ text: o.text, value: o.value })));
  let i = optionIndex(
    options.map((o) => o.text),
    value
  );
  if (i === -1) i = optionIndex(options.map((o) => o.value), value);
  return i !== -1 && selectIndex(loc, i);
}

async function chooseOption(q, value) {
  const i = optionIndex(q.options, value);
  if (i === -1) return false;
  const loc = optionAt(q, i);
  // วงกลม/ช่องติ๊กของ HTML จริง: คลิกในหน้าเว็บตรง ๆ — เว็บส่วนใหญ่ซ่อนตัวจริงไว้ใต้ป้ายที่แต่งหน้าตา
  // คลิกแบบเมาส์ของ Playwright จะรอให้ "ไม่มีอะไรบัง" จนหมดเวลาข้อละ 3 วินาที
  // (รันซ้ำหน้าเดิม: ติ๊กอยู่แล้วไม่คลิก ไม่ติ๊กออก)
  const state = await within(
    loc.evaluate((el) => {
      if (el.checked === true || el.getAttribute('aria-checked') === 'true') return 'checked';
      if (el.tagName !== 'INPUT') return 'custom';
      el.click();
      return el.checked ? 'checked' : 'custom';
    }),
    FRAME_MS,
    'custom'
  );
  if (state === 'checked') return true;
  if (await loc.isVisible().catch(() => false)) {
    try {
      await loc.click({ timeout: 3000 });
      return true;
    } catch {
      // มีอะไรบังอยู่ — คลิกป้ายแทน
    }
  }
  try {
    await loc.evaluate((el) => ((el.labels && el.labels[0]) || el.closest('label') || el).click());
    return true;
  } catch {
    return false;
  }
}

// รายการที่เด้งขึ้นมาของชุดเครื่องมือยอดนิยม — role=option ก่อน แล้วค่อย class ของแต่ละชุด
// (Element / Ant Design / vue-select / vue-multiselect / Vuetify / MUI / Bootstrap / select2 / Choices / PrimeVue / ng-select / Material / Quasar)
const POPUP_OPTIONS = [
  '[role="option"]', '.el-select-dropdown__item', '.ant-select-item-option', '.vs__dropdown-option', '.multiselect__option',
  '.v-list-item', '.MuiMenuItem-root', '.dropdown-menu.show .dropdown-item', '.dropdown-menu.show li > a', '.open > .dropdown-menu li > a',
  '.select2-results__option', '.choices__item--choice', '.p-dropdown-item', '.ng-option', '.mat-option', '.mat-mdc-option', '.q-item',
].join(', ');

/** ข้อความที่ช่องเลือกแสดงอยู่ตอนนี้ (ค่าในช่อง + ข้อความในกรอบเล็ก ๆ รอบช่อง) — ไว้ตรวจว่าเลือกติดจริง */
async function shownChoice(q) {
  return within(
    ctl(q).evaluate((el) => {
      // ไม่นับรายการตัวเลือกที่วางอยู่ข้างช่อง (เมนูของ Bootstrap) — มีทุกตัวเลือกอยู่แล้ว ตรวจไม่ได้
      const LISTS = '.dropdown-menu, [role="listbox"], [role="menu"], ul, ol, select, option';
      const textOf = (node) => {
        const copy = node.cloneNode(true);
        copy.querySelectorAll(LISTS).forEach((l) => l.remove());
        return copy.textContent || '';
      };
      const parts = [el.value || '', el.matches(LISTS) ? '' : textOf(el)];
      let p = el.parentElement;
      for (let i = 0; i < 3 && p; i++, p = p.parentElement) {
        const t = textOf(p);
        if (t.length <= 300) parts.push(t);
      }
      return parts.join(' ');
    }),
    FRAME_MS,
    ''
  );
}

/** เลือกแล้ว ช่องแสดงตัวที่เลือกจริงไหม (เว็บที่ไม่รับคลิก = ช่องยังว่าง/ยังเป็นค่าเดิม) */
async function choiceStuck(q, label, value) {
  await sleep(150);
  const shown = squash(await shownChoice(q));
  return [label, value].some((t) => t && shown.includes(squash(t)));
}

/**
 * ช่องเลือกที่ทำเอง (ไม่ใช่ <select>): input ห้ามพิมพ์ของ Element/Ant/vue-select, ปุ่ม dropdown ของ Bootstrap,
 * div role=combobox — กดเปิด แล้วคลิกตัวเลือกที่ตรง · ช่องค้นหาที่พิมพ์ได้: พิมพ์คำก่อนให้รายการเหลือตัวที่ตรง
 */
async function choosePopup(q, value) {
  const el = ctl(q);
  // ป้ายลอย (Vuetify/MUI) บังช่องอยู่ — คลิกปกติไม่ได้ก็คลิกทับที่ตำแหน่งช่องเลย (ยังเป็นเมาส์จริง ไม่ใช่ click() ลอย ๆ
  // ที่ไม่มี mousedown — หลายชุดเปิดรายการตอน mousedown)
  await el
    .click({ timeout: 1500 })
    .catch(() => el.click({ force: true, timeout: 1500 }))
    .catch(() => el.evaluate((e) => (e.focus(), e.click())).catch(() => {}));
  const options = q.frame.locator(POPUP_OPTIONS).locator('visible=true');
  // รายการค่อย ๆ กางออก/โหลดทีหลัง — รอจนเจอตัวที่ตรง ไม่ใช่แค่ตัวแรกที่โผล่ (ไม่งั้นอ่านได้แค่ "เลือก")
  const waitMatch = async (ms) => {
    const until = Date.now() + ms;
    for (;;) {
      const list = await options.allInnerTexts().catch(() => []);
      if (optionIndex(list, value) !== -1 || Date.now() > until) return list;
      await sleep(100);
    }
  };
  let texts = await waitMatch(2000);
  const typable = q.kind === 'text' && !q.readOnly;
  if (optionIndex(texts, value) === -1 && typable) {
    await el.fill(value, { timeout: 3000 }).catch(() => {});
    texts = await waitMatch(1500);
  }
  const i = optionIndex(texts, value);
  if (i !== -1) {
    const option = options.nth(i);
    await option.click({ timeout: 3000 }).catch(() => option.evaluate((o) => o.click()).catch(() => {}));
    return choiceStuck(q, texts[i], value);
  }
  // บางชุดวาดตัวเลือกเป็น div ธรรมดา — คลิกข้อความที่ตรงกันที่เพิ่งโผล่ (ตัวท้ายสุด: รายการเด้งมักต่อท้ายหน้า)
  const spellings = [value, ...(ALIASES.find((g) => g.includes(value)) || []).filter((t) => t !== value)];
  for (const text of spellings) {
    const match = q.frame.getByText(new RegExp(`^\\s*${escapeRegex(text)}\\s*$`, 'i')).locator('visible=true');
    if ((await match.count().catch(() => 0)) > 0) {
      await match.last().click({ timeout: 3000 }).catch(() => {});
      if (await choiceStuck(q, text, value)) return true;
    }
  }
  // ปิดรายการด้วยการคลิกที่ว่าง — ไม่กด Esc (ฟอร์มในหน้าต่างเด้งจะปิดไปทั้งหน้าต่าง)
  await closePopups(q.frame);
  return false;
}

/** คลิกที่ว่างของหน้า ให้รายการ/ปฏิทินที่เด้งอยู่ปิดไป */
async function closePopups(frame) {
  await within(
    frame.evaluate(() => {
      for (const type of ['mousedown', 'mouseup', 'click']) document.body.dispatchEvent(new MouseEvent(type, { bubbles: true }));
      if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur();
    }),
    FRAME_MS
  );
}

/** ใส่ข้อความแล้วอ่านกลับ — เว็บที่ล้างค่าทิ้ง (ช่องปฏิทิน/ช่องเลือกหน้าตาเหมือนช่องพิมพ์) ถือว่าไม่ติด */
async function typeText(q, value) {
  const el = ctl(q);
  if (!(await setValue(el, value))) return false;
  await pickSuggestion(q, value);
  await sleep(50);
  return (await el.inputValue().catch(() => value)) !== '';
}

async function answerGeneric(q, value, prefer) {
  switch (q.kind) {
    case 'text':
      // ช่องห้ามพิมพ์ที่เด้งรายการ: ต้องกดเลือก — ใส่ข้อความตรง ๆ หน้าจอเปลี่ยนแต่เว็บไม่รับ
      if (q.popup && (await choosePopup(q, value))) return true;
      if (q.readOnly) return false;
      // ข้อตัวเลือก (คำนำหน้า/เพศ) ที่เป็นกล่องเลือกมีช่องค้นหา (vue-select): ไม่มีตัวที่ตรง = เลือกไม่ได้
      // พิมพ์ทิ้งไว้ในช่องค้นหาไม่ใช่คำตอบ (เว็บไม่ได้ค่าอะไรเลย แต่จะดูเหมือนกรอกแล้ว)
      if (q.popup && prefer === 'choice') {
        await setValue(ctl(q), '').catch(() => {});
        await closePopups(q.frame);
        return false;
      }
      return typeText(q, value);
    case 'select':
      return chooseSelect(ctl(q), value);
    case 'radio':
    case 'checkbox':
      return chooseOption(q, value);
    case 'combobox':
      return choosePopup(q, value);
    case 'date':
      return /^\d{4}-\d{2}-\d{2}$/.test(value) && setValue(ctl(q), value);
    default:
      return false;
  }
}

// ====== Google Form (แบบเดิม) ======

const TEXT_INPUT = 'input[type="text"], input[type="email"], input[type="number"], input[type="tel"], input[type="url"], textarea';

async function fillText(box, value) {
  const input = box.locator(TEXT_INPUT).first();
  if ((await input.count()) === 0) return false;
  await input.fill(value);
  return true;
}

function escapeRegex(s) {
  return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * ตัวเลือกแบบวงกลม / ช่องติ๊ก / dropdown — รันซ้ำแท็บเดิมไม่ติ๊กออก
 * เทียบแบบเดียวกับเว็บอื่น (optionIndex): นางสาว = น.ส. = Miss, "นาย (Mr.)" ก็นับ
 */
async function pickChoice(page, box, value) {
  const labelOf = (els) =>
    els.map((e) => e.getAttribute('aria-label') || e.getAttribute('data-value') || e.innerText || '');

  for (const role of ['radio', 'checkbox']) {
    const options = box.locator(`[role="${role}"]`);
    if ((await options.count()) === 0) continue;
    const i = optionIndex(await options.evaluateAll(labelOf), value);
    if (i === -1) continue;
    const option = options.nth(i);
    if ((await option.getAttribute('aria-checked')) !== 'true') await option.click();
    return true;
  }

  const dropdown = box.locator('[role="listbox"]').first();
  if ((await dropdown.count()) > 0) return pickGoogleDropdown(page, dropdown, value);

  return false;
}

/**
 * Dropdown ของ Google Form — ตัวเลือกทุกตัวอยู่ใน DOM ตลอด (ซ่อนสูง 0) กดแล้วค่อย ๆ กางออก:
 * ช่วงแรกเห็นแค่ "เลือก" ตัวเดียว ต้องรอให้ตัวที่ต้องการกางเสร็จก่อนค่อยกด แล้วอ่านกลับว่า Google รับจริง
 */
async function pickGoogleDropdown(page, dropdown, value) {
  const options = dropdown.locator('[role="option"]');
  const read = () =>
    options.evaluateAll((els) =>
      els.map((e) => ({
        // ตัวแรก "เลือก" มี data-value ว่าง — ไม่ใช่คำตอบ
        label: e.getAttribute('data-value') === '' ? '' : e.getAttribute('data-value') || e.getAttribute('aria-label') || e.innerText || '',
        selected: e.getAttribute('aria-selected') === 'true',
        open: e.getBoundingClientRect().height > 0,
      }))
    );
  const chosen = async () => {
    const list = await read().catch(() => []);
    const now = list.find((o) => o.selected);
    return now && now.label ? optionIndex([now.label], value) === 0 : false;
  };

  const list = await read().catch(() => []);
  const i = optionIndex(
    list.map((o) => o.label),
    value
  );
  if (i === -1) return false;
  if (list[i].selected) return true; // เลือกไว้แล้ว ไม่กดซ้ำ

  const option = options.nth(i);
  for (let attempt = 0; attempt < 2; attempt++) {
    await dropdown.click({ timeout: 3000 }).catch(() => dropdown.evaluate((el) => el.click()).catch(() => {}));
    // รอจนตัวเลือกนั้นกางออก (สูงกว่า 0) — ไม่งั้นกดโดนช่องว่าง
    const until = Date.now() + 3000;
    while (Date.now() < until) {
      const box = await option.boundingBox().catch(() => null);
      if (box && box.height > 0) break;
      await sleep(80);
    }
    await option.click({ timeout: 3000 }).catch(() => {});
    for (let k = 0; k < 15; k++) {
      if (await chosen()) return true;
      await sleep(100);
    }
    // ยังกางค้าง/ไม่ติด — ปิดแล้วลองอีกรอบ
    if ((await dropdown.getAttribute('aria-expanded').catch(() => null)) === 'true') await page.keyboard.press('Escape').catch(() => {});
    await sleep(200);
  }
  return chosen();
}

const gbox = (q) => q.frame.locator(`[data-llk-q="${q.id}"]`);

/** text = ช่องพิมพ์ก่อน แล้วค่อยตัวเลือก · choice = กลับกัน — บนฟอร์มเป็นอีกแบบก็ลองให้ */
async function answer(q, value, prefer) {
  let ok = false;
  try {
    if (q.kind === 'gform') {
      const box = gbox(q);
      ok =
        prefer === 'text'
          ? (await fillText(box, value)) || (await pickChoice(q.page, box, value))
          : (await pickChoice(q.page, box, value)) || (await fillText(box, value));
    } else {
      ok = await answerGeneric(q, value, prefer);
    }
  } catch {
    ok = false;
  }
  if (ok) await markDone(q);
  return ok;
}

// ====== วันเกิด ======

const pad = (n) => String(n).padStart(2, '0');

/**
 * ปี พ.ศ. หรือ ค.ศ. — ดูจากคำใบ้บนช่องก่อน: พ.ศ./ค.ศ., ปปปป (= พ.ศ.) / yyyy (= ค.ศ.),
 * ปีในวันที่ตัวอย่าง (31/12/2540 = พ.ศ.) · ไม่มีคำใบ้: หัวข้อภาษาไทยใช้ พ.ศ. แต่ sure = false ให้เตือนตรวจ
 */
function yearStyle(hint, title) {
  const h = String(hint || '').toLowerCase();
  if (/พ\.?\s?ศ|ปปปป|(^|[^a-z])b\.\s?e\.|\(be\)|buddhist/.test(h)) return { be: true, sure: true };
  if (/ค\.?\s?ศ|yyyy|(^|[^a-z])a\.\s?d\.|\(ad\)|christian|gregorian/.test(h)) return { be: false, sure: true };
  const year = h.match(/(?:^|\D)(19\d\d|20\d\d|24\d\d|25\d\d)(?!\d)/);
  if (year) return { be: Number(year[1]) > 2400, sure: true };
  return { be: isThai(title), sure: false };
}

/**
 * วันเกิดเป็นข้อความตามรูปแบบที่ช่องบอกไว้ (placeholder / pattern / หัวข้อ / วันที่ตัวอย่าง):
 * ลำดับ วัน-เดือน-ปี, ตัวคั่น, ปี พ.ศ./ค.ศ., ปี 2 หลัก · ไม่บอกอะไรเลย = วว/ดด/ปปปป
 * @returns {{ text: string, be: boolean, sure: boolean }}
 */
function birthText(birthDate, hint, title, maxLength = 0) {
  const [y, m, d] = birthDate.split('-').map(Number);
  const h = String(hint || '').toLowerCase();
  const style = yearStyle(h, title);
  const TOKEN = '(dd|วว|mm|ดด|yyyy|ปปปป|yy|ปป)';
  const roleOf = (t) => (/^(dd|วว)$/.test(t) ? 'd' : /^(mm|ดด)$/.test(t) ? 'm' : 'y');
  let order = ['d', 'm', 'y'];
  let sep = '/';
  let shortYear = false;

  const fmt = h.match(new RegExp(`${TOKEN}\\s*([/.\\-])?\\s*${TOKEN}\\s*\\2\\s*${TOKEN}`));
  const roles = fmt ? [fmt[1], fmt[3], fmt[4]].map(roleOf) : [];
  if (fmt && new Set(roles).size === 3) {
    order = roles;
    sep = fmt[2] || '';
    shortYear = [fmt[1], fmt[3], fmt[4]][roles.indexOf('y')].length === 2;
  } else {
    // วันที่ตัวอย่าง เช่น 31/12/2540 หรือ 1997-12-31
    const ex = h.match(/(\d{1,4})\s*([/.\-])\s*(\d{1,2})\s*\2\s*(\d{1,4})/);
    if (ex) {
      sep = ex[2];
      if (ex[1].length === 4) order = ['y', 'm', 'd'];
      else if (Number(ex[3]) > 12 && Number(ex[1]) <= 12) order = ['m', 'd', 'y'];
    } else if (maxLength === 8) {
      sep = ''; // ช่องรับ 8 ตัว = วันที่ติดกันไม่มีตัวคั่น
    }
  }

  const year = String(style.be ? y + 543 : y);
  const parts = { d: pad(d), m: pad(m), y: shortYear ? year.slice(-2) : year };
  return { text: order.map((r) => parts[r]).join(sep), be: style.be, sure: style.sure };
}

const eraLabel = (be) => (be ? 'พ.ศ.' : 'ค.ศ.');

/**
 * รันในหน้าเว็บ — วันเกิดที่แยกเป็น 3 ช่อง (วัน/เดือน/ปี) ข้างช่องที่หาเจอ ติดป้าย data-llk-p
 * คืน null เมื่อไม่ใช่แบบนั้น (เจอช่องอื่นปนหรือจำนวนไม่ใช่ 3)
 */
function markDateParts(el) {
  const SEL = 'select, input[type="text"], input[type="number"], input[type="tel"], input:not([type])';
  document.querySelectorAll('[data-llk-p]').forEach((e) => e.removeAttribute('data-llk-p'));
  let a = el.parentElement;
  for (let up = 0; up < 3 && a; up++, a = a.parentElement) {
    const found = [...a.querySelectorAll(SEL)].filter((e) => !e.disabled);
    if (found.length === 1) continue;
    if (found.length !== 3) return null;
    const parts = found.map((e) => ({
      select: e.tagName === 'SELECT',
      options: e.tagName === 'SELECT' ? [...e.options].map((o) => ({ text: o.text.trim(), value: o.value })) : null,
      hint: [e.name, e.id, e.getAttribute('aria-label'), e.getAttribute('placeholder'), e.labels && e.labels[0] && e.labels[0].innerText]
        .filter(Boolean)
        .join(' ')
        .toLowerCase(),
      maxLength: e.maxLength,
    }));
    // ช่องยาวปกติสามช่องในแถวเดียวกัน (วันเกิด/อายุ/เบอร์) ไม่ใช่วันที่แยกช่อง
    const short = (p) => p.select || (p.maxLength > 0 && p.maxLength <= 4) || /day|month|year|วัน|เดือน|ปี|dd|mm|yy/.test(p.hint);
    if (!parts.every(short)) return null;
    found.forEach((e, i) => e.setAttribute('data-llk-p', String(i)));
    return parts;
  }
  return null;
}

function partRole(p) {
  if (p.options) {
    const texts = p.options.map((o) => o.text);
    if (texts.some((t) => /^\d{4}$/.test(t))) return 'y';
    if (texts.some((t) => monthIndex(t) !== -1)) return 'm';
    const nums = texts.map((t) => parseInt(t, 10)).filter((n) => !Number.isNaN(n));
    if (nums.length >= 28 && Math.max(...nums) === 31) return 'd';
    if (nums.length >= 12 && Math.max(...nums) === 12) return 'm';
  }
  if (/year|ปี|yyyy|yy|พ\.?ศ|ค\.?ศ/.test(p.hint)) return 'y';
  if (/month|เดือน|mm/.test(p.hint)) return 'm';
  if (/day|วัน|dd/.test(p.hint)) return 'd';
  return null;
}

/** @returns {Promise<{ ok: boolean, guessed?: boolean, be?: boolean }>} guessed = เดาปี พ.ศ./ค.ศ. ในช่องพิมพ์ */
async function fillDateParts(q, parts, [y, m, d], title) {
  let roles = parts.map(partRole);
  for (const r of ['d', 'm', 'y']) {
    if (!roles.includes(r)) roles[roles.indexOf(null)] = r;
  }
  if (new Set(roles).size !== 3) roles = ['d', 'm', 'y'];

  const style = yearStyle(`${parts.map((p) => p.hint).join(' ')} ${title}`, title);
  let guessed = false;
  for (const [i, part] of parts.entries()) {
    const loc = q.frame.locator(`[data-llk-p="${i}"]`);
    const role = roles[i];
    if (part.select) {
      // ข้อความที่เห็นก่อน (value บางเว็บนับเดือนจาก 0) — ปีในรายการเป็น พ.ศ. หรือ ค.ศ. ก็เจอ
      const hit = (s) => {
        const n = parseInt(s, 10);
        if (role === 'd') return n === d;
        if (role === 'm') return monthIndex(s) === m - 1 || n === m;
        return n === y || n === y + 543;
      };
      let idx = part.options.findIndex((o) => hit(o.text));
      if (idx === -1) idx = part.options.findIndex((o) => hit(o.value));
      if (idx === -1 || !(await selectIndex(loc, idx))) return { ok: false };
    } else {
      let text = role === 'd' ? pad(d) : role === 'm' ? pad(m) : String(style.be ? y + 543 : y);
      if (role === 'y' && part.maxLength === 2) text = text.slice(-2);
      if (role === 'y' && !style.sure) guessed = true;
      if (!(await setValue(loc, text))) return { ok: false };
    }
  }
  return { ok: true, guessed, be: style.be };
}

/**
 * ช่องที่มีปฏิทินของ flatpickr / bootstrap-datepicker (รวมรุ่นไทย พ.ศ.) / jQuery UI / DateTimePicker —
 * ตั้งผ่านตัวปฏิทินเอง มันรู้รูปแบบและปี พ.ศ./ค.ศ. ของมันเอง และค่าไม่เด้งกลับตอนออกจากช่อง
 * @returns {Promise<boolean>} true = ตั้งแล้วและช่องมีค่า
 */
async function setByPicker(loc, birthDate) {
  const ok = await loc
    .evaluate((el, iso) => {
      const [y, m, d] = iso.split('-').map(Number);
      const date = new Date(y, m - 1, d);
      // flatpickr แบบ altInput: ช่องที่เห็นเป็นช่องใหม่ ตัวปฏิทินอยู่กับช่องจริงที่ซ่อนข้าง ๆ
      const near = [el, el.previousElementSibling, el.nextElementSibling, ...(el.parentElement ? el.parentElement.querySelectorAll('input') : [])];
      const fp = near.map((e) => e && e._flatpickr).find(Boolean);
      if (fp) {
        fp.setDate(date, true);
        return true;
      }
      const $ = window.jQuery;
      if (!$ || !$.fn) return false;
      for (const target of [el, el.closest('.input-group.date, .date')].filter(Boolean)) {
        const $t = $(target);
        try {
          if ($.fn.datepicker && ($t.data('datepicker') || $t.hasClass('hasDatepicker'))) {
            $t.datepicker('setDate', date);
            $(el).trigger('change');
            return true;
          }
          const dtp = $t.data('DateTimePicker');
          if (dtp) {
            dtp.date(date);
            return true;
          }
        } catch {
          // ปฏิทินรุ่นที่ API ไม่ตรง — ตกไปพิมพ์เอง
        }
      }
      return false;
    }, birthDate)
    .catch(() => false);
  return ok && (await loc.inputValue().catch(() => 'x')) !== '';
}

/** คำใบ้รูปแบบวันที่ของช่อง — placeholder / pattern / รูปแบบของปฏิทิน / ค่าที่มีอยู่ */
async function dateHint(loc) {
  return loc
    .evaluate((e) => ({
      hint: ['placeholder', 'aria-label', 'title', 'pattern', 'data-date-format', 'data-format', 'data-inputmask', 'name', 'id']
        .map((a) => e.getAttribute(a) || '')
        .concat(e.value || '')
        .join(' '),
      maxLength: e.maxLength > 0 ? e.maxLength : 0,
      readOnly: !!e.readOnly,
    }))
    .catch(() => ({ hint: '', maxLength: 0, readOnly: false }));
}

// ====== ปฏิทินที่เด้งขึ้นมา (DatePicker) — กดเลือกเหมือนคน ======

/**
 * รันในหน้าเว็บ (ห้ามอ้างตัวแปรข้างนอก) — หา/ขับปฏิทินที่เด้งขึ้นมา
 *   mode 'mark'   ติดป้ายปฏิทินที่เห็นอยู่ก่อนกดช่อง (ปฏิทินวันว่างบนหน้า ไม่ใช่ตัวที่เพิ่งเด้ง)
 *   mode 'probe'  มีปฏิทินใหม่เด้งอยู่ไหม
 *   mode 'drive'  เลื่อนไปเดือน/ปีของวันที่ y-m-d (dropdown ปี/เดือน → ปุ่มลูกศรทีละปี/ทีละเดือน
 *                 → กดหัวปฏิทินเลือกปี) แล้วคลิกวัน (+ ปุ่ม "ตกลง" ถ้ามี) · ปฏิทิน พ.ศ./ค.ศ. ดูจากหัวปฏิทิน
 * คืน 'ok' หรือเหตุที่ทำไม่ได้
 */
async function calendarTool({ mode, y, m, d }) {
  const TH = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
  const THS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
  const EN = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
  const NAMES = [];
  for (let i = 0; i < 12; i++) {
    NAMES.push([TH[i], i + 1], [THS[i], i + 1], [THS[i].replace(/\./g, ''), i + 1], [EN[i], i + 1], [EN[i].slice(0, 3), i + 1]);
  }
  NAMES.sort((a, b) => b[0].length - a[0].length);
  const clean = (s) => String(s || '').replace(/\s+/g, ' ').trim();
  const digits = (s) => String(s).replace(/[๐-๙]/g, (c) => String(c.charCodeAt(0) - 0x0e50));
  const cls = (e) => (e && typeof e.className === 'string' ? e.className : '');
  const shown = (el) => {
    if (!el || !el.getBoundingClientRect) return false;
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden' || Number(cs.opacity) === 0) return false;
    const r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0;
  };
  const tick = () => new Promise((r) => requestAnimationFrame(() => setTimeout(r, 25)));
  // รอจนปฏิทินหยุดขยับ (ไม่มีอะไรเปลี่ยนใน DOM นาน quiet ms) — ระหว่างแอนิเมชันเลื่อนเดือน (Vuetify/Quasar/
  // Element) เดือนเก่ากับเดือนใหม่ซ้อนกันอยู่ อ่านหัวปฏิทินผิด/กดวันโดนเดือนที่กำลังเลื่อนออก
  // ดูแค่กรอบรอบ ๆ ปฏิทิน ไม่ใช่ทั้งหน้า (หน้าเว็บที่มีนาฬิกา/สไลด์ขยับตลอดจะไม่มีวันนิ่ง)
  const settle = (node, quiet = 120, max = 1500) =>
    new Promise((resolve) => {
      let target = node && node.isConnected ? node : null;
      for (let i = 0; i < 2 && target && target.parentElement && target.parentElement !== document.body; i++) target = target.parentElement;
      if (!target) return resolve();
      let timer = null;
      const obs = new MutationObserver(() => {
        clearTimeout(timer);
        timer = setTimeout(done, quiet);
      });
      const cap = setTimeout(() => done(), max);
      function done() {
        obs.disconnect();
        clearTimeout(timer);
        clearTimeout(cap);
        resolve();
      }
      obs.observe(target, { subtree: true, childList: true, attributes: true, characterData: true });
      timer = setTimeout(done, quiet);
    });
  // กดแบบคน: เลื่อนเมาส์เข้า → กด → ปล่อย → click ที่กลางช่อง (บางชุดจำช่องที่เมาส์ชี้ตอน mouseover แล้วเลือกช่องนั้น
  // ตอนปล่อย — Air Datepicker กดโดยไม่ชี้ก่อนได้ปีผิด)
  const press = (el) => {
    const r = el.getBoundingClientRect();
    const at = { bubbles: true, cancelable: true, view: window, clientX: r.left + r.width / 2, clientY: r.top + r.height / 2, button: 0 };
    const P = typeof PointerEvent === 'function' ? PointerEvent : MouseEvent;
    const fire = (Type, type, extra = {}) => el.dispatchEvent(new Type(type, { ...at, ...extra }));
    fire(P, 'pointerover', { pointerType: 'mouse' });
    fire(MouseEvent, 'mouseover');
    fire(P, 'pointerenter', { pointerType: 'mouse', bubbles: false });
    fire(MouseEvent, 'mouseenter', { bubbles: false });
    fire(P, 'pointermove', { pointerType: 'mouse' });
    fire(MouseEvent, 'mousemove');
    fire(P, 'pointerdown', { pointerType: 'mouse', buttons: 1, isPrimary: true });
    fire(MouseEvent, 'mousedown', { buttons: 1 });
    fire(P, 'pointerup', { pointerType: 'mouse', isPrimary: true });
    fire(MouseEvent, 'mouseup');
    el.click();
  };
  const dayOf = (e) => {
    const t = digits(clean(e.textContent));
    return /^\d{1,2}$/.test(t) && +t >= 1 && +t <= 31 ? +t : 0;
  };
  // ช่องวันที่ = element ล่างสุดที่ข้อความเป็นเลข 1-31
  const dayCells = (root) =>
    [...root.querySelectorAll('td, button, a, span, div, li, [role="gridcell"]')].filter(
      (e) => dayOf(e) && ![...e.children].some((c) => clean(c.textContent) === clean(e.textContent)) && shown(e)
    );
  // กริดเดือน = กรอบเล็กสุดที่มีวันที่ครบ 1-28 · กรอบปฏิทิน = ขึ้นไปจนเจอชื่อเดือน/ปีที่หัว
  const calendars = (scope = document.body) => {
    const days = new Map();
    for (const c of dayCells(scope)) {
      let a = c.parentElement;
      for (let up = 0; up < 8 && a && a !== document.body && (scope === document.body || scope.contains(a)); up++, a = a.parentElement) {
        if (!days.has(a)) days.set(a, new Set());
        days.get(a).add(dayOf(c));
      }
    }
    const full = [...days.keys()].filter((a) => days.get(a).size >= 28);
    const grids = full.filter((a) => !full.some((b) => b !== a && a.contains(b)));
    return grids.map((grid) => {
      let root = grid;
      for (let up = 0; up < 6 && !header({ root, grid }) && root.parentElement && root.parentElement !== document.body; up++) {
        root = root.parentElement;
      }
      return { root, grid };
    });
  };
  // ข้อความหัวปฏิทิน = ข้อความในกรอบ ยกเว้นเลขวันที่ในกริด (หัวอยู่ใน <thead> ของตารางเดียวกันก็อ่านได้)
  const headText = ({ root, grid }) => {
    const parts = [];
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let n;
    while ((n = walker.nextNode())) {
      const t = clean(n.textContent);
      // dropdown เดือน/ปีในหัวปฏิทิน: นับเฉพาะตัวที่เลือกอยู่ (ข้างล่าง) ไม่ใช่ทุกตัวเลือก
      if (n.parentElement && n.parentElement.closest('select')) continue;
      // มุมมองที่ซ่อนอยู่ (หน้าเลือกปี/เดือนที่ Air Datepicker เก็บไว้ใน DOM) ไม่ใช่หัวปฏิทิน
      if (n.parentElement && n.parentElement.checkVisibility && !n.parentElement.checkVisibility()) continue;
      if (t && !(grid.contains(n) && /^[\d๐-๙]{1,2}$/.test(t))) parts.push(t);
    }
    for (const sel of root.querySelectorAll('select')) {
      if (sel.selectedIndex >= 0) parts.unshift(clean(sel.options[sel.selectedIndex].text));
    }
    return clean(digits(parts.join(' '))).toLowerCase();
  };
  function header(cal) {
    const t = headText(cal);
    const year = t.match(/(?<!\d)(1[89]\d\d|2[0-6]\d\d)(?!\d)/);
    let month = 0;
    let at = Infinity;
    for (const [name, i] of NAMES) {
      const k = t.indexOf(name.toLowerCase());
      if (k !== -1 && k < at) {
        at = k;
        month = i;
      }
    }
    return year && month ? { y: +year[1], m: month } : null;
  }
  const fresh = () => calendars().filter((c) => !c.root.closest('[data-llk-cal-old]') && !c.grid.closest('[data-llk-cal-old]'));
  // ระหว่างเลื่อนเดือน หาเฉพาะในกรอบปฏิทินเดิม (ทั้งหน้าช้า) — หลุดค่อยหาใหม่ทั้งหน้า
  let scope = null;
  const current = () => {
    if (scope && scope.isConnected) {
      const inside = calendars(scope)[0];
      if (inside && header(inside)) return inside;
    }
    const c = fresh()[0];
    scope = c ? c.root : null;
    return c;
  };

  if (mode === 'mark') {
    document.querySelectorAll('[data-llk-cal-old]').forEach((e) => e.removeAttribute('data-llk-cal-old'));
    calendars().forEach((c) => c.root.setAttribute('data-llk-cal-old', '1'));
    return 'ok';
  }
  if (mode === 'probe') return fresh().length > 0 ? 'ok' : 'none';
  if (mode === 'count') return String(calendars().length);

  // ---- drive ----
  const outsideGrid = (cal, e) => !cal.grid.contains(e);
  // ปุ่มที่ไม่มีตัวหนังสือ (ลูกศรเป็นรูป) บอกทางไว้ใน data-action / data-handler (Air Datepicker, jQuery UI)
  const label = (e) =>
    clean(
      `${e.getAttribute('aria-label') || ''} ${e.getAttribute('title') || ''} ${e.getAttribute('data-action') || ''} ${e.getAttribute('data-handler') || ''} ${e.getAttribute('data-direction') || ''} ${cls(e)} ${e.textContent || ''}`
    ).toLowerCase();
  const navButtons = (cal) => {
    const els = [...cal.root.querySelectorAll('button, a, [role="button"], th, span, i, div')].filter(
      (e) => shown(e) && outsideGrid(cal, e) && clean(e.textContent).length <= 12
    );
    // ปุ่มจริงก่อน (button/a/role=button) แล้วค่อย span/i ที่ทำหน้าที่ปุ่ม
    const rank = (e) => (e.matches('button, a, [role="button"]') ? 0 : 1);
    els.sort((a, b) => rank(a) - rank(b));
    const find = (re, texts, not = null) => els.find((e) => e !== not && (re.test(label(e)) || texts.includes(clean(e.textContent))));
    const prevYear = find(/(prev|previous|ก่อน|ย้อน)[^a-z]{0,3}(year|ปี)|super-prev|d-arrow-left|double-left|years-previous|prev-year|year-prev|chevron-double-left|angles-left|angle-double-left/i, ['«', '<<', '⟪', '⏪']);
    const nextYear = find(/(next|ถัดไป)[^a-z]{0,3}(year|ปี)|super-next|d-arrow-right|double-right|years-next|next-year|year-next|chevron-double-right|angles-right|angle-double-right/i, ['»', '>>', '⟫', '⏩']);
    const prevMonth = find(/(^|[^a-z])(prev|previous)([^a-z]|$)|ก่อนหน้า|ย้อน|เดือนก่อน|arrow-left|chevron-left|angle-left|navigation--previous|caret-left|icon-prev/i, ['‹', '<', '←', '◀', '❮', '〈', '⟨'], prevYear);
    const nextMonth = find(/(^|[^a-z])next([^a-z]|$)|ถัดไป|เดือนหน้า|arrow-right|chevron-right|angle-right|navigation--next|caret-right|icon-next/i, ['›', '>', '→', '▶', '❯', '〉', '⟩'], nextYear);
    return {
      prevYear,
      nextYear,
      prevMonth,
      nextMonth,
    };
  };
  // dropdown ปี/เดือนในปฏิทิน (jQuery UI changeYear, react-datepicker showYearDropdown ฯลฯ)
  const setSelects = (cal, ty) => {
    const sels = [...cal.root.querySelectorAll('select')];
    const yearSel = sels.find((s) => [...s.options].filter((o) => /^\d{4}$/.test(digits(clean(o.text)))).length >= s.options.length / 2);
    const monthSel = sels.find((s) => s !== yearSel && s.options.length >= 12 && s.options.length <= 13);
    if (!yearSel && !monthSel) return false;
    const fire = (s) => ['input', 'change'].forEach((t) => s.dispatchEvent(new Event(t, { bubbles: true })));
    if (yearSel) {
      const years = [...yearSel.options].map((o) => +digits(clean(o.text)) || +o.value);
      const want = years.some((v) => v > 2400) ? ty : ty > 2400 ? ty - 543 : ty;
      // ไม่มีปีนั้นในรายการ (บางเว็บให้เลือกแค่ ±10 ปี) — ไปปีที่ใกล้ที่สุด แล้วค่อยกดลูกศรต่อ
      let best = 0;
      years.forEach((v, i) => {
        if (Math.abs(v - want) < Math.abs(years[best] - want)) best = i;
      });
      if (yearSel.selectedIndex !== best) {
        yearSel.selectedIndex = best;
        fire(yearSel);
      }
    }
    if (monthSel) {
      const opts = [...monthSel.options];
      let i = opts.findIndex((o) => NAMES.some(([name, k]) => k === m && clean(o.text).toLowerCase().startsWith(name.toLowerCase())));
      if (i === -1) i = opts.length === 12 ? m - 1 : m; // 13 ตัว = มี "เลือกเดือน" นำหน้า
      if (monthSel.selectedIndex !== i) {
        monthSel.selectedIndex = i;
        fire(monthSel);
      }
    }
    return true;
  };
  // กดหัวปฏิทิน (ปี) → มุมมองเลือกปี → คลิกปี → คลิกเดือน (Element / Ant / MUI / vuepic / Vuetify / Quasar / Air)
  // รอให้นิ่งทุกครั้งหลังกด — รายการปีมักเลื่อนเข้ามาเป็นแอนิเมชัน กดต่อทันทีจะไม่เจอปี/กดโดนของเก่า
  const innermost = (e) => ![...e.children].some((c) => clean(c.textContent) === clean(e.textContent));
  const headerJump = async (cal, cur, ty) => {
    const box = cal.root;
    const area = () => (box.isConnected ? box : document.body);
    // ตัวในสุดที่มีเลขปี (หัวที่แยก เดือน | ปี — กดที่ปีถึงจะได้มุมมองเลือกปี)
    const yearTitle = (root) =>
      [...root.querySelectorAll('button, span, div, a, th, i, b, strong')]
        .filter((e) => {
          // ตัวในสุดเท่านั้น — กล่องนำทางทั้งก้อนก็มีข้อความ "2026" เท่ากัน (ลูกศรเป็นรูป ไม่มีตัวหนังสือ) กดกล่องไม่มีผล
          if (!shown(e) || !innermost(e) || (cal.grid.isConnected && cal.grid.contains(e))) return false;
          const t = digits(clean(e.textContent));
          return /(?<!\d)(1[89]\d\d|2[0-6]\d\d)(?!\d)/.test(t) && t.length <= 20;
        })
        .sort((a, b) => clean(a.textContent).length - clean(b.textContent).length || a.getBoundingClientRect().top - b.getBoundingClientRect().top)[0];
    const yearEl = yearTitle(cal.root);
    if (!yearEl) return false;
    press(yearEl);
    await settle(area());
    let repressed = false;
    for (let hop = 0; hop < 20; hop++) {
      const pick = [...area().querySelectorAll('td, button, span, div, a, li')].find(
        (e) => shown(e) && digits(clean(e.textContent)) === String(ty) && innermost(e)
      );
      if (pick) {
        // รายการปีที่เลื่อนได้ (Vuetify) — เลื่อนให้ปีนั้นอยู่ในจอก่อนกด
        pick.scrollIntoView({ block: 'nearest' });
        press(pick);
        await settle(area());
        const monthEl = [...area().querySelectorAll('td, button, span, div, a, li')].find(
          (e) =>
            shown(e) &&
            clean(e.textContent).length <= 12 &&
            NAMES.some(([name, k]) => k === m && clean(e.textContent).toLowerCase() === name.toLowerCase()) &&
            innermost(e) &&
            !(cal.grid.isConnected && cal.grid.contains(e))
        );
        if (monthEl) {
          press(monthEl);
          await settle(area());
        }
        return true;
      }
      const texts = [...area().querySelectorAll('button, span, div, th')].map((e) => digits(clean(e.textContent)));
      const range = texts.map((t) => t.match(/^(\d{4})\s*[-–]\s*(\d{4})$/)).find(Boolean);
      // ยังเป็นมุมมองเดือนของปีเดียว (Air / Element: กดหัวครั้งแรกได้รายการเดือน) — กดหัวอีกครั้งให้ได้รายการปี
      const yearsShown = new Set(texts.filter((t) => /^(1[89]\d\d|2[0-6]\d\d)$/.test(t))).size;
      if (!range && yearsShown <= 1 && !repressed) {
        repressed = true;
        const again = yearTitle(area());
        if (again) {
          press(again);
          await settle(area());
          continue;
        }
      }
      // มุมมองทีละสิบ/ยี่สิบปี — กดย้อน/ถัดไปจนเห็นปีนั้น
      const shownYears = texts.filter((t) => /^(1[89]\d\d|2[0-6]\d\d)$/.test(t)).map(Number);
      const low = range ? +range[1] : shownYears.length ? Math.min(...shownYears) : cur.y;
      const now = { root: area(), grid: document.createElement('div') };
      const btn = navButtons(now);
      const goBack = ty < low;
      const step = btn && (goBack ? btn.prevYear || btn.prevMonth : btn.nextYear || btn.nextMonth);
      if (!step) return false;
      press(step);
      await settle(area());
    }
    return false;
  };

  // ยังเลื่อนอยู่ = มีกริดเดือนมากกว่าหนึ่ง หรือหัวปฏิทินมีชื่อเดือน/ปีปนกันหลายตัว
  const busy = () => {
    const cal = current();
    if (!cal || calendars(scope || document.body).length > 1) return true;
    const t = headText(cal);
    const months = new Set(NAMES.filter(([name]) => t.includes(name.toLowerCase())).map(([, i]) => i));
    const years = new Set(t.match(/(?<!\d)(1[89]\d\d|2[0-6]\d\d)(?!\d)/g) || []);
    return months.size > 1 || years.size > 1;
  };
  {
    const first = current();
    await settle(first && first.root);
  }

  const deadline = Date.now() + 25000;
  let selectsUseful = true;
  let selectGap = Infinity;
  let triedJump = false;
  let yearBroken = false;
  let lastGap = Infinity;
  let lastKey = '';
  let same = 0;
  for (let step = 0; step < 1500; step++) {
    if (Date.now() > deadline) return 'timeout';
    const cal = current();
    if (!cal) return 'lost';
    const cur = header(cal);
    if (!cur) return 'no-header';
    const ty = cur.y > 2400 ? y + 543 : y;
    const gap = ty * 12 + m - (cur.y * 12 + cur.m);
    if (gap === 0) break;
    const key = `${cur.y}-${cur.m}`;
    same = key === lastKey ? same + 1 : 0;
    lastKey = key;
    if (same >= 4) return 'stuck';
    // dropdown ปี/เดือน — ใช้ต่อตราบที่ยังเข้าใกล้ขึ้น (รายการปีที่มีแค่ ±10 ปีจะขยับตามทุกครั้งที่เลือก)
    if (selectsUseful && Math.abs(gap) < selectGap && setSelects(cal, ty)) {
      selectGap = Math.abs(gap);
      await tick();
      continue;
    }
    selectsUseful = false;
    const b = navButtons(cal);
    if (Math.abs(gap) >= lastGap && lastGap >= 12) yearBroken = true; // ปุ่มปีกระโดดทีละสิบปี — เลิกใช้
    let btn = null;
    // ห่างหลายปี: กดหัวปฏิทินไปเลือกปีตรง ๆ ก่อน — เร็วกว่ากดลูกศรทีละปี (ทีละแอนิเมชัน) หลายสิบครั้ง
    if (Math.abs(gap) >= 24 && !triedJump) {
      triedJump = true;
      if (await headerJump(cal, cur, ty)) {
        await settle(scope);
        continue;
      }
    }
    if (Math.abs(gap) >= 12 && !yearBroken) btn = gap < 0 ? b.prevYear : b.nextYear;
    btn = btn || (gap < 0 ? b.prevMonth : b.nextMonth);
    if (!btn) return 'no-buttons';
    lastGap = Math.abs(gap) >= 12 && btn === (gap < 0 ? b.prevYear : b.nextYear) ? Math.abs(gap) : Infinity;
    press(btn);
    // รอแค่จนหัวปฏิทินเปลี่ยน (ปกติเฟรมเดียว) ไม่ต้องรอนานทุกครั้ง — ย้อนไป 30 ปีทีละเดือนก็ไม่กี่วินาที
    for (let f = 0; f < 20; f++) {
      await new Promise((r) => requestAnimationFrame(r));
      const now = current();
      const h = now && header(now);
      if (!h || `${h.y}-${h.m}` !== key) break;
    }
    if (busy()) await settle(scope);
  }

  await settle(scope, 150);
  const cal = current();
  if (!cal) return 'lost';
  const OUT = /(^|[\s_-])(off|old|new|other|outside|prev|next|disabled|not-current|adjacent|notinmonth|muted|overflow|grayed|gray|is-other|offset)([\s_-]|$)/i;
  const IN = /in-view|current-month|this-month|curmonth|in-month/i;
  const near = (c) => {
    const list = [];
    for (let e = c, i = 0; e && i < 3 && e !== cal.grid; e = e.parentElement, i++) list.push(e);
    return list;
  };
  let pool = dayCells(cal.grid).filter((c) => dayOf(c) === d);
  pool = pool.filter((c) => !near(c).some((e) => OUT.test(cls(e)) || e.getAttribute('aria-disabled') === 'true' || e.hasAttribute('disabled')));
  const inView = pool.filter((c) => near(c).some((e) => IN.test(cls(e))));
  if (inView.length) pool = inView;
  if (!pool.length) return 'no-day';
  // วันเดียวกันสองช่องที่ไม่ได้ติดป้าย (ท้ายเดือนก่อน/ต้นเดือนหน้า): วันต้นเดือนเอาตัวแรก ปลายเดือนเอาตัวสุดท้าย
  press(d <= 15 ? pool[0] : pool[pool.length - 1]);
  await tick();
  const after = current();
  if (after) {
    // ปุ่มยืนยันมักอยู่แถวล่างนอกกรอบปฏิทิน (vue-datepicker "Select") — หาในกล่องที่ครอบออกไปอีกนิด
    // ไล่ออกทีละชั้นจนเจอ แต่ไม่เกินกล่องเล็ก ๆ รอบปฏิทิน (ไม่ไปโดนปุ่ม "เลือก"/"ยืนยัน" ของฟอร์ม)
    const CONFIRM = /^(ตกลง|ok|done|เลือก|ยืนยัน|apply|set|select|choose|confirm|เสร็จ|เสร็จสิ้น|ใช้)$/i;
    let ok = null;
    for (let box = after.root, i = 0; box && box !== document.body && i < 8; box = box.parentElement, i++) {
      if (i > 0 && (box.textContent || '').length > 1500) break;
      ok = [...box.querySelectorAll('button, a, [role="button"]')].find((e) => shown(e) && CONFIRM.test(clean(e.textContent)));
      if (ok) break;
    }
    if (ok) {
      press(ok);
      await tick();
    }
  }
  return 'ok';
}

/**
 * กดช่องให้ปฏิทินเด้ง แล้วเลือกวันที่ในปฏิทิน
 * @returns {Promise<'ok'|'no-calendar'|'failed'>} no-calendar = กดแล้วไม่มีปฏิทินโผล่
 */
async function pickFromCalendar(q, iso) {
  const el = ctl(q);
  const frame = q.frame;
  const [y, m, d] = iso.split('-').map(Number);
  // ปฏิทินที่ยังค้าง/กำลังปิดจากรอบก่อน (พิมพ์วันที่แล้วออกจากช่อง) — ปิดก่อน ไม่งั้นถูกจำเป็นปฏิทินเก่าของหน้า
  // แล้วพอกดช่อง ปฏิทินตัวเดิมเปิดกลับมาก็ไม่ถูกนับว่าเด้งขึ้นใหม่
  if (Number(await within(frame.evaluate(calendarTool, { mode: 'count' }), FRAME_MS, '0')) > 0) {
    await closePopups(frame);
    await sleep(450);
  }
  await within(frame.evaluate(calendarTool, { mode: 'mark' }), FRAME_MS);
  const opened = async () => {
    for (let t = 0; t < 8; t++) {
      await sleep(150);
      if ((await within(frame.evaluate(calendarTool, { mode: 'probe' }), FRAME_MS, 'none')) === 'ok') return true;
    }
    return false;
  };
  await el.click({ timeout: 3000 }).catch(() => el.evaluate((e) => (e.focus(), e.click())).catch(() => {}));
  if (!(await opened())) {
    // บางเว็บเปิดปฏิทินจากไอคอนข้างช่อง ไม่ใช่ตัวช่อง
    const icon = await within(
      el.evaluate((e) => {
        document.querySelectorAll('[data-llk-cal-btn]').forEach((x) => x.removeAttribute('data-llk-cal-btn'));
        for (let p = e.parentElement, i = 0; p && i < 3; p = p.parentElement, i++) {
          const b = [...p.querySelectorAll('button, [role="button"], .input-group-text, .input-group-addon, .input-group-append, [class*="icon"], i, svg')].find(
            (x) => x !== e && !x.contains(e)
          );
          if (b) {
            b.setAttribute('data-llk-cal-btn', '1');
            return true;
          }
        }
        return false;
      }),
      FRAME_MS,
      false
    );
    if (!icon) return 'no-calendar';
    await frame.locator('[data-llk-cal-btn]').first().click({ timeout: 3000 }).catch(() => {});
    if (!(await opened())) return 'no-calendar';
  }
  const res = await within(frame.evaluate(calendarTool, { mode: 'drive', y, m, d }), 30000, 'timeout');
  if ((await within(frame.evaluate(calendarTool, { mode: 'probe' }), FRAME_MS, 'none')) === 'ok') await closePopups(frame);
  return res === 'ok' ? 'ok' : 'failed';
}

/**
 * วันที่ในช่องตอนนี้ตรงกับที่ต้องการไหม (อ่านกลับหลังกรอก — เว็บที่ไม่รับค่าจะล้างทิ้ง/ยังเป็นค่าเดิม)
 * @returns {Promise<'ok'|'unsure'|'wrong'|'empty'>} unsure = มีค่าแต่อ่านรูปแบบไม่ออก
 */
async function dateStuck(loc, iso) {
  await sleep(200);
  const value = await loc.inputValue().catch(() => '');
  if (!value.trim()) return 'empty';
  const [y, m, d] = iso.split('-').map(Number);
  const found = datesIn(value);
  if (!found.length) {
    // เดือน/วัน/ปี แบบอเมริกัน (03/14/1995) — datesIn อ่านเป็นวัน/เดือนไม่ได้เพราะไม่มีเดือน 14
    const us = value.match(/(?<!\d)(\d{1,2})[/.-](\d{1,2})[/.-](\d{2}|\d{4})(?!\d)/);
    if (us && +us[1] === m && +us[2] === d && yearMatches(us[3], y)) return 'ok';
    return 'unsure';
  }
  return found.some((x) => sameDay(x, [y, m, d]) || (x.d === m && x.m === d && yearMatches(x.y, y))) ? 'ok' : 'wrong';
}

/** พิมพ์วันที่ทีละตัวเหมือนคน แล้วออกจากช่องด้วย Tab — ไม่กด Enter (Enter ในฟอร์ม = ส่งฟอร์ม) */
async function typeDate(loc, text) {
  await loc.click({ timeout: 3000 }).catch(() => loc.focus().catch(() => {}));
  await loc.fill('', { timeout: 3000 }).catch(() => {});
  if (loc.pressSequentially) await loc.pressSequentially(text, { delay: 10, timeout: 5000 }).catch(() => {});
  else await loc.type(text, { delay: 10 }).catch(() => {});
  await loc.press('Tab').catch(() => {});
}

/** Google Form: ช่องวันที่ของ Chrome · ช่อง วัน/เดือน(/ปี) แยก (ค.ศ. เสมอ) · ข้อพิมพ์ข้อความ (ดูรูปแบบจากหัวข้อ) */
async function fillGoogleBirthDate(q, birthDate, warnings) {
  const box = gbox(q);
  const dateInput = box.locator('input[type="date"]').first();
  if ((await dateInput.count()) > 0) {
    await dateInput.fill(birthDate); // input date ของ Chrome รับ YYYY-MM-DD เสมอ ไม่ว่าจะแสดงแบบไหน
    return null;
  }

  // บางเครื่องแสดงช่องวัน/เดือน/ปีแยกกัน — อ่านป้ายกำกับของแต่ละช่องเพื่อไม่สลับลำดับ
  const parts = box.locator('input[type="text"], input[type="number"], input[type="tel"]');
  const labels = await parts
    .evaluateAll((els) => els.map((el) => `${el.getAttribute('aria-label') || ''} ${el.getAttribute('placeholder') || ''}`.toLowerCase()))
    .catch(() => []);
  const isPart = (l) => /วัน|เดือน|ปี|day|month|year|dd|mm|yyyy/.test(l);
  if (labels.length >= 2 && labels.filter(isPart).length >= 2) {
    const [y, m, d] = birthDate.split('-');
    const find = (re, fallback) => {
      const i = labels.findIndex((l) => re.test(l));
      return i === -1 ? fallback : i;
    };
    await parts.nth(find(/วัน|day|dd/, 0)).fill(d);
    await parts.nth(find(/เดือน|month|mm/, 1)).fill(m);
    if (labels.length >= 3) await parts.nth(find(/ปี|year|yyyy/, 2)).fill(y);
    return null;
  }

  // ข้อพิมพ์ข้อความธรรมดา — Google ไม่บังคับรูปแบบ ใช้รูปแบบที่หัวข้อ/คำอธิบายบอก (พ.ศ./ค.ศ.)
  const input = box.locator(TEXT_INPUT).first();
  if ((await input.count()) > 0) {
    const description = await box.innerText().catch(() => '');
    const { hint } = await dateHint(input);
    const r = birthText(birthDate, `${q.title} ${description} ${hint}`, q.title);
    await input.fill(r.text);
    if (!r.sure) warnings.push(`วันเกิดกรอกเป็น ${r.text} (${eraLabel(r.be)}) — ตรวจว่าตรงกับรูปแบบที่ฟอร์มต้องการ`);
    return null;
  }
  return 'คำถามวันเกิดไม่มีช่องให้กรอก';
}

/** @returns {Promise<string|null|symbol>} คำเตือน · null = กรอกแล้ว · SKIPPED = มีของคนก่อนอยู่ */
async function fillBirthDate(page, birthDate, warnings) {
  const questions = await scanAll(page);
  const q =
    pick(questions, BIRTH_KEYWORDS, { exclude: BIRTH_EXCLUDE, kinds: ['date', 'text', 'gform'] }) ||
    pick(questions, BIRTH_KEYWORDS, { exclude: BIRTH_EXCLUDE });
  if (!q) {
    return pick(questions, BIRTH_KEYWORDS, { exclude: BIRTH_EXCLUDE, includeDone: true }) ? SKIPPED : 'ไม่พบคำถามวันเกิด';
  }

  if (q.kind === 'gform') {
    const w = await fillGoogleBirthDate(q, birthDate, warnings);
    if (!w) await markDone(q);
    return w;
  }

  const [y, m, d] = birthDate.split('-').map(Number);
  const el = ctl(q);

  if (q.kind === 'date') {
    if (!(await setValue(el, birthDate))) return 'ใส่วันเกิดไม่ได้ — กรอกเอง';
    await markDone(q);
    return null;
  }

  const parts = await el.evaluate(markDateParts).catch(() => null);
  if (parts) {
    const r = await fillDateParts(q, parts, [y, m, d], q.title);
    if (!r.ok) return 'วันเกิดแยกช่อง วัน/เดือน/ปี แต่เลือกให้ไม่ได้ — กรอกเอง';
    if (r.guessed) warnings.push(`ปีเกิดกรอกเป็น ${eraLabel(r.be)} — ตรวจว่าตรงกับที่เว็บต้องการ`);
    await q.frame
      .evaluate(() => document.querySelectorAll('[data-llk-p]').forEach((e) => e.setAttribute('data-llk-done', '1')))
      .catch(() => {});
    await markDone(q);
    return null;
  }

  if (q.kind !== 'text') return 'วันเกิดเป็นช่องเลือกแบบที่สคริปต์ไม่รู้จัก — เลือกเอง';

  const finish = async (note) => {
    if (note) warnings.push(note);
    await markDone(q);
    return null;
  };

  // 1. ปฏิทินที่รู้จัก — ให้ปฏิทินตั้งเอง (รู้ พ.ศ./ค.ศ. ของมันเอง)
  if ((await setByPicker(el, birthDate)) && (await dateStuck(el, birthDate)) !== 'wrong') return finish();

  const { hint, maxLength, readOnly } = await dateHint(el);
  const r = birthText(birthDate, `${q.title} ${hint}`, q.title, maxLength);
  const unsure = r.sure ? null : `วันเกิดกรอกเป็น ${r.text} (${eraLabel(r.be)}) — ตรวจว่าตรงกับรูปแบบที่เว็บต้องการ`;

  // 2. ช่องที่พิมพ์ได้: พิมพ์ทีละตัวแบบคน แล้วอ่านกลับว่าติดไหม (ปฏิทินบางตัวล้างค่าที่พิมพ์ทิ้ง)
  const typeIt = async () => {
    await typeDate(el, r.text);
    const typed = await dateStuck(el, birthDate);
    return typed === 'ok' || (typed === 'unsure' && !q.date);
  };
  // 3. กดเลือกในปฏิทินที่เด้งขึ้นมา (ช่องห้ามพิมพ์ของ Vue/React ที่ใส่ค่าตรง ๆ แล้วเว็บไม่รับ)
  let ui = null;
  const pickIt = async () => {
    ui = await pickFromCalendar(q, birthDate);
    if (ui !== 'ok') return null;
    const picked = await dateStuck(el, birthDate);
    if (picked === 'ok') return 'ok';
    if (picked === 'unsure') return `วันเกิดเลือกจากปฏิทินแล้ว (${await el.inputValue().catch(() => '')}) — ตรวจว่าถูกวัน`;
    return null;
  };
  // ช่องปฏิทินที่ไม่รู้ว่าใช้ พ.ศ. หรือ ค.ศ. — กดเลือกในปฏิทินก่อน (หัวปฏิทินบอกปีของมันเอง)
  // พิมพ์ปีแบบเดาผิดแล้วปฏิทินบางตัวรับไปเลย (พิมพ์ 2538 ได้ ค.ศ. 2538) อ่านกลับก็ยังดูเหมือนถูก
  const calendarFirst = q.date && !r.sure;
  if (calendarFirst) {
    const res = await pickIt();
    if (res) return finish(res === 'ok' ? null : res);
  }
  if (!readOnly && (await typeIt())) return finish(unsure);
  if (!calendarFirst) {
    const res = await pickIt();
    if (res) return finish(res === 'ok' ? null : res);
  }

  // 4. กดแล้วไม่มีปฏิทินโผล่ = ช่องห้ามพิมพ์ธรรมดา — ใส่ค่าตรง ๆ แต่บอกให้ตรวจ (เว็บ Vue/React อาจไม่รับ)
  if (ui === 'no-calendar') {
    if (readOnly && (await setValue(el, r.text)) && (await dateStuck(el, birthDate)) !== 'empty') {
      return finish(`ช่องวันเกิดห้ามพิมพ์ — ใส่ ${r.text} ให้ตรง ๆ ตรวจว่าเว็บรับค่า (ส่งแล้ววันเกิดหาย = เลือกเอง)`);
    }
    if (!readOnly && (await dateStuck(el, birthDate)) !== 'empty') return finish(unsure);
  }
  return 'ช่องวันเกิดเป็นปฏิทินที่สคริปต์เลือกให้ไม่ได้ — เลือกวันเกิดเอง';
}

// ====== อัปโหลดไฟล์ ======

/**
 * Google Form: อัปโหลดผ่านหน้าต่างเลือกไฟล์ของ Google (ใน iframe) — Google เปลี่ยนหน้าตาได้ทุกเมื่อ
 * จึงทำแบบพยายาม ไม่สำเร็จภายใน 20 วินาทีก็ปล่อยให้ลากวางเอง
 */
async function uploadGoogle(page, box, filePath) {
  // รันซ้ำแท็บเดิม — มีไฟล์ชื่อนี้อยู่แล้วไม่อัปซ้ำ
  if ((await box.innerText()).includes(path.basename(filePath))) return null;

  const addButton = box.getByRole('button').filter({ hasText: /เพิ่มไฟล์|Add file/i }).first();
  if ((await addButton.count()) === 0) return 'ไม่พบปุ่ม "เพิ่มไฟล์" (ล็อกอิน Google หรือยัง?)';

  await addButton.click();

  const picker = page.frameLocator('iframe[src*="docs.google.com/picker"]');
  const browse = picker.getByRole('button', { name: /เรียกดู|Browse/i }).first();

  try {
    const [chooser] = await Promise.all([
      page.waitForEvent('filechooser', { timeout: 20000 }),
      browse.click({ timeout: 20000 }),
    ]);
    await chooser.setFiles(filePath);
    // รอให้หน้าต่างเลือกไฟล์ปิดเอง = อัปโหลดเสร็จ
    await page.locator('iframe[src*="docs.google.com/picker"]').waitFor({ state: 'detached', timeout: 60000 });
    return null;
  } catch {
    await page.keyboard.press('Escape').catch(() => {});
    return 'อัปโหลดอัตโนมัติไม่สำเร็จ — ลากไฟล์วางเองในหน้านี้';
  }
}

async function uploadFile(q, filePath) {
  if (q.kind === 'gform') return uploadGoogle(q.page, gbox(q), filePath);
  try {
    await ctl(q).setInputFiles(filePath, { timeout: 10000 });
    return null;
  } catch {
    return 'แนบไฟล์อัตโนมัติไม่สำเร็จ — แนบเองในหน้านี้';
  }
}

// ====== กรอกหนึ่งคน ======

const SKIPPED = Symbol('skipped');
const TYPING_KINDS = ['text', 'gform'];
const CHOICE_KINDS = ['select', 'radio', 'checkbox', 'combobox', 'gform'];

/** วันที่แบบสั้นให้คนอ่าน: 2026-12-13 → 13 ธ.ค. 69 */
function shortThaiDate(ymd) {
  const [y, m, d] = String(ymd).split('-').map(Number);
  return `${d} ${TH_MON[m - 1]} ${String(y + 543).slice(-2)}`;
}

/** ข้อนี้มีคำตอบอยู่แล้วไหม (เลือกไว้เองก่อนรันสคริปต์ / รันซ้ำหน้าเดิม) */
async function hasAnswer(q) {
  return within(
    q.frame.evaluate((id) => {
      const els = document.querySelectorAll(`[data-llk-q="${id}"], [data-llk-c="${id}"]`);
      return [...els].some(
        (el) =>
          el.getAttribute('aria-checked') === 'true' ||
          el.matches('input:checked') ||
          (el.tagName === 'SELECT' && el.selectedIndex > 0) ||
          !!el.querySelector('[aria-checked="true"], input:checked, [role="listbox"] [role="option"][aria-selected="true"]:not([data-value=""])')
      );
    }, q.id),
    FRAME_MS,
    false
  );
}

// ข้อวันกลับ/วันออกจากพื้นที่ — ใช้วันกลับแทนวันไป
const RETURN_TITLE = /กลับ|ออกจาก|วันออก|ขาออก|return|exit|check.?out|departure from/i;

/** ข้อเลือกวันเดินทาง (วงกลม/ติ๊ก/dropdown ที่ตัวเลือกเป็นวันที่) — เลือกวันที่ตรงกับรอบนี้ */
async function fillTripDate(page, data, out) {
  const questions = (await scanAll(page)).filter((q) => !q.done && isDateChoice(q));
  if (questions.length === 0) return false;

  const jobs = [];
  for (const q of questions) {
    if (await hasAnswer(q)) continue; // เลือกไว้แล้ว ไม่เปลี่ยนให้
    const isReturn = RETURN_TITLE.test(q.title || '');
    const date = isReturn ? data.returnDate : data.tripDate;
    jobs.push({ q, date, isReturn });
  }
  if (jobs.length === 0) return true;
  if (!data.tripDate) {
    out.block('เลือกวันเดินทางเอง — data.json ชุดนี้ไม่มีวันเดินทาง (ดาวน์โหลด ZIP ใหม่จากหลังบ้านจะเลือกให้)');
    return true;
  }
  for (const { q, date, isReturn } of jobs) {
    const name = q.title ? `ข้อ "${q.title}"` : 'ข้อเลือกวันที่';
    if (!date) {
      out.block(`${name}: ไม่มีวัน${isReturn ? 'กลับ' : 'เดินทาง'}ในระบบ — เลือกเอง`);
      continue;
    }
    const pick = tripDateOption(q.options, date, isReturn ? null : data.returnDate);
    const when = shortThaiDate(date);
    if (pick.index === -1) {
      out.block(
        pick.reason === 'full'
          ? `${name}: วันที่ ${when} ในฟอร์มเขียนว่าเต็ม/ปิดรับ — ตรวจแล้วเลือกเอง`
          : pick.reason === 'many'
            ? `${name}: มีวันที่ ${when} หลายตัวเลือก — เลือกเอง`
            : `${name}: ไม่มีวันที่ ${when} ให้เลือก — เลือกเอง`
      );
      continue;
    }
    const option = q.options[pick.index];
    if (await answer(q, option, 'choice')) out.done(`วัน${isReturn ? 'กลับ' : 'เดินทาง'} "${option}"`);
    else out.block(`${name}: เลือก "${option}" ไม่ได้ — เลือกเอง`);
  }
  return true;
}

/**
 * กรอกหนึ่งคนลงหน้าที่เปิดอยู่
 *   opts.seen    ข้อที่เจอแล้วในหน้าก่อน ๆ ของฟอร์มหลายหน้า — ไม่หาซ้ำ (ไม่ไปลงข้อหน้าตาคล้ายกันในหน้าหลัง)
 *   opts.report  true = คืนผลแยกประเภท (ฟอร์มหลายหน้า) · ไม่ใส่ = รายการคำเตือนเรียงตามลำดับ (แบบเดิม)
 * ผลแยกประเภท:
 *   warnings  แจ้งไว้ ไม่ต้องหยุด · blockers  ต้องแก้ในหน้านี้ก่อนไปหน้าถัดไป
 *   missing   ข้อที่ไม่เจอในหน้านี้ label → { msg, quiet } (quiet = ไม่เจอทั้งฟอร์มก็ไม่ต้องเตือน)
 *   found     ข้อที่เจอในหน้านี้ · filled  สิ่งที่กรอกให้แล้ว (บอกในหน้าต่างดำ)
 */
async function fillPerson(page, data, opts = {}) {
  const seen = opts.seen || new Set();
  const r = { warnings: [], blockers: [], missing: new Map(), found: new Set(), filled: [] };
  const ordered = [];
  const out = {
    note: (msg) => (r.warnings.push(msg), ordered.push(msg)),
    block: (msg) => (r.blockers.push(msg), ordered.push(msg)),
    miss: (label, msg, quiet = false) => (r.missing.set(label, { msg, quiet }), msg && ordered.push(msg)),
    hit: (label) => r.found.add(label),
    done: (what) => r.filled.push(what),
  };
  const has = (key) => Object.prototype.hasOwnProperty.call(data, key);
  // ข้อที่เจอแต่มีค่าของคนก่อนอยู่แล้ว — ข้ามไว้ ไม่กรอกทับ (เว็บที่มีหลายคนในหน้าเดียว)
  const skipped = [];
  // kinds = ชนิดช่องที่ลองก่อน: ช่องพิมพ์ลงช่องพิมพ์ ตัวเลือกลงช่องเลือก — หัวข้อเหมือนกัน
  // (dropdown คำนำหน้าที่ป้ายเขียนแค่ "ชื่อ" ข้างช่องชื่อ) ไม่เอาชื่อไปใส่ dropdown · ไม่เจอค่อยลองทุกชนิด
  // byValue = ข้อนี้หาจากตัวเลือกได้ด้วย (คำนำหน้า/เพศที่หัวข้อไม่ตรงคำที่หา)
  const find = async (keywords, rule, label, kinds = null, byValue = null) => {
    const questions = await scanAll(page);
    const q =
      (kinds && pick(questions, keywords, { ...rule, kinds })) ||
      pick(questions, keywords, rule) ||
      (byValue ? pickByOptions(questions, byValue) : null);
    if (!q && pick(questions, keywords, { ...rule, includeDone: true })) {
      skipped.push(label);
      return SKIPPED;
    }
    return q;
  };

  // 0. วันเดินทาง — ก่อนข้ออื่น ข้อเลือกวันที่จะได้ไม่ถูกข้ออื่นหยิบไป
  if (!seen.has('วันเดินทาง') && (await fillTripDate(page, data, out))) out.hit('วันเดินทาง');

  // A. ช่องข้อความ
  for (const item of data.textFields || []) {
    const label = item.keyword;
    if (seen.has(label)) continue;
    const q = await find(item.keywords || item.keyword, { require: item.require, exclude: item.exclude }, label, TYPING_KINDS);
    if (q === SKIPPED) continue;
    if (!q) {
      out.miss(label, item.value ? `ไม่พบคำถาม "${label}"` : `ไม่มี "${label}" ในระบบ — กรอกเอง`, !item.value);
      continue;
    }
    out.hit(label);
    if (!item.value) out.block(`ไม่มี "${label}" ในระบบ — กรอกเอง`);
    else if (await answer(q, item.value, 'text')) out.done(label);
    else out.block(`คำถาม "${label}" ใส่ค่าไม่ได้ — กรอกเอง`);
  }

  // B. เบอร์โทร — ของผู้สมัครห้ามมีคำว่าฉุกเฉิน, ของฉุกเฉินต้องมีทั้งคำว่าเบอร์และฉุกเฉิน
  const phones = data.phoneFields || {};
  const phoneSlots = [
    ['applicantPhone', 'เบอร์โทรผู้สมัคร', { exclude: ['ฉุกเฉิน', 'บ้าน', 'emergency', 'แฟกซ์', 'fax'] }],
    ['emergencyPhone', 'เบอร์ผู้ติดต่อฉุกเฉิน', { require: ['ฉุกเฉิน'] }],
  ];
  for (const [key, label, rule] of phoneSlots) {
    if (!(key in phones) || seen.has(label)) continue; // ไม่ได้เลือกตอนดาวน์โหลด / กรอกไปแล้วหน้าก่อน
    const q = await find(PHONE_KEYWORDS, rule, label, TYPING_KINDS);
    if (q === SKIPPED) continue;
    if (!q) {
      out.miss(label, phones[key] ? `ไม่พบช่อง${label}` : `ไม่มี${label}ในระบบ — กรอกเอง`, !phones[key]);
      continue;
    }
    out.hit(label);
    if (!phones[key]) out.block(`ไม่มี${label}ในระบบ — กรอกเอง`);
    else if (await answer(q, phones[key], 'text')) out.done(label);
    else out.block(`ช่อง${label} ใส่ค่าไม่ได้ — กรอกเอง`);
  }

  // C. วันเกิด — ไม่มี key = ไม่ได้เลือก, null = ไม่มีในระบบ
  if (has('birthDate') && !seen.has('วันเกิด')) {
    if (data.birthDate) {
      const notes = [];
      const w = await fillBirthDate(page, data.birthDate, notes);
      if (w === SKIPPED) skipped.push('วันเกิด');
      else if (w === 'ไม่พบคำถามวันเกิด') out.miss('วันเกิด', w);
      else {
        out.hit('วันเกิด');
        if (w) out.block(w);
        else out.done('วันเกิด');
      }
      notes.forEach(out.note);
    } else {
      const q = pick(await scanAll(page), BIRTH_KEYWORDS, { exclude: BIRTH_EXCLUDE });
      if (q) {
        out.hit('วันเกิด');
        out.block('ไม่มีวันเกิดในระบบ — กรอกเอง');
      } else {
        out.miss('วันเกิด', 'ไม่มีวันเกิดในระบบ — กรอกเอง', true);
      }
    }
  }

  // D. ตัวเลือก (คำนำหน้า เพศ ...)
  for (const choice of data.choiceFields || []) {
    const label = choice.keyword;
    if (seen.has(label)) continue;
    const q = await find(
      choice.keywords || choice.keyword,
      { require: choice.require, exclude: choice.exclude },
      label,
      CHOICE_KINDS,
      choice.value || null
    );
    if (q === SKIPPED) continue;
    if (!q) {
      out.miss(label, choice.value ? `ไม่พบคำถาม "${label}"` : `ไม่มี "${label}" ในระบบ — เลือกเอง`, !choice.value);
      continue;
    }
    out.hit(label);
    if (!choice.value) out.block(`ไม่มี "${label}" ในระบบ — เลือกเอง`);
    else if (await answer(q, choice.value, 'choice')) out.done(label);
    else out.block(`"${label}" ไม่มีตัวเลือก "${choice.value}"`);
  }

  // E. ไฟล์แนบ
  if (data.permitSigned === false) out.note('⚠️ ยังไม่ได้เซ็นแบบฟอร์มอุทยาน — อย่าเพิ่งส่ง');

  const uploads = [
    ['idCard', 'idCardFilePath', 'รูปบัตรประชาชน'],
    ['permit', 'permitFilePath', 'แบบฟอร์มอุทยาน'],
  ];
  for (const [kind, key, label] of uploads) {
    if (!has(key) || seen.has(label)) continue; // ไม่ได้เลือกตอนดาวน์โหลด / แนบไปแล้วหน้าก่อน
    // แบบฟอร์มอุทยาน null = ทริปไม่ได้ผูกแบบฟอร์ม — ไม่มีอะไรให้แนบ ไม่ต้องเตือน
    if (kind === 'permit' && !data[key]) continue;
    const q = await find(UPLOAD_KEYWORDS[kind], { upload: true }, label);
    if (q === SKIPPED) continue; // แนบของคนก่อนไว้แล้ว
    if (!q) {
      // ฟอร์มนี้ไม่ได้ขอไฟล์นี้ (หรืออยู่หน้าอื่น)
      out.miss(label, kind === 'idCard' && !data[key] ? 'ไม่มีรูปบัตรประชาชนในระบบ' : null, true);
      continue;
    }
    out.hit(label);
    if (!data[key]) {
      out.block('ไม่มีรูปบัตรประชาชนในระบบ — แนบเอง');
      continue;
    }
    if (kind === 'permit' && data.permitSigned === false) {
      out.block('ยังไม่ได้เซ็นแบบฟอร์มอุทยาน — ยังแนบแบบฟอร์มไม่ได้');
      continue;
    }
    const file = path.resolve(data._dir, data[key]);
    if (!fs.existsSync(file)) {
      out.block(`ไม่พบไฟล์ ${data[key]} (แตก ZIP ครบหรือยัง?) — แนบ${label}เอง`);
      continue;
    }
    if (!AUTO_UPLOAD) {
      out.block(`ลาก ${file} (${label}) วางเอง`);
      continue;
    }
    const w = await uploadFile(q, file);
    if (w) out.block(`${label}: ${w} — ไฟล์อยู่ที่ ${file}`);
    else {
      await markDone(q);
      out.done(label);
    }
  }

  if (skipped.length) {
    out.note(`ข้าม ${skipped.join(', ')} — ช่องเหล่านี้มีข้อมูลของคนก่อนอยู่แล้ว ถ้าจะกรอกทับให้พิมพ์เลขตามด้วย ! (เช่น 3!)`);
  }

  return opts.report ? r : ordered;
}

// ====== หน้าต่างดำ ======

/** ถามหนึ่งบรรทัด — ปิดหน้าต่าง/สิ้นสุด input = "q" */
function ask(message) {
  return new Promise((resolve) => {
    if (!process.stdin.isTTY && process.stdin.readableEnded) return resolve('q');
    process.stdout.write(message);
    process.stdin.resume();
    const onData = (chunk) => {
      process.stdin.off('end', onEnd);
      process.stdin.pause();
      resolve(String(chunk).trim());
    };
    const onEnd = () => {
      process.stdin.off('data', onData);
      resolve('q');
    };
    process.stdin.once('data', onData);
    process.stdin.once('end', onEnd);
  });
}

function waitEnter(message = '\nกด Enter เพื่อปิดหน้าต่างนี้...') {
  return ask(message);
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

const who = (data, i) =>
  `${i + 1}. ${data.name || `คนที่ ${data.id}`}${data.isStaff ? ' (ทีมงาน)' : ''}${data.bookingRef ? ` · ${data.bookingRef}` : ''}`;

function printPeople(people, done) {
  console.log('');
  people.forEach((p, i) => console.log(`   ${done.has(i) ? '✅' : '  '} ${who(p, i)}`));
}

/** ข้อมูลที่ระบบไม่มี — บอกตั้งแต่ก่อนเริ่ม จะได้ตามขอจากลูกทริป/สตาฟก่อนไปถึงหน้าเว็บ */
function printMissing(people) {
  const lines = [];
  const unsigned = [];
  people.forEach((p, i) => {
    const gaps = [
      ...(p.textFields || []).filter((f) => !f.value).map((f) => f.keyword),
      ...Object.entries(p.phoneFields || {}).filter(([, v]) => !v).map(([k]) => (k === 'emergencyPhone' ? 'เบอร์ฉุกเฉิน' : 'เบอร์โทร')),
      ...(Object.prototype.hasOwnProperty.call(p, 'birthDate') && !p.birthDate ? ['วันเกิด'] : []),
      ...(p.choiceFields || []).filter((f) => !f.value).map((f) => f.keyword),
      ...(Object.prototype.hasOwnProperty.call(p, 'idCardFilePath') && !p.idCardFilePath ? ['รูปบัตร'] : []),
    ];
    if (gaps.length) lines.push(`   ${who(p, i)} — ${gaps.join(', ')}`);
    if (p.permitSigned === false) unsigned.push(i + 1);
  });
  if (!lines.length && !unsigned.length) {
    console.log('✅ ข้อมูลในระบบครบทุกคน');
    return;
  }
  if (lines.length) {
    console.log(`\n⚠️ ข้อมูลที่ระบบยังไม่มี ${lines.length} คน (ต้องกรอกเองบนเว็บ):`);
    lines.forEach((l) => console.log(l));
  }
  if (unsigned.length) console.log(`🖊️ ยังไม่เซ็นแบบฟอร์มอุทยาน: คนที่ ${unsigned.join(', ')} — อย่าเพิ่งส่งของคนเหล่านี้`);
}

function printHelp() {
  console.log('\n👉 เปิดหน้าลงทะเบียนในหน้าต่าง Chrome ที่สคริปต์เปิดไว้ (เว็บไหนก็ได้ ไม่ต้องเป็น Google Form)');
  console.log('   แล้วพิมพ์ที่หน้าต่างดำนี้:');
  console.log('     เลขคน เช่น 3      = กรอกคนนั้นลงแท็บที่เปิดดูอยู่ (Enter เฉย ๆ = คนถัดไป)');
  console.log('                         เปิดหลายแท็บได้ — คลิกแท็บไหนใน Chrome ล่าสุด สคริปต์กรอกแท็บนั้น');
  console.log('                         Google Form หลายหน้า: เปิดหน้าแรกไว้ สคริปต์กด "ถัดไป" ให้จนถึงหน้าสุดท้าย');
  console.log('     หลายคน เช่น 1-4   = กรอกต่อกันในหน้าเดียว (เว็บที่มีช่องของหลายคนในหน้าเดียว)');
  console.log('     เลขตามด้วย ! เช่น 3! = กรอกทับช่องที่มีข้อมูลอยู่แล้ว (ปกติสคริปต์ข้ามช่องที่กรอกไว้)');
  console.log('     ลิงก์ https://...  = เปิดลิงก์นั้นในแท็บที่เปิดอยู่');
  console.log('     a = เปิดแท็บละคน ทุกคน (Google Form) · u = เปิดฟอร์มที่ใช้ครั้งก่อน · l = ดูรายชื่อ · q = ออก');
  if (process.platform === 'win32') {
    // QuickEdit ของหน้าต่างดำ: คลิกในหน้าต่าง = Windows หยุดสคริปต์ไว้จนกว่าจะกดปุ่ม ดูเหมือนค้าง
    console.log('   ⚠️ ระหว่างกรอกอย่าคลิกในหน้าต่างดำนี้ — Windows จะหยุดสคริปต์ไว้ ถ้าเผลอคลิกให้กด Esc');
  }
}

/** "3" "1-4" "1,3,5" → ตำแหน่งในรายชื่อ (เริ่ม 0) · null = อ่านไม่ออก */
function parseSelection(answer, count) {
  const out = [];
  for (const part of answer.split(/[,\s]+/).filter(Boolean)) {
    const m = part.match(/^(\d+)(?:-(\d+))?$/);
    if (!m) return null;
    const from = Number(m[1]);
    const to = m[2] ? Number(m[2]) : from;
    if (from < 1 || to > count || from > to) return null;
    for (let n = from; n <= to; n++) out.push(n - 1);
  }
  return out.length ? out : null;
}

// ====== เปิด Chrome ให้เอง ======

/** Chrome ก่อน ไม่มีค่อยใช้ Edge — Edge เป็น Chromium และมีในทุก Windows 10/11 */
function browserCandidates() {
  // AUTOFILL_BROWSER = ชี้ chrome.exe เอง (Chrome แบบพกพา/ติดตั้งที่แปลก ๆ)
  const custom = process.env.AUTOFILL_BROWSER ? [process.env.AUTOFILL_BROWSER] : [];
  if (process.platform === 'win32') {
    const env = process.env;
    const roots = [env.PROGRAMFILES, env.ProgramW6432, env['PROGRAMFILES(X86)'], env['ProgramFiles(x86)'], env.LOCALAPPDATA].filter(Boolean);
    return [
      ...custom,
      ...roots.map((r) => path.join(r, 'Google', 'Chrome', 'Application', 'chrome.exe')),
      ...registryApp('chrome.exe'),
      ...roots.map((r) => path.join(r, 'Microsoft', 'Edge', 'Application', 'msedge.exe')),
      ...registryApp('msedge.exe'),
    ];
  }
  if (process.platform === 'darwin') {
    const apps = ['/Applications', path.join(os.homedir(), 'Applications')];
    return [
      ...custom,
      ...apps.map((a) => path.join(a, 'Google Chrome.app/Contents/MacOS/Google Chrome')),
      ...apps.map((a) => path.join(a, 'Microsoft Edge.app/Contents/MacOS/Microsoft Edge')),
      ...apps.map((a) => path.join(a, 'Chromium.app/Contents/MacOS/Chromium')),
    ];
  }
  return [...custom, '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/usr/bin/chromium', '/usr/bin/chromium-browser'];
}

/** ที่ติดตั้งจริงตามที่ Windows จดไว้ (App Paths) — Chrome/Edge ที่ไม่ได้อยู่ใน Program Files */
function registryApp(exe) {
  const out = [];
  for (const hive of ['HKCU', 'HKLM']) {
    try {
      const r = spawnSync('reg', ['query', `${hive}\\SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\App Paths\\${exe}`, '/ve'], {
        encoding: 'utf8',
        timeout: 3000,
        windowsHide: true,
      });
      const m = String(r.stdout || '').match(/REG_(?:EXPAND_)?SZ\s+(.+)/);
      if (m) out.push(m[1].trim().replace(/^"|"$/g, '').replace(/%([^%]+)%/g, (_, v) => process.env[v] || ''));
    } catch {
      // ไม่มี reg.exe / ไม่มีคีย์ — ใช้ที่ทางปกติ
    }
  }
  return out;
}

async function debugPortUp() {
  try {
    const res = await fetch(`${CHROME_URL}/json/version`, { signal: AbortSignal.timeout(1500) });
    return res.ok;
  } catch {
    return false;
  }
}

/** มี Chrome ที่เปิดพอร์ตไว้แล้วก็ใช้ตัวนั้น ไม่มีก็เปิดหน้าต่างใหม่ด้วยโปรไฟล์ของสคริปต์ */
async function ensureBrowser() {
  if (await debugPortUp()) return true;

  const exe = browserCandidates().find((p) => fs.existsSync(p));
  if (!exe) {
    console.log('❌ ไม่พบ Chrome หรือ Edge ในเครื่องนี้ — ติดตั้ง Google Chrome ก่อน');
    return false;
  }
  console.log(`🌐 กำลังเปิด ${path.basename(exe)} ...`);
  fs.mkdirSync(PROFILE_DIR, { recursive: true });
  spawn(
    exe,
    [`--remote-debugging-port=${DEBUG_PORT}`, `--user-data-dir=${PROFILE_DIR}`, '--no-first-run', '--no-default-browser-check'],
    { detached: true, stdio: 'ignore' }
  ).unref();

  for (let i = 0; i < 40; i++) {
    if (await debugPortUp()) return true;
    await sleep(500);
  }
  console.log('❌ เปิดเบราว์เซอร์แล้วแต่ต่อไม่ได้ — ปิดหน้าต่าง Chrome ที่สคริปต์เปิดไว้ แล้วลองใหม่');
  return false;
}

function lastFormUrl() {
  try {
    return fs.readFileSync(LAST_FORM_FILE, 'utf8').trim();
  } catch {
    return '';
  }
}

function rememberFormUrl(url) {
  try {
    fs.mkdirSync(PROFILE_DIR, { recursive: true });
    fs.writeFileSync(LAST_FORM_FILE, url);
  } catch {
    // จำไม่ได้ก็แค่ต้องวางลิงก์ใหม่ครั้งหน้า
  }
}

// ====== แท็บ ======

// แท็บเปล่า/หน้าตั้งค่าของ Chrome ไม่ใช่หน้าที่จะกรอก
const isWebPage = (p) => /^(https?|file):/i.test(p.url());

/** id ของแท็บใน Chrome (ตรงกับ id ใน /json/list) */
async function targetIdOf(page) {
  if (!page.__llkTargetId) {
    const s = await page.context().newCDPSession(page);
    try {
      page.__llkTargetId = (await s.send('Target.getTargetInfo')).targetInfo.targetId;
    } finally {
      await s.detach().catch(() => {});
    }
  }
  return page.__llkTargetId;
}

/**
 * แท็บที่กำลังเปิดดูอยู่ = แท็บที่ถูกคลิกเปิดดูล่าสุดใน Chrome (ทุกหน้าต่าง) — ไม่ถาม
 * Chrome เรียง /json/list ตามเวลาที่แท็บถูกเปิดดูล่าสุด อันแรกคือแท็บที่คนเพิ่งคลิกไป
 * (visibilityState/hasFocus ใช้ไม่ได้: พอสคริปต์ต่อ Chrome แล้วทุกแท็บตอบว่า visible + focus เหมือนกันหมด)
 */
async function activePage(context) {
  const pages = context.pages().filter(isWebPage);
  if (pages.length <= 1) return pages[0] || null;
  try {
    const res = await fetch(`${CHROME_URL}/json/list`, { signal: AbortSignal.timeout(FRAME_MS) });
    const order = (await res.json()).filter((t) => t.type === 'page').map((t) => t.id);
    const ids = await Promise.all(pages.map((p) => within(targetIdOf(p), FRAME_MS, null)));
    let best = null;
    let rank = Infinity;
    pages.forEach((p, i) => {
      const r = ids[i] ? order.indexOf(ids[i]) : -1;
      if (r >= 0 && r < rank) [best, rank] = [p, r];
    });
    if (best) return best;
  } catch {
    // อ่านลำดับแท็บไม่ได้ — ใช้แท็บล่าสุดที่เปิดแทน
  }
  return pages[pages.length - 1];
}

/** แท็บที่ยังไม่มีใครกรอกอะไร — แท็บที่กรอกค้างไว้ไม่ยุ่ง เปิดแท็บใหม่แทน */
async function isBlank(page) {
  return within(
    page.evaluate(
      () =>
        ![...document.querySelectorAll('input, textarea')].some(
          (el) => !['hidden', 'radio', 'checkbox', 'submit', 'button'].includes(el.type) && el.value
        ) && !document.querySelector('[aria-checked="true"], input:checked')
    ),
    FRAME_MS,
    false
  );
}

/** รอจนหน้าเว็บมีช่องให้กรอก (หน้าเพิ่งโหลด / เว็บที่วาดฟอร์มทีหลัง) · Google Form: มีปุ่ม ถัดไป/ส่ง ก็พอ */
async function waitForQuestions(page, timeout = 30000) {
  await page.waitForLoadState('domcontentloaded', { timeout }).catch(() => {});
  const until = Date.now() + timeout;
  while (Date.now() < until) {
    if ((await scanAll(page)).length > 0) return true;
    if (isGoogleForm(page)) {
      const nav = await formNav(page);
      if (nav.next || nav.submit || nav.consent) return true;
    }
    await sleep(500);
  }
  return false;
}

// ====== Google Form หลายหน้า ======
// ยืนยันอีเมล → ถัดไป → เลือกวันที่ → ถัดไป → ข้อมูลส่วนตัว → ... → หน้าสุดท้าย (แนบไฟล์) แล้วหยุด
// สคริปต์กดแค่ "ถัดไป" — ไม่กด "ส่ง" และไม่ติ๊ก "ฉันไม่ใช่โปรแกรมอัตโนมัติ" ให้ (คนกดเอง)

const isGoogleForm = (page) => /docs\.google\.com\/forms\//.test(page.url());

// ความคืบหน้าของคนที่กรอกค้างกลางฟอร์ม (หยุดรอให้แก้ในหน้าเว็บ) — กด Enter แล้วทำต่อจากหน้าเดิม
const formProgress = new WeakMap();

const NO_NAV = { next: false, back: false, submit: false, again: null, consent: false, pageNo: 0, sig: '' };

/** ปุ่มของ Google Form ในหน้านี้ + ลายเซ็นของหน้า (เปลี่ยน = ไปหน้าใหม่แล้ว) · ปุ่ม "ถัดไป" ติดป้าย data-llk-next */
async function formNav(page) {
  const nav = await within(
    page.evaluate(() => {
      const shown = (el) => {
        const cs = getComputedStyle(el);
        const r = el.getBoundingClientRect();
        return cs.display !== 'none' && cs.visibility !== 'hidden' && (r.width > 0 || r.height > 0);
      };
      const text = (el) => String(el.innerText || el.value || el.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim();
      document.querySelectorAll('[data-llk-next]').forEach((el) => el.removeAttribute('data-llk-next'));
      const buttons = [...document.querySelectorAll('[role="button"], button, input[type="submit"], input[type="button"]')].filter(shown);
      const find = (re) => buttons.find((b) => re.test(text(b)));
      const next = find(/^(ถัดไป|next)$/i);
      if (next) next.setAttribute('data-llk-next', '1');
      const again = [...document.querySelectorAll('a')].find((a) => /ส่งคำตอบอื่น|submit another response/i.test(a.innerText));
      const history = (document.querySelector('input[name="pageHistory"]') || {}).value || '';
      const headings = [...document.querySelectorAll('[role="listitem"] [role="heading"]')].map((h) => h.innerText).join('|');
      return {
        next: !!next,
        back: !!find(/^(กลับ|ย้อนกลับ|back)$/i),
        submit: !!find(/^(ส่ง|submit)$/i),
        again: again ? again.href : null,
        consent: [...document.querySelectorAll('[role="checkbox"]')].some((el) =>
          /(บันทึก|record)\s+\S+@\S+/i.test(`${el.getAttribute('aria-label') || ''} ${el.parentElement?.innerText || ''}`)
        ),
        pageNo: history ? history.split(',').length : 1,
        sig: `${location.pathname}|${history}|${headings.slice(0, 1000)}`,
      };
    }),
    FRAME_MS,
    NO_NAV
  );
  return nav || NO_NAV;
}

/** ติ๊ก "บันทึก xxx@gmail.com เป็นอีเมลที่จะรวมไว้กับคำตอบของฉัน" — ช่องของ Google เอง ไม่ใช่คำถามของฟอร์ม */
async function tickEmailConsent(page) {
  const state = await within(
    page.evaluate(() => {
      document.querySelectorAll('[data-llk-email]').forEach((el) => el.removeAttribute('data-llk-email'));
      for (const el of document.querySelectorAll('[role="checkbox"]')) {
        const t = `${el.getAttribute('aria-label') || ''} ${el.parentElement?.innerText || ''}`;
        if (!/(บันทึก|record)\s+\S+@\S+/i.test(t)) continue;
        if (el.getAttribute('aria-checked') === 'true') return 'checked';
        el.setAttribute('data-llk-email', '1');
        return 'todo';
      }
      return 'none';
    }),
    FRAME_MS,
    'none'
  );
  if (state !== 'todo') return false;
  const box = page.locator('[data-llk-email]').first();
  await box.click({ timeout: 3000 }).catch(() => box.evaluate((el) => el.click()).catch(() => {}));
  return true;
}

/** ข้อที่ Google ขึ้นว่า "นี่เป็นคำถามที่จำเป็น" หลังกดถัดไป */
async function requiredErrors(page) {
  return within(
    page.evaluate(() =>
      [...document.querySelectorAll('[role="listitem"]')]
        .filter((it) => [...it.querySelectorAll('[role="alert"]')].some((a) => a.innerText.trim()))
        .map((it) => String(it.querySelector('[role="heading"]')?.innerText || '').replace(/[*＊]/g, '').replace(/\s+/g, ' ').trim())
        .filter(Boolean)
        .slice(0, 6)
    ),
    FRAME_MS,
    []
  );
}

/** กด "ถัดไป" แล้วรอหน้าใหม่ · ไปไม่ได้ (ยังมีข้อบังคับที่ว่าง) คืนเหตุผล */
async function clickNext(page, sig) {
  try {
    await page.locator('[data-llk-next]').first().click({ timeout: 5000 });
  } catch {
    return 'กดปุ่ม "ถัดไป" ไม่ได้ — กดเองในหน้าเว็บ แล้วกด Enter เพื่อทำต่อ';
  }
  const until = Date.now() + 20000;
  let errorSince = 0;
  while (Date.now() < until) {
    await sleep(300);
    const now = await formNav(page);
    if (now.sig && now.sig !== sig) {
      await waitForQuestions(page, 10000);
      return null;
    }
    const errors = await requiredErrors(page);
    if (!errors.length) continue;
    if (!errorSince) errorSince = Date.now();
    else if (Date.now() - errorSince > 1000) return `ยังมีข้อที่ต้องตอบเอง: ${errors.join(', ')}`;
  }
  return 'กด "ถัดไป" แล้วหน้าไม่เปลี่ยน — ตรวจหน้าเว็บ';
}

/**
 * กรอกหนึ่งคนทั้งฟอร์มหลายหน้า — กรอกหน้านี้ กด "ถัดไป" ไปเรื่อย ๆ จนถึงหน้าที่มีปุ่ม "ส่ง"
 * หยุดกลางทางเมื่อมีข้อที่ต้องทำเอง (ไม่มีข้อมูล/เลือกวันที่ไม่ได้/แนบไฟล์ไม่ได้/ข้อบังคับที่สคริปต์ไม่รู้จัก)
 * @returns {{ status: 'last'|'stopped', blockers: string[], notes: string[], missing: string[] }}
 */
async function fillGoogleForm(page, data) {
  const first = await formNav(page);
  let st = formProgress.get(data);
  // ไม่มีปุ่ม "กลับ" = หน้าแรกของฟอร์ม → เริ่มคนนี้ใหม่
  if (!st || !first.back) {
    st = { seen: new Set(), missing: new Map(), notes: [] };
    formProgress.set(data, st);
  }
  const finish = (status, blockers = []) => ({
    status,
    blockers,
    notes: st.notes,
    missing: [...st.missing.entries()].filter(([l, v]) => !st.seen.has(l) && !v.quiet && v.msg).map(([, v]) => v.msg),
  });

  for (let hop = 0; hop < 25; hop++) {
    const nav = await formNav(page);
    const ticked = await tickEmailConsent(page);
    const r = await fillPerson(page, data, { seen: st.seen, report: true });
    r.found.forEach((l) => st.seen.add(l));
    for (const [l, v] of r.missing) if (!st.seen.has(l)) st.missing.set(l, v);
    for (const w of r.warnings) if (!st.notes.includes(w)) st.notes.push(w);
    const did = [...(ticked ? ['ยืนยันอีเมล'] : []), ...r.filled];
    const line = `      หน้า ${nav.pageNo || hop + 1}: ${did.length ? did.join(', ') : 'ไม่มีข้อที่ต้องกรอก'}`;

    if (r.blockers.length) {
      console.log(`${line} — ⏸ หยุดรอ`);
      return finish('stopped', r.blockers);
    }
    const after = await formNav(page);
    if (!after.next) {
      console.log(`${line} — หน้าสุดท้าย`);
      return finish('last');
    }
    console.log(`${line} → ถัดไป`);
    const stuck = await clickNext(page, after.sig);
    if (stuck) return finish('stopped', [stuck]);
  }
  return finish('stopped', ['ฟอร์มยาวเกิน 25 หน้า — ตรวจหน้าเว็บ']);
}

/** @returns {Promise<'done'|'stopped'|'failed'>} */
async function fillOne(page, data, i, { pages = false } = {}) {
  try {
    page.setDefaultTimeout(15000);
    if (pages && isGoogleForm(page)) {
      console.log(`   ▶ ${who(data, i)}`);
      const res = await fillGoogleForm(page, data);
      const notes = [...res.notes, ...res.missing];
      if (res.status === 'last') {
        formProgress.delete(data);
        console.log(`   ${notes.length ? '🟡' : '✅'} ถึงหน้าสุดท้ายแล้ว`);
        notes.forEach((w) => console.log(`        - ${w}`));
        return 'done';
      }
      // ข้อที่ยังไม่เจอไม่บอกตอนหยุดกลางทาง — อาจอยู่หน้าหลัง ๆ ที่ยังไปไม่ถึง
      console.log('   ⏸ ต้องทำเองในหน้านี้ก่อน:');
      res.blockers.forEach((w) => console.log(`        ⛔ ${w}`));
      res.notes.forEach((w) => console.log(`        - ${w}`));
      return 'stopped';
    }
    const warnings = await fillPerson(page, data);
    console.log(`   ${warnings.length ? '🟡' : '✅'} ${who(data, i)}`);
    warnings.forEach((w) => console.log(`        - ${w}`));
    return 'done';
  } catch (e) {
    const msg = String(e?.message || e).split('\n')[0];
    console.log(`   ❌ ${who(data, i)}: ${msg}`);
    return 'failed';
  }
}

/** หน้า "บันทึกคำตอบแล้ว" ของ Google Form → เปิดฟอร์มใหม่ให้คนถัดไป (ลิงก์ "ส่งคำตอบอื่น" หรือฟอร์มที่จำไว้) */
async function restartGoogleForm(page) {
  if (!isGoogleForm(page) || (await scanAll(page)).length > 0) return;
  const nav = await formNav(page);
  if (nav.next || nav.submit || nav.consent) return;
  const url = nav.again || (/\/formResponse/.test(page.url()) ? lastFormUrl() : '');
  if (!url) return;
  console.log('   ↻ เปิดฟอร์มใหม่สำหรับคนถัดไป');
  await page.goto(url, { timeout: 30000 }).catch(() => {});
}

const PAGE_TIPS = [
  '💡 ถึงหน้าสุดท้ายแล้ว — ตรวจ ติ๊ก "ฉันไม่ใช่โปรแกรมอัตโนมัติ" แล้วกด "ส่ง" เอง (สคริปต์ไม่กดส่งให้)',
  '   ส่งแล้วกด Enter = คนถัดไป (สคริปต์เปิดฟอร์มใหม่ให้เอง) · ย้อนดูหน้าก่อน ๆ ได้ด้วยปุ่ม "กลับ"',
];
const STOP_TIPS = ['💡 ทำข้อที่ขึ้น ⛔ ในหน้าเว็บ แล้วกด Enter = ทำคนเดิมต่อจากหน้านี้'];

/** กรอกลงหน้าที่เปิดอยู่ — หลายคนลงหน้าเดียวกันต่อกัน (ช่องที่กรอกแล้วถูกข้ามไปชุดถัดไป) */
async function fillHere(context, people, indices, done, overwrite = false) {
  const page = await activePage(context);
  if (!page) {
    console.log('❌ ยังไม่เห็นหน้าเว็บ — เปิดหน้าลงทะเบียนในหน้าต่าง Chrome ของสคริปต์ก่อน (หรือวางลิงก์ที่นี่)');
    return;
  }
  await page.bringToFront().catch(() => {});
  await restartGoogleForm(page);
  if (!(await waitForQuestions(page, 10000))) {
    console.log(`❌ หน้านี้ไม่มีช่องให้กรอก (${page.url()})`);
    console.log('   ยังไม่ถึงหน้ากรอกข้อมูล? บางเว็บต้องกด "เพิ่มผู้เดินทาง" / "ถัดไป" ก่อน');
    return;
  }
  if (!/\/formResponse/.test(page.url())) rememberFormUrl(page.url());
  await clearDone(page, overwrite);

  // Google Form คนเดียว = ไล่ทุกหน้าให้ · หลายคนในหน้าเดียว = กรอกหน้านี้หน้าเดียวแบบเดิม
  const pages = indices.length === 1 && isGoogleForm(page);
  console.log(`🚀 กรอกลงหน้า: ${(await within(page.title(), FRAME_MS, '')) || page.url()}`);
  let stopped = false;
  for (const i of indices) {
    const res = await fillOne(page, people[i], i, { pages });
    if (res === 'done') done.add(i);
    if (res === 'stopped') stopped = true;
  }
  if (pages) (stopped ? STOP_TIPS : PAGE_TIPS).forEach((l) => console.log(l));
  else {
    console.log('💡 ตรวจในหน้าเว็บ แล้วกด "ส่ง"/"บันทึก" เอง (สคริปต์ไม่กดส่งให้)');
  }
  console.log('   คนที่ขึ้น "ยังไม่ได้เซ็นแบบฟอร์มอุทยาน" อย่าเพิ่งส่ง');
}

/** แบบเดิมของ Google Form — แท็บละคน ฟอร์มเดียวกับแท็บที่เปิดอยู่ (ไล่ทุกหน้าในแต่ละแท็บ) */
async function fillInTabs(context, people, indices, done) {
  const base = await activePage(context);
  if (!base) {
    console.log('❌ เปิดหน้าฟอร์มไว้หนึ่งแท็บก่อน แล้วพิมพ์ a อีกครั้ง');
    return;
  }
  const url = /\/formResponse/.test(base.url()) ? lastFormUrl() || base.url() : base.url();
  rememberFormUrl(url);

  const pages = [];
  for (const tab of context.pages()) {
    if (pages.length < indices.length && tab.url() === url && (await isBlank(tab))) pages.push(tab);
  }
  while (pages.length < indices.length) {
    const tab = await context.newPage();
    await tab.goto(url).catch(() => {});
    pages.push(tab);
  }

  console.log(`🚀 กำลังกรอก ${indices.length} แท็บ...`);
  // ทีละแท็บ โดยดึงแท็บนั้นขึ้นหน้าสุด — Chrome พักแท็บที่ไม่ได้เปิดดูอยู่
  // คลิกตัวเลือกในแท็บเบื้องหลังจึงค้างได้ ทีละแท็บช้ากว่านิดเดียวแต่ไม่พลาด
  const stopped = [];
  for (const [t, page] of pages.entries()) {
    const i = indices[t];
    await page.bringToFront().catch(() => {});
    if (!(await waitForQuestions(page))) {
      console.log(`   ❌ ${who(people[i], i)}: หน้าฟอร์มโหลดไม่ขึ้น/ต้องล็อกอินก่อน?`);
      continue;
    }
    await clearDone(page);
    const res = await fillOne(page, people[i], i, { pages: true });
    if (res === 'done') done.add(i);
    if (res === 'stopped') stopped.push(i + 1);
  }
  console.log('💡 ตรวจแต่ละแท็บ ติ๊ก "ฉันไม่ใช่โปรแกรมอัตโนมัติ" แล้วกด "ส่ง" เอง (สคริปต์ไม่กดส่งให้)');
  if (stopped.length) {
    console.log(`   คนที่ ${stopped.join(', ')} หยุดรอกลางฟอร์ม — ไปที่แท็บนั้น ทำข้อที่ขึ้น ⛔ แล้วพิมพ์เลขคนนั้นเพื่อทำต่อ`);
  }
}

async function openUrl(context, url) {
  const page = (await activePage(context)) || (await context.newPage());
  await page.goto(url, { timeout: 30000 }).catch(() => {});
  await page.bringToFront().catch(() => {});
  rememberFormUrl(url);
  console.log('   เปิดแล้ว — ถ้าต้องล็อกอิน ให้ล็อกอินในหน้าต่าง Chrome ให้เสร็จก่อน แล้วค่อยพิมพ์เลขคน');
}

async function main() {
  // 1. โหลดข้อมูล
  let loaded;
  try {
    loaded = loadPeople();
  } catch (e) {
    console.log(`❌ อ่าน data.json ไม่ได้: ${e.message}`);
    return;
  }
  if (!loaded || loaded.people.length === 0) {
    console.log('❌ ไม่พบ data.json — วางสคริปต์/exe ไว้ในโฟลเดอร์ที่แตก ZIP');
    console.log('   (ชั้นบนสุด = ทั้งรอบ · ในโฟลเดอร์ของคน = คนเดียว · รวมหลายโฟลเดอร์ไว้ด้วยกัน = หลายคน)');
    return;
  }
  const people = loaded.people;
  const staffCount = people.filter((p) => p.isStaff).length;
  console.log(`📄 ${people.length} คน${staffCount ? ` (ทีมงาน ${staffCount})` : ''} จาก ${loaded.source}`);
  printMissing(people);

  // 2. เชื่อมต่อกับ Chrome พอร์ต 9222 — ยังไม่ได้เปิดไว้ สคริปต์เปิดให้เอง
  //    เผลอปิดหน้าต่าง Chrome ระหว่างทาง → คำสั่งถัดไปเปิดใหม่และต่อให้เอง ไม่ต้องปิดหน้าต่างดำ
  let browser = null;
  let context = null;
  const connect = async () => {
    if (browser && browser.isConnected()) return true;
    const again = browser !== null;
    if (again) console.log('🌐 หน้าต่าง Chrome ถูกปิดไป — กำลังเปิดใหม่');
    if (!(await ensureBrowser())) return false;
    try {
      browser = await chromium.connectOverCDP(CHROME_URL, { timeout: 20000 });
    } catch {
      browser = null;
      console.log('❌ ต่อ Chrome ไม่ได้ — ปิดหน้าต่าง Chrome ที่สคริปต์เปิดไว้ แล้วลองใหม่');
      return false;
    }
    context = browser.contexts()[0] || (await browser.newContext());
    if (again) {
      const last = lastFormUrl();
      console.log(last ? `   พิมพ์ u = เปิดฟอร์มเดิมอีกครั้ง (${last})` : '   เปิดหน้าลงทะเบียนอีกครั้ง แล้วพิมพ์คำสั่งใหม่');
    }
    return true;
  };
  if (!(await connect())) return;

  try {
    const done = new Set();
    printPeople(people, done);
    printHelp();
    const last = lastFormUrl();
    if (last && !context.pages().some(isWebPage)) console.log(`     u = เปิดฟอร์มที่ใช้ครั้งก่อน (${last})`);

    // 3. รับคำสั่งทีละบรรทัด จนกว่าจะพิมพ์ q
    for (;;) {
      const next = people.findIndex((_, i) => !done.has(i));
      const prompt = next === -1 ? '\nครบทุกคนแล้ว (q = ออก)' : `\nEnter = ${who(people[next], next)}`;
      const answer = (await ask(`${prompt}\n> `)).trim();
      const cmd = answer.toLowerCase();

      try {
        if (cmd === 'q') return 'quit';
        if (cmd === 'l') {
          printPeople(people, done);
          printHelp();
          continue;
        }
        if (!(await connect())) continue;
        if (cmd === 'a') {
          const left = people.map((_, i) => i).filter((i) => !done.has(i));
          await fillInTabs(context, people, left.length ? left : people.map((_, i) => i), done);
        } else if (cmd === 'u' && lastFormUrl()) {
          await openUrl(context, lastFormUrl());
        } else if (/^https?:\/\//i.test(answer)) {
          await openUrl(context, answer);
        } else if (answer === '') {
          if (next === -1) console.log('   ครบทุกคนแล้ว — พิมพ์เลขคนเพื่อกรอกซ้ำ หรือ q = ออก');
          else await fillHere(context, people, [next], done);
        } else if (answer === '!') {
          if (next !== -1) await fillHere(context, people, [next], done, true);
        } else {
          const overwrite = answer.endsWith('!');
          const picked = parseSelection(answer.replace(/!$/, ''), people.length);
          if (!picked) console.log(`   ไม่เข้าใจ "${answer}" — พิมพ์เลข 1-${people.length} หรือ l ดูวิธีใช้`);
          else await fillHere(context, people, picked, done, overwrite);
        }
      } catch (e) {
        console.log(`❌ ${String(e?.message || e).split('\n')[0]}`);
      }
    }
  } finally {
    // ตัดการเชื่อมต่อ ปล่อยแท็บทั้งหมดค้างไว้ใน Chrome
    if (browser) await browser.close().catch(() => {});
  }
}

// AUTOFILL_TEST=1 = โหลดเป็นไลบรารีให้เทสต์เรียก fillPerson กับหน้าตัวอย่าง ไม่เปิด Chrome/ไม่ถามอะไร
if (process.env.AUTOFILL_TEST) {
  module.exports = { activePage, fillPerson, fillOne, fillGoogleForm, restartGoogleForm, birthText, yearStyle, optionIndex, pickByOptions, clearDone, datesIn, tripDateOption, isDateChoice };
} else {
  // พิมพ์ q ออกเอง = ปิดเลย · จบเพราะมีปัญหา = ค้างหน้าต่างไว้ให้อ่านข้อความก่อน
  main()
    .catch((e) => console.log(`❌ ${e?.message || e}`))
    .then((result) => (result === 'quit' ? process.exit(0) : waitEnter().then(() => process.exit(0))));
}
