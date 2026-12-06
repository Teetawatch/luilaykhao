/* ยอดเพิ่มเติม (extra_due) · ติดตามการคืนเงิน + กรอกบัญชี · ค่าทำ Border Pass
 *
 * ลูกค้าที่จองผ่าน LINE ไม่มีแอป — เดิมจ่ายยอดเพิ่มเติม (เช่นค่าทำ Border Pass ที่ทีมงาน
 * เพิ่มทีหลัง) และแจ้งบัญชีรับเงินคืนได้แค่ในแอป ทั้งที่ข้อความ LINE บอกให้ทำ */
import { makeWorld, wait, step, assert, finish } from './support.mjs';

const REF = 'LLK-20261206-0001';
const TRIP = {
  id: 9, slug: 'laos-south', title: 'ลาวใต้ ปากเซ', location: 'Pakse',
  destination_type: 'international', travel_document_mode: 'passport_or_border_pass', border_pass_fee: 100,
};
const SCHEDULE = { id: 90, trip_id: 9, departure_date: '2027-01-20', return_date: '2027-01-23', status: 'open', transport_type: 'van', pickup_points: [], vehicle_options: [] };

const booking = (extra = {}) => ({
  id: 1, booking_ref: REF, status: 'confirmed', viewer_is_owner: true,
  total_amount: 7000, paid_amount: 6900, waived_amount: 0, payment_type: 'full', qr_code: 'Q1', checked_in: false,
  border_pass_total: 100, extra_due: { amount: 100 },
  schedule: { ...SCHEDULE, trip: TRIP }, pickup_point: null, seats: [],
  passengers: [
    { id: 11, name: 'สมชาย ใจดี', travel_document: 'border_pass', border_pass_fee: 100, border_pass_submitted: true },
    { id: 12, name: 'สมหญิง ใจดี', travel_document: 'passport', passport_no: 'AA1234567', border_pass_fee: null, border_pass_submitted: false },
  ],
  installment_payments: [], assigned_staff: [], split: { enabled: false },
  payment_gateway: { provider: 'manual', methods: [] },
  can_modify: false, can_reschedule: false, force_majeure: null, refund: null, pickup_status_open: false,
  ...extra,
});

const routes = (b, extra = {}) => ({
  'POST /auth/line/liff': { data: { token: 'x' } },
  'GET /auth/me': { data: { has_app: true, app_links: {} } },
  'GET /sale-campaign/active': { data: null },
  'GET /referral': { data: { enabled: false } },
  'GET /me/claimable-bookings': { data: { count: 0, trips: [] } },
  'GET /waitlist': { data: [] },
  'GET /trips': { data: [], meta: { current_page: 1, last_page: 1, total: 0 } },
  'GET /bookings': { data: [b], meta: { upcoming_count: 1, past_count: 0 } },
  [`GET /bookings/${REF}`]: { data: b },
  [`GET /bookings/${REF}/announcements`]: { data: [] },
  [`GET /bookings/${REF}/receipts`]: { data: [] },
  [`GET /payments/${REF}/promptpay`]: { data: { qr_data_uri: 'data:image/png;base64,AAA', amount: 100, promptpay_id: '0812345678', bank_name: 'กสิกรไทย', bank_account: '123', bank_holder: 'ลุยเลขาว' } },
  'POST /payments/charge-extra': { data: { status: 'confirmed', amount: 100 } },
  ...extra,
});

/* ═══════════ ยอดเพิ่มเติม ═══════════ */
console.log('\n▶ จ่ายยอดเพิ่มเติม (ค่าทำ Border Pass ที่ทีมงานเพิ่มทีหลัง)');
{
  const world = makeWorld(routes(booking()), { quiet: true });
  const { w, click } = world;
  await wait();
  w.eval(`showBookingDetail("${REF}", "money")`);
  await wait(120);

  step('หน้าใบจองบอกยอดเพิ่มเติมและว่ารวมค่าทำ Border Pass', () => {
    assert(world.text().includes('ยอดเพิ่มเติมที่ต้องชำระ'), world.text().slice(0, 300));
    assert(world.text().includes('รวมค่าทำ Border Pass'), world.text().slice(0, 300));
    assert(world.$('[data-role="pay-extra"]'), 'ไม่มีปุ่มจ่าย');
  });
  step('แท็บการเงินมีบรรทัดค่าทำ Border Pass', () => assert(world.text().includes('ค่าทำ Border Pass'), world.text()));

  click('[data-role="pay-extra"]');
  await wait(120);
  step('ขอ QR ด้วย purpose=extra', () => {
    assert(world.calls.includes(`GET /payments/${REF}/promptpay`), world.calls.join('|'));
  });

  const file = w.document.querySelector('#outArea input[type="file"]');
  assert(file, 'ไม่มีช่องแนบสลิป');
  Object.defineProperty(file, 'files', { value: [new w.File(['x'], 'slip.jpg', { type: 'image/jpeg' })] });
  file.dispatchEvent(new w.Event('change'));
  await wait(20);
  click([...w.document.querySelectorAll('#outArea .btn')].pop());
  await wait(120);
  step('ส่งสลิปไปที่ charge-extra', () => {
    assert(world.bodies.some((b) => b.key === 'POST /payments/charge-extra'), world.bodies.map((b) => b.key).join('|'));
  });
}

