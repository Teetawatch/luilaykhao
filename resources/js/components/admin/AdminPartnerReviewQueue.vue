<template>
  <div class="rq">
    <div v-if="loading && !data" class="empty-hint">กำลังโหลด...</div>
    <template v-else-if="data">
      <div class="cards">
        <div class="card">
          <span class="label">ค่าคลิกที่ระบบพักไว้</span>
          <b>{{ data.counts.held }} รายการ</b>
          <small>รวม ฿{{ money(data.counts.held_amount) }} · {{ data.held.length }} คน</small>
        </div>
        <div class="card">
          <span class="label">ใบจองที่สงสัยว่าจองเอง</span>
          <b>{{ data.counts.flagged }} ใบ</b>
          <small>ยังไม่ถูกโอน — ตรวจก่อนรอบโอน</small>
        </div>
        <div class="card">
          <span class="label">คำขอถอนเงิน</span>
          <b>{{ data.counts.withdrawals }} คำขอ</b>
          <small>โอนแล้วบันทึกที่หน้าพาร์ทเนอร์</small>
        </div>
      </div>

      <p v-if="!data.counts.total" class="empty-hint">
        <i class="fas fa-circle-check"></i> ไม่มีอะไรค้างตรวจ
      </p>

      <!-- ค่าคลิกที่พักไว้ (จัดกลุ่มตามคน) -->
      <section v-if="data.held.length" class="section">
        <h3><i class="fas fa-hand"></i> ค่าคลิกที่พักไว้ตรวจ</h3>
        <p class="hint">
          ระบบพักไว้เพราะคะแนนเสี่ยงสูง (ไม่ได้ระงับบัญชี) — ดูเหตุผลแล้วปล่อยหรือไม่อนุมัติทีเดียวทั้งคน
          <template v-if="!canDecide"> · ตัดสินได้เฉพาะแอดมินหรือฝ่ายการเงิน</template>
        </p>
        <div v-for="g in data.held" :key="g.partner?.id" class="row">
          <div class="row-main">
            <span class="code">{{ g.partner?.code }}</span>
            <button class="link-btn" @click="$emit('open-partner', g.partner)">{{ g.partner?.display_name || g.partner?.code }}</button>
            <span class="badge">{{ g.partner?.kind === 'creator' ? 'ครีเอเตอร์' : 'พาร์ทเนอร์' }}</span>
            <span class="badge warn">เสี่ยงสูงสุด {{ g.max_risk }}</span>
            <b class="amount">{{ g.count }} รายการ · ฿{{ money(g.amount) }}</b>
          </div>
          <div class="chips">
            <span v-for="r in g.reasons" :key="r.code" class="chip">{{ r.label }} × {{ r.count }}</span>
          </div>
          <details>
            <summary>ดูตัวอย่าง {{ g.events.length }} รายการที่เสี่ยงที่สุด</summary>
            <ul class="events">
              <li v-for="e in g.events" :key="e.id">
                {{ formatDate(e.day) }} · {{ e.trip || '—' }} · ฿{{ money(e.amount) }} · เสี่ยง {{ e.risk_score }}
                <span v-if="e.risk_reasons.length" class="muted">({{ e.risk_reasons.join(', ') }})</span>
              </li>
            </ul>
          </details>
          <div v-if="canDecide" class="actions">
            <button class="ghost-btn sm" :disabled="busy" @click="bulk(g, 'clear')"><i class="fas fa-check"></i> ปล่อยทั้งหมด ({{ g.count }})</button>
            <button class="ghost-btn sm danger" :disabled="busy" @click="bulk(g, 'reject')"><i class="fas fa-ban"></i> ไม่อนุมัติทั้งหมด</button>
          </div>
        </div>
      </section>

      <!-- ใบจองที่สงสัย -->
      <section v-if="data.flagged.length" class="section">
        <h3><i class="fas fa-user-secret"></i> ใบจองที่สงสัยว่าจองเอง / คนในบ้าน</h3>
        <div v-for="c in data.flagged" :key="c.id" class="row">
          <div class="row-main">
            <span class="code">{{ c.partner?.code }}</span>
            <button class="link-btn" @click="$emit('open-partner', c.partner)">{{ c.partner?.display_name || c.partner?.code }}</button>
            <span class="badge">{{ c.booking_ref }}</span>
            <b class="amount">฿{{ money(c.amount) }}</b>
          </div>
          <p class="row-sub">{{ c.trip_title }}<template v-if="c.departure_date"> · เดินทาง {{ formatDate(c.departure_date) }}</template></p>
          <p class="row-sub warn-text"><i class="fas fa-triangle-exclamation"></i> {{ c.review_flag }}</p>
          <div class="actions">
            <button class="ghost-btn sm" :disabled="busy" @click="clearFlag(c)"><i class="fas fa-check"></i> ตรวจแล้ว ไม่มีปัญหา</button>
            <button class="ghost-btn sm danger" :disabled="busy" @click="voidCommission(c)"><i class="fas fa-ban"></i> ตัดคอมมิชชัน</button>
          </div>
        </div>
      </section>

      <!-- คำขอถอนเงิน -->
      <section v-if="data.withdrawals.length" class="section">
        <h3><i class="fas fa-money-bill-transfer"></i> คำขอถอนเงิน</h3>
        <div v-for="w in data.withdrawals" :key="w.id" class="row">
          <div class="row-main">
            <span class="code">{{ w.partner?.code }}</span>
            <button class="link-btn" @click="$emit('open-partner', w.partner)">{{ w.partner?.display_name || w.partner?.code }}</button>
            <span class="muted">ขอเมื่อ {{ formatDateTime(w.requested_at) }}</span>
            <b class="amount">฿{{ money(w.amount) }}</b>
          </div>
          <p class="row-sub">
            ยอดรอโอนตอนนี้ ฿{{ money(w.available) }} · {{ w.payout_account || 'ยังไม่มีบัญชีรับเงิน' }}
          </p>
          <div class="actions">
            <button class="ghost-btn sm" @click="$emit('open-partner', w.partner)"><i class="fas fa-arrow-right"></i> เปิดเพื่อบันทึกการโอน</button>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';
