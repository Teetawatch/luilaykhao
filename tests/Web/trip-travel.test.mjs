/* ป้ายวิธีเดินทางของทริปต่างประเทศ (resources/js/lib/tripTravel.js)
 * สิ่งที่ต้องถูก: ไม่มีข้อมูล = ไม่ขึ้นป้าย (ห้ามเดา), บอกที่ตัวรอบเฉพาะทริปที่มีหลายแบบ,
 * เรื่องตั๋วเครื่องบินไม่โผล่กับทริปที่นั่งรถอย่างเดียว
 * รัน: node tests/Web/trip-travel.test.mjs */
import assert from 'node:assert/strict';
import {
  scheduleTravelIcon, scheduleTravelLabel, tripHasMixedTravel, tripNeedsNoFlight,
  tripPlaceLabel, tripTravelIcon, tripTravelLabel,
} from '../../resources/js/lib/tripTravel.js';

const laos = { country_label: 'ลาว', location: 'หลวงพระบาง', travel_modes: ['road'] };
const vietnam = { country_label: 'เวียดนาม', travel_modes: ['road', 'air'] };

assert.equal(tripPlaceLabel(laos), 'ลาว · เดินทางโดยรถ');
assert.equal(tripPlaceLabel(vietnam), 'เวียดนาม · มีทั้งรถและเครื่องบิน');
assert.equal(tripTravelLabel({ travel_modes: ['road', 'boat', 'air'] }), 'มีทั้งรถ เรือ และเครื่องบิน');

// ในประเทศ / ไม่มีรอบเปิด / payload เก่าที่ยังไม่มีคีย์นี้
assert.equal(tripPlaceLabel({ location: 'เชียงใหม่', travel_modes: [] }), 'เชียงใหม่');
assert.equal(tripPlaceLabel({ country_label: 'ลาว' }), 'ลาว');
assert.equal(tripTravelLabel(null), '');
assert.equal(tripPlaceLabel({}), '');

assert.equal(tripHasMixedTravel(laos), false);
assert.equal(tripHasMixedTravel(vietnam), true);

assert.equal(tripNeedsNoFlight(laos), true);
assert.equal(tripNeedsNoFlight(vietnam), false);
assert.equal(tripNeedsNoFlight({ travel_modes: [] }), false);

assert.equal(scheduleTravelLabel({ transport_type: 'bus' }), 'เดินทางโดยรถ');
assert.equal(scheduleTravelLabel({ transport_type: 'flight' }), 'เดินทางโดยเครื่องบิน');
assert.equal(scheduleTravelLabel({}), '');
assert.equal(scheduleTravelIcon({ transport_type: 'flight' }), 'flight');
assert.equal(tripTravelIcon(laos), 'directions_bus');
assert.equal(tripTravelIcon(vietnam), 'commute');

console.log('trip-travel: ok');