console.log('\n▶ ไม่มียอดเพิ่มเติม = ไม่มีปุ่ม');
{
  const world = makeWorld(routes(booking({ extra_due: { amount: 0 }, paid_amount: 7000 })), { quiet: true });
  const { w } = world;
  await wait();
  w.eval(`showBookingDetail("${REF}", "trip")`);
  await wait(120);
  step('ไม่มีปุ่มจ่ายยอดเพิ่มเติม', () => assert(!world.$('[data-role="pay-extra"]'), 'มีปุ่มทั้งที่ไม่ค้าง'));
}

/* ═══════════ ผู้เดินทาง: สถานะ Border Pass ═══════════ */
console.log('\n▶ แท็บผู้เดินทางบอกเอกสารเดินทางรายคน');
{
  const world = makeWorld(routes(booking({ passport_url: 'https://example.com/booking-passport/abc' })), { quiet: true });
  const { w, click } = world;
  await wait();
  w.eval(`showBookingDetail("${REF}", "people")`);
  await wait(120);
  step('คนทำ Border Pass เห็นค่าทำและว่าทีมงานยื่นแล้ว', () => {
    assert(world.text().includes('Border Pass · ค่าทำ'), world.text());
    assert(world.text().includes('ทีมงานยื่นทำแล้ว'), world.text());
  });
  step('คนมีพาสปอร์ตเห็นว่าใช้พาสปอร์ต', () => assert(world.text().includes('พาสปอร์ต'), world.text()));
  click('[data-role="passport-url"]');
  step('ปุ่มพาสปอร์ตที่ยังขาดเปิดหน้าตามเก็บ', () => assert(world.opened.includes('https://example.com/booking-passport/abc'), world.opened.join('|')));
}

/* ═══════════ คืนเงิน ═══════════ */
const REFUND = {
  state: 'awaiting_account', amount: 7000, paid_amount: 7000, full: true, reason: 'ทริปไม่ออกเดินทาง',
  account: null, can_edit_account: true, banks: ['พร้อมเพย์', 'กสิกรไทย'], note: null,
  eta_label: ' ภายใน 7 วันทำการ', slip_url: null,
};

console.log('\n▶ แจ้งบัญชีรับเงินคืนใน LINE');
{
  const cancelled = booking({ status: 'cancelled', extra_due: { amount: 0 }, refund: REFUND });
  const world = makeWorld(routes(cancelled, {
    [`POST /bookings/${REF}/refund/account`]: { data: { ...cancelled, refund: { ...REFUND, state: 'requested', account: { bank: 'กสิกรไทย', number_masked: '••••7890', label: 'กสิกรไทย ••••7890' } } }, message: 'บันทึกบัญชีรับเงินคืนแล้ว' },
  }), { quiet: true });
  const { w, click } = world;
  await wait();
  w.eval(`showBookingDetail("${REF}", "trip")`);
  await wait(120);

  step('มีการ์ดติดตามคืนเงินพร้อมขั้นตอน', () => {
    assert(world.$('[data-role="refund"]'), 'ไม่มีการ์ด');
    assert(world.text().includes('แจ้งบัญชีรับเงินคืน') && world.text().includes('โอนคืนแล้ว'), world.text().slice(0, 400));
    assert(world.text().includes('7,000'), world.text().slice(0, 300));
  });

  click('[data-role="refund-account"]');
  await wait(40);
  click([...w.document.querySelectorAll('.sheet-foot .btn')].pop());
  await wait(40);
  step('กรอกไม่ครบไม่ยิง API', () => {
    assert(!world.bodies.some((b) => b.key === `POST /bookings/${REF}/refund/account`), 'ยิงทั้งที่ยังไม่กรอก');
    assert(world.sheetText().includes('กรอกธนาคาร'), world.sheetText());
  });

  w.document.querySelector('#refundAccBank').value = 'กสิกรไทย';
  w.document.querySelector('#refundAccNumber').value = '123-4-56789-0';
  w.document.querySelector('#refundAccName').value = 'สมชาย ใจดี';
  click([...w.document.querySelectorAll('.sheet-foot .btn')].pop());
  await wait(120);
  step('ส่งบัญชีไปที่ refund/account', () => {
    const sent = world.bodies.find((b) => b.key === `POST /bookings/${REF}/refund/account`);
    assert(sent, 'ไม่ได้ยิง');
    const body = JSON.parse(sent.body);
    assert(body.bank === 'กสิกรไทย' && body.account_number === '123-4-56789-0' && body.account_name === 'สมชาย ใจดี', sent.body);
  });
  step('แจ้งว่าบันทึกแล้ว', () => assert(world.alerts.some((a) => a.includes('บันทึกบัญชี')), world.alerts.join('|')));
}

