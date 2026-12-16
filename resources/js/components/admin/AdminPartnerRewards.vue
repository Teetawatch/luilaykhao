<template>
  <div class="pr">
    <div v-if="loading && !data" class="empty-hint">กำลังโหลด...</div>
    <template v-else-if="data">
      <!-- ภาพรวม -->
      <div class="cards">
        <div class="card">
          <span class="label">ค่าคลิกตอนนี้</span>
          <b :class="data.click_active ? 'on' : 'off'">{{ data.click_active ? 'เปิดจ่ายอยู่' : 'ปิดอยู่' }}</b>
          <small v-if="data.settings.pilot_ends_on">ช่วงทดลองถึง {{ formatDate(data.settings.pilot_ends_on) }}</small>
        </div>
        <div class="card">
          <span class="label">งบเดือนนี้ ({{ data.budget.period }})</span>
          <b>฿{{ money(data.budget.spent) }} / ฿{{ money(data.budget.budget) }}</b>
          <div class="meter" role="progressbar" :aria-valuenow="data.budget.percent" aria-valuemin="0" aria-valuemax="100">
            <span :style="{ width: data.budget.percent + '%' }" :class="{ full: data.budget.exhausted }"></span>
          </div>
          <small v-if="data.budget.exhausted" class="warn-text">งบหมดแล้ว — หยุดให้ค่าคลิกใหม่ (ค่าคอมมิชชันการจองยังเดินปกติ)</small>
        </div>
        <div class="card">
          <span class="label">คลิกวันนี้</span>
          <b>{{ data.today.qualified }} คุณภาพ / {{ data.today.unique }} คน</b>
          <small>เปิดทั้งหมด {{ data.today.raw }} ครั้ง · ได้เงิน {{ data.today.rewarded }} · ไม่ผ่าน {{ data.today.rejected }}</small>
        </div>
        <div class="card">
          <span class="label">รอครบช่วงตรวจสอบ</span>
          <b>฿{{ money(data.pending.amount) }}</b>
          <small>{{ data.pending.count }} รายการ · พักไว้ตรวจ {{ data.held.count }} (฿{{ money(data.held.amount) }})</small>
        </div>
      </div>

      <!-- ตั้งค่า -->
      <details class="settings" :open="!data.click_active">
        <summary><i class="fas fa-sliders"></i> ตัวเลขและสวิตช์</summary>
        <p class="hint">
          แก้แล้วมีผลกับรายได้ใหม่เท่านั้น รายการที่ได้ไปแล้วคงอัตราเดิม · แก้ได้เฉพาะแอดมินหรือฝ่ายการเงิน
        </p>
        <label class="check">
          <input v-model="form.click_enabled" type="checkbox" />
          เปิดจ่ายค่าคลิกคุณภาพ
        </label>
        <div class="grid">
          <div class="field"><label>ค่าคลิกละ (บาท)</label><input v-model.number="form.click_reward" class="input" type="number" min="0" step="0.01" /></div>
          <div class="field"><label>อยู่หน้าทริปอย่างน้อย (วินาที)</label><input v-model.number="form.click_min_seconds" class="input" type="number" min="5" max="300" /></div>
          <div class="field"><label>คลิกที่ได้เงิน/คน/วัน</label><input v-model.number="form.click_daily_max_count" class="input" type="number" min="0" /></div>
          <div class="field"><label>ค่าคลิกสูงสุด/คน/วัน (บาท)</label><input v-model.number="form.click_daily_max_amount" class="input" type="number" min="0" step="0.5" /></div>
          <div class="field"><label>งบรวมทั้งระบบ/เดือน (บาท)</label><input v-model.number="form.monthly_budget" class="input" type="number" min="0" step="100" /></div>
          <div class="field"><label>รอตรวจสอบก่อนเข้ายอดรอโอน (วัน)</label><input v-model.number="form.validation_days" class="input" type="number" min="0" max="90" /></div>
          <div class="field"><label>คะแนนเสี่ยงที่ต้องพักไว้ตรวจ (1–100)</label><input v-model.number="form.hold_risk_score" class="input" type="number" min="1" max="100" /></div>
          <div class="field"><label>ผูกการจองกับคลิกล่าสุด (วัน)</label><input v-model.number="form.attribution_days" class="input" type="number" min="1" max="90" /></div>
          <div class="field"><label>สิ้นสุดช่วงทดลอง (เว้นว่าง = ไม่กำหนด)</label><input v-model="form.pilot_ends_on" class="input" type="date" /></div>
          <div class="field"><label>เก็บข้อมูลระบุเครื่องของคลิก (วัน)</label><input v-model.number="form.traffic_retention_days" class="input" type="number" min="30" max="730" /></div>
        </div>
        <div class="grid">
          <label class="check">
            <input v-model="form.favorite_enabled" type="checkbox" />
            จ่ายเมื่อลูกค้าที่มาจากลิงก์กดถูกใจทริป
          </label>
          <div class="field"><label>กดถูกใจ (บาท)</label><input v-model.number="form.favorite_reward" class="input" type="number" min="0" step="0.01" /></div>
          <label class="check">
            <input v-model="form.booking_start_enabled" type="checkbox" />
            จ่ายเมื่อลูกค้าที่มาจากลิงก์เริ่มจอง
          </label>
          <div class="field"><label>เริ่มจอง (บาท)</label><input v-model.number="form.booking_start_reward" class="input" type="number" min="0" step="0.05" /></div>
        </div>
        <button class="primary-btn sm" :disabled="busy" @click="saveSettings"><i class="fas fa-save"></i> บันทึก</button>
      </details>

      <!-- รายการ -->
      <div class="tabs">
        <button v-for="t in filters" :key="t.key" class="tab" :class="{ active: filter === t.key }" @click="setFilter(t.key)">
          {{ t.label }}<span v-if="t.key === 'held' && data.held.count" class="count">{{ data.held.count }}</span>
        </button>
      </div>

      <div v-if="!events.length" class="empty-hint">
        {{ filter === 'held' ? 'ไม่มีรายการที่ต้องตรวจ' : 'ยังไม่มีรายการ' }}
      </div>
      <div v-else class="list">
        <div v-for="e in events" :key="e.id" class="row">
          <div class="row-main">
            <span class="code">{{ e.partner?.code }}</span>
            <b>{{ e.partner?.display_name }}</b>
            <span class="badge">{{ kindLabel[e.kind] || e.kind }}</span>
            <span class="badge" :class="e.status">{{ statusLabel[e.status] || e.status }}</span>
            <span v-if="e.risk_score" class="badge" :class="e.risk_score >= data.settings.hold_risk_score ? 'warn' : ''">เสี่ยง {{ e.risk_score }}</span>
            <b class="amount">฿{{ money(e.amount) }}</b>
          </div>
          <div class="row-sub">
            {{ e.trip?.title || '—' }}<template v-if="e.link_label"> · ลิงก์ "{{ e.link_label }}"</template>
            · {{ formatDateTime(e.created_at) }}
            <template v-if="e.status === 'pending'"> · เข้ายอดรอโอน {{ formatDate(e.validate_after) }}</template>
          </div>
          <ul v-if="e.risk_reasons?.length" class="reasons">
            <li v-for="r in e.risk_reasons" :key="r.code">{{ r.label }}</li>
          </ul>
          <p v-if="e.reject_reason" class="row-sub warn-text">ไม่อนุมัติ: {{ e.reject_reason }}</p>
          <div v-if="['held', 'pending'].includes(e.status)" class="actions">
            <button v-if="e.status === 'held'" class="ghost-btn sm" :disabled="busy" @click="clear(e)"><i class="fas fa-check"></i> ปล่อย</button>
            <button class="ghost-btn sm danger" :disabled="busy" @click="reject(e)"><i class="fas fa-ban"></i> ไม่อนุมัติ</button>
          </div>
        </div>
        <button v-if="hasMore" class="ghost-btn sm" :disabled="loading" @click="loadEvents(page + 1)">ดูเพิ่ม</button>
      </div>
    </template>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';

