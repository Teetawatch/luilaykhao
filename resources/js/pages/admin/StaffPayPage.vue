<template>
  <div class="sp-page">
    <div class="sp-head">
      <div>
        <h2><i class="fas fa-hand-holding-dollar"></i> ค่าตอบแทนสตาฟ</h2>
        <p class="sub">
          ทริปจบแล้วระบบสร้างรายได้ให้ทุกคนในทีม → ตรวจยอดแล้วอนุมัติ → ถึงกำหนดก็โอนเองแล้วบันทึกที่นี่ (แนบสลิปได้)
          · ตอนนี้จ่าย<b>{{ data.payout_mode === 'semi_monthly' ? 'รวมเดือนละ 2 ครั้ง (15 / สิ้นเดือน)' : 'ทีละทริปหลังทริปจบ' }}</b>
          <template v-if="Number(data.withholding_percent) > 0">· หัก ณ ที่จ่าย {{ data.withholding_percent }}% เมื่อโอนครั้งละ {{ money(data.withholding_min) }} บาทขึ้นไป</template>
          <template v-else>· ไม่หัก ณ ที่จ่าย (โอนเต็มจำนวน)</template>
          <router-link to="/admin/settings" class="link">เปลี่ยนที่หน้าตั้งค่า</router-link>
        </p>
      </div>
    </div>

    <div class="views">
      <button class="view" :class="{ active: view === 'awaiting' }" @click="view = 'awaiting'">
        <i class="fas fa-list-check"></i> รออนุมัติ
        <span v-if="awaitingCount" class="count alert">{{ awaitingCount }}</span>
      </button>
      <button class="view" :class="{ active: view === 'approved' }" @click="view = 'approved'">
        <i class="fas fa-money-bill-transfer"></i> รอโอน
        <span v-if="dueCount" class="count alert">{{ dueCount }}</span>
      </button>
      <button class="view" :class="{ active: view === 'paid' }" @click="view = 'paid'"><i class="fas fa-receipt"></i> โอนแล้ว</button>
      <button class="view" :class="{ active: view === 'void' }" @click="view = 'void'"><i class="fas fa-ban"></i> ถูกตัด</button>
    </div>

    <p v-if="!canFinance" class="notice"><i class="fas fa-lock"></i> ดูได้อย่างเดียว — การอนุมัติ แก้ยอด และบันทึกการโอน ต้องมีสิทธิ์การเงิน</p>

    <div v-if="loading" class="empty-hint">กำลังโหลด...</div>

    <!-- ── รออนุมัติ: แยกตามรอบ ── -->
    <template v-else-if="view === 'awaiting'">
      <div v-if="!data.awaiting.length" class="empty-hint">ไม่มีรายการรออนุมัติ — ทริปจบแล้วรายการของทีมจะมาเองทุกเช้า</div>
      <div v-for="g in data.awaiting" :key="g.schedule?.id" class="card">
        <div class="card-head">
          <div>
            <b>{{ g.schedule?.trip_title }}</b>
            <span>{{ g.schedule?.date_label }} · {{ g.rows.length }} คน · รวม {{ money(g.total) }} บาท</span>
          </div>
          <button v-if="canFinance" class="primary-btn sm" :disabled="busy" @click="approve(g.rows)">
            <i class="fas fa-check"></i> อนุมัติทั้งรอบ
          </button>
        </div>
        <div v-for="e in g.rows" :key="e.id" class="earning" :class="{ zero: e.amount <= 0 }">
          <div class="who">
            <b>{{ e.user?.name }}<template v-if="e.user?.nickname"> ({{ e.user.nickname }})</template></b>
            <span>
              <span class="badge" :class="e.source">{{ e.source === 'board' ? 'กระดานงาน' : 'ใส่ชื่อเอง' }}</span>
              {{ basisLabel(e) }}
            </span>
            <span v-if="e.adjustment" class="adj">{{ e.adjustment > 0 ? '+' : '' }}{{ money(e.adjustment) }} · {{ e.adjustment_note }}</span>
            <span v-if="e.amount <= 0" class="warn">ยังไม่มียอด — ไม่มีค่าแรงต่อวันในโปรไฟล์ ใส่ยอดก่อนอนุมัติ</span>
          </div>
          <div class="amount">{{ money(e.amount) }}<small>บาท</small></div>
          <div v-if="canFinance" class="row-actions">
            <button class="ghost-btn sm" :disabled="busy" @click="openEdit(e)"><i class="fas fa-pen"></i> แก้ยอด</button>
            <button class="ghost-btn sm danger" :disabled="busy" @click="voidEarning(e)"><i class="fas fa-ban"></i> ตัด</button>
            <button class="ghost-btn sm" :disabled="busy || e.amount <= 0" @click="approve([e])"><i class="fas fa-check"></i> อนุมัติ</button>
          </div>
        </div>
      </div>
    </template>

    <!-- ── รอโอน: ต่อคน ── -->
    <template v-else-if="view === 'approved'">
      <div v-if="!data.approved.length" class="empty-hint">ไม่มียอดที่อนุมัติแล้วรอโอน</div>
      <div v-else class="list">
        <button v-for="p in data.approved" :key="p.user.id" class="row" @click="openPayee(p.user.id)">
          <div class="row-main">
            <span class="name">{{ p.user.name }}<template v-if="p.user.nickname"> ({{ p.user.nickname }})</template></span>
            <span v-if="p.due_count" class="badge alert">ถึงกำหนด {{ p.due_count }} รายการ</span>
            <span v-else-if="p.next_due" class="badge">กำหนด {{ formatDate(p.next_due) }}</span>
            <span v-if="!p.has_account" class="badge pending">ยังไม่กรอกบัญชีรับเงิน</span>
          </div>
          <div class="row-sub">{{ p.count }} งาน</div>
          <div class="row-amount"><b>{{ money(p.gross) }}</b><span>บาท (ก่อนหัก)</span></div>
        </button>
      </div>
    </template>

    <!-- ── โอนแล้ว ── -->
    <template v-else-if="view === 'paid'">
      <div v-if="!data.payouts.length" class="empty-hint">ยังไม่มีการโอน</div>
      <div v-else class="list">
        <div v-for="p in data.payouts" :key="p.id" class="row static">
          <div class="row-main">
            <span class="name">{{ p.user?.name }}</span>
            <span class="badge filled">{{ p.earning_count }} งาน</span>
            <span v-if="p.certificate_no" class="badge">50 ทวิ {{ p.certificate_no }}</span>
          </div>
          <div class="row-sub">
            โอน {{ formatDateTime(p.paid_at) }}<template v-if="p.reference"> · อ้างอิง {{ p.reference }}</template>
            · ก่อนหัก {{ money(p.gross_amount) }}<template v-if="p.withholding_amount"> · หัก {{ money(p.withholding_amount) }}</template>
          </div>
          <div class="row-amount">
            <b>{{ money(p.net_amount) }}</b><span>บาท (สุทธิ)</span>
            <a v-if="p.certificate_url" :href="p.certificate_url" target="_blank" rel="noopener" class="link">เปิด 50 ทวิ</a>
          </div>
        </div>
      </div>
    </template>

    <!-- ── ถูกตัด (60 วัน) ── -->
    <template v-else>
      <div v-if="!data.voided.length" class="empty-hint">ไม่มีรายการที่ถูกตัดใน 60 วัน</div>
      <div v-else class="list">
        <div v-for="e in data.voided" :key="e.id" class="row static">
          <div class="row-main">
            <span class="name">{{ e.user?.name }}</span>
            <span class="badge declined">{{ e.void_reason }}</span>
          </div>
          <div class="row-sub">{{ e.schedule?.trip_title }} · {{ e.schedule?.date_label }} · {{ basisLabel(e) }}</div>
          <div class="row-amount">
            <b>{{ money(e.amount) }}</b><span>บาท</span>
            <button v-if="canFinance" class="ghost-btn sm" :disabled="busy" @click="restore(e)">คืนรายการ</button>
          </div>
        </div>
      </div>
    </template>

    <!-- ── แก้ยอด ── -->
    <div v-if="editing" class="overlay" @click.self="editing = null">
      <div class="drawer small">
        <div class="drawer-head">
          <div>
            <h3>แก้ยอด · {{ editing.user?.name }}</h3>
            <span class="hint">{{ editing.schedule?.trip_title }} · {{ editing.schedule?.date_label }}</span>
          </div>
          <button class="ghost-btn sm" @click="editing = null"><i class="fas fa-times"></i></button>
        </div>
        <div class="field">
          <label>ยอดตั้งต้น (บาท)</label>
          <input v-model.number="edit.base_amount" type="number" min="0" step="1" class="input" :disabled="editing.source === 'board'" />
          <span v-if="editing.source === 'board'" class="hint">งานจากกระดานใช้ยอดที่ตกลงตอนได้งาน — ปรับเพิ่ม/ลดในช่องถัดไปแทน</span>
        </div>
        <div class="field">
          <label>ปรับเพิ่ม (+) / ลด (−) (บาท)</label>
          <input v-model.number="edit.adjustment" type="number" step="1" class="input" />
        </div>
        <div class="field">
          <label>เหตุผล (สตาฟเห็นข้อความนี้)</label>
          <input v-model="edit.adjustment_note" class="input" maxlength="200" placeholder="เช่น ค่าล่วงเวลา / คืนเงินสำรองจ่ายค่าน้ำมัน" />
        </div>
        <div class="total-line">ยอดรวม <b>{{ money((Number(edit.base_amount) || 0) + (Number(edit.adjustment) || 0)) }}</b> บาท</div>
        <div class="actions">
          <button class="primary-btn" :disabled="busy" @click="saveEdit"><i class="fas fa-save"></i> บันทึก</button>
        </div>
      </div>
    </div>

    <!-- ── โอนให้หนึ่งคน ── -->
    <div v-if="payee" class="overlay" @click.self="payee = null">
      <div class="drawer">
        <div class="drawer-head">
          <div>
            <h3>โอนค่าตอบแทน · {{ payee.user.name }}<template v-if="payee.user.nickname"> ({{ payee.user.nickname }})</template></h3>
            <span class="hint"><a v-if="payee.user.phone" :href="`tel:${payee.user.phone}`">{{ payee.user.phone }}</a></span>
          </div>
          <button class="ghost-btn sm" @click="payee = null"><i class="fas fa-times"></i></button>
        </div>

        <section>
          <h4>บัญชีรับเงิน</h4>
          <div v-if="payee.account" class="kv">
            <div><span>ธนาคาร</span><b>{{ payee.account.bank || '-' }}</b></div>
            <div><span>เลขบัญชี</span><b class="mono">{{ payee.account.number || '-' }}</b></div>
            <div><span>ชื่อบัญชี</span><b>{{ payee.account.name || '-' }}</b></div>
            <div><span>พร้อมเพย์</span><b class="mono">{{ payee.account.promptpay || '-' }}</b></div>
          </div>
          <p v-else class="warn-box">สตาฟคนนี้ยังไม่กรอกบัญชีรับเงิน — ให้กรอกในแอป/เว็บ หน้า "รายได้ของฉัน" ก่อนโอน</p>
          <p v-if="!payee.has_tax_id && Number(data.withholding_percent) > 0" class="hint">ยังไม่มีเลขบัตรประชาชนในโปรไฟล์ — หนังสือ 50 ทวิ จะเว้นช่องเลขผู้เสียภาษีไว้</p>
        </section>

        <section>
          <h4>รายการที่อนุมัติแล้ว <small>เลือกเฉพาะที่จะโอนครั้งนี้</small></h4>
          <label v-for="e in payee.earnings" :key="e.id" class="pick-row">
            <input v-model="picked" type="checkbox" :value="e.id" />
            <div>
              <b>{{ e.schedule?.trip_title }}</b>
              <span>{{ e.schedule?.date_label }} · {{ basisLabel(e) }}<template v-if="e.adjustment"> · ปรับ {{ money(e.adjustment) }} ({{ e.adjustment_note }})</template></span>
              <span v-if="e.due_on" :class="{ due: isDue(e.due_on) }">กำหนดจ่าย {{ formatDate(e.due_on) }}</span>
            </div>
            <b class="amt">{{ money(e.amount) }}</b>
          </label>
          <div class="calc">
            <div><span>รวมก่อนหัก</span><b>{{ money(preview.gross) }}</b></div>
            <div v-if="preview.withholding > 0"><span>หัก ณ ที่จ่าย {{ preview.percent }}%</span><b>{{ money(preview.withholding) }}</b></div>
            <div class="net"><span>ยอดที่ต้องโอน</span><b>{{ money(preview.net) }} บาท</b></div>
          </div>
        </section>

        <section>
          <h4>บันทึกการโอน</h4>
          <div class="field">
            <label>เลขอ้างอิงการโอน</label>
            <input v-model="pay.reference" class="input" maxlength="100" />
          </div>
          <div class="field">
            <label>สลิป</label>
            <input type="file" accept="image/*" @change="pay.slip = $event.target.files?.[0] || null" />
          </div>
          <div class="field">
            <label>หมายเหตุ</label>
            <input v-model="pay.note" class="input" maxlength="300" />
          </div>
          <div class="actions">
            <button class="primary-btn" :disabled="busy || !canFinance || !picked.length || preview.gross <= 0" @click="submitPayout">
              <i class="fas fa-money-bill-transfer"></i> บันทึกว่าโอน {{ money(preview.net) }} บาทแล้ว
            </button>
          </div>
        </section>

        <section v-if="payee.payouts?.length">
          <h4>โอนก่อนหน้านี้</h4>
          <div v-for="p in payee.payouts" :key="p.id" class="hint">
            {{ formatDateTime(p.paid_at) }} · สุทธิ {{ money(p.net_amount) }} บาท ({{ p.earning_count }} งาน)
            <a v-if="p.certificate_url" :href="p.certificate_url" target="_blank" rel="noopener" class="link">50 ทวิ {{ p.certificate_no }}</a>
          </div>
        </section>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';