console.log('\n▶ ทีมงานเริ่มโอนแล้ว — แก้บัญชีไม่ได้');
{
  const processing = booking({ status: 'cancelled', extra_due: { amount: 0 }, refund: { ...REFUND, state: 'processing', can_edit_account: false, account: { bank: 'กสิกรไทย', number_masked: '••••7890', label: 'กสิกรไทย ••••7890' } } });
  const world = makeWorld(routes(processing), { quiet: true });
  const { w } = world;
  await wait();
  w.eval(`showBookingDetail("${REF}", "trip")`);
  await wait(120);
  step('ไม่มีปุ่มแก้บัญชี แต่บอกบัญชีที่จะโอนเข้า', () => {
    assert(!world.$('[data-role="refund-account"]'), 'ยังมีปุ่ม');
    assert(world.text().includes('กสิกรไทย ••••7890'), world.text().slice(0, 400));
  });
}

/* ═══════════ เช่าอุปกรณ์เพิ่มหลังจอง ═══════════ */
const CATALOG = [
  { key: 'pole', name: 'ไม้เท้าเดินป่า', price: 80, description: 'คู่', image_url: null, parts: [] },
  { key: 'bag', name: 'ถุงนอน', price: 150, description: null, image_url: null, parts: [{ name: 'แผ่นรองนอน', quantity: 1 }] },
  { key: 'free', name: 'ไฟฉาย', price: 0, description: null, image_url: null, parts: [] },
];
const overview = (extra = {}) => ({
  booking_ref: REF, open: true, closed_reason: null, closes_at: '2027-01-19T00:00:00+07:00', last_day: '2027-01-18',
  last_day_label: '18 มกราคม 2570', cutoff_days: 2, catalog: CATALOG, passenger_count: 2,
  selected_rentals: [], rentals_total: 0, extra_due: 0, orders: [], ...extra,
});
const ORDER = { id: 5, status: 'awaiting_payment', amount: 310, items: [
  { key: 'pole', name: 'ไม้เท้าเดินป่า', unit_price: 80, quantity: 2, total_price: 160 },
  { key: 'bag', name: 'ถุงนอน', unit_price: 150, quantity: 1, total_price: 150 },
], created_at: '2026-12-06T10:00:00+07:00', paid_at: null, cancelled_at: null, cancel_reason: null };

console.log('\n▶ เช่าอุปกรณ์เพิ่มหลังจองใน LINE');
{
  const paid = booking({ extra_due: { amount: 0 }, paid_amount: 7000, rental_ordering: { open: true, closes_at: '2027-01-19T00:00:00+07:00', last_day: '2027-01-18', item_count: 2 } });
  const afterOrder = { ...paid, total_amount: 7310, rentals_total: 310, extra_due: { amount: 310 } };
  const world = makeWorld(routes(paid, {
    [`GET /bookings/${REF}/rentals`]: { data: overview() },
    [`POST /bookings/${REF}/rentals`]: { data: { order: ORDER, overview: overview({ extra_due: 310, orders: [ORDER] }), booking: afterOrder } },
  }), { quiet: true });
  const { w, click } = world;
  await wait();
  w.eval(`showBookingDetail("${REF}", "manage")`);
  await wait(120);

  step('แท็บจัดการมีปุ่มเช่าอุปกรณ์เพิ่ม บอกวันสุดท้าย', () => {
    assert(world.text().includes('เช่าอุปกรณ์เพิ่ม'), world.text().slice(0, 400));
    assert(world.text().includes('สั่งเพิ่มได้ถึง'), world.text().slice(0, 400));
  });
  click([...w.document.querySelectorAll('.tabpane .pick')].find((n) => n.textContent.includes('เช่าอุปกรณ์เพิ่ม')));
  await wait(120);

  step('แสดงเฉพาะของที่มีราคา และของในชุด', () => {
    assert(world.$('[data-rental="pole"]') && world.$('[data-rental="bag"]'), world.text().slice(0, 400));
    assert(!world.$('[data-rental="free"]'), 'ของฟรีไม่ควรขายในหน้านี้');
    assert(world.text().includes('ในชุดมี แผ่นรองนอน 1'), world.text().slice(0, 500));
    assert(world.$('[data-role="rental-submit"]').disabled, 'ยังไม่เลือกแต่กดสั่งได้');
  });

  click('[data-rental="pole"] [data-step="1"]');
  click('[data-rental="pole"] [data-step="1"]');
  click('[data-rental="bag"] [data-step="1"]');
  step('ยอดรวมขยับตามจำนวน', () => assert(world.$('[data-role="rental-submit"]').textContent.includes('310'), world.$('[data-role="rental-submit"]').textContent));

  click('[data-role="rental-submit"]');
  await wait(120);
  step('ส่งรายการ {key, quantity} ไปที่ rentals', () => {
    const sent = world.bodies.find((b) => b.key === `POST /bookings/${REF}/rentals`);
    assert(sent, 'ไม่ได้ยิง');
    const body = JSON.parse(sent.body);
    const pole = body.items.find((i) => i.key === 'pole');
    const bag = body.items.find((i) => i.key === 'bag');
    assert(body.items.length === 2 && pole.quantity === 2 && bag.quantity === 1, sent.body);
  });
  step('ต่อไปหน้าจ่ายยอดเพิ่มเติม 310', () => {
    assert(world.text().includes('ค่าเช่าอุปกรณ์'), world.text().slice(0, 300));
    assert(world.calls.includes(`GET /payments/${REF}/promptpay`), world.calls.join('|'));
  });
}

