/* Luilaykhao LIFF — การจองของฉัน + รายละเอียดการจอง
 *
 * โหลดต่อจาก app.js/booking.js/payment.js และใช้ helper ตัวเดียวกัน
 *
 * หน้านี้คือทุกอย่างที่ลูกค้าทำกับใบจองได้หลังจองแล้ว: ดู QR เช็คอิน, จ่ายส่วนที่
 * เหลือ/ค่างวด/ส่วนแบ่งกลุ่ม, เปลี่ยนจุดรับ, เลื่อนรอบ, ยกเลิก, ใบเสร็จ, แนบเอกสาร
 * เพิ่ม และแชร์ลิงก์ติดตามรถ — เดิมต้องออกจาก LINE ไปทำในแอปหรือเว็บทั้งหมด
 */

/* -------------------------- การจองของฉัน -------------------------- */

const BOOKING_SCOPES = ['upcoming', 'past'];
let myBookingScope = 'upcoming';

async function showMyBookings(scope) {
  stopPaymentTimers();
  // รับเฉพาะ scope ที่มีจริง — ฟังก์ชันนี้ถูกใช้เป็น handler หลายที่ และตัว event
  // ที่หลุดเข้ามาเคยกลายเป็น ?scope=[object Event] ที่ไม่มีแท็บไหนถูกเลือกเลย
  if (BOOKING_SCOPES.includes(scope)) myBookingScope = scope;
  loading('กำลังโหลดการจอง…');

  let bookings;
  let meta;
  try {
    const res = await api('/bookings?scope=' + myBookingScope);
    bookings = Array.isArray(res.data) ? res.data : (res.data?.data ?? []);
    meta = res.meta || {};
  } catch (e) {
    return errorScreen(e.message, () => showMyBookings());
  }

  const node = el(`<div></div>`);
  node.appendChild(appbar('การจองของฉัน', backToTrips));
  const content = el(`<div class="content"></div>`);

  const tabs = el(`<div class="chip-row"></div>`);
  [
    ['upcoming', 'กำลังจะถึง', meta.upcoming_count],
    ['past', 'ที่ผ่านมา', meta.past_count],
  ].forEach(([value, label, count]) => {
    const chip = el(`<button type="button" class="chip ${myBookingScope === value ? 'on' : ''}">${label}${count != null ? ` (${count})` : ''}</button>`);
    chip.onclick = () => showMyBookings(value);
    tabs.appendChild(chip);
  });
  content.appendChild(tabs);

  // คิวรอที่นั่ง — ไม่ใช่การจอง แต่เป็นของที่ค้างอยู่ในมือลูกค้าเหมือนกัน
  if (myBookingScope === 'upcoming') content.appendChild(waitlistBlock());

  if (!bookings.length) {
    content.appendChild(el(`<div class="empty">${myBookingScope === 'upcoming' ? 'ยังไม่มีการจองที่กำลังจะถึง' : 'ยังไม่มีการจองที่ผ่านมา'}</div>`));
  }

  bookings.forEach((booking) => content.appendChild(bookingCard(booking)));

  // ใบจองที่ทีมงานจองให้ยังไม่อยู่ในบัญชีนี้ — อยู่ท้ายรายการเมื่อมีใบจองแล้ว
  // แต่คนที่เปิดมาแล้วเห็นหน้าว่าง คือคนที่ต้องการมันที่สุด
  if (myBookingScope === 'upcoming') content.appendChild(claimBlock());

  node.appendChild(content);
  render(node);
}

/** รอบเดิมถูกยกเลิก (เหตุสุดวิสัย/คนไม่ครบ) และยังไม่ได้เลือกรอบใหม่ */
function awaitsNewRound(booking) {
  return !!booking.force_majeure?.awaiting;
}

/** รอบเดิมไม่ได้ออกเพราะผู้ร่วมทริปไม่ครบ — เลือกรับเงินคืนเต็มจำนวนแทนได้ */
function isUnderfilled(booking) {
  return booking.force_majeure?.kind === 'underfilled';
}

/** ขอคืนเงินแล้ว/โอนคืนแล้ว (รอบคนไม่ครบ) — null ถ้าไม่ใช่ */
function refundState(booking) {
  const state = booking.force_majeure?.state;
  return isUnderfilled(booking) && (state === 'refund_requested' || state === 'refunded') ? state : null;
}

function bookingStatusTag(booking) {
  if (awaitsNewRound(booking)) return '<span class="tag warn">รอเลือกรอบใหม่</span>';
  if (refundState(booking) === 'refund_requested') return '<span class="tag">ยกเลิก · รอโอนคืน</span>';
  if (refundState(booking) === 'refunded') return '<span class="tag">คืนเงินแล้ว</span>';
  if (booking.status === 'confirmed') return '<span class="tag ok">ยืนยันแล้ว</span>';
  if (booking.status === 'cancelled') return '<span class="tag">ยกเลิกแล้ว</span>';
  if (booking.slip_ocr_status === 'failed') return '<span class="tag warn">กำลังตรวจสอบยอด</span>';
  return '<span class="tag warn">รอชำระเงิน</span>';
}

function bookingCard(booking) {
  const schedule = booking.schedule || {};
  const outstanding = Math.max(0, Number(booking.total_amount || 0) - Number(booking.paid_amount || 0));
  const card = el(`<div class="card"><div class="body">
    <p class="title">${esc(schedule.trip?.title || 'ทริป')}</p>
    <div class="meta">
      <span>${thaiDate(schedule.departure_date)}</span>
      <span>${esc(booking.booking_ref)}</span>
      ${bookingStatusTag(booking)}
    </div>
    ${booking.status !== 'cancelled' ? earlyDepartureHtml(schedule) : ''}
    <div class="kv" style="margin-top:8px"><span class="k">ยอดรวม</span><span class="v">${baht(booking.total_amount)}</span></div>
    ${outstanding > 0 ? `<div class="kv"><span class="k">ค้างชำระ</span><span class="v price">${baht(outstanding)}</span></div>` : ''}
  </div></div>`);

  card.querySelector('.body').onclick = () => showBookingDetail(booking.booking_ref);

  // รอบเดิมออกไม่ได้ (เหตุสุดวิสัย/คนไม่ครบ) — เรื่องเดียวที่ต้องทำคือเลือกรอบใหม่ (หรือรับเงินคืน)
  if (awaitsNewRound(booking)) {
    const fm = booking.force_majeure;
    const underfilled = isUnderfilled(booking);
    const note = fm.can_choose
      ? (underfilled
        ? `· เลือกรอบใหม่ฟรี หรือรับเงินคืนเต็มจำนวน ภายใน ${esc(fm.decide_by_label || '')}`
        : `· เลือกรอบใหม่ได้ฟรีถึง ${esc(fm.until_label || '')}`)
      : (underfilled ? '· เลยกำหนดเลือกรอบแล้ว เราจะคืนเงินให้ครับ' : '· เลยกำหนดเลือกรอบแล้ว ทักทีมงานได้เลยครับ');
    card.querySelector('.body').appendChild(el(`<div class="banner warn" style="margin-top:8px">
      ${underfilled ? '🌿 รอบนี้ไม่ได้ออกเดินทาง' : '⛈️ รอบนี้ออกเดินทางไม่ได้'}${fm.reason ? ' เนื่องจาก' + esc(fm.reason) : ''}
      ${note}
    </div>`));
    if (booking.viewer_is_owner !== false) {
      if (fm.can_choose && booking.can_reschedule) {
        const btn = el(`<button class="btn" style="margin:0 14px ${fm.can_request_refund ? '8px' : '14px'}">เลือกรอบใหม่</button>`);
        btn.onclick = () => openReschedule(booking, () => showMyBookings());
        card.appendChild(btn);
      }
      if (fm.can_request_refund) {
        const btn = el(`<button class="btn secondary" style="margin:0 14px 14px">${refundButtonLabel(booking)}</button>`);
        btn.onclick = () => openRefund(booking, () => showMyBookings());
        card.appendChild(btn);
      }
      if ((fm.can_choose && booking.can_reschedule) || fm.can_request_refund) return card;
    }
  }

  // ปุ่มจ่ายมีเฉพาะใบที่ "ยังจ่ายครั้งแรกไม่ได้จบ" — ใบที่ส่งสลิปแล้วรอตรวจไม่ต้องจ่ายซ้ำ
  if (booking.status === 'pending' && !booking.slip_ocr_status) {
    const btn = el(`<button class="btn" style="margin:0 14px 14px">ชำระเงิน · ${baht(outstanding)}</button>`);
    btn.onclick = () => openPaymentFor(booking.booking_ref);
    card.appendChild(btn);
  } else {
    const btn = el(`<button class="btn secondary" style="margin:0 14px 14px">ดูรายละเอียด</button>`);
    btn.onclick = () => showBookingDetail(booking.booking_ref);
    card.appendChild(btn);
  }

  return card;
}

/* ------------------- ใบจองที่ทีมงานจองให้ (เคลม) ------------------- */

/* ลูกค้าส่วนใหญ่ที่นี่ทักเข้ามาในไลน์แล้วให้ทีมงานจองให้ ใบจองนั้นถูกสร้างไว้ใน
 * "บัญชีเงา" ที่ผูกกับเบอร์ ไม่ใช่บัญชี LINE ของเขา — ถ้าไม่มีทางผูกเข้าบัญชี
 * ตัวเอง เขาจะเปิด LIFF มาแล้วเห็นหน้าว่าง แล้วต้องกลับไปถามทีมงานทุกครั้ง
 *
 * บัญชีที่ล็อกอินด้วย LINE ไม่มีเบอร์ติดมาด้วย (LINE ไม่ให้) รายการที่ระบบเดาให้
 * จึงมักว่าง — ประตูหลักคือกรอกเลขที่จอง + เบอร์ ซึ่งเปิดให้ใช้เสมอ */

function claimBlock() {
  const wrap = el(`<div></div>`);

  const manual = el(`<div class="pick">
    <div class="pick-body">
      <div class="pick-name">ทีมงานจองให้แล้วแต่ไม่เห็นใบจอง?</div>
      <div class="pick-sub">กรอกเลขที่จองเพื่อผูกเข้าบัญชีนี้</div>
    </div>
    <span class="tag">›</span>
  </div>`);
  manual.onclick = openClaimBooking;

  api('/me/claimable-bookings')
    .then((res) => {
      const count = Number(res.data?.count || 0);
      if (!count || !wrap.isConnected) return;

      const trips = (res.data?.trips || [])
        .map((t) => [t.trip_title, t.departure_date ? thaiDate(t.departure_date) : ''].filter(Boolean).join(' · '))
        .filter(Boolean);

      const card = el(`<div class="card"><div class="body">
        <p class="title">มี ${count} การจองที่น่าจะเป็นของคุณ</p>
        <p class="muted">${trips.length ? esc(trips.join(' / ')) : 'ทีมงานจองไว้ให้ด้วยเบอร์เดียวกับบัญชีนี้'}</p>
      </div></div>`);
      const btn = el(`<button class="btn" style="margin:0 14px 14px">ผูกเข้าบัญชีของฉัน</button>`);
      btn.onclick = openClaimBooking;
      card.appendChild(btn);
      wrap.prepend(card);
    })
    .catch(() => { /* เดาให้ไม่ได้ก็ไม่เป็นไร ประตูกรอกเองยังอยู่ */ });

  wrap.appendChild(manual);
  return wrap;
}

/** กรอกเลขที่จอง + เบอร์ (4 ตัวท้ายก็พอ) — กติกาเดียวกับหน้าค้นหาการจอง */
function openClaimBooking() {
  const sheet = openSheet('ผูกการจองเข้าบัญชี');
  sheet.body.appendChild(el(`<p class="muted">ใส่เลขที่การจองที่ทีมงานแจ้งไว้ กับเบอร์โทรที่ใช้จอง (กรอก 4 ตัวท้ายก็ได้) แล้วใบจองจะขึ้นในบัญชีนี้ทันที</p>`));

  const form = el(`<div style="margin-top:12px">
    ${field('เลขที่การจอง', '<input id="claimRef" placeholder="LLK-20261010-0001" autocapitalize="characters">')}
    ${field('เบอร์โทรที่ใช้จอง', '<input id="claimPhone" inputmode="tel" placeholder="0812345678 หรือ 5678">')}
    <div id="claimBanner"></div>
  </div>`);
  sheet.body.appendChild(form);

  const submit = el(`<button class="btn">ผูกการจอง</button>`);
  submit.onclick = async () => {
    const bookingRef = form.querySelector('#claimRef').value.trim().toUpperCase();
    const phone = form.querySelector('#claimPhone').value.trim();
    const banner = form.querySelector('#claimBanner');

    if (!bookingRef || phone.length < 4) {
      banner.innerHTML = '<div class="banner error">กรอกเลขที่การจอง และเบอร์โทรอย่างน้อย 4 ตัวท้ายครับ</div>';
      return;
    }

    submit.disabled = true;
    submit.textContent = 'กำลังตรวจสอบ…';
    try {
      const res = await api('/bookings/claim', { method: 'POST', body: { booking_ref: bookingRef, phone } });
      sheet.close();
      alert('ผูกการจองเข้าบัญชีของคุณแล้ว');
      showBookingDetail(res.data?.booking_ref || bookingRef);
    } catch (e) {
      banner.innerHTML = `<div class="banner error">${esc(e.message)}</div>`;
      submit.disabled = false;
      submit.textContent = 'ผูกการจอง';
    }
  };
  sheet.foot.appendChild(submit);
}

/* --------------------------- คิวรอของฉัน --------------------------- */

