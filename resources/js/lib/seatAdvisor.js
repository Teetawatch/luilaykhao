/**
 * ช่วยเลือกที่นั่ง — จัดอันดับที่ว่างตามที่ลูกค้าบอก
 *
 * ที่นั่งเป็นแบบไหน (traits) เซิร์ฟเวอร์เป็นคนบอก (App\Support\SeatTraits) ไฟล์นี้แค่
 * เรียงลำดับ กติกาและตัวเลขต้องตรงกับแอป (lib/utils/seat_advisor.dart) — แก้ที่ไหน
 * ต้องแก้อีกที่ และเทสต์สองฝั่งใช้กรณีเดียวกัน (tests/Web/seat-advisor.test.mjs)
 *
 * prefs: motion (เมารถง่าย) | window (ริมหน้าต่าง) | aisle (ลุกสะดวก) | together (นั่งติดกัน)
 */
export const SEAT_PREFS = ['motion', 'window', 'aisle', 'together'];

export const MAX_OPTIONS = 3;

const SWAY_SCORE = { low: 6, medium: 2, high: -6 };

function sideScore(seat, group, side) {
  if (!seat.traits.sides.includes(side)) return 0;
  // ทั้งกลุ่มต้องการแค่ "มีที่ริมหน้าต่าง" ที่แรกจึงมีค่ากว่าที่ถัด ๆ ไป
  return group.some((other) => other.traits.sides.includes(side)) ? 0.5 : 3;
}

function prefScore(seat, group, prefs) {
  let score = 0;
  if (prefs.includes('motion')) score += SWAY_SCORE[seat.traits.sway] ?? 0;
  if (prefs.includes('window')) score += sideScore(seat, group, 'window');
  if (prefs.includes('aisle')) score += sideScore(seat, group, 'aisle');
  return score;
}

/** ใกล้คนในกลุ่มแค่ไหน — ติดกัน > แถวเดียวกัน > แถวถัดกัน > ห่างออกไป */
function nearScore(seat, group) {
  if (!group.length) return 0;
  if (group.some((other) => other.traits.next_to.includes(seat.id))) return 8;
  const distance = Math.min(...group.map((other) => Math.abs(other.row - seat.row)));
  if (distance === 0) return 5;
  return distance === 1 ? 3 : -distance;
}

function isConnected(group) {
  const reached = new Set([group[0].id]);
  for (let grew = true; grew; ) {
    grew = false;
    for (const seat of group) {
      if (!reached.has(seat.id) && seat.traits.next_to.some((id) => reached.has(id))) {
        reached.add(seat.id);
        grew = true;
      }
    }
  }
  return reached.size === group.length;
}

/** กลุ่มนี้นั่งใกล้กันแค่ไหน — together | same_row | near | apart */
export function groupCloseness(seats) {
  if (isConnected(seats)) return 'together';
  const rows = [...new Set(seats.map((seat) => seat.row))].sort((a, b) => a - b);
  const besideDriver = seats.some((seat) => seat.traits.position === 'beside_driver');
  if (rows.length === 1 && !besideDriver) return 'same_row';
  return rows.every((row, i) => i === 0 || row - rows[i - 1] === 1) ? 'near' : 'apart';
}

function matches(group, pref) {
  if (pref === 'motion') return group.every((seat) => seat.traits.sway === 'low');
  if (pref === 'together') return isConnected(group);
  return group.some((seat) => seat.traits.sides.includes(pref));
}

/** จัดกลุ่มโดยเริ่มจากที่นั่งทุกตัว แล้วเติมที่ที่เข้ากันที่สุดจนครบคน */
function buildGroups(seats, people, wanted) {
  const nearWeight = wanted.includes('together') ? 1 : 0.5;

  return seats.map((start, order) => {
    const group = [start];
    let score = prefScore(start, [], wanted);
    while (group.length < people) {
      let best = null;
      let bestScore = -Infinity;
      for (const seat of seats) {
        if (group.includes(seat)) continue;
        const value = prefScore(seat, group, wanted) + nearScore(seat, group) * nearWeight;
        if (value > bestScore) {
          best = seat;
          bestScore = value;
        }
      }
      group.push(best);
      score += bestScore;
    }
    const ordered = seats.filter((seat) => group.includes(seat));
    return {
      order,
      score,
      seats: ordered,
      ids: ordered.map((seat) => seat.id),
      matched: wanted.filter((pref) => matches(group, pref)),
    };
  });
}

/** ผังนี้แนะนำที่นั่งได้ไหม (ข้อมูลเก่าที่ไม่มี traits = ไม่โชว์ตัวช่วย) */
export function canAdviseSeats(seatMap) {
  return !!seatMap?.has_seat_map && (seatMap.seats || []).some((seat) => seat.traits);
}

/**
 * @param {Array} freeSeats ที่นั่งที่เลือกได้ เรียงตามผัง (หน้าไปหลัง ซ้ายไปขวา)
 * @returns {{ exact: boolean, options: Array<{ ids: string[], seats: Array, matched: string[] }> }}
 *   exact = false เมื่อไม่มีที่ว่างที่ตรงทุกข้อ และ options เป็นตัวที่ใกล้เคียงที่สุด
 */
export function recommendSeats(freeSeats, { people = 1, prefs = [] } = {}) {
  const wanted = prefs.filter((pref) => SEAT_PREFS.includes(pref) && (pref !== 'together' || people > 1));
  const seats = freeSeats.filter((seat) => seat.traits);
  if (!wanted.length || people < 1 || seats.length < people) return { exact: false, options: [] };

  // เลือกตัวที่ดีที่สุดทีละตัว แล้วจัดใหม่จากที่นั่งที่เหลือ — ตัวเลือกจึงไม่ซ้อนที่นั่งกัน
  // และตัวถัดไปยังเป็นกลุ่มที่ดีที่สุดของที่เหลือจริง
  const options = [];
  let pool = seats;
  let exact = false;
  while (options.length < MAX_OPTIONS && pool.length >= people) {
    const candidates = buildGroups(pool, people, wanted);
    const complete = candidates.filter((option) => option.matched.length === wanted.length);
    if (!options.length) exact = complete.length > 0;
    else if (exact && !complete.length) break;

    const [best] = (complete.length ? complete : candidates).sort((x, y) => y.score - x.score || x.order - y.order);
    options.push({ ids: best.ids, seats: best.seats, matched: best.matched });
    pool = pool.filter((seat) => !best.seats.includes(seat));
  }

  return { exact, options };
}
