import { $t, DATE_LOCALE } from '../i18n/index.js';

/**
 * อ่านแผนบินที่เซิร์ฟเวอร์ส่งมา (App\Support\FlightPlan)
 *
 * เวลาเป็นเวลาหน้าปัดของสนามบินนั้น ไม่มีโซนเวลาติดมา จึงห้ามผ่าน new Date() ตรง ๆ
 * แล้วแปลงโซน: ตัดตัวเลขออกมาใช้ และพ่วงป้าย "เวลาโตเกียว" ที่เซิร์ฟเวอร์ให้มาเสมอ
 */

export function clockOf(value) {
  const match = String(value || '').match(/[T ](\d{2}:\d{2})/);
  return match ? match[1] : '';
}

/** "ศ. 5 มี.ค." ของวันตามปฏิทินสนามบิน */
export function dayOf(value) {
  const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!match) return '';
  return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
    .toLocaleDateString(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short' });
}

export function durationText(minutes) {
  if (!Number.isFinite(minutes) || minutes <= 0) return '';
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  if (!h) return $t('{m} นาที', { m });
  return m ? $t('{h} ชม. {m} นาที', { h, m }) : $t('{h} ชม.', { h });
}

export function flightGroups(plan) {
  return [
    { key: 'outbound', legs: plan?.legs?.outbound || [] },
    { key: 'return', legs: plan?.legs?.return || [] },
  ].filter((group) => group.legs.length);
}

/** มีอะไรให้วาดไหม — รอบบินที่ทีมงานยังไม่กรอกอะไรเลยไม่ต้องขึ้นการ์ดเปล่า */
export function hasFlightPlan(plan) {
  return Boolean(plan && (flightGroups(plan).length || plan.meeting_point || plan.baggage_allowance));
}

/** สถานะล่าสุดทับค่าตามแผน */
export function liveValue(leg, field) {
  return leg?.status?.[field] || leg?.[field] || '';
}

const TONES = { delayed: 'warn', cancelled: 'bad', boarding: 'info', departed: 'info', landed: 'ok', on_time: 'ok' };

export function statusTone(leg) {
  return TONES[leg?.status?.state] || 'ok';
}
