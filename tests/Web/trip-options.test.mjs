import test from 'node:test';
import assert from 'node:assert/strict';
import {
  bookedOptionLines, chosenIn, keepAvailable, leftFor, optionLines, optionOverview, optionsTotal, toggleChoice, withChoice,
} from '../../resources/js/lib/tripOptions.js';

const flight = { id: 1, name: 'ตั๋วเครื่องบิน', choices: [
  { id: 11, name: 'ไม่รวม', price: 0, available: null, is_sold_out: false },
  { id: 12, name: 'รวม', price: 4500, available: 2, is_sold_out: false },
] };
const atv = { id: 2, name: 'เอทีวี', choices: [
  { id: 21, name: 'ไม่ขับ', price: 0, available: null, is_sold_out: false },
  { id: 22, name: 'ขับคนเดียว', price: 900, available: 0, is_sold_out: true },
] };
const groups = [flight, atv];

test('picking in one group replaces only that group', () => {
  assert.deepEqual(withChoice(flight, [11, 21], 12), [21, 12]);
  assert.deepEqual(withChoice(flight, [12, 21], null), [21]);
  assert.equal(chosenIn(atv, [12, 21]).name, 'ไม่ขับ');
});

test('tapping the picked choice again clears it', () => {
  assert.deepEqual(toggleChoice(flight, [21], 12), [21, 12]);
  assert.deepEqual(toggleChoice(flight, [21, 12], 12), [21]);
  assert.deepEqual(toggleChoice(flight, [21, 12], 11), [21, 11]);
  assert.deepEqual(toggleChoice(flight, undefined, 11), [11]);
});

test('changing round drops choices that are gone or sold out', () => {
  assert.deepEqual(keepAvailable(groups, [12, 22, 99]), [12]);
});

test('totals and lines add up per traveller', () => {
  const people = [[12, 21], [12, 21], [11, 21]];
  assert.equal(optionsTotal(groups, people), 9000);
  assert.deepEqual(optionLines(groups, people).map((l) => [l.name, l.count]), [['ไม่รวม', 1], ['รวม', 2], ['ไม่ขับ', 3]]);
  assert.equal(optionsTotal(undefined, people), 0);
});

test('friends in the same booking use up the same quota', () => {
  const choice = flight.choices[1];
  assert.equal(leftFor(choice, [[12], [], []], 1), 1);
  assert.equal(leftFor(choice, [[12], [12], []], 2), 0);
  assert.equal(leftFor(choice, [[12], [12]], 1), 1);
  assert.equal(leftFor(flight.choices[0], [[11]], 0), null);
});

test('booked lines group the same choice at the same price', () => {
  const option = (price) => ({ group_name: 'เอทีวี', choice_name: 'ขับ', price });
  assert.deepEqual(
    bookedOptionLines([{ options: [option(500)] }, { options: [option(500)] }, { options: [option(700)] }, {}]).map((l) => [l.price, l.count]),
    [[500, 2], [700, 1]],
  );
});

test('trip page shows the lowest price until a round is picked', () => {
  const round = (price) => ({ option_groups: [{ id: 2, name: 'เอทีวี', choices: [{ id: 22, name: 'ขับคนเดียว', price }] }] });
  const [cheap, dear] = [round(700), round(900)];
  const overview = optionOverview([dear, cheap, {}]);
  assert.deepEqual([overview[0].choices[0].price, overview[0].choices[0].from], [700, true]);
  assert.deepEqual([optionOverview([dear, cheap], dear)[0].choices[0].price], [900]);
  assert.deepEqual(optionOverview([{}, { option_groups: [] }]), []);
});
