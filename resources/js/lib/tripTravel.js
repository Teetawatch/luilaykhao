import { $t } from '../i18n/index.js';

/**
 * ทริปต่างประเทศไปยังไง — นั่งรถถึงเลยหรือต้องบิน
 *
 * เซิร์ฟเวอร์สรุป `trip.travel_modes` มาให้จากพาหนะของรอบที่เปิดอยู่ (Trip::travelModes)
 * ที่นี่แค่แปลงเป็นข้อความ ห้ามเดาจากประเทศ เพราะลาวมีทั้งนั่งรถและบิน
 * กติกาเดียวกับ luilaykhao-app/lib/utils/trip_travel.dart แก้ที่หนึ่งต้องแก้อีกที่
 */

// พาหนะของรอบ → วิธีไป (ชุดเดียวกับ TripSchedule::TRAVEL_MODES)
const MODE_BY_TRANSPORT = { van: 'road', bus: 'road', boat: 'boat', flight: 'air' };

const ICONS = { road: 'directions_bus', boat: 'directions_boat', air: 'flight' };

function labelFor(key) {
  switch (key) {
    case 'road': return $t('เดินทางโดยรถ');
    case 'boat': return $t('เดินทางโดยเรือ');
    case 'air': return $t('เดินทางโดยเครื่องบิน');
    case 'road+boat': return $t('มีทั้งรถและเรือ');
    case 'road+air': return $t('มีทั้งรถและเครื่องบิน');
    case 'boat+air': return $t('มีทั้งเรือและเครื่องบิน');
    case 'road+boat+air': return $t('มีทั้งรถ เรือ และเครื่องบิน');
    default: return '';
  }
}

function modesOf(trip) {
  return Array.isArray(trip?.travel_modes) ? trip.travel_modes : [];
}

/** "เดินทางโดยรถ" / "มีทั้งรถและเครื่องบิน" ('' = ทริปในประเทศ หรือยังไม่มีรอบเปิด) */
export function tripTravelLabel(trip) {
  return labelFor(modesOf(trip).join('+'));
}

/** ไอคอน Material คู่กับ tripTravelLabel */
export function tripTravelIcon(trip) {
  const modes = modesOf(trip);
  return modes.length === 1 ? ICONS[modes[0]] || 'commute' : 'commute';
}

/** "ลาว · เดินทางโดยรถ" — บรรทัดสถานที่บนการ์ดทริป */
export function tripPlaceLabel(trip) {
  return [trip?.country_label || trip?.location, tripTravelLabel(trip)].filter(Boolean).join(' · ');
}

/** รอบของทริปนี้ไปคนละแบบกัน จึงต้องบอกที่ตัวรอบด้วย */
export function tripHasMixedTravel(trip) {
  return modesOf(trip).length > 1;
}

/** ทริปต่างประเทศที่ไม่มีรอบบินเลย — ข้อความเรื่องตั๋วเครื่องบินใช้ไม่ได้ */
export function tripNeedsNoFlight(trip) {
  const modes = modesOf(trip);
  return modes.length > 0 && !modes.includes('air');
}

/** "เดินทางโดยรถ" ของรอบเดียว */
export function scheduleTravelLabel(schedule) {
  return labelFor(MODE_BY_TRANSPORT[schedule?.transport_type]);
}

export function scheduleTravelIcon(schedule) {
  return ICONS[MODE_BY_TRANSPORT[schedule?.transport_type]] || 'commute';
}
