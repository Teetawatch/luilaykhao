/* รายการรอบบินของหน้า "เตรียมบิน" (resources/js/components/admin/travel/travelPrep.js)
 * สิ่งที่ต้องถูก: รอบของทริปเดียวกันอยู่กลุ่มเดียว ทริปที่ออกก่อนอยู่บน ทริปชื่อซ้ำไม่ปนกัน
 * รัน: node tests/Web/travel-prep-rounds.test.mjs */
import assert from 'node:assert/strict';
import { groupByTrip, thaiDateRange } from '../../resources/js/components/admin/travel/travelPrep.js';

const rounds = [
  { schedule_id: 1, trip_id: 9, trip_title: 'ฟูจิ', country: 'ญี่ปุ่น', people: 2 },
  { schedule_id: 2, trip_id: 4, trip_title: 'ฟูจิ', country: 'ญี่ปุ่น', people: 0 },
  { schedule_id: 3, trip_id: 9, trip_title: 'ฟูจิ', country: 'ญี่ปุ่น', people: 3 },
  { schedule_id: 4, trip_id: 5, trip_title: 'ABC Trek', country: 'เนปาล', people: 1 },
];

const trips = groupByTrip(rounds);
assert.deepEqual(trips.map((t) => t.trip_id), [9, 4, 5]);
assert.deepEqual(trips[0].rounds.map((r) => r.schedule_id), [1, 3]);
assert.equal(trips[0].people, 5);

assert.deepEqual(groupByTrip(rounds, ' abc ').map((t) => t.trip_id), [5]);
assert.deepEqual(groupByTrip(rounds, 'เนปาล').map((t) => t.trip_id), [5]);
assert.deepEqual(groupByTrip(rounds, 'ไม่มี'), []);

assert.equal(thaiDateRange('2027-03-10', '2027-03-14'), '10 – 14 มี.ค. 2570');
assert.equal(thaiDateRange('2027-03-30', '2027-04-02'), '30 มี.ค. 2570 – 2 เม.ย. 2570');
assert.equal(thaiDateRange('2027-03-10', '2027-03-10'), '10 มี.ค. 2570');
assert.equal(thaiDateRange('2027-03-10', null), '10 มี.ค. 2570');

console.log('travel-prep-rounds: ok');