// Creator Partner: ค่าคลิกคุณภาพ (หลังบ้าน) — ดู App\Http\Controllers\Api\V1\AdminPartnerRewardController
// เซิร์ฟเวอร์คำนวณ/ตัดสินทั้งหมด หน้านี้แค่แสดงและสั่งงาน

const emit = defineEmits(['held']);
const toast = useToast();
const swal = useSwal();

const data = ref(null);
const form = ref({});
const events = ref([]);
const page = ref(1);
const hasMore = ref(false);
const loading = ref(false);
const busy = ref(false);
const filter = ref('held');

const filters = [
  { key: 'held', label: 'พักไว้ตรวจ' },
  { key: 'pending', label: 'รอครบกำหนด' },
  { key: 'approved', label: 'เข้ายอดรอโอนแล้ว' },
  { key: 'rejected', label: 'ไม่อนุมัติ' },
];
const kindLabel = { click: 'คลิกคุณภาพ', favorite: 'กดถูกใจ', booking_start: 'เริ่มจอง' };
const statusLabel = { pending: 'รอครบกำหนด', held: 'พักไว้ตรวจ', approved: 'เข้ายอดรอโอน', rejected: 'ไม่อนุมัติ' };

const money = (n) => Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

function formatDate(d) {
  if (!d) return '';
  const date = new Date(String(d).length === 10 ? `${d}T00:00:00` : d);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
}

