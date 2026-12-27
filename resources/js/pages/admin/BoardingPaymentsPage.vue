<template>
  <div class="bp-page">
    <div class="bp-head">
      <div>
        <h2><i class="fas fa-hand-holding-dollar"></i> ค้างชำระก่อนขึ้นรถ</h2>
        <p class="sub">
          ลูกค้าที่ยังจ่ายไม่ครบจะเช็คอินขึ้นรถไม่ได้ — ส่งลิงก์ให้จ่าย หรืออนุญาตเป็นรายใบถ้าตกลงกันแล้ว
          (อนุญาต = ขึ้นรถได้ แต่ยอดยังค้างอยู่) ระบบเตือนลูกค้าให้เองก่อนเดินทาง 7, 3 และ 1 วัน
        </p>
      </div>
      <div class="totals" v-if="loaded">
        <span>รอคำตอบ <b :class="{ alert: summary.waiting }">{{ summary.waiting || 0 }}</b></span>
        <span>ค้าง <b>{{ summary.bookings || 0 }}</b> ใบ</span>
        <span>รวม <b>{{ baht(summary.due) }}</b></span>
      </div>
    </div>

    <div class="bar">
      <div class="tabs" role="tablist">
        <button v-for="t in tabs" :key="t.key" class="tab" :class="{ active: tab === t.key }" role="tab"
          :aria-selected="tab === t.key" @click="tab = t.key">
          {{ t.label }}<template v-if="t.key === 'waiting' && summary.waiting"> ({{ summary.waiting }})</template>
        </button>
      </div>
      <label v-if="tab !== 'payments'" class="days">
        เดินทางภายใน
        <select v-model.number="days" class="input" @change="load()">
          <option v-for="d in [1, 3, 7, 14, 30, 60]" :key="d" :value="d">{{ d }} วัน</option>
        </select>
      </label>
    </div>

    <div v-if="!loaded" class="empty">{{ failed ? 'โหลดไม่สำเร็จ' : 'กำลังโหลด...' }}
      <button v-if="failed" class="ghost-btn" @click="load()">ลองใหม่</button>
    </div>

    <!-- เงินที่รับหน้างาน -->
    <template v-else-if="tab === 'payments'">
      <div v-if="!payments.length" class="empty">ยังไม่มีเงินที่รับหน้างาน</div>
      <div v-for="p in payments" v-else :key="p.id" class="card" :class="{ voided: p.voided_at }">
        <div class="row">
          <div class="main">
            <span class="name">{{ p.customer_name || '-' }} · {{ p.booking_ref }}</span>
            <span class="meta">{{ shortDate(p.departure_date) }} · {{ p.trip_title || '-' }}</span>
            <span class="meta">
              {{ p.method === 'cash' ? 'เงินสด' : 'โอน' }} · รับโดย {{ p.collected_by || '-' }} · {{ formatDateTime(p.collected_at) }}
            </span>
            <span v-if="p.note" class="meta">หมายเหตุ: {{ p.note }}</span>
            <span v-if="p.voided_at" class="meta warn">
              ยกเลิกโดย {{ p.voided_by || '-' }} · {{ formatDateTime(p.voided_at) }} · {{ p.void_reason }}
            </span>
          </div>
          <b class="amount">{{ baht(p.amount) }}</b>
        </div>
        <div v-if="p.slip_url || (canVoid && !p.voided_at)" class="actions">
          <a v-if="p.slip_url" class="ghost-btn" :href="p.slip_url" target="_blank" rel="noopener">ดูสลิป</a>
          <button v-if="canVoid && !p.voided_at" class="ghost-btn danger" :disabled="busy" @click="voidPayment(p)">ยกเลิกรายการนี้</button>
        </div>
      </div>
    </template>

    <!-- ใบที่ค้าง -->
    <template v-else>
      <div v-if="!groups.length" class="empty">
        {{ tab === 'waiting' ? 'ไม่มีคำขอที่รอคำตอบ' : 'ไม่มีใบจองที่ค้างชำระในช่วงนี้' }}
      </div>
      <section v-for="g in groups" v-else :key="g.id" class="group">
        <h3>{{ shortDate(g.date) }} · {{ g.title }} <span class="meta">{{ g.rows.length }} ใบ · {{ baht(g.due) }}</span></h3>
        <div v-for="b in g.rows" :key="b.booking_ref" class="card" :class="{ waiting: isWaiting(b), focus: b.booking_ref === focusRef }">
          <div class="row">
            <div class="main">
              <span class="name">
                {{ b.customer_name || '-' }}
                <a v-if="b.phone" :href="`tel:${b.phone}`" class="tel">{{ b.phone }}</a>
              </span>
              <span class="meta">
                <router-link :to="{ path: '/admin/bookings', query: { search: b.booking_ref } }">{{ b.booking_ref }}</router-link>
                · {{ b.passenger_count }} คน · จ่ายแล้ว {{ baht(b.paid_amount) }} / {{ baht(b.total_amount) }}
              </span>
              <span class="meta">{{ b.boarding.items.map(i => `${i.label} ${baht(i.amount)}`).join(' · ') }}</span>
              <span v-if="b.boarding.slip_rejected" class="meta warn">มีสลิปที่ถูกปฏิเสธในใบนี้ ตรวจยอดอีกครั้ง</span>
              <span v-if="isWaiting(b)" class="meta warn">
                {{ b.boarding.request.requested_by || 'สตาฟ' }} ขอให้ขึ้นรถ · {{ formatDateTime(b.boarding.request.requested_at) }}
                <template v-if="b.boarding.request.request_note"> · “{{ b.boarding.request.request_note }}”</template>
              </span>
              <span v-else-if="b.boarding.allowance" class="meta ok">
                อนุญาตโดย {{ b.boarding.allowance.decided_by || '-' }} · {{ formatDateTime(b.boarding.allowance.decided_at) }}
                <template v-if="b.boarding.allowance.reason"> · {{ b.boarding.allowance.reason }}</template>
              </span>
              <span v-else-if="b.boarding.request?.status === 'denied'" class="meta">
                ไม่อนุญาต · {{ b.boarding.request.decided_by || '-' }}
              </span>
            </div>
            <div class="right">
              <b class="amount">{{ baht(b.boarding.due) }}</b>
              <span class="badge" :class="badge(b).tone">{{ badge(b).label }}</span>
            </div>
          </div>
          <div class="actions">
            <button v-if="b.boarding.blocked" class="primary-btn" :disabled="busy" @click="decide(b, 'allow')">อนุญาตให้ขึ้นรถ</button>
            <button v-if="isWaiting(b)" class="ghost-btn danger" :disabled="busy" @click="decide(b, 'deny')">ไม่อนุญาต</button>
            <button v-if="b.boarding.allowance" class="ghost-btn danger" :disabled="busy" @click="revoke(b)">ยกเลิกการอนุญาต</button>
            <button class="ghost-btn" :disabled="busy" @click="sendLink(b)">ส่งลิงก์จ่ายเงิน</button>
            <button v-if="b.pay_url" class="ghost-btn" @click="copyLink(b)">คัดลอกลิงก์</button>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';