import { useAuthStore } from '../../stores/auth';

// คิวตรวจรวม (Creator Partner เฟส 3) — ดู AdminPartnerOpsController::review
// ปล่อย/ไม่อนุมัติค่าคลิก = admin|finance · ตรวจใบจองที่สงสัย = ทีมงานหลังบ้านทุกคน

const emit = defineEmits(['open-partner', 'count']);
const toast = useToast();
const swal = useSwal();
const auth = useAuthStore();

const data = ref(null);
const loading = ref(false);
const busy = ref(false);

const canDecide = computed(() => {
  const roles = auth.user?.roles || [];
  return roles.includes('admin') || roles.includes('finance');
});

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

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/admin/partner-review');
    data.value = res.data.data;
    emit('count', res.data.data.counts.held + res.data.data.counts.flagged);
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

async function bulk(group, action) {
  let reason = null;
  const name = group.partner?.display_name || group.partner?.code;
  if (action === 'reject') {
    const res = await swal.confirm({
      input: 'text',
      title: `ไม่อนุมัติค่าคลิก ${group.count} รายการของ ${name}?`,
      text: 'งบจะถูกคืน (รวมงบแคมเปญ) — ใช้เมื่อมั่นใจว่าเป็นคลิกปั่น',
      inputPlaceholder: 'เหตุผล เช่น คลิกจากเครื่องเดียวกันซ้ำ ๆ',
      confirmText: 'ไม่อนุมัติทั้งหมด',
    });
    if (!res.isConfirmed || !String(res.value || '').trim()) return;
    reason = res.value;
  } else {
    const res = await swal.confirm({
      title: `ปล่อยค่าคลิก ${group.count} รายการของ ${name}?`,
      text: 'เข้ายอดรอโอนเมื่อครบช่วงตรวจสอบ',
      confirmText: 'ปล่อยทั้งหมด',
    });
    if (!res.isConfirmed) return;
  }
  if (busy.value) return;

  busy.value = true;
  try {
    const res = await api.post('/admin/partner-rewards/events/bulk', { ids: group.event_ids, action, reason });
    toast.success(res.data.message || 'บันทึกแล้ว');
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'ทำรายการไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function clearFlag(c) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await api.post(`/admin/partner-commissions/${c.id}/clear-flag`);
    toast.success(res.data.message || 'ยืนยันแล้ว');
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function voidCommission(c) {
  const res = await swal.confirm({
    input: 'text',
    title: `ตัดคอมมิชชันของ ${c.booking_ref}?`,
    text: 'พาร์ทเนอร์จะเห็นเหตุผลนี้ (โบนัสแคมเปญของใบนี้ถูกตัดด้วย)',
    inputPlaceholder: 'เช่น จองให้คนในบ้านเพื่อเอาคอมมิชชัน',
    confirmText: 'ตัดทิ้ง',
  });
  if (!res.isConfirmed || !String(res.value || '').trim() || busy.value) return;
  busy.value = true;
  try {
    await api.post(`/admin/partner-commissions/${c.id}/void`, { reason: res.value });
    toast.success('ตัดคอมมิชชันแล้ว');
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

defineExpose({ load });
onMounted(load);
</script>

<style scoped>
.rq { display: flex; flex-direction: column; gap: 14px; }
.cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; display: flex; flex-direction: column; gap: 4px; }
.card .label { font-size: 12px; color: #6b7280; font-weight: 700; }
.card b { font-size: 16px; color: #1f2937; }
.card small { font-size: 12px; color: #6b7280; }
.section { display: flex; flex-direction: column; gap: 8px; }
.section h3 { margin: 4px 0 0; font-size: 15px; font-weight: 800; color: #1f2937; }
.section h3 i { color: #2D7A4F; margin-right: 6px; }
.hint { font-size: 12px; color: #6b7280; margin: 0; }
.row { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 10px 14px; display: flex; flex-direction: column; gap: 6px; }
.row-main { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.row-main .amount { margin-left: auto; color: #1f2937; }
.row-sub { font-size: 12px; color: #6b7280; margin: 0; }
.code { font-family: ui-monospace, monospace; font-size: 12px; background: #f3f4f6; border-radius: 6px; padding: 2px 6px; }
.badge { font-size: 11px; font-weight: 700; border-radius: 999px; padding: 2px 8px; background: #f3f4f6; color: #4b5563; }
.badge.warn { background: #fef3c7; color: #92400e; }
.chips { display: flex; gap: 6px; flex-wrap: wrap; }
.chip { font-size: 12px; background: #fff7ed; color: #9a3412; border: 1px solid #fed7aa; border-radius: 999px; padding: 2px 8px; }
details summary { cursor: pointer; font-size: 12px; color: #2D7A4F; font-weight: 700; }
.events { margin: 6px 0 0; padding-left: 18px; font-size: 12px; color: #374151; display: flex; flex-direction: column; gap: 2px; }
.muted { color: #9ca3af; font-size: 12px; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.link-btn { border: 0; background: none; padding: 0; font: inherit; font-weight: 800; color: #1f2937; cursor: pointer; text-decoration: underline; text-decoration-color: #d1d5db; }
.warn-text { color: #b45309; }
.empty-hint { padding: 24px; text-align: center; color: #6b7280; font-size: 13px; background: #fff; border: 1px dashed #e5e7eb; border-radius: 14px; margin: 0; }
.empty-hint i { color: #2D7A4F; }
.ghost-btn { border: 1px solid #d1d5db; background: #fff; color: #374151; border-radius: 10px; padding: 6px 12px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; }
.ghost-btn.danger { color: #b91c1c; border-color: #fecaca; }
.ghost-btn:disabled { opacity: .5; cursor: default; }
@media (max-width: 480px) {
  .row-main .amount { margin-left: 0; }
}
</style>