function formatDateTime(d) {
  if (!d) return '';
  const date = new Date(d);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

async function loadOverview() {
  loading.value = true;
  try {
    const res = await api.get('/admin/partner-rewards');
    data.value = res.data.data;
    form.value = { ...res.data.data.settings, pilot_ends_on: res.data.data.settings.pilot_ends_on || '' };
    emit('held', res.data.data.held?.count || 0);
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

async function loadEvents(p = 1) {
  loading.value = true;
  try {
    const res = await api.get('/admin/partner-rewards/events', { params: { status: filter.value, page: p } });
    events.value = p === 1 ? res.data.data : [...events.value, ...res.data.data];
    page.value = p;
    const meta = res.data.meta || res.data.pagination || {};
    hasMore.value = (meta.current_page || p) < (meta.last_page || 1);
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

function setFilter(key) {
  filter.value = key;
  loadEvents(1);
}

async function saveSettings() {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await api.put('/admin/partner-rewards/settings', { ...form.value, pilot_ends_on: form.value.pilot_ends_on || null });
    toast.success(res.data.message || 'บันทึกแล้ว');
    await loadOverview();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function clear(e) {
  if (busy.value) return;
  busy.value = true;
  try {
    await api.post(`/admin/partner-rewards/events/${e.id}/clear`);
    toast.success('ปล่อยรายการแล้ว');
    await Promise.all([loadOverview(), loadEvents(1)]);
  } catch (err) {
    toast.error(err.response?.data?.message || 'ทำรายการไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function reject(e) {
  // useSwal() มีแค่ confirm/alert/... (ไม่มี fire) — เดิมเรียก fire ทำให้ปุ่มนี้กดไม่ได้
  const res = await swal.confirm({
    title: 'ไม่อนุมัติรายการนี้?',
    text: 'งบจะถูกคืน (รวมงบแคมเปญ) — เหตุผลเก็บไว้ในบันทึกหลังบ้าน',
    input: 'text',
    inputPlaceholder: 'เหตุผล เช่น คลิกจากเครื่องเดียวกันซ้ำ ๆ',
    confirmText: 'ไม่อนุมัติ',
    inputValidator: (v) => (!v?.trim() ? 'กรอกเหตุผลก่อน' : undefined),
  });
  if (!res.isConfirmed) return;

  busy.value = true;
  try {
    await api.post(`/admin/partner-rewards/events/${e.id}/reject`, { reason: res.value });
    toast.success('ไม่อนุมัติแล้ว คืนงบเรียบร้อย');
    await Promise.all([loadOverview(), loadEvents(1)]);
  } catch (err) {
    toast.error(err.response?.data?.message || 'ทำรายการไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

onMounted(() => {
  loadOverview();
  loadEvents(1);
});
</script>

<style scoped>
.pr { display: flex; flex-direction: column; gap: 14px; }
.cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; display: flex; flex-direction: column; gap: 4px; }
.card .label { font-size: 12px; color: #6b7280; font-weight: 700; }
.card b { font-size: 16px; color: #1f2937; }
.card b.on { color: #2D7A4F; }
.card b.off { color: #9ca3af; }
.card small { font-size: 12px; color: #6b7280; }
.meter { height: 6px; border-radius: 999px; background: #f3f4f6; overflow: hidden; }
.meter span { display: block; height: 100%; background: #2D7A4F; }
.meter span.full { background: #dc2626; }
.settings { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; }
.settings summary { cursor: pointer; font-weight: 800; color: #1f2937; }
.settings summary i { color: #2D7A4F; margin-right: 6px; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; margin: 10px 0; align-items: end; }
.field { display: flex; flex-direction: column; gap: 4px; }
.field label { font-size: 12px; color: #4b5563; font-weight: 700; }
.input { border: 1px solid #d1d5db; border-radius: 10px; padding: 8px 10px; font-size: 14px; font-family: inherit; }
.check { display: flex; align-items: center; gap: 8px; font-size: 13px; color: #374151; font-weight: 600; margin-top: 8px; }
.hint { font-size: 12px; color: #6b7280; margin: 8px 0 0; }
.tabs { display: flex; gap: 8px; flex-wrap: wrap; }
.tab { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 999px; padding: 6px 12px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; }
.tab.active { background: #ecfdf5; border-color: #2D7A4F; color: #2D7A4F; }
.count { margin-left: 4px; background: #dc2626; color: #fff; border-radius: 999px; padding: 0 6px; font-size: 11px; }
.list { display: flex; flex-direction: column; gap: 8px; }
.row { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 10px 14px; display: flex; flex-direction: column; gap: 4px; }
.row-main { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.row-main .amount { margin-left: auto; color: #1f2937; }
.row-sub { font-size: 12px; color: #6b7280; margin: 0; }
.code { font-family: ui-monospace, monospace; font-size: 12px; background: #f3f4f6; border-radius: 6px; padding: 2px 6px; }
.badge { font-size: 11px; font-weight: 700; border-radius: 999px; padding: 2px 8px; background: #f3f4f6; color: #4b5563; }
.badge.held, .badge.warn { background: #fef3c7; color: #92400e; }
.badge.approved { background: #ecfdf5; color: #2D7A4F; }
.badge.rejected { background: #fee2e2; color: #991b1b; }
.reasons { margin: 2px 0 0; padding-left: 18px; font-size: 12px; color: #92400e; }
.actions { display: flex; gap: 8px; margin-top: 4px; }
.warn-text { color: #b45309; }
.empty-hint { padding: 24px; text-align: center; color: #6b7280; font-size: 13px; background: #fff; border: 1px dashed #e5e7eb; border-radius: 14px; }
.ghost-btn { border: 1px solid #d1d5db; background: #fff; color: #374151; border-radius: 10px; padding: 6px 12px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; }
.ghost-btn.danger { color: #b91c1c; border-color: #fecaca; }
.primary-btn { border: 0; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 800; cursor: pointer; font-family: inherit; }
.primary-btn:disabled, .ghost-btn:disabled { opacity: .5; cursor: default; }
@media (max-width: 480px) {
  .row-main .amount { margin-left: 0; }
}
</style>
