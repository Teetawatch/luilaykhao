/* หนึ่งบรรทัดใน "สิ่งที่ต้องเตรียม" / "รวม-ไม่รวมในราคา" ของหน้าทริป
 *
 * แอดมินกรอกเป็นข้อความอิสระ แต่เขียนเป็นแบบแผนอยู่แล้วสองแบบ คือ "หัวข้อ: คำอธิบาย"
 * กับ "ชื่อ (รายละเอียด)" — แยกตรงนี้ให้หน้าเว็บวาดคนละน้ำหนักได้ ข้อความที่ไม่เข้า
 * แบบแผนแสดงทั้งบรรทัดตามที่กรอก ไม่ตัดและไม่เดา
 *
 * กฎแยกข้อความและคำ → ไอคอนเป็นชุดเดียวกับแอป (luilaykhao-app
 * lib/utils/trip_item_entry.dart) แก้ที่ไหนต้องแก้อีกที่ให้ตรงกัน */

// หัวข้อยาวกว่านี้คือประโยค ไม่ใช่หัวข้อ
const MAX_TITLE_LENGTH = 60;
const BRACKET_TAIL = /^([^()（）]+?)\s*[(（]([^()（）]+)[)）]$/;
// วงเล็บที่มีแต่ราคา — ราคาต่อหน่วย ("กิโลกรัมละ 30 บาท") ไม่เข้า ต้องอ่านทั้งวลี
const PRICE_ONLY = /^(?:฿|THB)?\s*(\d{1,3}(?:,\d{3})+|\d+)\s*(?:บาท|฿|THB|baht|泰铢)?$/i;
const CURRENCY = /บาท|฿|THB|baht|泰铢/i;
const isDigit = (char) => char >= '0' && char <= '9';

/** ตำแหน่ง ":" ที่คั่นหัวข้อกับคำอธิบาย — ข้ามเวลา (05:30), ลิงก์ และ ":" ในวงเล็บ */
function titleColon(text) {
  let depth = 0;
  for (let i = 0; i < text.length && i <= MAX_TITLE_LENGTH; i++) {
    const char = text[i];
    if (char === '(' || char === '（') depth++;
    if (char === ')' || char === '）') depth--;
    if ((char !== ':' && char !== '：') || depth !== 0) continue;
    if (i < 2 || !text.slice(i + 1).trim()) return -1;
    const next = text[i + 1];
    if (next === '/' || (isDigit(text[i - 1]) && isDigit(next))) continue;
    return i;
  }
  return -1;
}

/** withPrice = วงเล็บที่เป็นราคาล้วนออกมาเป็น price ("฿1,400") แทน detail */
export function parseTripItem(raw, { withPrice = false } = {}) {
  const text = String(raw ?? '').replace(/\s+/g, ' ').trim();

  const colon = titleColon(text);
  if (colon > 0) {
    return { title: text.slice(0, colon).trim(), detail: text.slice(colon + 1).trim() };
  }

  const match = BRACKET_TAIL.exec(text);
  if (match && match[1].length <= MAX_TITLE_LENGTH && match[2].trim()) {
    const inside = match[2].trim();
    const amount = withPrice && CURRENCY.test(inside) ? PRICE_ONLY.exec(inside)?.[1] : null;
    if (amount) return { title: match[1], detail: '', price: `฿${amount}` };
    return { title: match[1], detail: inside };
  }

  return { title: text, detail: '' };
}

/** ชื่อไอคอน Material Symbols ของสิ่งที่ข้อความพูดถึง — null = ไม่รู้จัก
 *
 * เอาคำที่ขึ้นก่อนในข้อความ เพราะคนเขียนเอาเรื่องหลักขึ้นต้นเสมอ คำที่เริ่มที่เดียวกัน
 * เอาคำที่ยาวกว่า ("เสื้อกันฝน" ชนะ "เสื้อ") */