import { apiErrorMessage } from '../../lib/apiError';
import { thaiDateTime as formatDateTime } from '../../lib/thaiDate';

// ค้างชำระก่อนขึ้นรถ — ดู BoardingPaymentService
const toast = useToast();
const swal = useSwal();
const route = useRoute();

const tabs = [
  { key: 'waiting', label: 'รอคำตอบ' },
  { key: 'all', label: 'ค้างชำระทั้งหมด' },
  { key: 'payments', label: 'เงินที่รับหน้างาน' },
];

const tab = ref('all');
const days = ref(14);
const loaded = ref(false);
const failed = ref(false);
const busy = ref(false);
const summary = ref({});
const bookings = ref([]);
const payments = ref([]);
const canVoid = ref(false);
const focusRef = computed(() => String(route.query.booking || ''));
let timer = null;

const isWaiting = (b) => b.boarding.blocked && b.boarding.request?.status === 'requested';

const groups = computed(() => {
  const map = new Map();
  for (const b of bookings.value) {
    if (tab.value === 'waiting' && !isWaiting(b)) continue;
    if (!map.has(b.schedule_id)) map.set(b.schedule_id, { id: b.schedule_id, date: b.departure_date, title: b.trip_title, due: 0, rows: [] });
    const g = map.get(b.schedule_id);
    g.rows.push(b);
    g.due += Number(b.boarding.due || 0);
  }
  return [...map.values()];
});

function badge(b) {
  if (isWaiting(b)) return { label: 'สตาฟรอคำตอบ', tone: 'red' };
  if (b.checked_in) return { label: 'ขึ้นรถแล้ว', tone: 'blue' };
  if (b.boarding.allowance) return { label: 'อนุญาตแล้ว', tone: 'green' };
  return { label: 'ยังขึ้นรถไม่ได้', tone: 'amber' };
}

