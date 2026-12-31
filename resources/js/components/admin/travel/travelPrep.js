// ของใช้ร่วมกันของหน้า "เตรียมบิน"

export const thaiDate = (value) => {
  if (!value) return '-';
  const [y, m, d] = String(value).slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: 'numeric' });
};

/** "10 – 14 มี.ค. 2570" — ไม่พิมพ์เดือน/ปีซ้ำเมื่ออยู่เดือนเดียวกัน */
export const thaiDateRange = (from, to) => {
  if (!to || String(to).slice(0, 10) === String(from).slice(0, 10)) return thaiDate(from);
  const sameMonth = String(from).slice(0, 7) === String(to).slice(0, 7);
  return `${sameMonth ? Number(String(from).slice(8, 10)) : thaiDate(from)} – ${thaiDate(to)}`;
};

/** จัดรอบเป็นกลุ่มตามทริป คงลำดับเดิม (รอบมาเรียงตามวันออก ทริปที่ออกก่อนจึงอยู่บน) */
export const groupByTrip = (rounds, search = '') => {
  const words = search.trim().toLowerCase();
  const trips = new Map();
  for (const r of rounds) {
    if (words && !`${r.trip_title || ''} ${r.country || ''}`.toLowerCase().includes(words)) continue;
    if (!trips.has(r.trip_id)) {
      trips.set(r.trip_id, { trip_id: r.trip_id, title: r.trip_title, country: r.country, people: 0, rounds: [] });
    }
    const trip = trips.get(r.trip_id);
    trip.rounds.push(r);
    trip.people += r.people;
  }
  return [...trips.values()];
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