export function tripItemIcon(text) {
  let best = null;
  for (const [pattern, icon] of ICON_RULES) {
    const match = pattern.exec(text);
    if (!match) continue;
    const { index } = match;
    const { length } = match[0];
    if (!best || index < best.index || (index === best.index && length > best.length)) {
      best = { icon, index, length };
    }
  }
  return best?.icon ?? null;
}

// คำอังกฤษต้องตรงทั้งคำ — ไม่งั้น "hat" ไปเจอใน "that"
function words(local, english) {
  return new RegExp(`${local}|\\b(?:${english})\\b`, 'i');
}

const ICON_RULES = [
  [words('ค่ารถตู้|รถตู้|รถปรับอากาศ|面包车', 'vans?|minivans?|minibus'), 'airport_shuttle'],
  [words('รถโฟวิล|รถกระบะ|รถราง|ค่ารถ|รถรับ|รถนำส่ง|皮卡|越野车', '4wd|4x4|pickup trucks?|cars?'), 'directions_car'],
  [words('รถ ATV|ค่ารถ ATV|เอทีวี|มอเตอร์ไซค์|摩托车', 'atvs?|motorbikes?|motorcycles?'), 'two_wheeler'],
  [words('ค่าเรือ|เรือ(?!ง)|ล่องแพ|ถ่อแพ|船|竹筏', 'boats?|ferry|longtail|rafts?|rafting'), 'directions_boat'],
  [words('ตั๋วเครื่องบิน|สนามบิน|机票|机场', 'flights?|airfare|airport'), 'flight'],
  [words('จุดรับ|รับ ?- ?ส่ง|接送', 'pick-?up(?: points?)?|transfers?'), 'location_on'],
  [words('อาหาร|มื้อ|ขนม|ของว่าง|บุฟเฟต์|ซีฟู้ด|หม้อไฟ|餐|零食', 'meals?|food|breakfast|lunch|dinner|buffet|snacks?'), 'restaurant'],
  [words('น้ำดื่ม|ขวดน้ำ|กระติก|饮用水|水壶|水瓶', '(?:drinking |bottled )?water|water bottles?'), 'water_drop'],
  [words('เครื่องดื่ม|饮料|饮品', 'drinks?|beverages?'), 'local_cafe'],
  [words('ที่พัก|ห้องพัก|โฮมสเตย์|โรงแรม|住宿|民宿|酒店', 'homestay|hotels?|accommodation|lodging|single room'), 'hotel'],
  [words('เต็นท์|กางเต็นท์|แคมป์ปิ้ง|帐篷|露营', 'tents?|camping|campsite'), 'festival'],
  [words('ถุงนอน|หมอน|ผ้าห่ม|睡袋', 'sleeping bags?|pillows?|blankets?'), 'bed'],
  [words('ค่าเข้า|ค่าธรรมเนียม|อุทยาน|ค่าลงทะเบียน|ค่าบำรุง|ค่าตั๋วเข้า|门票|入园', 'entrance|entry|admission|park fees?'), 'confirmation_number'],
  [words('ประกัน|保险', 'insurance'), 'verified_user'],
  [words('สตาฟ|ทีมงาน|เจ้าหน้าที่|领队|工作人员', 'staff|crew|trip leaders?'), 'support_agent'],
  [words('เจ้าหน้าที่นำทาง|ไกด์|นำทาง|向导', 'guides?'), 'explore'],
  [words('ลูกหาบ|挑夫', 'porters?'), 'luggage'],
  [words('ถ่ายรูป|ถ่ายภาพ|拍照|摄影', 'photos?|photography'), 'photo_camera'],
  [words('เจ้าหน้าที่ถ่ายวิดีโอ|ถ่ายวิดีโอ|วิดีโอ|视频', 'videos?'), 'videocam'],
  [words('ซิปไลน์|滑索', 'zip-?lin(?:e|es|ing)'), 'paragliding'],
  [words('ค่าเช่า|租', 'rentals?'), 'handyman'],
  [words('ดำน้ำ|潜水|浮潜', 'diving|snorkel(?:l?ing)?'), 'scuba_diving'],
  [words('จักรยาน|自行车', 'bicycles?|bikes?|cycling'), 'pedal_bike'],
  [words('น้ำมัน|燃油', 'fuel|petrol'), 'local_gas_station'],
  [words('กิจกรรม|กระเช้า|活动|缆车', 'activit(?:y|ies)|cable cars?'), 'local_activity'],
  [words('เอกสาร|หนังสือเดินทาง|หนังสือผ่านแดน|พาสปอร์ต|บัตรประชาชน|วีซ่า|ข้ามด่าน|护照|身份证|签证|边境', 'passports?|id cards?|visas?|border pass|documents?'), 'badge'],
  [words('เงินสด|เงินสำหรับ|แลกเงิน|ทิป(?!ป)|现金|小费', 'cash|tips?|gratuit(?:y|ies)'), 'payments'],
  [words('ซิม(?!พ)|โรมมิ่ง|อินเทอร์เน็ต|电话卡|网络', 'sim(?: cards?)?|roaming|internet'), 'signal_cellular_alt'],
  [words('รองเท้า|ไม้โพล|ไม้เท้า|鞋|登山杖', '(?:hiking |trekking )?(?:shoes?|boots|sandals|poles?)'), 'hiking'],
  [words('เสื้อผ้า|เสื้อ|ชุด(?!ตักบาตร)|กางเกง|แต่งกาย|ถุงเท้า|ผ้าโพก|衣|裤|袜', 'clothes|clothing|outfits?|shirts?|pants|trousers|socks'), 'checkroom'],
  [words('เสื้อกันฝน|ร่ม(?!ม|่)|雨衣|雨伞', 'rain ?coats?|rain jackets?|umbrellas?'), 'umbrella'],
  [words('เสื้อกันหนาว|เสื้อกันลม|แจ็กเก็ต|หมวกไหมพรม|ถุงมือ|สภาพอากาศ|外套|毛衣|手套|毛线帽', '(?:warm |down )?jackets?|sweaters?|gloves|beanies?|warm clothes'), 'ac_unit'],
  [words('หมวก|แว่น|กันแดด|ครีมกันแดด|ปลอกแขน|帽|墨镜|防晒', 'hats?|caps?|sunglasses|sunscreen|arm sleeves'), 'wb_sunny'],
  [words('ไฟฉาย|ไฟคาด|头灯|手电', 'flashlights?|headlamps?|torch'), 'flashlight_on'],
  [words('พาวเวอร์แบง[กค]์|แบตเตอรี่|สายชาร์จ|อุปกรณ์อิเล็กทรอนิกส์|充电', 'power ?banks?|chargers?|electronics|electronic devices'), 'battery_charging_full'],
  [words('ยาประจำ|ยาสามัญ|ยาแก้|ยาทา|ยาส่วนตัว|ยากัน|药', 'medicines?|medications?|first[- ]aid'), 'medication'],
  [words('สเปรย์กันยุง|กันแมลง|กันทาก|驱蚊|驱虫', '(?:insect|mosquito) (?:repellent|spray)'), 'shield'],
  [words('สุขภาพ|健康', 'health'), 'health_and_safety'],
  [words('ผ้าเช็ดตัว|ผ้าขนหนู|อาบน้ำ|ของใช้ส่วนตัว|毛巾|洗漱', 'towels?|toiletries|personal items'), 'bathtub'],
  [words('กระเป๋า|เป้|สัมภาระ|อุปกรณ์ระหว่างเดินทาง|背包|行李', 'backpacks?|day ?packs?|bags?|luggage'), 'backpack'],
  [words('ห้องน้ำ|厕所|卫生间', 'toilets?|restrooms?'), 'wc'],
];
