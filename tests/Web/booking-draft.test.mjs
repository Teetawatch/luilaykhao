// ฟอร์มจองที่กรอกค้าง (lib/bookingDraft.js)
import assert from 'node:assert/strict';
import { DRAFT_TTL_MS, bookingDraftKeys, createBookingDraftStore, draftHasContent } from '../../resources/js/lib/bookingDraft.js';

function memoryStorage() {
  const data = new Map();
  return { getItem: (k) => (data.has(k) ? data.get(k) : null), setItem: (k, v) => data.set(k, String(v)), removeItem: (k) => data.delete(k), data };
}

assert.deepEqual(bookingDraftKeys(12), { session: 'booking_form_12', draft: 'booking_draft_12' });
assert.deepEqual(bookingDraftKeys(12, 'north'), { session: 'booking_form_12_north', draft: 'booking_draft_12_north' }, 'คีย์เดิมก่อนแยกไฟล์');

let clock = 1000;
const session = memoryStorage();
const local = memoryStorage();
const store = createBookingDraftStore(bookingDraftKeys(7), { session, local, now: () => clock });

const form = { passengers: [{ name: 'สมชาย', id_card: '1101700000000', passport_no: 'AA123', phone: '0812345678' }], passengerCount: 1 };
store.save(form);

assert.deepEqual(store.readSession(), form, 'แท็บนี้ได้ฟอร์มครบรวมเลขบัตร');
const draft = store.readDraft();
assert.equal(draft.data.passengers[0].name, 'สมชาย');
assert.equal('id_card' in draft.data.passengers[0], false, 'ร่าง 7 วันไม่มีเลขบัตร');
assert.equal('passport_no' in draft.data.passengers[0], false, 'ร่าง 7 วันไม่มีเลขพาสปอร์ต');
assert.ok(!local.data.get('booking_draft_7').includes('1101700000000'));

clock += DRAFT_TTL_MS + 1;
assert.equal(store.readDraft(), null, 'หมดอายุ');
assert.equal(local.data.has('booking_draft_7'), false, 'หมดอายุแล้วลบทิ้ง');

clock = 5000;
store.save(form);
store.clear({ keepDraft: true });
assert.equal(store.readSession(), null);
assert.ok(store.readDraft(), 'keepDraft เก็บร่างไว้');
store.clear();
assert.equal(store.readDraft(), null);

assert.equal(draftHasContent({ passengers: [{ name: '  ' }] }), false, 'ยังไม่ได้พิมพ์อะไร = ไม่เสนอ');
assert.equal(draftHasContent({ giftRecipient: 'แม่' }), true);
local.setItem('booking_draft_7', '{oops');
assert.equal(store.readDraft(), null, 'JSON เสียไม่พัง');

const noStorage = createBookingDraftStore(bookingDraftKeys(1), { session: null, local: null });
noStorage.save(form);
assert.equal(noStorage.readSession(), null);
assert.equal(noStorage.readDraft(), null);

console.log('booking-draft: ok');
