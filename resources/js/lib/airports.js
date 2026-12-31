// สนามบินที่เรารู้จัก — ทะเบียนเดียวกับ App\Support\Airports (ใช้ในหน้าแอดมินเท่านั้น
// หน้าลูกค้าได้ชื่อเมืองกับชื่อเวลาจากเซิร์ฟเวอร์มาพร้อมแผนบินแล้ว)
import airports from '../../data/airports.json';

// "Narita (NRT)" หรือ "nrt" → NRT — กติกาเดียวกับ Airports::codeIn
export const airportCodeIn = (text) => {
  const value = String(text || '').trim();
  if (airports[value.toUpperCase()]) return value.toUpperCase();
  return (value.match(/\b[A-Z]{3}\b/g) || []).find((code) => airports[code]) || null;
};

export const airportOf = (text) => airports[airportCodeIn(text)] || null;

export const airportOptions = Object.entries(airports)
  .map(([code, a]) => ({ code, label: a.airport_th ? `${a.th} (${a.airport_th})` : a.th }));

// เขตเวลาไม่ซ้ำสำหรับช่องเลือกเมื่อสนามบินไม่อยู่ในทะเบียน
export const timezoneOptions = [...new Set(Object.values(airports).map((a) => a.tz))]
  .sort()
  .map((tz) => ({ tz, label: `${tz.split('/').pop().replace(/_/g, ' ')} (${offsetOf(tz)})` }));

function offsetOf(tz) {
  try {
    const part = new Intl.DateTimeFormat('en', { timeZone: tz, timeZoneName: 'longOffset' })
      .formatToParts(new Date()).find((p) => p.type === 'timeZoneName');
    return part?.value || '';
  } catch {
    return '';
  }
}

// ป้ายใต้ช่องเวลา: "เวลาโตเกียว" · "เวลาไทย" · ไม่รู้จัก = null
export const clockLabel = (place, timezone) => {
  const airport = airportOf(place);
  const tz = timezone || airport?.tz;
  if (!tz) return null;
  if (tz === 'Asia/Bangkok') return 'เวลาไทย';
  return airport && airport.tz === tz ? `เวลา${airport.th}` : `เวลา ${tz.split('/').pop().replace(/_/g, ' ')}`;
};
