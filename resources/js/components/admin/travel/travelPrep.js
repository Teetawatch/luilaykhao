// ของใช้ร่วมกันของหน้า "เตรียมบิน"

export const thaiDate = (value) => {
  if (!value) return '-';
  const [y, m, d] = String(value).slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: 'numeric' });
};

export const STATUS = {
  done: { label: 'เรียบร้อย', cls: 'ok' },
  todo: { label: 'รอลูกค้า', cls: 'warn' },
  waiting: { label: 'รอทีมงาน', cls: 'info' },
  later: { label: 'ยังไม่ถึงเวลา', cls: 'off' },
  problem: { label: 'มีปัญหา', cls: 'bad' },
  none: { label: 'ไม่ต้องใช้', cls: 'off' },
};

// ช่องที่ทีมงานตั้งสถานะทับได้ — ที่เหลือคิดจากข้อมูลจริง (พาสปอร์ต ตั๋ว)
export const TEAM_ITEMS = ['visa', 'insurance', 'arrival_card'];

export const wallClock = (value) => (value ? String(value).slice(0, 16).replace(' ', 'T') : '');
