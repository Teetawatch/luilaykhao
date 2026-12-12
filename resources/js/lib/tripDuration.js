import { $t } from '@/i18n';

/**
 * ทัวร์ครึ่งวัน/เดย์ทริปที่แอดมินตั้งระยะเวลาเป็นชั่วโมง — "6–8 ชม."
 * คืน '' สำหรับทริปปกติ (หน้าจอพูดเป็นจำนวนวันตามเดิม)
 * กติกาเดียวกับ Trip::durationHoursLabel() ฝั่งเซิร์ฟเวอร์
 */
export function tripHoursLabel(trip) {
  const min = Number(trip?.duration_hours_min) || 0;
  const max = Number(trip?.duration_hours_max) || 0;
  if (min <= 0 && max <= 0) return '';
  if (min <= 0 || max <= 0 || min === max) return $t('{h} ชม.', { h: Math.max(min, max) });
  return $t('{min}–{max} ชม.', { min: Math.min(min, max), max: Math.max(min, max) });
}

/** "6–8 ชม." สำหรับทัวร์ชั่วโมง ไม่งั้น "N วัน" */
export function tripDurationLabel(trip) {
  return tripHoursLabel(trip) || $t('{duration_days} วัน', { duration_days: Number(trip?.duration_days) || 1 });
}

/** ระยะเวลาแบบ ISO 8601 สำหรับ JSON-LD — PT8H หรือ P3D */
export function tripIsoDuration(trip) {
  const hours = Math.max(Number(trip?.duration_hours_min) || 0, Number(trip?.duration_hours_max) || 0);
  if (hours > 0) return `PT${hours}H`;
  const days = Number(trip?.duration_days) || 0;
  return days > 0 ? `P${days}D` : '';
}

/** ภาษาไกด์ภาษาเดียว — รหัสต้องตรงกับ Trip::GUIDE_LANGUAGES ('' = รหัสที่ไม่รู้จัก) */
export function guideLanguageLabel(code) {
  const labels = {
    th: $t('ภาษาไทย'),
    en: $t('ภาษาอังกฤษ'),
    zh: $t('ภาษาจีน'),
    ja: $t('ภาษาญี่ปุ่น'),
    ko: $t('ภาษาเกาหลี'),
  };
  return labels[code] || '';
}

/** ภาษาไกด์ — รหัสต้องตรงกับ Trip::GUIDE_LANGUAGES */
export function guideLanguageLabels(trip) {
  return (Array.isArray(trip?.guide_languages) ? trip.guide_languages : [])
    .map((code) => guideLanguageLabel(code))
    .filter(Boolean);
}
