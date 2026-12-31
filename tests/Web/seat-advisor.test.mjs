/* ตัวช่วยเลือกที่นั่ง — กรณีเดียวกับแอป test/utils/seat_advisor_test.dart
 * รัน: node tests/Web/seat-advisor.test.mjs */
import test from 'node:test';
import assert from 'node:assert/strict';
import { canAdviseSeats, groupCloseness, recommendSeats } from '../../resources/js/lib/seatAdvisor.js';

const seat = (id, position, sides, sway, next_to = []) => ({
  id, row: Number(id.slice(1)), traits: { position, sides, sway, next_to },
});

// รถตู้ 10 ที่ ตามที่ App\Support\SeatTraits ส่งมา
const van = [
  seat('A1', 'beside_driver', [], 'low'),
  seat('A2', 'front', ['window', 'aisle'], 'low'),
  seat('D2', 'front', ['aisle'], 'low', ['E2']),
  seat('E2', 'front', ['window'], 'low', ['D2']),
  seat('A3', 'middle', ['window', 'aisle'], 'medium'),
  seat('D3', 'middle', ['aisle'], 'medium', ['E3']),
  seat('E3', 'middle', ['window'], 'medium', ['D3']),
  seat('A4', 'last_row', ['window'], 'high', ['B4']),
  seat('B4', 'last_row', [], 'high', ['A4', 'C4']),
  seat('C4', 'last_row', ['window'], 'high', ['B4']),
];
const without = (...ids) => van.filter((s) => !ids.includes(s.id));
const ids = (result) => result.options.map((option) => option.ids.join('+'));

test('motion sickness: front seats first, never the back row', () => {
  const result = recommendSeats(van, { prefs: ['motion'] });
  assert.equal(result.exact, true);
  assert.deepEqual(ids(result), ['A1', 'A2', 'D2']);
});

test('motion sickness with a window', () => {
  assert.deepEqual(ids(recommendSeats(van, { prefs: ['motion', 'window'] })), ['A2', 'E2']);
});

test('nothing fits everything: says so and offers the closest', () => {
  const result = recommendSeats(without('A1', 'A2', 'D2', 'E2'), { prefs: ['motion'] });
  assert.equal(result.exact, false);
  assert.deepEqual(ids(result), ['A3', 'D3', 'E3']);
  assert.deepEqual(result.options[0].matched, []);
});

test('two people together who get carsick sit side by side in front', () => {
  const result = recommendSeats(van, { people: 2, prefs: ['motion', 'together'] });
  assert.equal(result.exact, true);
  assert.deepEqual(ids(result), ['D2+E2']);
});

test('three together take the only row with three seats in a line', () => {
  assert.deepEqual(ids(recommendSeats(van, { people: 3, prefs: ['together'] })), ['A4+B4+C4']);
});

test('later options are the best of the seats that are left', () => {
  const result = recommendSeats(without('A2', 'E2', 'D3'), { people: 2, prefs: ['motion', 'together'] });
  assert.equal(result.exact, false);
  assert.deepEqual(ids(result), ['A1+D2', 'A3+E3', 'A4+B4']);
});

test('options never share a seat', () => {
  const all = recommendSeats(van, { people: 2, prefs: ['together'] }).options.flatMap((option) => option.ids);
  assert.equal(new Set(all).size, all.length);
});

test('"together" means nothing for one person, and no choice gives no advice', () => {
  assert.deepEqual(recommendSeats(van, { people: 1, prefs: ['together'] }).options, []);
  assert.deepEqual(recommendSeats(van, { prefs: [] }).options, []);
});

test('fewer free seats than people gives no advice', () => {
  assert.deepEqual(recommendSeats(van.slice(0, 2), { people: 3, prefs: ['window'] }).options, []);
});

test('says how close a group sits', () => {
  const pick = (...list) => van.filter((s) => list.includes(s.id));
  assert.equal(groupCloseness(pick('D2', 'E2')), 'together');
  assert.equal(groupCloseness(pick('A2', 'D2')), 'same_row');
  assert.equal(groupCloseness(pick('A2', 'A3')), 'near');
  assert.equal(groupCloseness(pick('A2', 'A4')), 'apart');
});

test('an old answer without traits hides the helper', () => {
  assert.equal(canAdviseSeats({ has_seat_map: true, seats: [{ id: 'A1' }] }), false);
  assert.equal(canAdviseSeats({ has_seat_map: true, seats: van }), true);
  assert.equal(canAdviseSeats(null), false);
});