import { useAuthStore } from '../../stores/auth';

const toast = useToast();
const swal = useSwal();
const auth = useAuthStore();

const view = ref('awaiting');
const loading = ref(true);
const busy = ref(false);
const data = ref({ awaiting: [], approved: [], payouts: [], voided: [], withholding_percent: 3, withholding_min: 1000, payout_mode: 'per_trip' });

const canFinance = computed(() => {
  const roles = auth.user?.roles || [];
  return roles.includes('admin') || roles.includes('finance');
});
const awaitingCount = computed(() => data.value.awaiting.reduce((n, g) => n + g.rows.length, 0));
const dueCount = computed(() => data.value.approved.filter((p) => p.due_count).length);

const money = (n) => Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
const todayStr = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Bangkok' });
const isDue = (d) => d && d <= todayStr();

function formatDate(d) {
  if (!d) return '-';
  return new Date(`${d}T00:00:00+07:00`).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit', timeZone: 'Asia/Bangkok' });
}
function formatDateTime(iso) {
  if (!iso) return '-';
  return new Date(iso).toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok' });
}
function basisLabel(e) {
  if (e.source === 'board') return `ยอดตามกระดานงาน${e.days ? ` · ${e.days} วัน` : ''}`;
  if (e.rate) return `${money(e.rate)} บาท × ${e.days} วัน`;
  return `${e.days} วัน · ไม่มีค่าแรงต่อวัน`;
}

