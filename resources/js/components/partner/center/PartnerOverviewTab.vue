<template>
  <div class="space-y-5">
    <!-- สิ่งที่ต้องทำ -->
    <div v-if="todos.length" class="space-y-2">
      <div
        v-for="t in todos"
        :key="t.key"
        class="flex flex-wrap items-center gap-3 rounded-[14px] border p-4"
        :class="t.tone === 'warn' ? 'border-amber-200 bg-amber-50' : 'border-[#CFE3D8] bg-[#F2F8F4]'"
      >
        <span class="material-symbols-rounded text-[22px]" :class="t.tone === 'warn' ? 'text-amber-700' : 'text-[var(--color-accent)]'">{{ t.icon }}</span>
        <div class="min-w-0 flex-1">
          <p class="text-[14px] font-bold" :class="t.tone === 'warn' ? 'text-amber-900' : 'text-[var(--color-primary)]'">{{ t.title }}</p>
          <p class="text-[13px]" :class="t.tone === 'warn' ? 'text-amber-800' : 'text-[#4A5B53]'">{{ t.text }}</p>
        </div>
        <button v-if="t.action" class="pc-btn" :class="t.tone === 'warn' ? '' : 'pc-btn--solid'" @click="$emit('go', t.tab)">{{ t.action }}</button>
      </div>
    </div>

    <!-- เงิน -->
    <section class="pc-band p-5 sm:p-6">
      <div class="grid gap-5 lg:grid-cols-[1.1fr_1.9fr] lg:items-center">
        <div>
          <p class="pc-stat-label">ถอนได้ตอนนี้</p>
          <p class="mt-1 text-[34px] font-black leading-none">{{ baht(withdrawal.available) }}</p>
          <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/15">
            <div class="h-full rounded-full bg-[var(--color-accent-light)]" :style="{ width: `${progress}%` }"></div>
          </div>
          <p class="mt-2 text-[12px] text-white/70">{{ withdrawHint }}</p>
          <button class="pc-btn pc-btn--light mt-4" @click="$emit('go', 'earnings')">
            <span class="material-symbols-rounded text-[18px]">payments</span>
            {{ withdrawal.pending ? 'ดูคำขอถอนเงิน' : withdrawal.can_request ? 'ขอถอนเงิน' : 'ดูรายได้' }}
          </button>
        </div>
        <div class="grid grid-cols-3 gap-3 border-t border-white/10 pt-4 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
          <div>
            <p class="pc-stat-label">รอเดินทาง</p>
            <p class="pc-stat-value">{{ baht(partner.summary.pending) }}</p>
            <p class="mt-0.5 text-[11px] text-white/55">ได้หลังลูกค้าเดินทาง</p>
          </div>
          <div>
            <p class="pc-stat-label">โอนแล้วทั้งหมด</p>
            <p class="pc-stat-value">{{ baht(partner.summary.paid) }}</p>
            <p class="mt-0.5 text-[11px] text-white/55">รวมทุกรอบ</p>
          </div>
          <div>
            <p class="pc-stat-label">ขายได้</p>
            <p class="pc-stat-value">{{ partner.summary.bookings }} <span class="text-[14px] font-bold">ใบ</span></p>
            <p class="mt-0.5 text-[11px] text-white/55">{{ partner.summary.seats }} ที่นั่ง</p>
          </div>
        </div>
      </div>
    </section>

    <div class="grid gap-5 xl:grid-cols-2">
      <PartnerShareCard :partner="partner" @build-link="$emit('go', 'links')" />

      <!-- 7 วันล่าสุด -->
      <section class="pc-card flex flex-col p-5">
        <div class="flex items-center justify-between gap-3">
          <div>
            <p class="pc-title">7 วันล่าสุด</p>
            <p class="pc-sub">นับคนจริง ไม่นับบอท ไม่นับตอนคุณกดเอง</p>
          </div>
          <button class="section-more text-[13px] font-bold text-[var(--color-accent)]" @click="$emit('go', 'links')">ดูผลลิงก์ ›</button>
        </div>
        <div v-if="!week" class="flex flex-1 items-center justify-center py-8 text-[13px] text-[#8A9A92]">กำลังโหลด...</div>
        <template v-else>
          <div class="mt-4 grid grid-cols-3 gap-2">
            <div v-for="k in weekStats" :key="k.label" class="rounded-xl bg-[#F4F7F5] p-3">
              <p class="pc-stat-label">{{ k.label }}</p>
              <p class="pc-stat-value">{{ k.value }}</p>
            </div>
          </div>
          <div class="mt-4 flex h-16 items-end gap-1.5">
            <div v-for="d in week.daily" :key="d.date" class="flex h-full flex-1 flex-col items-center justify-end gap-1" :title="`${thaiDate(d.date)}: กด ${d.clicks} คน · จอง ${d.bookings} ใบ`">
              <div class="w-full rounded-t-[4px] bg-[var(--color-accent-light)]" :style="{ height: d.clicks ? `${Math.max(6, (d.clicks / weekMax) * 100)}%` : '3px', opacity: d.clicks ? 1 : 0.25 }"></div>
            </div>
          </div>
          <p class="mt-2 text-[12px] text-[#6B7C73]">
            <template v-if="week.funnel.clicks">คนกด {{ week.funnel.clicks }} คน จอง {{ week.funnel.bookings }} ใบ</template>
            <template v-else>ยังไม่มีคนกดลิงก์ในสัปดาห์นี้ — ลองสร้างลิงก์แยกสำหรับแต่ละโพสต์</template>
          </p>
        </template>
      </section>
    </div>

    <!-- แคมเปญ -->
    <section v-if="partner.campaigns?.length" class="pc-card p-5">
      <div class="flex items-center gap-2">
        <span class="material-symbols-rounded text-[22px] text-[var(--color-accent)]">campaign</span>
        <p class="pc-title">แคมเปญตอนนี้</p>
      </div>
      <div class="mt-3 grid gap-3 md:grid-cols-2">
        <div v-for="c in partner.campaigns" :key="c.id" class="rounded-xl border border-[#E3E8E5] p-4">
          <p class="text-[15px] font-bold text-[var(--color-primary)]">{{ c.name }}</p>
          <div class="mt-2 flex flex-wrap gap-1.5">
            <span v-if="c.click_multiplier > 1" class="pc-chip pc-chip--accent">ค่าคลิก ×{{ c.click_multiplier }}</span>
            <span v-if="c.booking_bonus > 0" class="pc-chip pc-chip--accent">โบนัส {{ baht(c.booking_bonus) }} ต่อใบจอง</span>
            <span class="pc-chip">ถึง {{ thaiDate(c.ends_on) }}</span>
          </div>
          <p class="mt-2 text-[13px] text-[#4A5B53]">{{ c.trips ? 'เฉพาะทริป: ' + c.trips.map((t) => t.title).join(', ') : 'ทุกทริป' }}</p>
          <p v-if="c.note" class="mt-1 text-[13px] text-[#4A5B53]">{{ c.note }}</p>
        </div>
      </div>
      <p class="mt-3 text-[12px] text-[#8A9A92]">โบนัสต่อใบจองได้เมื่อลูกค้าเดินทางจริงและจ่ายครบ · แคมเปญหมดงบก่อนกำหนดได้</p>
    </section>

    <!-- คอมล่าสุด -->
    <section class="pc-card p-5">
      <div class="flex items-center justify-between gap-3">
        <p class="pc-title">ค่าคอมมิชชันล่าสุด</p>
        <button class="text-[13px] font-bold text-[var(--color-accent)]" @click="$emit('go', 'earnings')">ดูทั้งหมด ›</button>
      </div>
      <div v-if="!recent.length" class="py-8 text-center">
        <span class="material-symbols-rounded text-[36px] text-[#C5D0CA]">receipt_long</span>
        <p class="mt-1 text-[14px] font-bold text-[var(--color-primary)]">ยังไม่มีค่าคอมมิชชัน</p>
        <p class="text-[13px] text-[#6B7C73]">เมื่อมีคนจองจากลิงก์หรือโค้ดของคุณ จะขึ้นที่นี่ทันที</p>
      </div>
      <PartnerCommissionRow v-for="c in recent" :key="c.id" :row="c" />
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../../lib/axios';
import { baht, money, thaiDate } from '../../../lib/partnerFormat';
import PartnerShareCard from './PartnerShareCard.vue';
import PartnerCommissionRow from './PartnerCommissionRow.vue';