console.log('\n▶ มีก้อนรอชำระอยู่ — จ่ายหรือยกเลิกก่อน สั่งใหม่ไม่ได้');
{
  const pending = booking({ extra_due: { amount: 310 }, rental_ordering: { open: true, last_day: '2027-01-18', item_count: 2 } });
  const cancelledOrder = { ...ORDER, status: 'cancelled', cancelled_at: '2026-12-06T11:00:00+07:00', cancel_reason: 'ลูกค้ายกเลิกเอง' };
  const world = makeWorld(routes(pending, {
    [`GET /bookings/${REF}/rentals`]: { data: overview({ extra_due: 310, orders: [ORDER] }) },
    [`DELETE /bookings/${REF}/rentals/orders/5`]: { data: { order: cancelledOrder, overview: overview({ orders: [cancelledOrder] }), booking: { ...pending, extra_due: { amount: 0 } } } },
  }), { quiet: true });
  const { w, click } = world;
  await wait();
  w.eval(`showRentalOrders(${JSON.stringify(pending)})`);
  await wait(120);
  step('ไม่มีรายการให้เลือก มีปุ่มจ่ายและยกเลิก', () => {
    assert(!world.$('[data-role="rental-submit"]'), 'ยังสั่งเพิ่มได้');
    assert(world.$('[data-role="rental-pay"]') && world.$('[data-role="rental-cancel"]'), world.text().slice(0, 400));
    assert(world.text().includes('รอชำระ'), world.text().slice(0, 400));
  });

  click('[data-role="rental-cancel"]');
  await wait(40);
  click([...w.document.querySelectorAll('.sheet-foot .btn')].pop());
  await wait(120);
  step('ยกเลิกแล้วกลับมาเลือกใหม่ได้', () => {
    assert(world.calls.includes(`DELETE /bookings/${REF}/rentals/orders/5`), world.calls.join('|'));
    assert(world.$('[data-role="rental-submit"]'), 'สั่งใหม่ไม่ได้');
    assert(world.text().includes('ยกเลิกแล้ว'), world.text().slice(0, 500));
  });
}

console.log('\n▶ ปิดรับแล้ว / ทริปไม่มีของให้เช่า');
{
  const closed = booking({ extra_due: { amount: 0 }, rental_ordering: { open: false, last_day: '2027-01-18', item_count: 2 } });
  const world = makeWorld(routes(closed, {
    [`GET /bookings/${REF}/rentals`]: { data: overview({ open: false, closed_reason: 'ปิดรับเช่าอุปกรณ์เพิ่มแล้ว (เปิดถึง 2 วันก่อนเดินทาง)' }) },
  }), { quiet: true });
  const { w } = world;
  await wait();
  w.eval(`showBookingDetail("${REF}", "manage")`);
  await wait(120);
  step('ปิดรับแล้วไม่มีปุ่มในแท็บจัดการ', () => assert(!world.text().includes('เช่าอุปกรณ์เพิ่ม'), world.text().slice(0, 400)));
  w.eval(`showRentalOrders(${JSON.stringify(closed)})`);
  await wait(120);
  step('เปิดตรงๆ ก็บอกเหตุผลที่ปิด', () => {
    assert(world.$('[data-role="rental-closed"]'), world.text().slice(0, 300));
    assert(!world.$('[data-role="rental-submit"]'), 'ยังสั่งได้');
  });
}

finish();