function baht(v) {
  const n = Number(v || 0);
  return `฿${n.toLocaleString('th-TH', { minimumFractionDigits: Number.isInteger(n) ? 0 : 2, maximumFractionDigits: 2 })}`;
}

function shortDate(d) {
  if (!d) return '-';
  const date = new Date(`${d}T00:00:00`);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleDateString('th-TH', { weekday: 'short', day: 'numeric', month: 'short', year: '2-digit' });
}

async function load({ quiet = false } = {}) {
  try {
    const res = await api.get('/admin/boarding-payments', { params: { days: days.value } });
    const data = res.data.data;
    summary.value = data.summary || {};
    bookings.value = data.bookings || [];
    payments.value = data.payments || [];
    canVoid.value = !!data.can_void;
    // เข้ามาครั้งแรกแล้วมีคนรออยู่ พาไปที่คำขอก่อน
    if (!loaded.value && summary.value.waiting) tab.value = 'waiting';
    loaded.value = true;
    failed.value = false;
  } catch (e) {
    failed.value = !loaded.value;
    if (!quiet) toast.error(apiErrorMessage(e, 'โหลดรายการไม่สำเร็จ'));
  }
}

async function run(request, fallback) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await request();
    toast.success(res.data.message || 'บันทึกแล้ว');
  } catch (e) {
    toast.error(apiErrorMessage(e, fallback));
  } finally {
    busy.value = false;
    await load({ quiet: true });
  }
}

async function decide(b, decision) {
  const allow = decision === 'allow';
  const res = await swal.confirm({
    title: allow ? `ให้ ${b.customer_name || b.booking_ref} ขึ้นรถทั้งที่ค้าง ${baht(b.boarding.due)}?` : `ไม่อนุญาตให้ ${b.customer_name || b.booking_ref} ขึ้นรถ?`,
    text: allow ? 'ยอดนี้ยังค้างอยู่ในใบจอง ทีมงานต้องตามเก็บต่อ' : 'ระบบจะแจ้งสตาฟว่าให้เก็บเงินก่อน',
    icon: 'warning',
    confirmText: allow ? 'อนุญาต' : 'ไม่อนุญาต',
    input: 'text',
    inputPlaceholder: 'เหตุผล (ไม่บังคับ)',
    inputAttributes: { maxlength: 300 },
  });
  if (!res.isConfirmed) return;
  await run(
    () => api.post(`/admin/bookings/${b.booking_ref}/boarding-allowance`, { decision, reason: (res.value || '').trim() || null }),
    'บันทึกไม่สำเร็จ',
  );
}

async function revoke(b) {
  const res = await swal.confirm({
    title: 'ยกเลิกการอนุญาตขึ้นรถ?',
    text: `${b.customer_name || b.booking_ref} จะเช็คอินไม่ได้จนกว่าจะจ่ายครบ`,
    icon: 'warning',
    confirmText: 'ยกเลิกการอนุญาต',
    cancelText: 'ปิด',
  });
  if (res.isConfirmed) await run(() => api.delete(`/admin/bookings/${b.booking_ref}/boarding-allowance`), 'ยกเลิกไม่สำเร็จ');
}

async function sendLink(b) {
  const res = await swal.confirm({
    title: `ส่งลิงก์จ่ายเงินให้ ${b.customer_name || b.booking_ref}?`,
    text: `ยอด ${baht(b.boarding.due)}`,
    confirmText: 'ส่ง',
    input: 'select',
    inputOptions: { email: 'อีเมล', sms: 'SMS', both: 'อีเมลและ SMS' },
    inputValue: 'both',
  });
  if (!res.isConfirmed) return;
  const channels = res.value === 'both' ? ['email', 'sms'] : [res.value];
  await run(() => api.post(`/admin/payments/${b.booking_ref}/send-link`, { channels }), 'ส่งลิงก์ไม่สำเร็จ');
}

async function copyLink(b) {
  try {
    await navigator.clipboard.writeText(b.pay_url);
    toast.success('คัดลอกลิงก์แล้ว');
  } catch {
    toast.error('คัดลอกไม่สำเร็จ');
  }
}