const props = defineProps({ partner: { type: Object, required: true } });
defineEmits(['go']);

const week = ref(null);

const withdrawal = computed(() => props.partner.withdrawal || { available: 0, minimum: 0 });
const recent = computed(() => (props.partner.recent_commissions || []).slice(0, 5));

const progress = computed(() => {
  const min = Number(withdrawal.value.minimum) || 0;
  if (!min) return 100;
  return Math.min(100, (Number(withdrawal.value.available) / min) * 100);
});

const withdrawHint = computed(() => {
  const w = withdrawal.value;
  if (w.pending) return `ขอถอน ${baht(w.pending.amount)} แล้ว รอทีมงานโอน`;
  if (w.can_request) return 'ถึงยอดขั้นต่ำแล้ว ขอถอนได้เลย';
  if (w.block_code === 'no_documents') return 'ส่งบัตรประชาชนและหน้าสมุดบัญชีก่อนขอถอน';
  if (w.block_code === 'no_account') return 'ใส่บัญชีรับเงินก่อนขอถอน';
  const left = Math.max(0, Number(w.minimum) - Number(w.available));
  return left > 0 ? `ถอนได้เมื่อถึง ${baht(w.minimum)} (อีก ${baht(left)})` : 'รายได้จะถอนได้หลังผ่านช่วงตรวจสอบหรือหลังเดินทาง';
});

