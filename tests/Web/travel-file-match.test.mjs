import test from 'node:test';
import assert from 'node:assert/strict';
import { matchTraveller } from '../../resources/js/lib/travelFileMatch.js';

const people = [
  { id: 1, name: 'สมชาย ใจดี', name_en: 'SOMCHAI JAIDEE', ticket_no: '217-1234567890' },
  { id: 2, name: 'สมหญิง ใจดี', name_en: 'SOMYING JAIDEE', ticket_no: null },
  { id: 3, name: 'สมชาย ใจงาม', name_en: null, ticket_no: null },
];

test('airline order and titles do not matter', () => {
  assert.equal(matchTraveller('JAIDEE_SOMCHAI MR.pdf', people), 1);
  assert.equal(matchTraveller('JAIDEESOMYING.pdf', people), 2);
});

test('a Thai file name or a ticket number also finds the person', () => {
  assert.equal(matchTraveller('ตั๋ว สมชาย ใจงาม.pdf', people), 3);
  assert.equal(matchTraveller('eticket 2171234567890.pdf', people), 1);
});

test('a family name alone is never guessed', () => {
  assert.equal(matchTraveller('JAIDEE.pdf', people), null);
  assert.equal(matchTraveller('booking-1.pdf', people), null);
});

test('two people with the same name are left for the admin', () => {
  assert.equal(matchTraveller('SOMCHAI JAIDEE.pdf', [...people, { ...people[0], id: 9, ticket_no: null }]), null);
});
