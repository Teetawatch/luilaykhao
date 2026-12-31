import { $t } from '../i18n';
import { groupCloseness } from './seatAdvisor';

/** คำอธิบายที่นั่งสำหรับลูกค้า — คีย์มาจาก App\Support\SeatTraits ถ้อยคำต้องตรงกับแอป */

const POSITION = {
  beside_driver: () => $t('ข้างคนขับ'),
  front: () => $t('ช่วงหน้า'),
  middle: () => $t('ช่วงกลาง'),
  rear: () => $t('ช่วงท้าย'),
  last_row: () => $t('แถวหลังสุด'),
};

const SWAY = {
  low: () => $t('โคลงน้อย'),
  medium: () => $t('โคลงปานกลาง'),
  high: () => $t('โคลงมากกว่าที่อื่น'),
};

const CLOSENESS = {
  together: () => $t('นั่งติดกัน'),
  same_row: () => $t('แถวเดียวกัน คนละฝั่งทางเดิน'),
  near: () => $t('นั่งใกล้กัน'),
  apart: () => $t('นั่งแยกแถวกัน'),
};

const SWAY_ORDER = ['low', 'medium', 'high'];

function sideLabels(traits) {
  if (traits.position === 'beside_driver') return [];
  if (!traits.sides.length) return [$t('ที่กลาง')];
  return [
    traits.sides.includes('window') && $t('ริมหน้าต่าง'),
    traits.sides.includes('aisle') && $t('ติดทางเดิน'),
  ].filter(Boolean);
}

/** ["ช่วงหน้า", "ริมหน้าต่าง", "โคลงน้อย"] — ว่างเมื่อผังไม่มีข้อมูลที่นั่ง */
export function seatFacts(seat) {
  const traits = seat?.traits;
  if (!traits) return [];
  return [POSITION[traits.position]?.(), ...sideLabels(traits), SWAY[traits.sway]?.()].filter(Boolean);
}

export function motionWord(isBoat) {
  return isBoat ? $t('เมาเรือ') : $t('เมารถ');
}

export function seatAdvice(seat, isBoat) {
  const motion = motionWord(isBoat);
  switch (seat?.traits?.sway) {
    case 'low': return $t('เหมาะกว่าสำหรับคน{motion}ง่าย', { motion });
    case 'medium': return $t('นั่งได้ แต่ถ้า{motion}ง่าย ที่ที่โคลงน้อยจะเหมาะกว่า', { motion });
    case 'high': return $t('ไม่แนะนำถ้า{motion}ง่าย', { motion });
    default: return '';
  }
}

/** เหตุผลของตัวเลือกที่แนะนำ — หนึ่งที่บอกลักษณะที่นั่ง หลายที่บอกภาพรวมของกลุ่ม */
export function optionFacts(seats) {
  if (seats.length === 1) return seatFacts(seats[0]);

  const count = (side) => seats.filter((seat) => seat.traits.sides.includes(side)).length;
  const windows = count('window');
  const aisles = count('aisle');
  const sway = SWAY_ORDER[Math.max(...seats.map((seat) => SWAY_ORDER.indexOf(seat.traits.sway)))];

  return [
    CLOSENESS[groupCloseness(seats)](),
    windows && $t('ริมหน้าต่าง {n} ที่', { n: windows }),
    aisles && $t('ติดทางเดิน {n} ที่', { n: aisles }),
    SWAY[sway]?.(),
  ].filter(Boolean);
}