async function voidPayment(p) {
  const res = await swal.confirm({
    title: `ยกเลิกเงิน ${baht(p.amount)} ที่รับจาก ${p.customer_name || p.booking_ref}?`,
    text: 'ยอดนี้จะกลับไปค้างในใบจอง และระบบจะแจ้งคนที่รับเงิน',
    icon: 'warning',
    confirmText: 'ยกเลิกรายการ',
    cancelText: 'ปิด',
    input: 'text',
    inputPlaceholder: 'เหตุผล เช่น บันทึกผิดใบ',
    inputAttributes: { maxlength: 300 },
    inputValidator: (v) => ((v || '').trim().length < 3 ? 'กรุณาใส่เหตุผล' : undefined),
  });
  if (!res.isConfirmed) return;
  await run(() => api.post(`/admin/finance/onsite-payments/${p.id}/void`, { reason: res.value.trim() }), 'ยกเลิกไม่สำเร็จ');
}

onMounted(() => {
  load();
  // สตาฟยืนรอคำตอบอยู่ข้างรถ — คำขอใหม่ต้องขึ้นเองโดยไม่ต้องรีเฟรช
  timer = setInterval(() => { if (!document.hidden && !busy.value) load({ quiet: true }); }, 30000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<style scoped>
.bp-page { display: flex; flex-direction: column; gap: 16px; }
.bp-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.bp-head h2 { margin: 0; font-size: 20px; font-weight: 800; color: #1f2937; }
.bp-head h2 i { color: #2D7A4F; margin-right: 6px; }
.sub { margin: 4px 0 0; font-size: 13px; color: #6b7280; max-width: 760px; }
.totals { display: flex; gap: 14px; flex-wrap: wrap; font-size: 13px; color: #4b5563; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 10px 14px; }
.totals b { color: #111827; font-size: 15px; }
.totals b.alert { color: #dc2626; }

.bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.tabs { display: flex; gap: 8px; flex-wrap: wrap; }
.tab { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 700; cursor: pointer; }
.tab.active { background: #ecfdf5; border-color: #2D7A4F; color: #2D7A4F; }
.days { display: flex; align-items: center; gap: 8px; font-size: 13px; color: #4b5563; }
.input { border: 1px solid #d1d5db; border-radius: 10px; padding: 7px 10px; font-size: 13px; background: #fff; font-family: inherit; }

.empty { padding: 32px 16px; color: #6b7280; font-size: 13px; text-align: center; background: #fff; border-radius: 14px; border: 1px solid #e5e7eb; }
.empty .ghost-btn { margin-left: 8px; }

.group { display: flex; flex-direction: column; gap: 10px; }
.group h3 { margin: 4px 0 0; font-size: 14.5px; font-weight: 800; color: #111827; }
.group h3 .meta { font-weight: 600; margin-left: 6px; }
.card { background: #fff; border: 1px solid #e9edf0; border-radius: 14px; padding: 14px 16px; display: flex; flex-direction: column; gap: 12px; }
.card.waiting { border-color: #dc2626; }
.card.focus { outline: 2px solid #2D7A4F; }
.card.voided .amount, .card.voided .name { text-decoration: line-through; color: #9ca3af; }
.row { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
.main { display: flex; flex-direction: column; gap: 3px; min-width: 0; flex: 1; }
.right { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; flex-shrink: 0; }
.name { font-size: 15px; font-weight: 800; color: #111827; overflow-wrap: anywhere; }
.tel { font-size: 13px; font-weight: 700; color: #2D7A4F; margin-left: 6px; white-space: nowrap; }
.meta { font-size: 12.5px; color: #6b7280; overflow-wrap: anywhere; }
.meta a { color: #2D7A4F; font-weight: 700; }
.meta.warn { color: #b45309; font-weight: 700; }
.meta.ok { color: #2D7A4F; font-weight: 700; }
.amount { font-size: 17px; color: #111827; white-space: nowrap; }
.badge { font-size: 11.5px; font-weight: 800; border-radius: 8px; padding: 3px 8px; white-space: nowrap; }
.badge.red { background: #fef2f2; color: #dc2626; }
.badge.amber { background: #fffbeb; color: #b45309; }
.badge.green { background: #ecfdf5; color: #2D7A4F; }
.badge.blue { background: #eff6ff; color: #2563eb; }

.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.primary-btn, .ghost-btn { border-radius: 10px; padding: 9px 14px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; text-decoration: none; }
.primary-btn { border: 1px solid #2D7A4F; background: #2D7A4F; color: #fff; }
.ghost-btn { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; }
.ghost-btn.danger { color: #dc2626; }
.primary-btn:disabled, .ghost-btn:disabled { opacity: .55; cursor: not-allowed; }

@media (max-width: 640px) {
  .actions > * { flex: 1 1 45%; text-align: center; }
}
</style>
