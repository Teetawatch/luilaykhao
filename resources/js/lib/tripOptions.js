/**
 * กลุ่มตัวเลือกของทริป (ตั๋วเครื่องบิน / เอทีวี …) — คนละไม่เกินหนึ่งข้อต่อกลุ่ม ไม่เลือกก็จองได้
 *
 * groups = `option_groups` ของรอบจาก API ราคาคือส่วนที่บวกเพิ่มต่อคนหลังทับค่าเฉพาะรอบแล้ว
 * เซิร์ฟเวอร์ (TripOptionService) คิดราคาและจำนวนอีกครั้งเสมอ ตัวเลขที่นี่ไว้แสดงอย่างเดียว
 */

/** ข้อที่เลือกไว้ของกลุ่มนี้ — null = ยังไม่เลือก หรือข้อนั้นไม่อยู่ในรอบแล้ว */
export function chosenIn(group, ids) {
  return group.choices.find((choice) => (ids || []).includes(choice.id)) || null;
}

/** เลือกข้อใหม่ของกลุ่มหนึ่ง โดยไม่แตะกลุ่มอื่น — choiceId ว่าง = ล้างกลุ่มนั้น */
export function withChoice(group, ids, choiceId) {
  const others = (ids || []).filter((id) => !group.choices.some((choice) => choice.id === id));
  return choiceId ? [...others, choiceId] : others;
}

/** กดข้อหนึ่งในหน้าจอง — กดข้อที่เลือกอยู่ซ้ำ = ยกเลิก */
export function toggleChoice(group, ids, choiceId) {
  return withChoice(group, ids, (ids || []).includes(choiceId) ? null : choiceId);
}

/** เปลี่ยนรอบแล้วข้อเดิมอาจไม่มี/เต็ม — เก็บเฉพาะข้อที่ยังเลือกได้ */
export function keepAvailable(groups, ids) {
  return (groups || [])
    .map((group) => chosenIn(group, ids))
    .filter((choice) => choice && !choice.is_sold_out)
    .map((choice) => choice.id);
}

/** ราคาตัวเลือกรวมของทุกคน */
export function optionsTotal(groups, idsPerPassenger) {
  return idsPerPassenger.reduce(
    (sum, ids) => sum + (groups || []).reduce((s, group) => s + Number(chosenIn(group, ids)?.price || 0), 0),
    0,
  );
}

/** บรรทัดสรุป "กลุ่ม: ข้อ × จำนวนคน" เรียงตามที่แอดมินตั้ง รวมข้อที่ไม่คิดเงินด้วย */
export function optionLines(groups, idsPerPassenger) {
  return (groups || []).flatMap((group) => group.choices
    .map((choice) => ({
      key: choice.id,
      group: group.name,
      name: choice.name,
      price: Number(choice.price || 0),
      count: idsPerPassenger.filter((ids) => (ids || []).includes(choice.id)).length,
    }))
    .filter((line) => line.count > 0));
}

/** บรรทัดเดียวกันจากใบจองที่บันทึกแล้ว (passengers[].options) — ราคาที่ตกลงไว้ตอนจอง */
export function bookedOptionLines(passengers) {
  const lines = new Map();
  (passengers || []).forEach((passenger) => (passenger.options || []).forEach((option) => {
    const key = `${option.group_name}|${option.choice_name}|${option.price}`;
    const line = lines.get(key)
      || { key, group: option.group_name, name: option.choice_name, price: Number(option.price || 0), count: 0 };
    line.count += 1;
    lines.set(key, line);
  }));
  return [...lines.values()];
}

/**
 * เหลือให้คนนี้เลือกอีกไหม — นับคนอื่นในใบเดียวกันที่เลือกข้อเดียวกันไปแล้วด้วย
 * null = ไม่จำกัด
 */
export function leftFor(choice, idsPerPassenger, passengerIndex) {
  if (choice.available === null || choice.available === undefined) return null;
  const taken = idsPerPassenger.filter((ids, i) => i !== passengerIndex && (ids || []).includes(choice.id)).length;
  return Math.max(0, choice.available - taken);
}

/**
 * ตัวเลือกไว้โชว์บนหน้าทริป — เลือกรอบแล้วใช้ราคาของรอบนั้น ยังไม่เลือกใช้ราคาต่ำสุดของทุกรอบ
 * (`from` = แต่ละรอบราคาไม่เท่ากัน หน้าเว็บต้องเขียนว่า "เริ่มต้น")
 */
export function optionOverview(schedules, selected = null) {
  const rounds = selected?.option_groups?.length
    ? [selected]
    : (schedules || []).filter((schedule) => schedule.option_groups?.length);
  const groups = new Map();
  rounds.forEach((round) => round.option_groups.forEach((group) => {
    if (!groups.has(group.id)) groups.set(group.id, { ...group, choices: new Map() });
    const choices = groups.get(group.id).choices;
    group.choices.forEach((choice) => {
      const price = Number(choice.price || 0);
      const known = choices.get(choice.id);
      if (!known) choices.set(choice.id, { ...choice, price, from: false });
      else if (known.price !== price) choices.set(choice.id, { ...known, price: Math.min(known.price, price), from: true });
    });
  }));
  return [...groups.values()].map((group) => ({ ...group, choices: [...group.choices.values()] }));
}