function waitlistBlock() {
  const wrap = el(`<div></div>`);
  api('/waitlist')
    .then((res) => {
      const entries = (res.data || []).filter((e) => e.status !== 'cancelled' && e.status !== 'converted');
      if (!entries.length || !wrap.isConnected) return;

      wrap.appendChild(el(`<div class="section-heading">คิวรอที่นั่ง</div>`));
      entries.forEach((entry) => {
        const schedule = entry.schedule || {};
        const offered = entry.status === 'offered';
        const card = el(`<div class="card"><div class="body">
          <p class="title">${esc(schedule.trip?.title || 'ทริป')}</p>
          <div class="meta">
            <span>${thaiDate(schedule.departure_date)}</span>
            <span>${entry.seat_count || 1} ที่นั่ง</span>
            ${offered ? '<span class="tag ok">ได้สิทธิ์แล้ว</span>' : `<span class="tag">ลำดับที่ ${entry.position ?? '-'}</span>`}
          </div>
          ${offered && entry.expires_at ? `<p class="muted">สิทธิ์หมดอายุ ${esc(new Date(entry.expires_at).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' }))}</p>` : ''}
        </div></div>`);

        if (offered && schedule.trip?.slug) {
          const book = el(`<button class="btn" style="margin:0 14px 14px">จองที่นั่งที่ได้สิทธิ์</button>`);
          book.onclick = () => showTrip(schedule.trip.slug);
          card.appendChild(book);
        }

        const leave = el(`<button class="btn secondary" style="margin:0 14px 14px">ออกจากคิว</button>`);
        leave.onclick = async () => {
          const ok = await askConfirm('ออกจากคิวรอ', 'ออกจากคิวรอของรอบนี้ไหมครับ', 'ออกจากคิว', 'อยู่ต่อ');
          if (!ok) return;
          try {
            await api('/schedules/' + (entry.schedule_id || schedule.id) + '/waitlist', { method: 'DELETE' });
            showMyBookings();
          } catch (e) { alert(e.message); }
        };
        card.appendChild(leave);
        wrap.appendChild(card);
      });
    })
    .catch(() => { /* ไม่มีคิวก็ไม่ต้องบอกอะไร */ });
  return wrap;
}

/* ======================= รายละเอียดการจอง ======================= */

let detail = { booking: null, tab: 'trip' };

async function showBookingDetail(ref, tab) {
  stopPaymentTimers();
  if (tab) detail.tab = tab;

  if (!detail.booking || detail.booking.booking_ref !== ref) {
    loading('กำลังโหลดการจอง…');
    try {
      detail = { booking: (await api('/bookings/' + encodeURIComponent(ref))).data, tab: tab || 'trip' };
    } catch (e) {
      return errorScreen(e.message, () => showBookingDetail(ref));
    }
  }

  const booking = detail.booking;
  const schedule = booking.schedule || {};
  const trip = schedule.trip || {};

  const node = el(`<div></div>`);
  node.appendChild(appbar('การจอง ' + booking.booking_ref, () => showMyBookings()));
  const content = el(`<div class="content"></div>`);

  content.appendChild(el(`<div class="card"><div class="body">
    <p class="title">${esc(trip.title || 'ทริป')}</p>
    <div class="meta">
      <span>${thaiDate(schedule.departure_date)}</span>
      ${bookingStatusTag(booking)}
    </div>
    ${earlyDepartureHtml(schedule)}
  </div></div>`));

  // ติดตามการคืนเงิน (มีบัญชีให้กรอก) แทนข้อความคืนเงินของการ์ดรอบเดิม
  if (booking.refund) content.appendChild(refundBlock(booking));

  // รอบเดิมออกไม่ได้ (เหตุสุดวิสัย) — มาก่อนทุกอย่าง รวมถึงยอดค้าง
  if (booking.force_majeure && !(booking.refund && refundState(booking))) content.appendChild(forceMajeureBlock(booking));

  // สิ่งที่ต้องทำต่อ (ถ้ามี) อยู่บนสุดเสมอ — เงินค้างคือเรื่องที่ต้องเห็นก่อนอย่างอื่น
  const todo = outstandingBlock(booking);
  if (todo) content.appendChild(todo);

  // ข้อเสนอ "ไปต่อกันไหม?" มีเส้นตาย และรอบจะออกหรือไม่ออกขึ้นกับคำตอบนี้
  content.appendChild(flexiOfferBlock(booking));

  const tabs = [
    { key: 'trip', label: 'ทริป' },
    { key: 'people', label: 'ผู้เดินทาง' },
    { key: 'money', label: 'การเงิน' },
    { key: 'manage', label: 'จัดการ' },
  ];
  if (!tabs.some((t) => t.key === detail.tab)) detail.tab = 'trip';

  const tabBar = el(`<div class="tabbar"></div>`);
  tabs.forEach((t) => {
    const btn = el(`<button type="button" class="tab ${detail.tab === t.key ? 'on' : ''}">${esc(t.label)}</button>`);
    btn.onclick = () => showBookingDetail(ref, t.key);
    tabBar.appendChild(btn);
  });
  content.appendChild(tabBar);

  const pane = el(`<div class="tabpane"></div>`);
  content.appendChild(pane);
  node.appendChild(content);
  render(node);

  if (detail.tab === 'trip') renderBookingTrip(pane, booking);
  else if (detail.tab === 'people') renderBookingPeople(pane, booking);
  else if (detail.tab === 'money') renderBookingMoney(pane, booking);
  else renderBookingManage(pane, booking);
}

/** โหลดใบจองใหม่แล้ววาดหน้าเดิม — ใช้หลังทุกการกระทำที่เปลี่ยนใบจอง */
async function reloadBookingDetail() {
  const ref = detail.booking.booking_ref;
  detail.booking = null;
  await showBookingDetail(ref, detail.tab);
}

/* --------- ยอดที่ยังค้าง --------- */

function outstandingBlock(booking) {
  // ยังไม่ได้จ่ายครั้งแรก — ส่งไปหน้าชำระเงินเดิม
  if (booking.status === 'pending' && !booking.slip_ocr_status) {
    const wrap = el(`<div class="banner warn">ยังไม่ได้ชำระเงิน — ที่นั่งจะถูกปล่อยคืนเมื่อหมดเวลา</div>`);
    const btn = el(`<button class="btn">ชำระเงิน</button>`);
    btn.onclick = () => showPayment(booking);
    const box = el(`<div></div>`);
    box.appendChild(wrap);
    box.appendChild(btn);
    return box;
  }
  if (booking.status === 'pending' && booking.slip_ocr_status) {
    return el(`<div class="banner warn">ได้รับสลิปแล้ว ทีมงานกำลังตรวจสอบยอดโอน — ที่นั่งยังถูกกันไว้ให้</div>`);
  }

  const box = el(`<div></div>`);
  let has = false;

  // ยอดคงเหลือของการจองแบบมัดจำ (แบ่งจ่ายกลุ่มยืม payment_type='deposit' ไปใช้
  // จึงต้องแยกด้วย split.enabled ไม่งั้นเจ้าของจะเห็นปุ่มจ่ายเต็มยอดซ้อนกับส่วนแบ่ง)
  const balance = Number(booking.balance_amount || 0);
  if (booking.payment_type === 'deposit' && !booking.split?.enabled && !booking.balance_paid_at && balance > 0) {
    has = true;
    const due = booking.balance_due_at ? ' · ภายใน ' + thaiDate(booking.balance_due_at.slice(0, 10)) : '';
    box.appendChild(el(`<div class="banner warn">ยอดคงเหลือ ${baht(balance)}${esc(due)}</div>`));
    const btn = el(`<button class="btn">ชำระยอดคงเหลือ</button>`);
    btn.onclick = () => showOutstandingPayment(booking, { purpose: 'balance', amount: balance, label: 'ยอดคงเหลือ' });
    box.appendChild(btn);
  }

  // งวดถัดไปที่ถึงกำหนด
  const nextInstallment = (booking.installment_payments || []).find((i) => i.status !== 'paid' && i.installment_no > 1);
  if (nextInstallment) {
    has = true;
    box.appendChild(el(`<div class="banner warn">งวดที่ ${nextInstallment.installment_no} ${baht(nextInstallment.amount)}${nextInstallment.due_date ? ' · ครบกำหนด ' + thaiDate(nextInstallment.due_date) : ''}</div>`));
    const btn = el(`<button class="btn">ชำระงวดที่ ${nextInstallment.installment_no}</button>`);
    btn.onclick = () => showOutstandingPayment(booking, {
      purpose: 'installment_due',
      amount: Number(nextInstallment.amount),
      installmentNo: nextInstallment.installment_no,
      installmentId: nextInstallment.id,
      label: `ค่างวดที่ ${nextInstallment.installment_no}`,
    });
    box.appendChild(btn);
  }

  // ยอดเพิ่มเติม (ค่าทำ Border Pass ที่ทีมงานเพิ่มทีหลัง, ของที่สั่งเพิ่ม, ทีมงานจองให้แล้วให้จ่ายทีหลัง)
  // อ่านจาก extra_due ตัวเดียว — ห้ามคิด total − paid เอง (ยอดคงเหลือมัดจำ/งวดมีทางจ่ายของมันแล้ว)
  const extra = Number(booking.extra_due?.amount || 0);
  if (extra > 0) {
    has = true;
    box.appendChild(el(`<div class="banner warn">ยอดเพิ่มเติมที่ต้องชำระ ${baht(extra)}${Number(booking.border_pass_total || 0) > 0 ? ' (รวมค่าทำ Border Pass)' : ''}</div>`));
    const btn = el(`<button class="btn" data-role="pay-extra">ชำระยอดเพิ่มเติม · ${baht(extra)}</button>`);
    btn.onclick = () => showOutstandingPayment(booking, { purpose: 'extra', amount: extra, label: 'ยอดเพิ่มเติม' });
    box.appendChild(btn);
  }

  return has ? box : null;
}

/* --------- ติดตามการคืนเงิน (RefundService) --------- */

const REFUND_STEPS = [
  ['awaiting_account', 'แจ้งบัญชีรับเงินคืน'],
  ['requested', 'ทีมงานรับเรื่องแล้ว'],
  ['processing', 'กำลังโอนคืน'],
  ['refunded', 'โอนคืนแล้ว'],
];

/**
 * ทีมงานเปิดเรื่องคืนเงิน (ทริปไม่ออก/ยกเลิก) — ลูกค้า LINE ได้ข้อความ "แจ้งบัญชีรับเงินคืน"
 * แต่เดิมกรอกบัญชีได้แค่ในแอป หน้านี้ให้กรอก/แก้ได้จนกว่าทีมงานเริ่มโอน
 */
function refundBlock(booking) {
  const refund = booking.refund;
  const wrap = el(`<div class="card" data-role="refund"><div class="body"></div></div>`);
  const body = wrap.querySelector('.body');
  const at = REFUND_STEPS.findIndex(([key]) => key === refund.state);
  const amount = Number(refund.amount ?? refund.paid_amount ?? 0);

  body.appendChild(el(`<p class="title">${refund.state === 'refunded' ? 'โอนเงินคืนแล้ว' : 'การคืนเงิน'}${amount > 0 ? ' · ' + baht(amount) : ''}</p>`));
  if (refund.reason) body.appendChild(el(`<p class="muted" style="margin:2px 0 8px">${esc(refund.reason)}</p>`));

  const steps = el(`<div></div>`);
  REFUND_STEPS.forEach(([key, label], i) => {
    const done = i < at || refund.state === 'refunded';
    const now = i === at && refund.state !== 'refunded';
    steps.appendChild(el(`<div class="kv"><span class="k">${done ? '✅' : now ? '⏳' : '◻️'} ${esc(label)}</span><span class="v">${now ? 'ขั้นนี้' : ''}</span></div>`));
  });
  body.appendChild(steps);

  if (refund.note && refund.state === 'awaiting_account') {
    body.appendChild(el(`<div class="banner warn" style="margin-top:8px">${esc(refund.note)}</div>`));
  }
  if (refund.account) {
    body.appendChild(el(`<p class="muted" style="margin:8px 0 0">บัญชีรับเงินคืน: ${esc(refund.account.label || (refund.account.bank + ' ' + refund.account.number_masked))}${refund.state !== 'refunded' ? ' · ' + esc(refund.eta_label || '') : ''}</p>`));
  }
  if (refund.slip_url) {
    const slip = el(`<button class="btn secondary" style="margin-top:8px">ดูสลิปโอนคืน</button>`);
    slip.onclick = () => liff.openWindow({ url: refund.slip_url, external: true });
    body.appendChild(slip);
  }

  if (refund.can_edit_account && booking.viewer_is_owner !== false) {
    const btn = el(`<button class="btn" data-role="refund-account" style="margin-top:10px">${refund.account ? 'แก้บัญชีรับเงินคืน' : 'แจ้งบัญชีรับเงินคืน'}</button>`);
    btn.onclick = () => openRefundAccount(booking);
    body.appendChild(btn);
  }
  return wrap;
}

function openRefundAccount(booking) {
  const refund = booking.refund;
  const sheet = openSheet('บัญชีรับเงินคืน');
  const options = (refund.banks || []).map((b) => `<option value="${esc(b)}">${esc(b)}</option>`).join('');
  sheet.body.appendChild(el(`<div>
    <label class="field"><span>ธนาคาร / พร้อมเพย์</span>
      <select id="refundAccBank"><option value="">เลือก…</option>${options}</select></label>
    <label class="field"><span id="refundAccNumberLabel">เลขบัญชี</span>
      <input id="refundAccNumber" inputmode="numeric" autocomplete="off" placeholder="เช่น 123-4-56789-0"></label>
    <label class="field"><span>ชื่อบัญชี</span>
      <input id="refundAccName" maxlength="120" placeholder="ชื่อ-นามสกุลตามบัญชี"></label>
  </div>`));
  sheet.body.querySelector('#refundAccBank').onchange = (e) => {
    const promptPay = e.target.value === 'พร้อมเพย์';
    sheet.body.querySelector('#refundAccNumberLabel').textContent = promptPay ? 'เบอร์มือถือ / เลขบัตรประชาชน' : 'เลขบัญชี';
  };
  sheet.body.appendChild(el(`<p class="muted">ทีมงานโอนคืนเข้าบัญชีนี้${esc(refund.eta_label || '')} — แก้ได้จนกว่าทีมงานจะเริ่มโอน</p>`));

  const save = el(`<button class="btn">บันทึกบัญชี</button>`);
  save.onclick = async () => {
    sheet.body.querySelector('.banner.error')?.remove();
    const body = {
      bank: sheet.body.querySelector('#refundAccBank').value,
      account_number: sheet.body.querySelector('#refundAccNumber').value.trim(),
      account_name: sheet.body.querySelector('#refundAccName').value.trim(),
    };
    if (!body.bank || !body.account_number || !body.account_name) {
      return sheet.error('กรอกธนาคาร เลขบัญชี และชื่อบัญชีให้ครบก่อนนะครับ');
    }
    save.disabled = true;
    save.textContent = 'กำลังบันทึก…';
    try {
      const res = await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/refund/account', { method: 'POST', body });
      sheet.close();
      alert(res.message || 'บันทึกบัญชีรับเงินคืนแล้ว');
      reloadBookingDetail();
    } catch (e) {
      save.disabled = false;
      save.textContent = 'บันทึกบัญชี';
      sheet.error(e.message);
    }
  };
  sheet.foot.appendChild(save);
}

/* --------- Flexi-Price: "ไปต่อกันไหม?" --------- */

/**
 * รอบที่คนไม่ครบ ผู้จัดขอเก็บส่วนต่างค่ารถท่านละ X ในวันเดินทาง เพื่อให้ทริป
 * ออกได้ตามกำหนดเดิม เจ้าของใบจองเป็นคนตอบรับ/สละสิทธิ์
 *
 * ข้อความชุดเดียวกับการ์ดในแอป (booking_detail.part.dart) และเช่นเดียวกับที่นั่น
 * ข้อเสนอที่ถูกปฏิเสธ/หมดอายุไม่ต้องรกในหน้าใบจอง ปล่อยให้แจ้งเตือนเป็นคนบอก
 */
function flexiOfferBlock(booking) {
  const wrap = el(`<div></div>`);

  api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/flexi-offer')
    .then((res) => {
      const offer = res.data;
      if (!offer || !wrap.isConnected) return;

      const confirmed = offer.status === 'confirmed';
      if (!offer.is_open && !confirmed) return;

      const progress = offer.progress || {};
      const perPerson = baht(offer.surcharge_per_person);
      const myTotal = baht(offer.my_surcharge_total ?? offer.surcharge_per_person);

      wrap.appendChild(el(`<div class="card"><div class="body">
        <p class="title">${confirmed ? 'ทริปไปต่อแน่นอน! 🎉' : 'ไปต่อกันไหม?'}</p>
        <p class="announce-body">${confirmed
          ? `ทุกท่านยินดีไปต่อแล้ว รอบนี้ออกเดินทางตามกำหนดเดิม ส่วนต่างค่ารถ ${esc(myTotal)} จะเก็บในวันเดินทาง`
          : `รอบนี้มีผู้เดินทางไม่ครบ หากช่วยกันจ่ายส่วนต่างค่ารถเพิ่มท่านละ ${esc(perPerson)} ทริปจะออกเดินทางได้ตามกำหนดเดิม (เก็บในวันเดินทาง)`}</p>
        ${!confirmed && offer.reason ? `<p class="muted" style="margin:8px 0 0">“${esc(offer.reason)}”</p>` : ''}
        <div class="kv" style="margin-top:10px"><span class="k">ส่วนต่างของคุณ</span><span class="v price">${esc(myTotal)}</span></div>
        ${progress.total ? `<div class="kv"><span class="k">ตอบรับแล้ว</span><span class="v">${progress.accepted || 0} / ${progress.total} คน</span></div>` : ''}
        ${offer.respond_by && !confirmed ? `<div class="kv"><span class="k">ตอบภายใน</span><span class="v">${esc(new Date(offer.respond_by).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' }))}</span></div>` : ''}
      </div></div>`));

      if (!offer.is_open) return;

      // เพื่อนร่วมใบจองเห็นข้อเสนอได้ แต่เซิร์ฟเวอร์ให้เฉพาะเจ้าของเป็นคนตอบ —
      // ถ้าโชว์ปุ่มให้ทุกคนกด คนที่ไม่ใช่เจ้าของจะได้ 403 กลับมาเฉย ๆ
      if (booking.viewer_is_owner === false) {
        wrap.appendChild(el(`<p class="muted">ผู้จองหลักเป็นคนตอบรับข้อเสนอนี้ครับ</p>`));
        return;
      }

      if (offer.my_consent === 'accepted') {
        wrap.appendChild(el(`<div class="banner success">คุณยืนยันไปต่อแล้ว กำลังรอเพื่อนร่วมทริปตอบรับให้ครบ</div>`));
        return;
      }
      if (offer.my_consent === 'declined') return;

      const respond = async (accept, button) => {
        if (!accept) {
          const ok = await askConfirm(
            'ยืนยันการสละสิทธิ์?',
            'หากคุณไม่ไปต่อ ทริปรอบนี้อาจไม่สามารถออกเดินทางได้ และทีมงานจะติดต่อกลับเรื่องการคืนเงิน ยืนยันหรือไม่?',
            'ยืนยันสละสิทธิ์', 'ยกเลิก',
          );
          if (!ok) return;
        }
        button.disabled = true;
        button.textContent = 'กำลังส่ง…';
        try {
          await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/flexi-offer/respond', {
            method: 'POST', body: { accept },
          });
          alert(accept ? 'ยืนยันการไปต่อแล้ว ขอบคุณครับ 🙌' : 'รับทราบการตอบกลับแล้ว');
          reloadBookingDetail();
        } catch (e) {
          alert(e.message);
          button.disabled = false;
          button.textContent = accept ? 'ยินดีไปต่อ' : 'ขอสละสิทธิ์';
        }
      };

      const yes = el(`<button class="btn">ยินดีไปต่อ</button>`);
      yes.onclick = () => respond(true, yes);
      const no = el(`<button class="btn secondary" style="margin-top:8px">ขอสละสิทธิ์</button>`);
      no.onclick = () => respond(false, no);
      wrap.appendChild(yes);
      wrap.appendChild(no);
    })
    .catch(() => { /* ไม่ใช่เจ้าของ หรือรอบนี้ไม่มีข้อเสนอ */ });

  return wrap;
}

/* --------- ประกาศจากผู้จัด --------- */

/* ป้ายชื่อหมวดชุดเดียวกับที่ทีมงานเลือกตอนโพสต์ (AnnouncementsPage.vue) */
const ANNOUNCEMENT_CATEGORIES = {
  general: 'ทั่วไป',
  meeting_point: 'จุดนัดพบ',
  schedule_change: 'เปลี่ยนเวลา',
  packing: 'ของที่ต้องเตรียม',
  weather: 'สภาพอากาศ',
  urgent: 'ด่วน',
};

/**
 * ประกาศของรอบนี้ — เลื่อนเวลา เปลี่ยนจุดนัดพบ ของที่ต้องเตรียม
 *
 * เซิร์ฟเวอร์เป็นคนตัดสินว่าใครอ่านได้ (ต้องเป็นสมาชิกของรอบ) ที่นี่จึงแค่ขอ
 * แล้วเงียบไปเมื่อถูกปฏิเสธ — ใบจองที่ยังไม่ยืนยันยังไม่ใช่สมาชิกของรอบ
 */
function announcementsBlock(booking) {
  const scheduleId = booking.schedule?.id;
  if (!scheduleId) return el(`<div></div>`);

  const wrap = el(`<div></div>`);

  api('/schedules/' + scheduleId + '/announcements')
    .then((res) => {
      const list = res.data?.announcements || [];
      if (!list.length || !wrap.isConnected) return;

      const unread = Number(res.data?.unread_count || 0);
      wrap.appendChild(el(`<div class="section-heading">ประกาศจากผู้จัด${unread ? ` · ใหม่ ${unread}` : ''}</div>`));

      list.forEach((a) => {
        const posted = a.created_at
          ? new Date(a.created_at).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' })
          : '';
        wrap.appendChild(el(`<div class="card"><div class="body">
          <div class="meta" style="margin-bottom:6px">
            <span class="tag${a.category === 'urgent' ? ' warn' : ''}">${esc(ANNOUNCEMENT_CATEGORIES[a.category] || 'ทั่วไป')}</span>
            ${a.is_pinned ? '<span class="tag">📌 ปักหมุด</span>' : ''}
          </div>
          <p class="title">${esc(a.title)}</p>
          <p class="announce-body">${esc(a.body)}</p>
          <p class="muted" style="margin:6px 0 0">${esc(a.author_name || 'ทีมงาน')}${posted ? ' · ' + esc(posted) : ''}</p>
        </div></div>`));
      });

      // เปิดอ่านแล้วถือว่าอ่าน — ตัวนับที่ค้างไว้จะไปโผล่เป็นแจ้งเตือนซ้ำในแอป
      if (unread) api('/schedules/' + scheduleId + '/announcements/read', { method: 'POST' }).catch(() => {});
    })
    .catch(() => { /* ยังไม่ใช่สมาชิกของรอบ หรือรอบนี้ไม่มีประกาศ */ });

  return wrap;
}

/* --------- แท็บ: ทริป --------- */

function renderBookingTrip(pane, booking) {
  const schedule = booking.schedule || {};
  const trip = schedule.trip || {};
  const pickup = booking.pickup_point;

  // วันเดินทาง: "คันไหนคือคันของเรา" กับปุ่มบอกทีมงานว่าอยู่ตรงไหน มาก่อนทุกอย่าง
  // เซิร์ฟเวอร์ตัดสินหน้าต่างเวลา (pickup_status_open) — ไม่คิดวันเวลาไทยเองที่นี่
  if (booking.pickup_status_open && !awaitsNewRound(booking)) {
    if (schedule.transport_type !== 'flight') pane.appendChild(findMyVanBlock(booking));
    pane.appendChild(pickupStatusBlock(booking));
  }

  // QR เช็คอิน — ของที่ต้องเปิดหน้างาน ควรหาเจอในสองแตะ (รอบที่ยกเลิกไม่มีหน้างาน)
  if (booking.status === 'confirmed' && !awaitsNewRound(booking)) {
    const qrBox = el(`<div class="qr-wrap"><div class="loading-inline"><div class="spinner"></div></div></div>`);
    pane.appendChild(qrBox);
    api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/check-in-qr')
      .then((res) => {
        if (!qrBox.isConnected) return;
        const data = res.data;
        qrBox.innerHTML = '';
        qrBox.appendChild(el(`<img src="${esc(data.qr_data_uri)}" alt="QR เช็คอิน">`));
        qrBox.appendChild(el(`<div class="muted">${esc(data.code)}</div>`));
        qrBox.appendChild(el(`<div class="${data.checked_in ? 'tag ok' : 'muted'}">${data.checked_in ? '✓ เช็คอินแล้ว' : 'ให้ทีมงานสแกนตอนขึ้นรถ'}</div>`));
      })
      .catch(() => { qrBox.remove(); });
  }

  // ใบเดินทาง — ส่งให้ก่อนเดินทาง 2 วัน รวมทุกอย่างของรอบไว้หน้าเดียว
  // (ปฏิทิน ประกาศ ข้อมูลที่ยังขาด ปุ่มรับทราบ) ลิงก์มีเมื่อระบบส่งไปแล้วเท่านั้น
  if (booking.brief_url && booking.status === 'confirmed' && !awaitsNewRound(booking)) {
    const brief = el(`<button type="button" class="pick brief-link">
      <div class="pick-body">
        <div class="pick-name">📋 ใบเดินทาง</div>
        <div class="pick-sub">${booking.brief_ack_at ? 'คุณกดรับทราบแล้ว · เปิดดูอีกครั้งได้' : 'สรุปทุกอย่างที่ต้องรู้ก่อนออกเดินทาง อ่านแล้วกดรับทราบด้วยนะครับ'}</div>
      </div>
      <span class="brief-go">›</span>
    </button>`);
    brief.onclick = () => liff.openWindow({ url: booking.brief_url, external: false });
    pane.appendChild(brief);
  }

  // ประกาศมาก่อนรายละเอียดที่ลูกค้าอ่านไปแล้วตอนจอง — มันคือสิ่งที่เปลี่ยน
  pane.appendChild(announcementsBlock(booking));

  const rows = [
    ['ทริป', trip.title],
    ['วันเดินทาง', thaiDate(schedule.departure_date)],
    schedule.return_date && schedule.return_date !== schedule.departure_date ? ['วันกลับ', thaiDate(schedule.return_date)] : null,
    booking.is_join_trip ? ['รูปแบบ', 'จอยทริป (ไม่ใช้ที่นั่งบนรถ)'] : null,
    (booking.seats || []).length ? ['ที่นั่ง', booking.seats.map((s) => s.seat_id).join(', ')] : null,
    booking.vehicle_option ? ['ประเภทรถ', booking.vehicle_option.label] : null,
  ].filter(Boolean);
  pane.appendChild(el(`<div class="card"><div class="body">
    ${rows.map(([k, v]) => `<div class="kv"><span class="k">${esc(k)}</span><span class="v">${esc(v || '-')}</span></div>`).join('')}
  </div></div>`));

  // จุดขึ้นรถ
  if (pickup) {
    pane.appendChild(el(`<div class="section-heading">จุดขึ้นรถ</div>`));
    const card = el(`<div class="card"><div class="body">
      <div class="pick-name">${esc(pickup.pickup_location || pickup.region_label || 'จุดรับ')}</div>
      ${pickup.pickup_time ? `<div class="pick-sub">🕖 ${esc(pickup.pickup_time)} น.</div>` : ''}
      ${pickup.notes ? `<div class="pick-sub">${esc(pickup.notes)}</div>` : ''}
    </div></div>`);
    if (pickup.map_url) {
      const map = el(`<button class="btn secondary" style="margin-top:8px">เปิดแผนที่จุดขึ้นรถ</button>`);
      map.onclick = () => liff.openWindow({ url: pickup.map_url, external: true });
      card.appendChild(map);
    }
    pane.appendChild(card);
  } else if (booking.custom_pickup) {
    const cp = booking.custom_pickup;
    const statusLabel = { pending: 'รอทีมงานยืนยัน', approved: 'ยืนยันแล้ว', rejected: 'ไม่สามารถรับได้' }[cp.status] || cp.status;
    pane.appendChild(el(`<div class="section-heading">จุดรับที่คุณปักหมุด</div>`));
    pane.appendChild(el(`<div class="card"><div class="body">
      <div class="pick-name">${esc(cp.label)}</div>
      <div class="pick-sub">${esc(statusLabel)}${cp.price ? ' · ' + baht(cp.price) + ' / คน' : ''}</div>
      ${cp.reject_reason ? `<div class="pick-sub">${esc(cp.reject_reason)}</div>` : ''}
    </div></div>`));
  }

  // จุดนัดพบของรอบที่บินไป
  const plan = schedule.flight_plan;
  if (plan?.meeting_point) {
    pane.appendChild(el(`<div class="section-heading">จุดนัดพบ</div>`));
    pane.appendChild(el(`<p class="muted">${esc((plan.meeting_time ? `นัดพบ ${plan.meeting_time} น. · ` : '') + plan.meeting_point)}</p>`));
  }

  // ทีมงานประจำรอบ
  const staff = booking.assigned_staff || [];
  if (staff.length) {
    pane.appendChild(el(`<div class="section-heading">ทีมงานประจำรอบ</div>`));
    staff.forEach((person) => {
      const row = el(`<div class="pick">
        <div class="pick-body">
          <div class="pick-name">${esc(person.nickname || person.name)}</div>
          <div class="pick-sub">${esc(person.phone || '')}</div>
        </div>
      </div>`);
      if (person.phone) row.onclick = () => liff.openWindow({ url: 'tel:' + person.phone, external: true });
      pane.appendChild(row);
    });
  }

  const calendar = el(`<button class="btn secondary" style="margin-top:14px">เพิ่มลงปฏิทิน</button>`);
  calendar.onclick = () => addBookingToCalendar(booking);
  pane.appendChild(calendar);
}

/* --------- วันเดินทาง: หารถ + บอกสถานะที่จุดนัด --------- */

/**
 * การ์ด "คันไหนคือคันของเรา" — ทะเบียนตัวใหญ่ สี รูปรถ และรูปจุดจอดเมื่อสตาฟกด
 * ว่ารถถึงแล้ว (ของชิ้นเดียวกับ FindMyVanCard ในแอป)
 *
 * ลานจอดตอนตีห้ามีรถตู้ขาวสิบคัน ทะเบียนที่ซ่อนอยู่ในแท็บอื่นไม่ช่วยใคร
 * ข้อมูลรถอยู่ที่ /tracking เท่านั้น จึงโหลดแยก — ไม่มีอะไรให้โชว์ก็หายไปเงียบ ๆ
 */
function findMyVanBlock(booking) {
  const wrap = el(`<div class="van-card" hidden></div>`);
  api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/tracking')
    .then((res) => {
      if (!wrap.isConnected) return; // สลับแท็บไปแล้ว
      const t = res.data || {};
      const point = booking.pickup_point || {};
      const arrivedAt = t.pickup_arrived_at || point.arrived_at;
      const arrivalPhoto = t.pickup_arrival_photo_url || point.arrival_photo_url;
      const arrivalNote = t.pickup_arrival_note || point.arrival_note;
      const looks = [t.vehicle_name, t.vehicle_color ? 'สี' + t.vehicle_color : null].filter(Boolean).join(' · ');
      if (!t.license_plate && !looks && !arrivedAt) return;

      wrap.innerHTML = `
        ${arrivedAt ? `<div class="van-arrived">🚐 รถถึงจุดรับแล้ว · ${esc(clockTime(arrivedAt))} น.</div>` : '<div class="van-label">รถของรอบนี้</div>'}
        ${t.license_plate ? `<div class="van-plate">${esc(t.license_plate)}</div>` : ''}
        ${looks ? `<div class="van-looks">${esc(looks)}</div>` : ''}
        ${arrivalPhoto || arrivalNote ? `<div class="van-spot">
          ${arrivalPhoto ? `<img src="${esc(arrivalPhoto)}" alt="จุดที่รถจอด">` : ''}
          ${arrivalNote ? `<div class="pick-sub">📍 ${esc(arrivalNote)}</div>` : ''}
        </div>` : ''}
        ${t.vehicle_photo ? `<img class="van-photo" src="${esc(t.vehicle_photo)}" alt="รูปรถ">` : ''}
        <div class="van-actions"></div>`;

      const actions = wrap.querySelector('.van-actions');
      if (t.share_url) {
        const live = el(`<button class="btn secondary">ดูตำแหน่งรถสด</button>`);
        live.onclick = () => liff.openWindow({ url: t.share_url, external: false });
        actions.appendChild(live);
      }
      if (t.driver_phone) {
        const call = el(`<button class="btn secondary">โทรหาคนขับ${t.driver_name ? ' (' + esc(t.driver_name) + ')' : ''}</button>`);
        call.onclick = () => liff.openWindow({ url: 'tel:' + t.driver_phone, external: true });
        actions.appendChild(call);
      }
      wrap.hidden = false;
    })
    .catch(() => { wrap.remove(); });
  return wrap;
}

/** "07:42" ตามเวลาไทย จาก ISO timestamp */
function clockTime(iso) {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Bangkok' });
}

const PICKUP_STATUS_OPTIONS = [
  ['on_the_way', '🚶', 'กำลังไป'],
  ['arrived', '📍', 'ถึงแล้ว'],
  ['late', '⏳', 'อาจสาย'],
];

/**
 * ปุ่ม "กำลังไป / ถึงแล้ว / อาจสาย" — เช้าวันเดินทางทีมงานจะได้ไม่ต้องโทรไล่ทีละคน
 *
 * ไม่ใช่การเช็คอิน: กด "ถึงแล้ว" ไม่ทำให้ใครขึ้นรถ คนยืนยันยังเป็นทีมงานเสมอ
 * ข้อความสถานะ (pickup_status_label) มาจาก PickupStatusService::label ตัวเดียวกับที่สตาฟเห็น
 */
function pickupStatusBlock(booking) {
  const card = el(`<div class="card pickup-status"><div class="body"></div></div>`);
  const body = card.querySelector('.body');

  const paint = (error) => {
    const current = booking.pickup_status;
    body.innerHTML = `
      <div class="pick-name">${current ? 'บอกทีมงานไว้ว่า · ' + esc(booking.pickup_status_label || '') : 'บอกทีมงานว่าคุณอยู่ตรงไหน'}</div>
      <div class="pick-sub">${current && booking.pickup_status_at
        ? 'เมื่อ ' + esc(clockTime(booking.pickup_status_at)) + ' น. · กดใหม่ได้ถ้าสถานการณ์เปลี่ยน'
        : 'กดบอกได้เลย ทีมงานจะได้ไม่ต้องโทรตาม และรู้ว่าต้องรอใครอยู่'}</div>
      ${error ? `<div class="banner error" style="margin:8px 0 0">${esc(error)}</div>` : ''}
      <div class="chip-row status-row"></div>
      <div class="pick-sub">สถานะนี้ไม่ใช่การเช็คอิน — ทีมงานยังเป็นคนยืนยันตอนขึ้นรถ</div>`;
    const row = body.querySelector('.status-row');
    PICKUP_STATUS_OPTIONS.forEach(([value, emoji, label]) => {
      const btn = el(`<button type="button" class="chip ${current === value ? 'on' : ''}">${emoji} ${label}</button>`);
      btn.onclick = () => (value === 'late' ? askHowLate() : send(value, null));
      row.appendChild(btn);
    });
  };

  const send = async (status, etaMinutes) => {
    body.querySelectorAll('.status-row .chip').forEach((b) => { b.disabled = true; });
    try {
      const res = await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/pickup-status', {
        method: 'POST',
        body: { status, eta_minutes: etaMinutes },
      });
      const data = res.data || {};
      Object.assign(booking, {
        pickup_status: data.pickup_status,
        pickup_status_at: data.pickup_status_at,
        pickup_status_eta_minutes: data.pickup_status_eta_minutes,
        pickup_status_label: data.label,
      });
      paint();
    } catch (e) {
      paint(e.message);
    }
  };

  // ตัวเลขคือสิ่งเดียวที่ทำให้ทีมงานตัดสินใจได้ว่าจะรอต่อหรือให้ไปขึ้นจุดถัดไป
  const askHowLate = () => {
    const sheet = openSheet('สายประมาณเท่าไหร่');
    sheet.body.appendChild(el(`<p class="muted" style="margin-top:0">บอกคร่าว ๆ ได้เลย ทีมงานจะได้วางแผนรอถูก</p>`));
    const row = el(`<div class="chip-row"></div>`);
    [5, 10, 15, 30, 45, 60].forEach((minutes) => {
      const chip = el(`<button type="button" class="chip">${minutes} นาที</button>`);
      chip.onclick = () => { sheet.close(); send('late', minutes); };
      row.appendChild(chip);
    });
    const unsure = el(`<button type="button" class="chip">ไม่แน่ใจ</button>`);
    unsure.onclick = () => { sheet.close(); send('late', null); };
    row.appendChild(unsure);
    sheet.body.appendChild(row);
  };

  paint();
  return card;
}

/**
 * ไฟล์ .ics ของรอบนี้
 *
 * ประกอบเองในเครื่องแทนที่จะขอจากเซิร์ฟเวอร์ เพราะเป็นข้อมูลที่หน้านี้มีครบอยู่แล้ว
 * ทั้งไฟล์ และเปิดผ่าน data: URI ได้เลยโดยไม่ต้องมี endpoint ใหม่
 */
function addBookingToCalendar(booking) {
  const schedule = booking.schedule || {};
  const trip = schedule.trip || {};
  const start = String(schedule.departure_date || '').replace(/-/g, '');
  if (!start) return alert('รอบนี้ยังไม่มีวันเดินทางที่แน่นอน');

  const endDate = new Date((schedule.return_date || schedule.departure_date) + 'T00:00:00');
  endDate.setDate(endDate.getDate() + 1); // ปฏิทินนับวันสิ้นสุดแบบไม่รวมวันนั้น
  const end = `${endDate.getFullYear()}${String(endDate.getMonth() + 1).padStart(2, '0')}${String(endDate.getDate()).padStart(2, '0')}`;

  const ics = [
    'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//luilaykhao//liff//TH', 'BEGIN:VEVENT',
    'UID:' + booking.booking_ref + '@luilaykhao',
    'DTSTART;VALUE=DATE:' + start,
    'DTEND;VALUE=DATE:' + end,
    'SUMMARY:' + (trip.title || 'ทริปลุยเลเขา'),
    'DESCRIPTION:เลขที่จอง ' + booking.booking_ref,
    'LOCATION:' + (trip.location || ''),
    'END:VEVENT', 'END:VCALENDAR',
  ].join('\r\n');

  liff.openWindow({ url: 'data:text/calendar;charset=utf-8,' + encodeURIComponent(ics), external: true });
}

/* --------- แท็บ: ผู้เดินทาง --------- */

function renderBookingPeople(pane, booking) {
  const passengers = booking.passengers || [];
  if (!passengers.length) {
    pane.appendChild(el(`<div class="empty">ยังไม่มีข้อมูลผู้เดินทาง</div>`));
    return;
  }

  passengers.forEach((p, i) => {
    pane.appendChild(el(`<div class="card"><div class="body">
      <div class="pax-head">คนที่ ${i + 1}${p.seat_id ? ` <span class="tag">ที่นั่ง ${esc(p.seat_id)}</span>` : ''}</div>
      <div class="kv"><span class="k">ชื่อ</span><span class="v">${esc([p.title, p.name].filter(Boolean).join(''))}${p.nickname ? ` (${esc(p.nickname)})` : ''}</span></div>
      ${p.phone ? `<div class="kv"><span class="k">เบอร์โทร</span><span class="v">${esc(p.phone)}</span></div>` : ''}
      ${p.blood_group ? `<div class="kv"><span class="k">กรุ๊ปเลือด</span><span class="v">${esc(p.blood_group)}</span></div>` : ''}
      ${p.pickup_point ? `<div class="kv"><span class="k">จุดขึ้นรถ</span><span class="v">${esc(p.pickup_point.pickup_location || p.pickup_point.region_label || '-')}</span></div>` : ''}
      ${travelDocumentLine(booking, p)}
    </div></div>`));
  });

  // พาสปอร์ตที่ยังขาด/ใกล้หมดอายุ — หน้าเดียวกับลิงก์ในอีเมล (สลับ Border Pass ได้ที่นั่นด้วย)
  if (booking.passport_url) {
    const fill = el(`<button class="btn" data-role="passport-url" style="margin:4px 0 12px">กรอกข้อมูลพาสปอร์ตที่ยังขาด</button>`);
    fill.onclick = () => liff.openWindow({ url: booking.passport_url, external: false });
    pane.appendChild(fill);
  }

  // เอกสารแนบ — ทริปที่ขอเอกสารไว้ (รวมบัตรประชาชนของคนทำ Border Pass) ยังตามส่ง
  // ทีหลังได้จากที่นี่ รายการรายคนมาจากเซิร์ฟเวอร์ ไม่เดาเองว่าใครต้องแนบอะไร
  const trip = booking.schedule?.trip || {};
  if ((trip.document_requirements || []).length || (trip.border_pass_documents || []).length) {
    pane.appendChild(el(`<div class="section-heading">เอกสารแนบ</div>`));
    pane.appendChild(bookingDocuments(booking, passengers));
  }

  if (booking.viewer_is_owner !== false && booking.status !== 'cancelled') {
    pane.appendChild(el(`<div class="section-heading">ให้เพื่อนกรอกข้อมูลเอง</div>`));
    pane.appendChild(el(`<p class="muted">คนจองไม่ต้องไปถามเลขบัตรหรือโรคประจำตัวของใคร ส่งลิงก์ให้เจ้าตัวกรอกเองในแชทได้เลย</p>`));

    passengers.forEach((p, i) => {
      const row = el(`<div class="pick">
        <div class="pick-body">
          <div class="pick-name">คนที่ ${i + 1}${p.name ? ' · ' + esc(p.name) : ''}</div>
          <div class="pick-sub">ส่งลิงก์ให้กรอกข้อมูลเอง</div>
        </div>
        <span class="tag">ส่ง ›</span>
      </div>`);
      row.onclick = () => sendPassengerFillLink(booking, p, i, row);
      pane.appendChild(row);
    });

    // คำเชิญระดับใบจอง — เพื่อนที่รับคำเชิญจะเห็นใบจองนี้ในบัญชีตัวเอง
    // (คนละเรื่องกับลิงก์กรอกข้อมูลด้านบน ซึ่งไม่ต้องมีบัญชีเลย)
    const invite = el(`<button class="btn secondary" style="margin-top:10px">💬 ชวนเพื่อนเข้าใบจองนี้</button>`);
    invite.onclick = () => sendBookingInvite(booking, invite);
    pane.appendChild(invite);
  }
}

/** เอกสารเดินทางของคนนี้ (ทริปต่างประเทศ) + ค่าทำ/สถานะ Border Pass */
function travelDocumentLine(booking, p) {
  const mode = booking.schedule?.trip?.travel_document_mode;
  if (!mode || mode === 'on_site') return '';
  if (p.travel_document === 'border_pass') {
    const fee = Number(p.border_pass_fee || 0);
    const bits = ['Border Pass'];
    if (fee > 0) bits.push('ค่าทำ ' + baht(fee));
    if (p.border_pass_submitted) bits.push('ทีมงานยื่นทำแล้ว');
    return `<div class="kv"><span class="k">เอกสารเดินทาง</span><span class="v">${esc(bits.join(' · '))}</span></div>`;
  }
  return `<div class="kv"><span class="k">เอกสารเดินทาง</span><span class="v">${p.passport_no ? 'พาสปอร์ต' : 'ยังไม่ได้กรอกพาสปอร์ต'}</span></div>`;
}

/**
 * ลิงก์ให้ผู้เดินทางคนหนึ่งกรอกข้อมูลของตัวเอง
 *
 * เซิร์ฟเวอร์ออกโทเคนใหม่ทุกครั้ง ลิงก์เก่าที่เคยส่งไปจะใช้ไม่ได้อีก — จึงต้องถาม
 * ก่อน ไม่งั้นการกดซ้ำเพราะคิดว่ายังไม่ได้ส่ง จะทำลิงก์ที่เพื่อนกำลังกรอกอยู่พัง
 */
async function sendPassengerFillLink(booking, passenger, index, row) {
  const ok = await askConfirm(
    'ส่งลิงก์ให้กรอกเอง',
    `สร้างลิงก์สำหรับคนที่ ${index + 1}${passenger.name ? ' (' + passenger.name + ')' : ''} — ถ้าเคยส่งลิงก์ของคนนี้ไปแล้ว ลิงก์เดิมจะใช้ไม่ได้อีก`,
    'สร้างและส่งลิงก์', 'ยกเลิก',
  );
  if (!ok) return;

  row.style.opacity = '.5';
  let invite;
  try {
    invite = (await api(
      '/bookings/' + encodeURIComponent(booking.booking_ref) + '/passengers/' + passenger.id + '/invite',
      { method: 'POST' },
    )).data;
  } catch (e) {
    row.style.opacity = '';
    return alert(e.message);
  }
  row.style.opacity = '';

  const tripTitle = booking.schedule?.trip?.title || 'ทริป';
  const text = `ฝากกรอกข้อมูลผู้เดินทางสำหรับ ${tripTitle} ให้หน่อยครับ (ลิงก์ใช้ได้ ${invite.expires_in_days || 14} วัน)\n${invite.url}`;
  await shareToLine(text, invite.url, 'ส่งลิงก์ให้เพื่อนแล้ว', 'คัดลอกลิงก์กรอกข้อมูลแล้ว');
}

/** คำเชิญให้เพื่อนเข้ามาเห็นใบจองนี้ในบัญชีของตัวเอง */
async function sendBookingInvite(booking, btn) {
  btn.disabled = true;
  btn.textContent = 'กำลังสร้างคำเชิญ…';

  let invite;
  try {
    invite = (await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/invites', { method: 'POST', body: {} })).data;
  } catch (e) {
    btn.disabled = false;
    btn.textContent = '💬 ชวนเพื่อนเข้าใบจองนี้';
    return alert(e.message);
  }

  btn.disabled = false;
  btn.textContent = '💬 ชวนเพื่อนเข้าใบจองนี้';

  const tripTitle = booking.schedule?.trip?.title || 'ทริป';
  const text = `มาเที่ยว ${tripTitle} ด้วยกันครับ กดลิงก์นี้เพื่อเข้าใบจองเดียวกัน\n${invite.invite_url}`;
  await shareToLine(text, invite.invite_url, 'ส่งคำเชิญแล้ว', 'คัดลอกลิงก์คำเชิญแล้ว');
}

function bookingDocuments(booking, passengers) {
  const wrap = el(`<div></div>`);
  wrap.appendChild(el(`<div class="loading-inline"><div class="spinner"></div></div>`));

  api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/documents')
    .then((res) => {
      if (!wrap.isConnected) return;
      // BookingDocumentService::payload — รายการที่ขอจากแต่ละคนพร้อมไฟล์ที่แนบแล้ว
      const rows = res.data?.passengers || [];
      wrap.innerHTML = '';

      rows.forEach((row) => {
        const requirements = row.requirements || [];
        if (!requirements.length) return;
        const index = passengers.findIndex((p) => p.id === row.passenger_id);
        const who = passengers[index] || {};
        const card = el(`<div class="card"><div class="body">
          <div class="pax-head">คนที่ ${index + 1} · ${esc(who.nickname || row.name || '')}</div>
        </div></div>`);
        const body = card.querySelector('.body');

        requirements.forEach((doc) => {
          const files = doc.files || [];
          const block = el(`<div class="doc-block${doc.is_missing ? ' has-error' : ''}">
            <div class="doc-head">${esc(doc.label)}${doc.required ? ' <span class="req">*</span>' : ''}</div>
            ${doc.note ? `<p class="muted">${esc(doc.note)}</p>` : ''}
            <div class="doc-list"></div>
          </div>`);
          const list = block.querySelector('.doc-list');
          files.forEach((f) => list.appendChild(el(`<div class="doc-file"><span>${esc(f.original_name || 'ไฟล์')}</span></div>`)));
          if (!files.length) list.appendChild(el(`<p class="muted">ยังไม่ได้แนบ</p>`));

          const single = doc.for === 'border_pass';
          const input = el(`<input type="file" accept="image/*,.pdf,application/pdf">`);
          input.onchange = async () => {
            const file = input.files?.[0];
            input.value = '';
            if (!file) return;
            if (file.size > 10 * 1024 * 1024) return alert(`"${file.name}" ใหญ่เกิน 10 MB`);
            const form = new FormData();
            form.append('passenger_id', row.passenger_id);
            form.append('requirement_key', doc.key);
            form.append('file', file);
            try {
              await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/documents', { method: 'POST', body: form });
              reloadBookingDetail();
            } catch (e) {
              alert(e.message);
            }
          };
          if (single && files.length) block.appendChild(el(`<small class="field-hint">เลือกไฟล์ใหม่เพื่อแทนที่รูปเดิม</small>`));
          block.appendChild(input);
          body.appendChild(block);
        });
        wrap.appendChild(card);
      });

      if (!wrap.children.length) wrap.appendChild(el(`<p class="muted">ใบจองนี้ไม่มีเอกสารที่ต้องแนบ</p>`));
    })
    .catch(() => { wrap.innerHTML = '<p class="muted">โหลดรายการเอกสารไม่สำเร็จ</p>'; });

  return wrap;
}

/* --------- แท็บ: การเงิน --------- */

function renderBookingMoney(pane, booking) {
  const total = Number(booking.total_amount || 0);
  const paid = Number(booking.paid_amount || 0);
  const typeLabel = { full: 'ชำระเต็มจำนวน', deposit: 'มัดจำ', installment: 'ผ่อนชำระ' }[booking.payment_type] || booking.payment_type;

  pane.appendChild(el(`<div class="card"><div class="body">
    <div class="kv"><span class="k">รูปแบบ</span><span class="v">${esc(booking.split?.enabled ? 'แบ่งจ่ายกลุ่ม' : typeLabel)}</span></div>
    <div class="kv"><span class="k">ยอดรวม</span><span class="v">${baht(total)}</span></div>
    <div class="kv"><span class="k">ชำระแล้ว</span><span class="v">${baht(paid)}</span></div>
    ${booking.addons_total ? `<div class="kv"><span class="k">บริการเสริม</span><span class="v">${baht(booking.addons_total)}</span></div>` : ''}
    ${booking.rentals_total ? `<div class="kv"><span class="k">อุปกรณ์เช่า</span><span class="v">${baht(booking.rentals_total)}</span></div>` : ''}
    ${Number(booking.border_pass_total || 0) > 0 ? `<div class="kv"><span class="k">ค่าทำ Border Pass</span><span class="v">${baht(booking.border_pass_total)}</span></div>` : ''}
    ${Number(booking.waived_amount || 0) > 0 ? `<div class="kv"><span class="k">ทีมงานยกเว้นให้</span><span class="v">-${baht(booking.waived_amount)}</span></div>` : ''}
    <div class="kv total"><span class="k">คงเหลือ</span><span class="v price">${baht(Math.max(0, total - paid - Number(booking.waived_amount || 0)))}</span></div>
  </div></div>`));

  // ตารางงวดผ่อน
  const installments = booking.installment_payments || [];
  if (installments.length) {
    pane.appendChild(el(`<div class="section-heading">งวดผ่อนชำระ</div>`));
    installments.forEach((ip) => {
      const paidRow = ip.status === 'paid';
      const row = el(`<div class="pick">
        <div class="pick-body">
          <div class="pick-name">งวดที่ ${ip.installment_no} · ${baht(ip.amount)}</div>
          <div class="pick-sub">${ip.due_date ? 'ครบกำหนด ' + thaiDate(ip.due_date) : ''}${paidRow ? ' · ชำระแล้ว' : ''}</div>
        </div>
        ${paidRow ? '<span class="tag ok">จ่ายแล้ว</span>' : ''}
      </div>`);
      if (!paidRow && ip.installment_no > 1) {
        const btn = el(`<button class="btn" style="margin:0 0 10px">ชำระงวดนี้</button>`);
        btn.onclick = () => showOutstandingPayment(booking, {
          purpose: 'installment_due', amount: Number(ip.amount),
          installmentNo: ip.installment_no, installmentId: ip.id,
          label: `ค่างวดที่ ${ip.installment_no}`,
        });
        pane.appendChild(row);
        pane.appendChild(btn);
        return;
      }
      pane.appendChild(row);
    });
  }

  // แบ่งจ่ายกลุ่ม
  pane.appendChild(splitBlock(booking));

  // ใบเสร็จ
  const receipts = el(`<div></div>`);
  pane.appendChild(receipts);
  api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/receipts')
    .then((res) => {
      const items = res.data || [];
      if (!items.length || !receipts.isConnected) return;
      receipts.appendChild(el(`<div class="section-heading">ใบเสร็จ</div>`));
      items.forEach((r) => {
        const row = el(`<div class="pick">
          <div class="pick-body">
            <div class="pick-name">${esc(r.kind_label || r.receipt_no)}</div>
            <div class="pick-sub">${esc(r.receipt_no)} · ${baht(r.amount)}</div>
          </div>
          <span class="tag">เปิด</span>
        </div>`);
        row.onclick = () => liff.openWindow({ url: r.pdf_url || r.verify_url, external: true });
        receipts.appendChild(row);
      });
    })
    .catch(() => { /* ยังไม่มีใบเสร็จก็ไม่ต้องบอกอะไร */ });
}

/* --------- แบ่งจ่ายกลุ่ม --------- */

function splitBlock(booking) {
  const wrap = el(`<div></div>`);
  const balance = Number(booking.balance_amount || 0);
  const canStart = booking.viewer_is_owner !== false
    && booking.status === 'confirmed'
    && balance > 0
    && !booking.balance_paid_at
    && (booking.passengers || []).length > 1;

  if (!booking.split?.enabled && !canStart) return wrap;

  wrap.appendChild(el(`<div class="section-heading">แบ่งจ่ายกับเพื่อน</div>`));
  const host = el(`<div><div class="loading-inline"><div class="spinner"></div></div></div>`);
  wrap.appendChild(host);

  api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/split')
    .then((res) => {
      if (!host.isConnected) return;
      const split = res.data || {};
      host.innerHTML = '';

      if (!split.enabled) {
        host.appendChild(el(`<p class="muted">แบ่งยอดคงเหลือ ${baht(split.outstanding_amount || balance)} ให้เพื่อนช่วยจ่าย ระบบจะสร้างลิงก์จ่ายของแต่ละคนให้</p>`));
        const start = el(`<button class="btn secondary">แบ่งจ่ายเท่า ๆ กัน</button>`);
        start.onclick = async () => {
          start.disabled = true;
          start.textContent = 'กำลังสร้าง…';
          try {
            await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/split', { method: 'POST', body: {} });
            reloadBookingDetail();
          } catch (e) {
            start.disabled = false;
            start.textContent = 'แบ่งจ่ายเท่า ๆ กัน';
            alert(e.message);
          }
        };
        host.appendChild(start);
        return;
      }

      host.appendChild(el(`<p class="muted">จ่ายแล้ว ${split.paid_shares}/${split.total_shares} ส่วน${split.balance_due_at ? ' · ครบกำหนด ' + thaiDate(split.balance_due_at.slice(0, 10)) : ''}</p>`));

      (split.shares || []).forEach((share) => {
        const paid = share.status === 'paid';
        const row = el(`<div class="pick">
          <div class="pick-body">
            <div class="pick-name">${esc(share.name)}${share.is_mine ? ' (ของคุณ)' : ''}</div>
            <div class="pick-sub">${baht(share.amount)}${paid ? ' · จ่ายแล้ว' : ''}</div>
          </div>
          ${paid ? '<span class="tag ok">จ่ายแล้ว</span>' : ''}
        </div>`);
        host.appendChild(row);

        if (paid) return;

        if (share.is_mine || (split.is_owner && !share.member_id)) {
          const pay = el(`<button class="btn" style="margin:0 0 10px">จ่ายส่วนนี้ · ${baht(share.amount)}</button>`);
          pay.onclick = () => showOutstandingPayment(booking, {
            purpose: 'split_share', amount: Number(share.amount),
            shareId: share.id, label: 'ส่วนแบ่งของ ' + share.name,
          });
          host.appendChild(pay);
        }
        if (split.is_owner && share.pay_url) {
          const send = el(`<button class="btn secondary" style="margin:0 0 10px">ส่งลิงก์จ่ายให้ ${esc(share.name)}</button>`);
          send.onclick = () => shareSplitLink(share);
          host.appendChild(send);
        }
      });

      if (split.is_owner) {
        const cancel = el(`<button class="btn secondary">ยกเลิกการแบ่งจ่าย</button>`);
        cancel.onclick = async () => {
          const ok = await askConfirm('ยกเลิกการแบ่งจ่าย',
            'ยกเลิกการแบ่งจ่ายทั้งหมดไหมครับ ส่วนที่จ่ายไปแล้วจะไม่ถูกลบ', 'ยกเลิกการแบ่งจ่าย', 'ไม่');
          if (!ok) return;
          try {
            await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/split', { method: 'DELETE' });
            reloadBookingDetail();
          } catch (e) { alert(e.message); }
        };
        host.appendChild(cancel);
      }
    })
    .catch(() => { host.innerHTML = '<p class="muted">โหลดข้อมูลการแบ่งจ่ายไม่สำเร็จ</p>'; });

  return wrap;
}

async function shareSplitLink(share) {
  const text = `ช่วยจ่ายค่าทริปส่วนของ ${share.name} ${baht(share.amount)} ได้ที่ลิงก์นี้เลยครับ\n${share.pay_url}`;

  await shareToLine(text, share.pay_url, 'ส่งลิงก์แล้ว', 'คัดลอกลิงก์จ่ายแล้ว');
}

/* --------- แท็บ: จัดการ --------- */

function renderBookingManage(pane, booking) {
  const actions = [];

  // เช่าอุปกรณ์เพิ่มหลังจอง — เปิดถึงสิ้นวัน D-2 (null = ทริปไม่มีของให้เช่า)
  if (booking.rental_ordering?.open && booking.status === 'confirmed') {
    actions.push(['เช่าอุปกรณ์เพิ่ม', () => showRentalOrders(booking),
      booking.rental_ordering.last_day ? 'สั่งเพิ่มได้ถึง ' + thaiDate(booking.rental_ordering.last_day) : 'สั่งเพิ่มแล้วชำระเป็นยอดเพิ่มเติม']);
  }

  if (booking.can_modify) {
    actions.push(['เปลี่ยนจุดขึ้นรถ', () => openChangePickup(booking),
      booking.modification_deadline ? 'เปลี่ยนได้ถึง ' + thaiDate(booking.modification_deadline.slice(0, 10)) : '']);
  }
  if (booking.can_reschedule && booking.reschedule_mode === 'force_majeure') {
    actions.push(['เลือกรอบใหม่ (รอบเดิมยกเลิก)', () => openReschedule(booking),
      isUnderfilled(booking)
        ? 'ฟรี ราคาเดิม · ตัดสินใจได้ถึง ' + (booking.force_majeure?.decide_by_label || '')
        : 'ฟรี ราคาเดิม · เลือกรอบที่ออกได้ถึง ' + (booking.force_majeure?.until_label || '')]);
  } else if (booking.can_reschedule) {
    actions.push(['เลื่อนไปรอบอื่น', () => openReschedule(booking),
      booking.reschedule_deadline ? 'เลื่อนได้ถึง ' + thaiDate(booking.reschedule_deadline.slice(0, 10)) : '']);
  }
  if ((booking.share_token || booking.status === 'confirmed') && !awaitsNewRound(booking)) {
    actions.push(['แชร์ลิงก์ติดตามให้ที่บ้าน', () => shareTracking(booking), 'ครอบครัวดูตำแหน่งรถได้โดยไม่ต้องล็อกอิน']);
  }
  if (booking.seat_handover?.available) {
    const open = Number(booking.seat_handover.open_count || 0);
    actions.push(['ไปไม่ได้? ส่งต่อที่นั่ง', () => showSeatHandover(booking),
      open > 0
        ? `มีลิงก์รอคนรับ ${open} ที่`
        : (booking.seat_handover.deadline_label ? 'ส่งต่อได้ถึง ' + booking.seat_handover.deadline_label : 'ส่งลิงก์ให้คนอื่นไปแทน')]);
  }
  if (booking.force_majeure?.can_request_refund && booking.viewer_is_owner !== false) {
    // รอบคนไม่ครบ — ยกเลิกทางนี้ได้เงินคืนเต็มจำนวน ไม่ใช่ตามนโยบายยกเลิกปกติ
    actions.push([refundButtonLabel(booking), () => openRefund(booking),
      Number(booking.force_majeure.refund_amount || 0) > 0
        ? 'คืนเต็มจำนวน ' + baht(booking.force_majeure.refund_amount) + ' รวมมัดจำ'
        : 'ยังไม่มียอดที่ชำระ']);
  } else if (['pending', 'confirmed'].includes(booking.status)) {
    actions.push(['ยกเลิกการจอง', () => openCancel(booking), 'เงื่อนไขคืนเงินเป็นไปตามนโยบายของทริป']);
  }

  if (!actions.length) {
    pane.appendChild(el(`<div class="empty">การจองนี้ไม่มีรายการที่แก้ไขได้แล้ว</div>`));
  }

  actions.forEach(([label, onClick, note]) => {
    const row = el(`<div class="pick">
      <div class="pick-body">
        <div class="pick-name">${esc(label)}</div>
        ${note ? `<div class="pick-sub">${esc(note)}</div>` : ''}
      </div>
      <span class="tag">›</span>
    </div>`);
    row.onclick = onClick;
    pane.appendChild(row);
  });

  pane.appendChild(el(`<p class="muted center" style="margin-top:16px">ต้องการความช่วยเหลือ ทักแชททีมงานในห้องแชทนี้ได้เลยครับ</p>`));
}

/* --------- เช่าอุปกรณ์เพิ่มหลังจอง (RentalOrderService) --------- */

let rentalScreen = { booking: null, overview: null, picks: {}, busy: false, error: null };

const RENTAL_STATUS = {
  awaiting_payment: ['รอชำระ', 'warn'],
  paid: ['ชำระแล้ว', 'ok'],
  cancelled: ['ยกเลิกแล้ว', ''],
};

/**
 * ลูกค้า LINE ไม่มีแอป เดิมเช่าของเพิ่มหลังจองไม่ได้เลย — สั่งที่นี่แล้วยอดเข้าเป็น
 * ยอดเพิ่มเติม (extra_due) จ่ายต่อทางเดียวกับค่าทำ Border Pass (purpose extra)
 */
async function showRentalOrders(booking) {
  stopPaymentTimers();
  rentalScreen = { booking, overview: null, picks: {}, busy: false, error: null };
  loading('กำลังโหลดอุปกรณ์ให้เช่า…');
  try {
    rentalScreen.overview = (await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/rentals')).data;
  } catch (e) {
    return errorScreen(e.message, () => showRentalOrders(booking));
  }
  renderRentalScreen();
}

function rentalPickedTotal() {
  const catalog = rentalScreen.overview?.catalog || [];
  return catalog.reduce((sum, item) => sum + Number(item.price || 0) * (rentalScreen.picks[item.key] || 0), 0);
}

function renderRentalScreen({ keepScroll = false } = {}) {
  const scrollY = keepScroll ? window.scrollY : 0;
  const { booking, overview, picks } = rentalScreen;
  const ref = booking.booking_ref;

  const node = el(`<div></div>`);
  node.appendChild(appbar('เช่าอุปกรณ์เพิ่ม', () => showBookingDetail(ref, 'manage')));
  const content = el(`<div class="content"></div>`);

  const orders = overview.orders || [];
  const unpaid = orders.find((o) => o.status === 'awaiting_payment');
  const catalog = (overview.catalog || []).filter((item) => Number(item.price || 0) > 0);

  if (!overview.open) {
    content.appendChild(el(`<div class="banner warn" data-role="rental-closed">${esc(overview.closed_reason || 'ปิดรับเช่าอุปกรณ์เพิ่มแล้ว')}</div>`));
  } else if (overview.last_day_label) {
    content.appendChild(el(`<p class="muted">สั่งเพิ่มได้ถึง ${esc(overview.last_day_label)} · ยอดเช่าเข้าเป็นยอดเพิ่มเติมของการจอง ชำระแล้วรายการจึงยืนยัน</p>`));
  }

  // ก้อนที่ยังไม่จ่ายมีได้ทีละก้อน — ต้องจ่ายหรือยกเลิกก่อนสั่งใหม่
  if (unpaid) {
    const due = Number(overview.extra_due || 0);
    content.appendChild(el(`<div class="banner warn">มีรายการเช่ารอชำระ ${baht(unpaid.amount)} — ชำระหรือยกเลิกก่อนสั่งเพิ่ม · ไม่ชำระภายในวันสุดท้าย รายการจะถูกยกเลิกเอง</div>`));
    const pay = el(`<button class="btn" data-role="rental-pay">ชำระ ${baht(due > 0 ? due : unpaid.amount)}</button>`);
    pay.onclick = () => payRentalOrder();
    content.appendChild(pay);
  }

  if (overview.open && !unpaid) {
    content.appendChild(el(`<div class="section-heading">เลือกอุปกรณ์</div>`));
    if (!catalog.length) {
      content.appendChild(el(`<div class="empty">ทริปนี้ไม่มีอุปกรณ์ให้เช่าเพิ่ม</div>`));
    }
    catalog.forEach((item) => {
      const parts = Array.isArray(item.parts) && item.parts.length
        ? item.parts.map((p) => (typeof p === 'string' ? p : `${p.name || ''} ${p.quantity || ''}`.trim())).join(' · ')
        : '';
      const view = { ...item, description: [item.description, parts ? 'ในชุดมี ' + parts : ''].filter(Boolean).join(' · ') };
      const qty = picks[item.key] || 0;
      const row = qtyRow(view, qty, 20, 'ต่อชิ้น', (next) => {
        rentalScreen.picks[item.key] = Math.max(0, Math.min(20, next));
        rentalScreen.error = null;
        renderRentalScreen({ keepScroll: true });
      }, 'pick-rental');
      row.dataset.rental = item.key;
      content.appendChild(row);
    });

    const total = rentalPickedTotal();
    if (rentalScreen.error) content.appendChild(el(`<div class="banner warn">${esc(rentalScreen.error)}</div>`));
    const submit = el(`<button class="btn" data-role="rental-submit" ${total <= 0 || rentalScreen.busy ? 'disabled' : ''}>
      ${rentalScreen.busy ? 'กำลังสั่ง…' : (total > 0 ? 'สั่งเช่าและชำระ · ' + baht(total) : 'เลือกอุปกรณ์อย่างน้อย 1 ชิ้น')}</button>`);
    submit.onclick = () => submitRentalOrder();
    content.appendChild(submit);
  }

  if (orders.length) {
    content.appendChild(el(`<div class="section-heading">รายการที่สั่งแล้ว</div>`));
    orders.forEach((order) => {
      const [label, tone] = RENTAL_STATUS[order.status] || [order.status, ''];
      const items = (order.items || []).map((i) => `${esc(i.name)} × ${Number(i.quantity || 0)}`).join('<br>');
      const card = el(`<div class="card" data-order="${Number(order.id)}"><div class="body">
        <div class="meta"><strong>${baht(order.amount)}</strong><span class="tag ${tone}">${esc(label)}</span></div>
        <div class="muted" style="margin-top:6px">${items}</div>
        ${order.cancel_reason && order.status === 'cancelled' ? `<div class="muted" style="margin-top:6px">${esc(order.cancel_reason)}</div>` : ''}
      </div></div>`);
      if (order.status === 'awaiting_payment') {
        const cancel = el(`<button class="btn secondary" data-role="rental-cancel" style="margin-top:10px">ยกเลิกรายการนี้</button>`);
        cancel.onclick = () => cancelRentalOrder(order);
        card.querySelector('.body').appendChild(cancel);
      }
      content.appendChild(card);
    });
  }

  node.appendChild(content);
  render(node);
  if (scrollY) window.scrollTo(0, scrollY);
}

async function submitRentalOrder() {
  if (rentalScreen.busy) return;
  const items = Object.entries(rentalScreen.picks)
    .filter(([, qty]) => qty > 0)
    .map(([key, quantity]) => ({ key, quantity }));
  if (!items.length) return;

  rentalScreen.busy = true;
  renderRentalScreen({ keepScroll: true });
  try {
    const res = await api('/bookings/' + encodeURIComponent(rentalScreen.booking.booking_ref) + '/rentals', {
      method: 'POST',
      body: { items },
    });
    rentalScreen.overview = res.data.overview;
    rentalScreen.booking = res.data.booking;
    rentalScreen.picks = {};
    rentalScreen.busy = false;
    payRentalOrder();
  } catch (e) {
    rentalScreen.busy = false;
    rentalScreen.error = e.message;
    renderRentalScreen({ keepScroll: true });
  }
}

/** จ่ายผ่านหน้ายอดค้างตัวเดิม — ยอดเช่าเป็นส่วนหนึ่งของ extra_due */
function payRentalOrder() {
  const booking = rentalScreen.booking;
  // หน้าจ่ายกด "กลับ" แล้วไปหน้าใบจอง — ให้ใบจองที่แคชไว้เป็นตัวที่มียอดเช่าแล้ว
  detail = { booking, tab: 'money' };
  const amount = Number(booking.extra_due?.amount ?? rentalScreen.overview?.extra_due ?? 0);
  showOutstandingPayment(booking, { purpose: 'extra', amount, label: 'ค่าเช่าอุปกรณ์' });
}

async function cancelRentalOrder(order) {
  const ok = await askConfirm('ยกเลิกรายการเช่า', `ยกเลิกรายการเช่า ${baht(order.amount)} ใช่ไหม? ยอดจะถูกหักออกจากการจอง`, 'ยกเลิกรายการ', 'ไม่ใช่');
  if (!ok) return;
  try {
    const res = await api('/bookings/' + encodeURIComponent(rentalScreen.booking.booking_ref) + '/rentals/orders/' + Number(order.id), { method: 'DELETE' });
    rentalScreen.overview = res.data.overview;
    rentalScreen.booking = res.data.booking;
    detail = { booking: res.data.booking, tab: 'manage' };
    renderRentalScreen();
  } catch (e) {
    alert(e.message);
  }
}

function openChangePickup(booking) {
  const points = booking.schedule?.pickup_points || [];
  if (!points.length) return alert('รอบนี้ไม่มีจุดขึ้นรถให้เลือก');

  const sheet = openSheet('เปลี่ยนจุดขึ้นรถ');
  points.forEach((pt) => {
    const row = el(`<label class="pick${booking.pickup_point?.id === pt.id ? ' on' : ''}">
      <input type="radio" name="newpickup" ${booking.pickup_point?.id === pt.id ? 'checked' : ''}>
      <div class="pick-body">
        <div class="pick-name">${esc(pt.pickup_location || pt.region_label || 'จุดรับ')}</div>
        <div class="pick-sub">${pt.pickup_time ? '🕖 ' + esc(pt.pickup_time) + ' · ' : ''}${baht(pt.price)}</div>
      </div>
    </label>`);
    row.querySelector('input').onchange = async () => {
      sheet.busy('กำลังเปลี่ยนจุดขึ้นรถ…');
      try {
        await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/change-pickup', {
          method: 'POST', body: { pickup_point_id: pt.id },
        });
        sheet.close();
        reloadBookingDetail();
      } catch (e) {
        sheet.error(e.message);
      }
    };
    sheet.body.appendChild(row);
  });
  sheet.body.appendChild(el(`<p class="muted">ราคาต่างกันระหว่างจุด ทีมงานจะแจ้งส่วนต่าง (ถ้ามี) ให้อีกครั้ง</p>`));
}

async function openReschedule(booking, onDone) {
  const slug = booking.schedule?.trip?.slug;
  if (!slug) return alert('ไม่พบข้อมูลทริปของการจองนี้');
  if (booking.viewer_is_owner === false) return alert('ผู้จองเป็นคนเลือกรอบใหม่ให้ทั้งกลุ่มครับ');

  const forceMajeure = booking.reschedule_mode === 'force_majeure';
  const latest = booking.reschedule_latest_departure || null;
  const pax = (booking.passengers || []).length || 1;

  const sheet = openSheet(forceMajeure ? 'เลือกรอบเดินทางใหม่' : 'เลื่อนไปรอบอื่น');
  sheet.busy('กำลังโหลดรอบที่เปิดจอง…');

  let schedules;
  try {
    const res = await api('/trips/' + encodeURIComponent(slug) + '/schedules');
    schedules = (Array.isArray(res.data) ? res.data : (res.data?.data ?? []))
      // รอบที่ผ่านไปแล้วเซิร์ฟเวอร์ตัดออกให้ตั้งแต่ต้น ที่นี่กรองเฉพาะกรอบของสิทธิ์
      .filter((s) => s.id !== booking.schedule.id && s.status === 'open'
        && (!latest || s.departure_date <= latest))
      .map((s) => {
        // ที่นั่งสาธารณะหักที่ที่กันไว้ออกแล้ว รวมที่กันไว้ให้คนนี้เอง — บวกคืนให้
        const hold = (booking.force_majeure?.holds || []).find((h) => h.schedule_id === s.id) || null;
        return {
          ...s,
          hold,
          seatsLeft: booking.is_join_trip
            ? (s.join_trip_enabled ? (s.join_trip_available_seats ?? pax) : 0)
            : (s.bookable_seats ?? s.available_seats ?? 0) + (hold?.seat_count || 0),
        };
      })
      .filter((s) => s.seatsLeft >= pax);
  } catch (e) {
    return sheet.error(e.message);
  }

  sheet.body.innerHTML = '';
  if (forceMajeure) {
    sheet.body.appendChild(el(`<div class="banner warn">ราคาเดิม ไม่มีค่าธรรมเนียม · เลือกรอบที่ออกเดินทางได้ถึง
      ${esc(booking.force_majeure?.until_label || '')}${isUnderfilled(booking)
        ? ' · ตัดสินใจได้ถึง ' + esc(booking.force_majeure?.decide_by_label || '') : ''} · ไม่นับรวมสิทธิ์เลื่อนปกติ</div>`));
  }
  if (booking.force_majeure?.can_request_refund) {
    const link = el(`<button type="button" class="btn secondary" style="margin-bottom:10px">ไม่สะดวกรอบไหนเลย? ขอรับเงินคืนเต็มจำนวน</button>`);
    link.onclick = () => { sheet.close(); openRefund(booking, onDone); };
    sheet.body.appendChild(link);
  }
  if (!schedules.length) {
    sheet.body.appendChild(el(`<div class="empty">${forceMajeure
      ? 'ตอนนี้ยังไม่มีรอบที่เปิดในช่วงนี้ เปิดรอบใหม่เมื่อไหร่เราจะแจ้งในแชทนี้ทันทีครับ'
      : 'ยังไม่มีรอบอื่นที่ว่างให้เลื่อนไป'}</div>`));
    return;
  }

  sheet.body.appendChild(el(`<p class="muted">${forceMajeure ? '' : 'เลื่อนได้ 1 ครั้ง · '}ที่นั่งของรอบใหม่ระบบจัดให้อัตโนมัติ ถ้าอยากเปลี่ยนแจ้งทีมงานได้ครับ</p>`));
  schedules.forEach((s) => {
    const row = el(`<div class="pick">
      <div class="pick-body">
        <div class="pick-name">${thaiDate(s.departure_date)}</div>
        ${earlyDepartureHtml(s)}
        <div class="pick-sub">เหลือ ${s.seatsLeft} ที่${forceMajeure ? ' · ราคาเดิม' : ''}</div>
        ${s.hold ? `<div class="pick-sub fm-hold">🔒 กันที่ไว้ให้คุณ ${s.hold.seat_count} ที่ ถึง ${esc(s.hold.expires_label || '')}</div>` : ''}
      </div>
      <span class="tag">เลือก</span>
    </div>`);
    row.onclick = async () => {
      const ok = await askConfirm(forceMajeure ? 'ยืนยันรอบใหม่' : 'ยืนยันการเลื่อนรอบ',
        `ย้ายการจองไปวันที่ ${thaiDate(s.departure_date)} ใช่ไหมครับ`, forceMajeure ? 'เลือกรอบนี้' : 'เลื่อนเลย');
      if (!ok) return;
      sheet.busy('กำลังย้ายรอบ…');
      try {
        await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/reschedule', {
          method: 'POST', body: { target_schedule_id: s.id },
        });
        sheet.close();
        alert(forceMajeure ? `ได้รอบใหม่แล้ว วันที่ ${thaiDate(s.departure_date)} ครับ` : 'เลื่อนรอบสำเร็จแล้ว');
        if (onDone) onDone(); else reloadBookingDetail();
      } catch (e) {
        // รอบอาจเต็มไประหว่างนั้น — ปิดแผ่นแล้วบอกเหตุผล กดเลือกใหม่ได้ทันที
        sheet.close();
        alert(e.message);
      }
    };
    sheet.body.appendChild(row);
  });
}

/* --------- รอบเดิมถูกยกเลิก (เหตุสุดวิสัย / ผู้ร่วมทริปไม่ครบ) --------- */

function forceMajeureBlock(booking) {
  const fm = booking.force_majeure;
  const underfilled = isUnderfilled(booking);
  const icon = underfilled ? '🌿' : '⛈️';
  const wrap = el(`<div class="card fm-card"><div class="body"></div></div>`);
  const body = wrap.querySelector('.body');

  const refund = refundState(booking);
  if (refund) {
    const amount = Number(fm.refund_amount || 0);
    body.appendChild(el(`<p class="title">${refund === 'refunded' ? 'โอนเงินคืนแล้ว' : 'รับเรื่องคืนเงินแล้ว'}${amount > 0 ? ' · ' + baht(amount) : ''}</p>`));
    if (refund === 'refund_requested') {
      body.appendChild(el(`<p class="muted" style="margin:4px 0 0">${fm.refund_account_label
        ? 'โอนเข้า ' + esc(fm.refund_account_label) + ' ภายใน 3–7 วันทำการครับ'
        : 'ทีมงานจะติดต่อขอเลขบัญชีรับเงินคืนในแชทนี้ครับ'}</p>`));
    }
    return wrap;
  }

  if (!fm.awaiting) {
    body.appendChild(el(`<p class="muted" style="margin:0">${icon} รอบเดิม${fm.original_departure_label ? ' ' + esc(fm.original_departure_label) : ''}
      ${underfilled ? 'ไม่ได้ออกเดินทาง' : 'ออกเดินทางไม่ได้'}${fm.reason ? ' เนื่องจาก' + esc(fm.reason) : ''}${(fm.state ?? 'moved') === 'moved' ? ' · ย้ายมารอบนี้เรียบร้อยแล้ว' : ''}</p>`));
    return wrap;
  }

  body.appendChild(el(`<p class="title">${icon} ${underfilled ? 'รอบนี้ไม่ได้ออกเดินทาง' : 'รอบนี้ออกเดินทางไม่ได้'}</p>`));
  if (fm.reason) body.appendChild(el(`<p style="margin:4px 0">เนื่องจาก${esc(fm.reason)}</p>`));

  const isOwner = booking.viewer_is_owner !== false;

  if (!fm.can_choose) {
    body.appendChild(el(`<p class="muted">${underfilled
      ? `เลยกำหนดเลือกรอบใหม่แล้ว (${esc(fm.decide_by_label || '')}) เราจะคืนเงินเต็มจำนวนให้ครับ กรอกบัญชีรับเงินไว้ได้เลย จะได้เร็วขึ้น`
      : `เลยกำหนดเลือกรอบใหม่แล้ว (${esc(fm.until_label || '')}) ทักทีมงานในแชทนี้ได้เลยครับ เราจะช่วยดูแลต่อ`}</p>`));
    if (fm.can_request_refund && isOwner) {
      const btn = el(`<button class="btn" style="margin-top:8px">${refundButtonLabel(booking, true)}</button>`);
      btn.onclick = () => openRefund(booking);
      body.appendChild(btn);
    }
    return wrap;
  }

  body.appendChild(el(underfilled
    ? `<p style="margin:4px 0">เลือกรอบใหม่ของทริปนี้ได้ฟรี ราคาเดิม หรือขอรับเงินคืนเต็มจำนวน${Number(fm.refund_amount || 0) > 0 ? ' ' + baht(fm.refund_amount) : ''}
      ภายใน <strong>${esc(fm.decide_by_label || '')}</strong>${fm.days_left != null ? ` (เหลือ ${fm.days_left} วัน)` : ''}</p>`
    : `<p style="margin:4px 0">ยอดที่ชำระไว้ยังอยู่ครบ เลือกรอบใหม่ของทริปนี้ได้ฟรี ราคาเดิม
      ภายใน <strong>${esc(fm.until_label || '')}</strong>${fm.days_left != null ? ` (เหลือ ${fm.days_left} วัน)` : ''}</p>`));

  if (!isOwner) {
    body.appendChild(el(`<p class="muted">ผู้จองเป็นคนเลือกรอบใหม่ให้ทั้งกลุ่มครับ</p>`));
  } else {
    if (booking.can_reschedule) {
      const btn = el(`<button class="btn" style="margin-top:8px">เลือกรอบใหม่</button>`);
      btn.onclick = () => openReschedule(booking);
      body.appendChild(btn);
    }
    if (fm.can_request_refund) {
      const btn = el(`<button class="btn secondary" style="margin-top:8px">${refundButtonLabel(booking)}</button>`);
      btn.onclick = () => openRefund(booking);
      body.appendChild(btn);
    }
  }

  appInviteInto(body);
  return wrap;
}

function refundButtonLabel(booking, afterDeadline = false) {
  if (Number(booking.force_majeure?.refund_amount || 0) <= 0) return 'ยกเลิกการจอง';
  return afterDeadline ? 'กรอกบัญชีรับเงินคืน' : 'ขอรับเงินคืนเต็มจำนวน';
}

/**
 * รอบไม่ได้ออกเพราะผู้ร่วมทริปไม่ครบ — ยกเลิกและขอรับเงินคืนเต็มจำนวน
 * ยอดคืนและรายการธนาคารมาจากเซิร์ฟเวอร์ (booking.force_majeure) เหมือนเว็บและแอป
 */
function openRefund(booking, onDone) {
  if (booking.viewer_is_owner === false) return alert('ผู้จองเป็นคนตัดสินใจให้ทั้งกลุ่มครับ');

  const fm = booking.force_majeure || {};
  const amount = Number(fm.refund_amount || 0);
  const sheet = openSheet(amount > 0 ? 'ขอรับเงินคืนเต็มจำนวน' : 'ยกเลิกการจอง');

  sheet.body.appendChild(el(amount > 0
    ? `<div class="banner">คืนเต็มจำนวน <strong>${baht(amount)}</strong> (รวมมัดจำ) การจองนี้จะถูกยกเลิก
      และเราจะโอนคืนเข้าบัญชีด้านล่างภายใน 3–7 วันทำการ</div>`
    : `<div class="banner">การจองนี้ยังไม่มียอดที่ชำระ กดยืนยันเพื่อยกเลิกได้เลยครับ</div>`));

  if (amount > 0) {
    const options = (fm.refund_banks || []).map((b) => `<option value="${esc(b)}">${esc(b)}</option>`).join('');
    sheet.body.appendChild(el(`<div>
      <label class="field"><span>ธนาคาร / พร้อมเพย์</span>
        <select id="refundBank"><option value="">เลือก…</option>${options}</select></label>
      <label class="field"><span id="refundNumberLabel">เลขบัญชี</span>
        <input id="refundNumber" inputmode="numeric" autocomplete="off" placeholder="เช่น 123-4-56789-0"></label>
      <label class="field"><span>ชื่อบัญชี</span>
        <input id="refundName" maxlength="120" placeholder="ชื่อ-นามสกุลตามบัญชี"></label>
    </div>`));
    sheet.body.querySelector('#refundBank').onchange = (e) => {
      const promptPay = e.target.value === 'พร้อมเพย์';
      sheet.body.querySelector('#refundNumberLabel').textContent = promptPay ? 'เบอร์มือถือ / เลขบัตรประชาชน' : 'เลขบัญชี';
      sheet.body.querySelector('#refundNumber').placeholder = promptPay ? 'เช่น 081-234-5678' : 'เช่น 123-4-56789-0';
    };
  }
  sheet.body.appendChild(el(`<p class="muted">ยกเลิกแล้วย้อนกลับไม่ได้ ถ้าอยากไปรอบอื่นแทน ปิดแผ่นนี้แล้วกด "เลือกรอบใหม่" ได้เลยครับ</p>`));

  const confirmBtn = el(`<button class="btn">${amount > 0 ? 'ยกเลิกและขอรับเงินคืน' : 'ยืนยันยกเลิก'}</button>`);
  confirmBtn.onclick = async () => {
    sheet.body.querySelector('.banner.error')?.remove();
    const body = {};
    if (amount > 0) {
      body.bank = sheet.body.querySelector('#refundBank').value;
      body.account_number = sheet.body.querySelector('#refundNumber').value.trim();
      body.account_name = sheet.body.querySelector('#refundName').value.trim();
      if (!body.bank || !body.account_number || !body.account_name) {
        return sheet.error('กรอกธนาคาร เลขบัญชี และชื่อบัญชีให้ครบก่อนนะครับ');
      }
    }
    const ok = await askConfirm(amount > 0 ? 'ยืนยันขอรับเงินคืน' : 'ยืนยันยกเลิกการจอง',
      amount > 0
        ? `ยกเลิกการจองและขอรับเงินคืน ${baht(amount)} เข้า ${body.bank} ${body.account_number} ใช่ไหมครับ`
        : 'ยกเลิกแล้วย้อนกลับไม่ได้ครับ',
      'ยืนยัน', 'ไม่ใช่');
    if (!ok) return;

    // ไม่ใช้ sheet.busy() — ถ้าเซิร์ฟเวอร์ปฏิเสธเลขบัญชี ลูกค้าต้องแก้ในฟอร์มเดิมได้
    confirmBtn.disabled = true;
    confirmBtn.textContent = 'กำลังส่งเรื่อง…';
    try {
      await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/postponement/refund', {
        method: 'POST', body,
      });
      sheet.close();
      alert(amount > 0
        ? `รับเรื่องแล้วครับ เราจะโอนคืน ${baht(amount)} ภายใน 3–7 วันทำการ`
        : 'ยกเลิกการจองแล้วครับ');
      if (onDone) onDone(); else reloadBookingDetail();
    } catch (e) {
      confirmBtn.disabled = false;
      confirmBtn.textContent = amount > 0 ? 'ยกเลิกและขอรับเงินคืน' : 'ยืนยันยกเลิก';
      sheet.error(e.message);
    }
  };
  sheet.foot.appendChild(confirmBtn);
}

let liffMeCache = null;

/**
 * ชวนโหลดแอปให้คนที่ยังไม่มี — แจ้งเตือนเปิดรอบใหม่เด้งถึงมือทันที ไม่ต้องรอเปิด LINE
 * คนที่มีแอปแล้วต้องไม่เห็น (กติกาเดียวกับเว็บ: App\Support\AppLinks::hasApp)
 */
async function appInviteInto(host) {
  try {
    if (!liffMeCache) liffMeCache = (await api('/auth/me')).data;
  } catch {
    return;
  }
  const me = liffMeCache?.user || liffMeCache;
  if (!me || me.has_app) return;

  const ua = navigator.userAgent || '';
  const links = me.app_links || {};
  const url = /iPhone|iPad|iPod/i.test(ua) ? links.ios : (/Android/i.test(ua) ? links.android : (links.android || links.ios));
  if (!url || !host.isConnected) return;

  const box = el(`<div class="app-invite">
    <div class="pick-body">
      <div class="pick-name">📱 โหลดแอป Luilaykhao</div>
      <div class="pick-sub">รู้ทันทีเมื่อเปิดรอบใหม่ · เลือกที่นั่งเองได้ · ติดตามรถและแชทกลุ่มในวันเดินทาง</div>
    </div>
    <button type="button" class="btn secondary">โหลดแอป</button>
  </div>`);
  box.querySelector('button').onclick = () => liff.openWindow({ url, external: true });
  host.appendChild(box);
}

function openCancel(booking) {
  const policy = booking.schedule?.trip?.cancellation_policy;
  const sheet = openSheet('ยกเลิกการจอง');
  if (policy?.tiers?.length) {
    sheet.body.appendChild(el(`<div class="card"><div class="body">
      ${policy.tiers.map((t) => `<div class="kv"><span class="k">${esc(t.range)}</span><span class="v">${esc(t.detail)}</span></div>`).join('')}
    </div></div>`));
  }
  sheet.body.appendChild(el(`<label class="field"><span>เหตุผล (ไม่บังคับ)</span>
    <textarea id="cancelReason" rows="2" maxlength="500"></textarea></label>`));

  const confirmBtn = el(`<button class="btn">ยืนยันยกเลิกการจอง</button>`);
  confirmBtn.onclick = async () => {
    const reason = sheet.body.querySelector('#cancelReason')?.value.trim() || null;
    const ok = await askConfirm('ยืนยันยกเลิกการจอง',
      'ยกเลิกแล้วย้อนกลับไม่ได้ และการคืนเงินเป็นไปตามนโยบายด้านบนครับ', 'ยืนยันยกเลิก', 'ไม่ยกเลิก');
    if (!ok) return;
    sheet.busy('กำลังยกเลิก…');
    try {
      await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/cancel', {
        method: 'POST', body: { reason },
      });
      sheet.close();
      alert('ยกเลิกการจองแล้ว ทีมงานจะติดต่อกลับเรื่องการคืนเงินตามนโยบาย');
      reloadBookingDetail();
    } catch (e) {
      sheet.error(e.message);
    }
  };
  sheet.foot.appendChild(confirmBtn);
}

async function shareTracking(booking) {
  // token ถูกสร้างฝั่งเซิร์ฟเวอร์เมื่อเรียกครั้งแรก จึงต้องถามทุกครั้ง ไม่ใช่เดา URL เอง
  let url;
  try {
    const res = await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/tracking');
    url = res.data?.share_url || null;
  } catch (e) {
    return alert(e.message);
  }
  if (!url) return alert('ยังไม่มีลิงก์ติดตามสำหรับการจองนี้ครับ');

  const text = `ติดตามการเดินทางของเราได้ที่ลิงก์นี้ครับ\n${url}`;

  await shareToLine(text, url, 'ส่งลิงก์แล้ว', 'คัดลอกลิงก์ติดตามแล้ว');
}

/* --------------------------- แผ่นเลื่อนกลาง --------------------------- */

/** แผ่นเลื่อนขึ้นมาตรฐาน คืน { body, foot, busy, error, close } ให้ผู้เรียกใช้ต่อ */
/* --------- ส่งต่อที่นั่ง --------- */

/**
 * คนที่ไปไม่ได้ส่งลิงก์ให้คนอื่นมารับที่นั่งไปแทน กติกาทั้งหมด (เส้นตาย ใครส่ง
 * ที่นั่งไหนได้ โอนสิทธิ์ดูแลการจองได้ไหม) มาจาก GET /bookings/{ref}/handovers
 * ชุดเดียวกับเว็บและแอป — ดู SeatHandoverService
 *
 * ลิงก์ที่แชร์ในไลน์ชี้เข้า LIFF (?handover=) คนรับจึงล็อกอินด้วยไลน์อัตโนมัติ
 * ไม่ต้องสมัครอะไรเพิ่ม
 */
function handoverShareUrl(open) {
  if (CFG.liffId && !CFG.liffId.includes('__PUT_YOUR_LIFF_ID') && open.token) {
    return `https://liff.line.me/${CFG.liffId}?handover=${encodeURIComponent(open.token)}`;
  }
  return open.url;
}

function handoverTime(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleString('th-TH', {
    timeZone: 'Asia/Bangkok', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
  }) + ' น.';
}

async function shareHandover(booking, open) {
  const url = handoverShareUrl(open);
  const tripTitle = booking.schedule?.trip?.title || 'ทริป';
  const text = `ฝากไปทริป "${tripTitle}" แทนหน่อยนะ 🙏\nกดลิงก์นี้ กรอกข้อมูลของตัวเอง แล้วที่นั่งเป็นของคุณเลย\n${url}`;
  await shareToLine(text, url, 'ส่งลิงก์ให้เพื่อนแล้ว', 'คัดลอกลิงก์ส่งต่อที่นั่งแล้ว');
}

async function showSeatHandover(booking) {
  const ref = booking.booking_ref;
  loading('กำลังโหลด…');
  let data;
  try {
    data = (await api('/bookings/' + encodeURIComponent(ref) + '/handovers')).data;
  } catch (e) {
    return errorScreen(e.message, () => showSeatHandover(booking));
  }

  const backToBooking = () => { detail.booking = null; showBookingDetail(ref, 'manage'); };
  const node = el(`<div></div>`);
  node.appendChild(appbar('ส่งต่อที่นั่ง', backToBooking));
  const content = el(`<div class="content"></div>`);

  content.appendChild(el(`<div class="card"><div class="body">
    <p class="title">ไปไม่ได้? ส่งที่นั่งให้คนอื่นไปแทน</p>
    <p class="muted">ส่งลิงก์ให้คนที่จะไปแทน เขากรอกข้อมูลของตัวเอง แล้วที่นั่งเป็นของเขาทันที ได้เข้าแชทกลุ่มและดูกำหนดการเอง</p>
    ${data.deadline_label ? `<p><strong>ส่งต่อได้ถึง ${esc(data.deadline_label)}</strong></p>` : ''}
    <p class="muted">ค่าที่นั่งตกลงกันเองระหว่างคุณกับคนรับ ทางเราไม่คืนเงินและไม่เก็บเพิ่ม</p>
  </div></div>`));

  if (!data.available) {
    content.appendChild(el(`<div class="banner warn">${esc(data.blocked_reason || 'การจองนี้ส่งต่อที่นั่งไม่ได้แล้ว')}</div>`));
  }

  (data.seats || []).forEach((seat) => {
    const open = seat.open_handover;
    const meta = [
      seat.seat_label ? 'ที่นั่ง ' + seat.seat_label : '',
      seat.is_mine ? 'ที่นั่งของคุณ' : (seat.member_name ? 'บัญชี ' + seat.member_name : ''),
    ].filter(Boolean).join(' · ');
    const card = el(`<div class="card handover-seat"><div class="body">
      <div class="pax-head">${esc(seat.name || 'ผู้เดินทาง')}${seat.nickname ? ' (' + esc(seat.nickname) + ')' : ''}
        ${open ? '<span class="tag warn">รอคนรับ</span>' : ''}</div>
      ${meta ? `<p class="muted">${esc(meta)}</p>` : ''}
    </div></div>`);
    const body = card.querySelector('.body');

    if (open) {
      if (open.transfers_ownership) body.appendChild(el(`<p class="muted">คนรับจะได้ดูแลการจองนี้แทนคุณด้วย</p>`));
      body.appendChild(el(`<p class="muted">ลิงก์ใช้ได้คนเดียว · หมดอายุ ${esc(handoverTime(open.expires_at))}</p>`));
      const share = el(`<button class="btn">ส่งลิงก์ใน LINE</button>`);
      share.onclick = () => shareHandover(booking, open);
      const cancel = el(`<button class="btn secondary">ยกเลิกลิงก์</button>`);
      cancel.onclick = async () => {
        const ok = await askConfirm('ยกเลิกลิงก์นี้?', 'ลิงก์ที่ส่งไปแล้วจะใช้รับที่นั่งไม่ได้อีก', 'ยกเลิกลิงก์', 'ไม่ใช่ตอนนี้');
        if (!ok) return;
        try {
          await api('/bookings/' + encodeURIComponent(ref) + '/handovers/' + open.id, { method: 'DELETE' });
          showSeatHandover(booking);
        } catch (e) {
          alert(e.message);
        }
      };
      body.appendChild(share);
      body.appendChild(cancel);
    } else if (seat.can_hand_over) {
      const start = el(`<button class="btn secondary">ส่งต่อที่นั่งนี้</button>`);
      start.onclick = () => openHandoverDraft(booking, data, seat);
      body.appendChild(start);
    }
    content.appendChild(card);
  });

  if ((data.history || []).length) {
    const list = el(`<div class="card"><div class="body"><div class="pax-head">ประวัติการส่งต่อ</div></div></div>`);
    data.history.forEach((h) => {
      list.querySelector('.body').appendChild(el(`<p class="muted">${h.status === 'claimed'
        ? `✓ ${esc(h.previous_name || '')} → ${esc(h.new_name || '')} · ${esc(handoverTime(h.claimed_at))}`
        : `ลิงก์ของ ${esc(h.previous_name || '')} ${h.status === 'expired' ? 'หมดอายุ' : 'ถูกยกเลิก'}`}</p>`));
    });
    content.appendChild(list);
  }

  node.appendChild(content);
  render(node);
}

function openHandoverDraft(booking, data, seat) {
  const sheet = openSheet('ส่งต่อที่นั่งของ ' + (seat.name || 'ผู้เดินทาง'));
  const ownershipDisabled = !data.can_transfer_ownership && data.open_ownership_passenger_id !== seat.passenger_id;

  if (data.viewer_role === 'owner') {
    const own = el(`<label class="pick">
      <input type="checkbox" name="ownership" ${!ownershipDisabled && seat.is_owner_seat_guess ? 'checked' : ''} ${ownershipDisabled ? 'disabled' : ''}>
      <div class="pick-body">
        <div class="pick-name">นี่คือที่นั่งของฉันเอง</div>
        <div class="pick-sub">${esc(ownershipDisabled && data.ownership_blocked_reason
          ? data.ownership_blocked_reason
          : 'คนรับจะได้ดูแลการจองนี้แทนคุณ และการจองจะออกจากบัญชีของคุณ')}</div>
      </div>
    </label>`);
    sheet.body.appendChild(own);
  }
  sheet.body.appendChild(el(field('ฝากข้อความถึงคนรับ (ไม่บังคับ)',
    `<textarea name="note" maxlength="300" rows="2" placeholder="เช่น ฝากไปแทนด้วยนะ ค่าที่นั่งโอนมาที่เราได้เลย"></textarea>`)));

  const go = el(`<button class="btn">สร้างลิงก์และส่งต่อ</button>`);
  go.onclick = async () => {
    const ownership = !!sheet.body.querySelector('input[name="ownership"]')?.checked;
    const note = sheet.body.querySelector('textarea[name="note"]').value.trim();
    go.disabled = true;
    go.textContent = 'กำลังสร้างลิงก์…';
    try {
      const created = (await api('/bookings/' + encodeURIComponent(booking.booking_ref) + '/handovers', {
        method: 'POST',
        body: { passenger_id: seat.passenger_id, transfers_ownership: ownership, note: note || null },
      })).data;
      sheet.close();
      await shareHandover(booking, created);
      showSeatHandover(booking);
    } catch (e) {
      go.disabled = false;
      go.textContent = 'สร้างลิงก์และส่งต่อ';
      sheet.error(e.message);
    }
  };
  sheet.foot.appendChild(go);
}

/**
 * ฝั่งคนรับ — เปิดจากลิงก์ ?handover=TOKEN กรอกข้อมูลของตัวเองแล้วรับที่นั่ง
 *
 * ด่านทั้งหมดตรวจที่เซิร์ฟเวอร์ (ClaimSeatHandoverRequest: ชื่อไทยตามบัตร เลขบัตร
 * ทริปผู้หญิงล้วน พาสปอร์ต) หน้านี้ขึ้นข้อความใต้ช่องตามที่เซิร์ฟเวอร์ตอบ จะได้ไม่
 * ต้องลอกกติกามาไว้ในไฟล์นี้อีกชุด
 */
async function showHandoverClaim(token, errors = {}, values = null) {
  let preview;
  if (!values) loading('กำลังเปิดลิงก์…');
  try {
    preview = (await api('/seat-handovers/' + encodeURIComponent(token))).data;
  } catch (e) {
    return errorScreen(e.message, () => showTrips());
  }

  const trip = preview.trip || {};
  const schedule = preview.schedule || {};
  const v = values || { ...(preview.prefill || {}), nationality: (preview.prefill || {}).nationality || 'TH' };
  const titles = trip.is_women_only ? ['นาง', 'นางสาว'] : ['นาย', 'นาง', 'นางสาว'];
  if (!titles.includes(v.title)) v.title = '';
  const isThai = (v.nationality || 'TH') === 'TH';
  // passport | passport_or_border_pass | on_site — backend รุ่นก่อนที่ไม่ส่งมา = พาสปอร์ต
  const docMode = trip.travel_document_mode ?? (trip.is_international ? 'passport' : null);
  const collectsPassport = ['passport', 'passport_or_border_pass'].includes(docMode);
  // Border Pass ออกจากบัตรประชาชนไทย — คนต่างชาติไม่มีตัวเลือกนี้
  const canBorderPass = docMode === 'passport_or_border_pass' && isThai;
  const showPassport = collectsPassport && (!canBorderPass || v.travel_document === 'passport');
  // ค่าทำ Border Pass ต่อคน — โชว์ข้างตัวเลือกตั้งแต่ยังไม่เลือก (0 = ทำให้ฟรี)
  const bpFee = Number(trip.border_pass_fee || 0);

  const node = el(`<div></div>`);
  node.appendChild(appbar('รับที่นั่งต่อ', () => showTrips()));
  const content = el(`<div class="content"></div>`);

  content.appendChild(el(`<div class="card"><div class="body">
    <p class="muted">${esc(preview.from_name || 'เพื่อนของคุณ')} ส่งที่นั่งให้คุณ</p>
    <p class="title">${esc(trip.title || 'ทริป')}</p>
    <div class="meta"><span>📅 ${esc(schedule.departure_label || '')}</span></div>
    ${schedule.early_departure_label ? `<p class="muted">${esc(schedule.early_departure_label)}</p>` : ''}
    ${preview.seat_label ? `<p>💺 ที่นั่ง ${esc(preview.seat_label)}</p>` : ''}
    ${preview.pickup ? `<p>📍 ขึ้นรถที่ ${esc(preview.pickup.label || '')}${preview.pickup.time ? ' · ' + esc(preview.pickup.time) + ' น.' : ''}</p>` : ''}
    ${preview.note ? `<p><em>“${esc(preview.note)}”</em></p>` : ''}
    ${preview.transfers_ownership ? '<p class="muted">คุณจะได้ดูแลการจองนี้แทนคนเดิมด้วย</p>' : ''}
    ${preview.pending_share_amount ? `<div class="banner warn">ที่นั่งนี้ยังมีส่วนแบ่งค่าทริปค้างจ่าย ${baht(preview.pending_share_amount)} รับแล้วจะเป็นส่วนของคุณ</div>` : ''}
    <p class="muted">ค่าที่นั่งตกลงกันเองกับคนที่ส่งให้คุณ ทางเราไม่เก็บเงินเพิ่มจากการรับที่นั่ง</p>
  </div></div>`));

  if (!preview.claimable) {
    content.appendChild(el(`<div class="banner warn">${esc(preview.blocked_reason || 'ใช้ลิงก์นี้ไม่ได้แล้ว')}</div>`));
    if (preview.claimed_by_viewer && preview.booking_ref) {
      const go = el(`<button class="btn">ไปที่การจองของฉัน</button>`);
      go.onclick = () => showBookingDetail(preview.booking_ref);
      content.appendChild(go);
    }
    node.appendChild(content);
    return render(node);
  }

  const opt = (list, cur) => list.map((x) => `<option value="${esc(x)}" ${cur === x ? 'selected' : ''}>${esc(x)}</option>`).join('');
  const input = (name, type = 'text', extra = '') => `<input name="${name}" type="${type}" value="${esc(v[name] || '')}" ${extra}>`;
  const err = (name) => errors[name] ? (Array.isArray(errors[name]) ? errors[name][0] : errors[name]) : '';

  const form = el(`<form class="card handover-form" novalidate><div class="body">
    <div class="pax-head">ข้อมูลของคุณ</div>
    <p class="muted">ใช้ทำประกันการเดินทางและให้ทีมงานติดต่อ — กรอกตามบัตรประชาชน</p>
    ${trip.is_international ? field('สัญชาติ (รหัสประเทศ 2 ตัว เช่น TH, US)', input('nationality', 'text', 'maxlength="2"'), err('nationality')) : ''}
    ${field('คำนำหน้า', `<select name="title"><option value="">เลือก</option>${opt(titles, v.title)}</select>`, err('title'))}
    ${field(isThai ? 'ชื่อ-นามสกุล (ภาษาไทยตามบัตร)' : 'ชื่อ-นามสกุล', input('name'), err('name'))}
    ${field('ชื่อเล่น', input('nickname'), err('nickname'))}
    ${isThai ? field('เลขบัตรประชาชน', input('id_card', 'text', 'inputmode="numeric" maxlength="17"'), err('id_card')) : ''}
    ${docMode === 'on_site' ? '<p class="muted">เอกสารเดินทางไม่ต้องกรอกล่วงหน้า วันเดินทางนำฉบับจริงมาแสดงกับทีมงาน</p>' : ''}
    ${canBorderPass ? field('ทริปนี้ใช้พาสปอร์ต หรือ Border Pass ก็ได้ — มีพาสปอร์ตไหม', `<select name="travel_document">
      <option value="">เลือก</option>
      <option value="passport" ${v.travel_document === 'passport' ? 'selected' : ''}>มีพาสปอร์ต</option>
      <option value="border_pass" ${v.travel_document === 'border_pass' ? 'selected' : ''}>ไม่มี · ให้ทีมงานทำ Border Pass${bpFee > 0 ? ` (ค่าเอกสาร +${baht(bpFee)})` : ''}</option>
    </select>${bpFee > 0 ? `<small class="field-hint" data-role="border-pass-fee"><strong>ค่าเอกสาร +${baht(bpFee)}</strong> ถ้าให้ทีมงานทำ Border Pass</small>` : ''}${v.travel_document === 'border_pass' ? '<small class="field-hint">ทีมงานยื่นทำ Border Pass จากเลขบัตรประชาชนด้านบน วันเดินทางพกบัตรประชาชนตัวจริงมาด้วย</small>' : ''}`, err('travel_document')) : ''}
    ${showPassport ? field('ชื่อ-สกุลภาษาอังกฤษ (ตามพาสปอร์ต)', input('name_en'), err('name_en')) : ''}
    ${showPassport ? field('เลขที่พาสปอร์ต', input('passport_no'), err('passport_no')) : ''}
    ${showPassport ? field('วันหมดอายุพาสปอร์ต', input('passport_expires_at', 'date'), err('passport_expires_at')) : ''}
    ${field('วันเกิด', input('birth_date', 'date'), err('birth_date'))}
    ${field('กรุ๊ปเลือด', `<select name="blood_group"><option value="">เลือก</option>${opt(['A', 'B', 'O', 'AB'], v.blood_group)}</select>`, err('blood_group'))}
    ${field('เบอร์โทร', input('phone', 'tel'), err('phone'))}
    ${field('อีเมล (ไม่บังคับ)', input('email', 'email'), err('email'))}
    ${field('ผู้ติดต่อฉุกเฉิน (ชื่อ / ความสัมพันธ์)', input('emergency_contact'), err('emergency_contact'))}
    ${field('เบอร์ผู้ติดต่อฉุกเฉิน', input('emergency_phone', 'tel'), err('emergency_phone'))}
    ${field('อาหารฮาลาล', `<select name="halal_food"><option value="">เลือก</option>
      <option value="0" ${v.halal_food === '0' || v.halal_food === false ? 'selected' : ''}>ไม่ต้องการ</option>
      <option value="1" ${v.halal_food === '1' || v.halal_food === true ? 'selected' : ''}>ต้องการ</option></select>`, err('halal_food'))}
    ${field('แพ้อาหาร/ยา (ไม่บังคับ)', input('allergies'), err('allergies'))}
    ${field('โรคประจำตัว / ข้อมูลสุขภาพ (ไม่บังคับ)', `<textarea name="health_notes" rows="2">${esc(v.health_notes || '')}</textarea>`, err('health_notes'))}
    <label class="pick"><input type="checkbox" name="accept_terms" ${v.accept_terms ? 'checked' : ''}>
      <div class="pick-body"><div class="pick-name">ฉันอ่านและยอมรับเงื่อนไขการเดินทาง</div>
      <div class="pick-sub"><a href="${esc(preview.terms?.url || '/terms')}" target="_blank" rel="noopener">อ่านเงื่อนไข</a></div></div>
    </label>
    ${err('accept_terms') ? `<em class="field-error">${esc(err('accept_terms'))}</em>` : ''}
    ${err('terms_version') ? `<div class="banner error">${esc(err('terms_version'))}</div>` : ''}
    ${errors.__message ? `<div class="banner error">${esc(errors.__message)}</div>` : ''}
    <button class="btn" type="submit">รับที่นั่งนี้</button>
  </div></form>`);

  const readForm = () => {
    const next = { ...v, ...Object.fromEntries(new FormData(form).entries()) };
    next.accept_terms = !!form.querySelector('input[name="accept_terms"]').checked;
    if (!trip.is_international) next.nationality = 'TH';
    return next;
  };

  // คำตอบ "มีพาสปอร์ตไหม" กาง/ซ่อนช่องพาสปอร์ต — วาดฟอร์มใหม่โดยเก็บค่าที่กรอกไว้
  const docSelect = form.querySelector('select[name="travel_document"]');
  if (docSelect) docSelect.onchange = () => showHandoverClaim(token, {}, readForm());

  form.onsubmit = async (e) => {
    e.preventDefault();
    const next = readForm();

    if (next.halal_food === '') {
      return showHandoverClaim(token, { halal_food: 'กรุณาระบุว่าทานอาหารฮาลาลหรือไม่' }, next);
    }
    if (canBorderPass && !next.travel_document) {
      return showHandoverClaim(token, { travel_document: 'กรุณาเลือกว่ามีพาสปอร์ต หรือให้ทีมงานทำ Border Pass' }, next);
    }

    const payload = {
      ...next,
      nationality: (next.nationality || 'TH').toUpperCase(),
      halal_food: next.halal_food === '1',
      accept_terms: next.accept_terms,
      terms_version: preview.terms?.version,
      channel: 'liff',
    };
    if (!showPassport) {
      delete payload.name_en;
      delete payload.passport_no;
      delete payload.passport_expires_at;
    }
    if (!canBorderPass) delete payload.travel_document;
    if (payload.nationality !== 'TH') delete payload.id_card;

    const btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    btn.textContent = 'กำลังรับที่นั่ง…';
    try {
      const res = (await api('/seat-handovers/' + encodeURIComponent(token) + '/claim', { method: 'POST', body: payload })).data;
      alert('รับที่นั่งเรียบร้อย ยินดีต้อนรับสู่ทริปครับ');
      detail = { booking: null, tab: 'trip' };
      showBookingDetail(res.booking_ref);
    } catch (ex) {
      showHandoverClaim(token, ex.errors || { __message: ex.message }, next);
    }
  };

  content.appendChild(form);
  node.appendChild(content);
  render(node);
}

function openSheet(title) {
  const node = el(`<div class="sheet-overlay"><div class="sheet">
    <div class="sheet-head"><strong>${esc(title)}</strong><button class="sheet-close" aria-label="ปิด">✕</button></div>
    <div class="sheet-body"></div>
    <div class="sheet-foot"></div>
  </div></div>`);
  const close = () => node.remove();
  node.onclick = (e) => { if (e.target === node) close(); };
  node.querySelector('.sheet-close').onclick = close;
  document.body.appendChild(node);

  const body = node.querySelector('.sheet-body');
  const foot = node.querySelector('.sheet-foot');
  return {
    body,
    foot,
    close,
    busy: (text) => { body.innerHTML = `<div class="loading-inline"><div class="spinner"></div></div><p class="muted center">${esc(text || '')}</p>`; },
    error: (message) => {
      const banner = el(`<div class="banner error">${esc(message)}</div>`);
      body.prepend(banner);
    },
  };
}