async function load() {
  try {
    const res = await api.get('/admin/staff-pay');
    data.value = res.data.data;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดข้อมูลไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

async function run(request, after) {
  if (busy.value) return false;
  busy.value = true;
  try {
    const res = await request();
    toast.success(res.data?.message || 'บันทึกแล้ว');
    after?.(res);
    await load();
    return true;
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
    return false;
  } finally {
    busy.value = false;
  }
}

async function approve(rows) {
  const ready = rows.filter((e) => e.amount > 0);
  if (!ready.length) {
    toast.error('ยังไม่มียอด — ใส่ยอดก่อนอนุมัติ');
    return;
  }
  const total = ready.reduce((n, e) => n + e.amount, 0);
  const res = await swal.confirm({
    title: `อนุมัติ ${ready.length} รายการ?`,
    text: `รวม ${money(total)} บาท${ready.length < rows.length ? ` (ข้าม ${rows.length - ready.length} รายการที่ยังไม่มียอด)` : ''} — สตาฟเห็นว่าอนุมัติแล้วและวันกำหนดจ่าย`,
    confirmText: 'อนุมัติ',
  });
  if (!res.isConfirmed) return;
  await run(() => api.post('/admin/staff-earnings/approve', { ids: ready.map((e) => e.id) }));
}

const editing = ref(null);
const edit = reactive({ base_amount: 0, adjustment: 0, adjustment_note: '' });
function openEdit(e) {
  editing.value = e;
  edit.base_amount = e.base_amount;
  edit.adjustment = e.adjustment;
  edit.adjustment_note = e.adjustment_note || '';
}
async function saveEdit() {
  const e = editing.value;
  const body = { adjustment: Number(edit.adjustment) || 0, adjustment_note: edit.adjustment_note || null };
  if (e.source !== 'board') body.base_amount = Number(edit.base_amount) || 0;
  await run(() => api.put(`/admin/staff-earnings/${e.id}`, body), () => { editing.value = null; });
}

async function voidEarning(e) {
  const res = await swal.confirm({
    title: `ตัดรายได้ของ ${e.user?.name}?`,
    text: 'รอบนี้จะไม่จ่าย — คืนรายการได้ที่แท็บ "ถูกตัด"',
    confirmText: 'ตัดรายการ',
    icon: 'warning',
    input: 'text',
    inputPlaceholder: 'เหตุผล (สตาฟเห็นข้อความนี้)',
  });
  if (!res.isConfirmed) return;
  if (!String(res.value || '').trim()) {
    toast.error('กรุณาระบุเหตุผล');
    return;
  }
  await run(() => api.post(`/admin/staff-earnings/${e.id}/void`, { reason: res.value }));
}

async function restore(e) {
  await run(() => api.post(`/admin/staff-earnings/${e.id}/restore`));
}

const payee = ref(null);
const picked = ref([]);
const pay = reactive({ reference: '', note: '', slip: null });
async function openPayee(id) {
  if (!canFinance.value) {
    toast.error('ต้องมีสิทธิ์การเงินถึงจะเปิดบัญชีรับเงินและบันทึกการโอนได้');
    return;
  }
  try {
    const res = await api.get(`/admin/staff-pay/payees/${id}`);
    payee.value = res.data.data;
    picked.value = payee.value.earnings.map((e) => e.id);
    pay.reference = '';
    pay.note = '';
    pay.slip = null;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดข้อมูลไม่สำเร็จ');
  }
}

const preview = computed(() => {
  const rows = (payee.value?.earnings || []).filter((e) => picked.value.includes(e.id));
  const gross = Math.round(rows.reduce((n, e) => n + Number(e.amount), 0) * 100) / 100;
  const percent = gross >= data.value.withholding_min ? Number(data.value.withholding_percent) || 0 : 0;
  const withholding = Math.round(gross * percent) / 100;
  return { gross, percent, withholding, net: Math.round((gross - withholding) * 100) / 100 };
});

async function submitPayout() {
  const res = await swal.confirm({
    title: `บันทึกว่าโอน ${money(preview.value.net)} บาทแล้ว?`,
    text: `${payee.value.user.name} · ${picked.value.length} งาน — สตาฟได้แจ้งเตือน${preview.value.withholding ? ' และดาวน์โหลด 50 ทวิ ได้' : ''}`,
    confirmText: 'บันทึกการโอน',
  });
  if (!res.isConfirmed) return;
  const form = new FormData();
  picked.value.forEach((id) => form.append('earning_ids[]', id));
  if (pay.reference) form.append('reference', pay.reference);
  if (pay.note) form.append('note', pay.note);
  if (pay.slip) form.append('slip', pay.slip);
  await run(() => api.post(`/admin/staff-pay/payees/${payee.value.user.id}/payouts`, form), () => {
    payee.value = null;
    view.value = 'paid';
  });
}

onMounted(load);
</script>

<style scoped>
.sp-page { display: flex; flex-direction: column; gap: 16px; }
.sp-head h2 { margin: 0; font-size: 20px; font-weight: 800; color: #1f2937; }
.sp-head h2 i { color: #2D7A4F; margin-right: 6px; }
.sub { margin: 4px 0 0; font-size: 13px; color: #6b7280; max-width: 760px; line-height: 1.6; }
.link { color: #2563eb; font-size: 12.5px; text-decoration: underline; margin-left: 4px; }
.notice { margin: 0; padding: 10px 12px; border-radius: 10px; background: #f9fafb; border: 1px solid #e5e7eb; font-size: 13px; color: #4b5563; }

.views { display: flex; gap: 4px; border-bottom: 1px solid #e5e7eb; flex-wrap: wrap; }
.view { border: none; background: none; padding: 10px 14px; font-family: inherit; font-size: 14px; font-weight: 700; color: #6b7280; cursor: pointer; border-bottom: 2px solid transparent; display: inline-flex; gap: 6px; align-items: center; }
.view.active { color: #2D7A4F; border-bottom-color: #2D7A4F; }
.count { background: #f3f4f6; border-radius: 999px; padding: 0 7px; font-size: 12px; }
.count.alert { background: #fee2e2; color: #b91c1c; }

.empty-hint { padding: 32px 16px; color: #9ca3af; font-size: 13px; text-align: center; background: #fff; border-radius: 14px; border: 1px solid #e5e7eb; }
.hint { margin: 0; font-size: 12.5px; color: #6b7280; }

.primary-btn { border: none; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 10px 16px; font-size: 14px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font-family: inherit; }
.primary-btn:disabled { background: #cbd5e1; cursor: not-allowed; }
.ghost-btn { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 10px; padding: 10px 14px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; font-family: inherit; }
.ghost-btn.danger:hover { color: #dc2626; border-color: #fecaca; background: #fef2f2; }
.primary-btn.sm, .ghost-btn.sm { padding: 7px 12px; font-size: 13px; }

.card { background: #fff; border: 1px solid #e9edf0; border-radius: 14px; overflow: hidden; }
.card-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 14px; background: #f9fafb; border-bottom: 1px solid #eef0f2; flex-wrap: wrap; }
.card-head > div { display: flex; flex-direction: column; gap: 2px; }
.card-head b { font-size: 15px; color: #111827; }
.card-head span { font-size: 12.5px; color: #6b7280; }
.earning { display: grid; grid-template-columns: 1fr auto; gap: 6px 16px; padding: 12px 14px; border-top: 1px solid #f1f3f5; }
.earning:first-of-type { border-top: none; }
.earning.zero { background: #fffbeb; }
.who { display: flex; flex-direction: column; gap: 3px; font-size: 12.5px; color: #6b7280; min-width: 0; }
.who b { font-size: 14px; color: #111827; }
.adj { color: #1d4ed8; }
.warn { color: #b45309; font-weight: 700; }
.amount { font-size: 17px; font-weight: 800; color: #111827; text-align: right; }
.amount small { font-size: 12px; font-weight: 600; color: #6b7280; margin-left: 4px; }
.row-actions { grid-column: 1 / -1; display: flex; gap: 6px; flex-wrap: wrap; }

.list { display: flex; flex-direction: column; gap: 8px; }
.row { text-align: left; font-family: inherit; background: #fff; border: 1px solid #e9edf0; border-radius: 12px; padding: 12px 14px; cursor: pointer; display: grid; grid-template-columns: 1fr auto; gap: 3px 16px; }
.row.static { cursor: default; }
.row:not(.static):hover { border-color: #2D7A4F; }
.row-main { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.name { font-weight: 800; color: #111827; }
.row-sub { grid-column: 1; font-size: 12.5px; color: #6b7280; }
.row-amount { grid-column: 2; grid-row: 1 / span 2; display: flex; flex-direction: column; align-items: flex-end; gap: 2px; font-size: 12px; color: #6b7280; }
.row-amount b { font-size: 16px; color: #111827; }

.badge { font-size: 11.5px; font-weight: 800; border-radius: 999px; padding: 2px 9px; background: #f3f4f6; color: #4b5563; white-space: nowrap; }
.badge.board { background: #eff6ff; color: #1d4ed8; }
.badge.pending { background: #fff7ed; color: #c2410c; }
.badge.filled { background: #ecfdf5; color: #2D7A4F; }
.badge.declined, .badge.alert { background: #fef2f2; color: #b91c1c; }

.overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.35); z-index: 60; display: flex; justify-content: flex-end; }
.drawer { width: min(620px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 20px; display: flex; flex-direction: column; gap: 18px; box-sizing: border-box; }
.drawer.small { width: min(440px, 100%); }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
.drawer-head h3 { margin: 0 0 4px; font-size: 18px; font-weight: 800; }
section { display: flex; flex-direction: column; gap: 10px; }
section h4 { margin: 0; font-size: 14px; font-weight: 800; color: #374151; }
section h4 small { font-weight: 600; color: #9ca3af; }
.kv { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.kv div { display: flex; flex-direction: column; gap: 2px; font-size: 13px; min-width: 0; overflow-wrap: anywhere; }
.kv span { color: #6b7280; font-size: 12px; font-weight: 700; }
.mono { font-variant-numeric: tabular-nums; letter-spacing: 0.02em; }
.warn-box { margin: 0; padding: 10px 12px; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 13px; }
.field { display: flex; flex-direction: column; gap: 4px; }
.field label { font-size: 12px; font-weight: 700; color: #6b7280; }
.input { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 9px 12px; font-size: 14px; outline: none; font-family: inherit; background: #fff; box-sizing: border-box; }
.input:focus { border-color: #2D7A4F; }
.input:disabled { background: #f3f4f6; color: #6b7280; }
.total-line { font-size: 14px; color: #374151; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }

.pick-row { display: grid; grid-template-columns: auto 1fr auto; gap: 10px; align-items: flex-start; border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 12px; cursor: pointer; }
.pick-row input { margin-top: 3px; }
.pick-row div { display: flex; flex-direction: column; gap: 2px; font-size: 12.5px; color: #6b7280; min-width: 0; }
.pick-row div b { color: #111827; font-size: 13.5px; }
.pick-row .due { color: #b91c1c; font-weight: 700; }
.pick-row .amt { font-size: 15px; color: #111827; }
.calc { display: flex; flex-direction: column; gap: 4px; padding: 10px 12px; border-radius: 10px; background: #f9fafb; font-size: 13px; }
.calc div { display: flex; justify-content: space-between; color: #4b5563; }
.calc .net { border-top: 1px dashed #d1d5db; padding-top: 6px; margin-top: 2px; font-size: 15px; color: #111827; }

@media (max-width: 640px) {
  .kv { grid-template-columns: 1fr; }
  .row { grid-template-columns: 1fr; }
  .row-amount { grid-column: 1; grid-row: auto; align-items: flex-start; }
}
</style>
