// สายรถไฟฟ้าที่เลือกได้ในฟอร์มจุดรับ — สำเนาคีย์/สีของ App\Support\TransitLines::LINES
// (หลังบ้านเป็นตัวจริง: ลูกค้าได้สี/ชื่อสายจาก API) เพิ่มสายใหม่ต้องเพิ่มทั้งสองที่
export const TRANSIT_LINES = [
  { key: 'bts_sukhumvit', system: 'BTS', name: 'สายสุขุมวิท', color: '#76B82A', text: '#FFFFFF', code: 'N/E' },
  { key: 'bts_silom', system: 'BTS', name: 'สายสีลม', color: '#00754A', text: '#FFFFFF', code: 'S/W' },
  { key: 'bts_gold', system: 'BTS', name: 'สายสีทอง', color: '#C9A227', text: '#2B2100', code: 'G' },
  { key: 'mrt_blue', system: 'MRT', name: 'สายสีน้ำเงิน', color: '#1B4FA0', text: '#FFFFFF', code: 'BL' },
  { key: 'mrt_purple', system: 'MRT', name: 'สายสีม่วง', color: '#6A2C91', text: '#FFFFFF', code: 'PP' },
  { key: 'mrt_yellow', system: 'MRT', name: 'สายสีเหลือง', color: '#F2C200', text: '#2B2100', code: 'YL' },
  { key: 'mrt_pink', system: 'MRT', name: 'สายสีชมพู', color: '#E1218B', text: '#FFFFFF', code: 'PK' },
  { key: 'arl', system: 'ARL', name: 'แอร์พอร์ต เรล ลิงก์', color: '#A6192E', text: '#FFFFFF', code: 'A' },
  { key: 'srt_dark_red', system: 'SRT', name: 'สายสีแดงเข้ม', color: '#B0191E', text: '#FFFFFF', code: 'RN' },
  { key: 'srt_light_red', system: 'SRT', name: 'สายสีแดงอ่อน', color: '#E4606A', text: '#FFFFFF', code: 'RW' },
];

export const MAX_TRANSIT_STATIONS = 3;

export const transitLine = (key) => TRANSIT_LINES.find((line) => line.key === key) || TRANSIT_LINES[0];

export const emptyTransitRow = (line = 'bts_sukhumvit') => ({ line, station: '', code: '', exit: '', walk_minutes: null });

/** แถวที่จะส่งไปบันทึก — แถวไม่มีชื่อสถานีถูกตัดทิ้ง (หลังบ้านตัดซ้ำอีกชั้น) */
export const buildTransitPayload = (rows) => (rows || [])
  .map((row) => ({
    line: row.line,
    station: (row.station || '').trim(),
    code: (row.code || '').trim() || null,
    exit: (row.exit || '').trim() || null,
    walk_minutes: Number(row.walk_minutes) > 0 ? Math.min(60, Math.round(Number(row.walk_minutes))) : null,
  }))
  .filter((row) => row.station);