const todos = computed(() => {
  const p = props.partner;
  const list = [];
  if (p.status !== 'active') {
    list.push({ key: 'paused', tone: 'warn', icon: 'pause_circle', title: 'บัญชีพาร์ทเนอร์หยุดชั่วคราว', text: 'ลิงก์ยังเปิดได้ แต่ใบจองใหม่จะไม่นับคอมมิชชัน ใบเดิมได้คอมมิชชันตามปกติ' });
  }
  const docs = p.documents;
  if (docs?.required && !docs.complete) {
    list.push({ key: 'docs', tone: 'warn', icon: 'badge', title: 'ส่งเอกสารรับเงิน', text: 'แนบรูปบัตรประชาชนและหน้าสมุดบัญชีก่อนขอถอนเงิน — บัญชีต้องชื่อเดียวกับบัตร', action: 'ส่งเอกสาร', tab: 'account' });
  } else if (docs?.required && !docs.terms_current) {
    list.push({ key: 'terms', tone: 'warn', icon: 'gavel', title: 'กติกาพาร์ทเนอร์ปรับปรุงแล้ว', text: 'อ่านกติกาฉบับล่าสุดแล้วกดยอมรับในหน้าบัญชี', action: 'อ่านกติกา', tab: 'account' });
  } else if (!docs?.required && !p.payout_account) {
    list.push({ key: 'account', tone: 'warn', icon: 'account_balance', title: 'ยังไม่มีบัญชีรับเงิน', text: 'ใส่ไว้เพื่อให้ทีมงานโอนได้', action: 'ใส่บัญชี', tab: 'account' });
  }
  return list;
});

const weekStats = computed(() => {
  const f = week.value?.funnel || {};
  return [
    { label: 'คนกดลิงก์', value: (f.clicks || 0).toLocaleString() },
    { label: 'จองแล้ว', value: `${f.bookings || 0} ใบ` },
    { label: 'คอมมิชชันจากช่วงนี้', value: `฿${money(f.commission)}` },
  ];
});

const weekMax = computed(() => Math.max(1, ...(week.value?.daily || []).map((d) => d.clicks)));

onMounted(async () => {
  try {
    const res = await api.get('/partner/stats', { params: { days: 7 } });
    week.value = res.data.data;
  } catch {
    week.value = { funnel: {}, daily: [] };
  }
});
</script>
