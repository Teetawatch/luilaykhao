<template>
  <!-- แดชบอร์ดรายได้ (Creator Partner เฟส 2) — ตัวเลขทุกตัวมาจาก GET /partner/earnings + /partner/activity -->
  <section class="rounded-[14px] border border-[#E3E8E5] bg-white p-5">
    <div class="mb-4 flex items-center justify-between gap-3">
      <div class="min-w-0">
        <p class="text-sm font-bold text-[#1a1c1c]">รายได้ของคุณ</p>
        <p class="text-xs text-[#889696]">ค่าคอมมิชชันจากการจอง + ค่าคลิกคุณภาพ + โบนัส</p>
      </div>
      <div class="flex shrink-0 gap-1 rounded-full bg-[#F1F4F4] p-1">
        <button
          v-for="d in [7, 30, 90]"
          :key="d"
          class="rounded-full px-3 py-1 text-xs font-bold transition"
          :class="days === d ? 'bg-white text-[var(--color-accent)] shadow-sm' : 'text-[var(--color-text-muted)]'"
          @click="setDays(d)"
        >{{ d }} วัน</button>
      </div>
    </div>

    <!-- เงินเดินทางยังไง: รอตรวจ → รอเดินทาง → ถอนได้ → โอนแล้ว -->
    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
      <div v-for="s in pipeline" :key="s.key" class="rounded-2xl p-3" :class="s.bg">
        <p class="text-[11px] font-bold text-[var(--color-text-muted)]">{{ s.label }}</p>
        <p class="mt-0.5 text-lg font-black" :class="s.color">฿{{ money(s.value) }}</p>
        <p class="text-[10px] leading-snug text-[#889696]">{{ s.hint }}</p>
      </div>
    </div>

    <div v-if="loading && !earnings" class="py-8 text-center text-sm text-[#889696]">กำลังโหลด...</div>
    <template v-else-if="earnings">
      <!-- ในช่วงที่เลือก -->
      <div class="mt-4 grid grid-cols-3 gap-2 text-center">
        <div class="rounded-xl bg-[#F4F7F5] py-2.5">
          <b class="block text-[17px] text-[#1a1c1c]">{{ earnings.period.qualified_clicks.toLocaleString() }}</b>
          <span class="text-[11px] text-[#889696]">คลิกคุณภาพ</span>
        </div>
        <div class="rounded-xl bg-[#F4F7F5] py-2.5">
          <b class="block text-[17px] text-[#1a1c1c]">{{ earnings.period.sales }}</b>
          <span class="text-[11px] text-[#889696]">การจอง ({{ earnings.period.seats }} ที่นั่ง)</span>
        </div>
        <div class="rounded-xl bg-[#F4F7F5] py-2.5">
          <b class="block text-[17px] text-[var(--color-accent)]">฿{{ money(earnings.period.total) }}</b>
          <span class="text-[11px] text-[#889696]">รายได้ช่วงนี้</span>
        </div>
      </div>
      <p class="mt-2 text-[11px] text-[#889696]">
        ค่าคลิก ฿{{ money(earnings.period.click_amount) }} · คอมมิชชันจากการจอง ฿{{ money(earnings.period.sales_amount) }}<template v-if="earnings.period.bonus_amount"> · โบนัส ฿{{ money(earnings.period.bonus_amount) }}</template>
        <template v-if="earnings.period.not_counted"> · คลิกที่ไม่นับ {{ earnings.period.not_counted }}</template>
      </p>

      <!-- กราฟรายวัน: ค่าคลิก (ม่วงอ่อน) + คอมจากการจอง (ม่วงเข้ม) ซ้อนกัน -->
      <div class="mt-4">
        <div class="flex items-baseline justify-between">
          <p class="text-xs font-bold text-[var(--color-text-muted)]">รายได้รายวัน</p>
          <p class="h-4 text-[11px] text-[#889696]">{{ hover ? hoverText(hover) : '' }}</p>
        </div>
        <div class="mt-2 flex h-24 items-end gap-[2px] border-b border-[var(--color-sand-dark)]" @mouseleave="hover = null">
          <div
            v-for="d in earnings.daily"
            :key="d.date"
            class="flex h-full flex-1 cursor-default flex-col justify-end"
            :title="hoverText(d)"
            @mouseenter="hover = d"
            @click="hover = d"
          >
            <div class="w-full rounded-t-[3px]" :class="hover?.date === d.date ? 'bg-[var(--color-accent)]' : 'bg-[var(--color-accent-mid)]'" :style="{ height: barHeight(d.sales_amount) }"></div>
            <div class="w-full" :class="[hover?.date === d.date ? 'bg-[var(--color-accent-light)]' : 'bg-[#A7D7BF]', d.sales_amount ? '' : 'rounded-t-[3px]']" :style="{ height: barHeight(d.click_amount) }"></div>
          </div>
        </div>
        <div class="mt-2 flex justify-between text-[10px] text-[#889696]">
          <span>{{ shortDate(earnings.from) }}</span>
          <span class="flex items-center gap-3">
            <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-[#A7D7BF]"></span>ค่าคลิก</span>
            <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-[var(--color-accent-mid)]"></span>คอมมิชชันจากการจอง</span>
          </span>
          <span>วันนี้</span>
        </div>
      </div>

      <!-- ค่าคลิกวันนี้ เทียบเพดาน -->
      <div v-if="rewards?.click_enabled" class="mt-4 rounded-2xl bg-[#F4F7F5] p-3 text-xs text-[var(--color-text-muted)]">
        <p class="font-bold text-[#1a1c1c]">ค่าคลิกวันนี้ {{ rewards.today.clicks }}/{{ rewards.today.max_clicks }} คลิก · ฿{{ money(rewards.today.amount) }}</p>
        <div class="mt-1.5 h-1.5 rounded-full bg-white">
          <div class="h-1.5 rounded-full bg-[var(--color-accent)]" :style="{ width: `${Math.min(100, (rewards.today.clicks / Math.max(1, rewards.today.max_clicks)) * 100)}%` }"></div>
        </div>
        <p class="mt-1.5">
          คลิกละ ฿{{ money(rewards.click_reward) }} เมื่อคนดูหน้าทริปจริงอย่างน้อย {{ rewards.min_seconds }} วินาที · ตรวจสอบ {{ rewards.validation_days }} วันก่อนเข้ายอดถอนได้
          <template v-if="rewards.budget_exhausted"> · <b class="text-amber-700">งบค่าคลิกเดือนนี้หมดแล้ว คลิกใหม่ยังนับสถิติแต่ไม่ได้เงิน</b></template>
        </p>
      </div>
      <p v-else-if="rewards" class="mt-4 rounded-2xl bg-[#F1F4F4] p-3 text-xs text-[var(--color-text-muted)]">ตอนนี้ยังไม่เปิดจ่ายค่าคลิกสำหรับบัญชีนี้ — คอมมิชชันจากการจองได้ตามปกติ</p>

      <!-- ยอดสะสม -->
      <div class="mt-4 grid grid-cols-2 gap-x-4 gap-y-1 text-xs sm:grid-cols-4">
        <div><span class="text-[#889696]">คอมมิชชันสะสม</span> <b class="text-[#1a1c1c]">฿{{ money(earnings.lifetime.commission) }}</b></div>
        <div><span class="text-[#889696]">ค่าคลิกสะสม</span> <b class="text-[#1a1c1c]">฿{{ money(earnings.lifetime.activity) }}</b></div>
        <div><span class="text-[#889696]">โบนัสสะสม</span> <b class="text-[#1a1c1c]">฿{{ money(earnings.lifetime.bonus) }}</b></div>
        <div v-if="earnings.lifetime.clawback"><span class="text-[#889696]">หักคืน</span> <b class="text-red-600">฿{{ money(earnings.lifetime.clawback) }}</b></div>
      </div>

      <!-- ค่าคลิกทีละรายการ -->
      <div v-if="activity.length" class="mt-5">
        <p class="mb-1 text-xs font-bold text-[var(--color-text-muted)]">ค่าคลิกล่าสุด</p>
        <div v-for="a in activity" :key="a.id" class="flex items-center justify-between gap-3 border-b border-[#F1F4F4] py-2 last:border-0">
          <div class="min-w-0">
            <p class="truncate text-[13px] font-bold text-[#1a1c1c]">{{ a.trip_title || 'หน้าเว็บ' }}</p>
            <p class="truncate text-[11px] text-[#889696]">{{ shortDate(a.day) }}<template v-if="a.link_label"> · {{ a.link_label }}</template> · {{ kindLabel(a.kind) }}</p>
          </div>
          <div class="shrink-0 text-right">
            <p class="text-[13px] font-black text-[#1a1c1c]" :class="{ 'line-through text-[#B9C4C4]': a.state === 'not_counted' }">฿{{ money(a.amount) }}</p>
            <span class="inline-block rounded-full px-2 py-0.5 text-[10px] font-bold" :class="stateClass(a.state)">{{ stateLabel(a) }}</span>
          </div>
        </div>
        <button v-if="activityPage < activityLast" :disabled="activityLoading" class="mt-2 w-full rounded-xl border border-[var(--color-sand-dark)] py-2 text-xs font-bold text-[var(--color-text-muted)]" @click="loadActivity(activityPage + 1)">
          {{ activityLoading ? 'กำลังโหลด...' : 'ดูเพิ่ม' }}
        </button>
      </div>
    </template>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { DATE_LOCALE } from '@/i18n';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { money } from '../../lib/money';
import { apiErrorMessage } from '../../lib/apiError';

const props = defineProps({
  // summary + activity_rewards + withdrawal จาก GET /partner
  partner: { type: Object, required: true },
});

const toast = useToast();
const days = ref(30);
const earnings = ref(null);
const loading = ref(false);
const hover = ref(null);
const activity = ref([]);
const activityPage = ref(1);
const activityLast = ref(1);
const activityLoading = ref(false);

const rewards = computed(() => props.partner.activity_rewards || null);

function shortDate(d) {
  if (!d) return '';
  const date = new Date(`${d}T00:00:00`);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short' });
}

const pipeline = computed(() => {
  const s = props.partner.summary || {};
  return [
    { key: 'waiting', label: 'ค่าคลิกรอตรวจ', value: rewards.value?.waiting?.amount || 0, hint: 'ผ่านช่วงตรวจสอบแล้วเข้ายอดถอนได้', bg: 'bg-[#F4F7F5]', color: 'text-[var(--color-accent-mid)]' },
    { key: 'pending', label: 'คอมมิชชันรอเดินทาง', value: s.pending || 0, hint: 'ได้หลังลูกค้าเดินทางกลับ', bg: 'bg-orange-50', color: 'text-[#c2410c]' },
    { key: 'approved', label: 'ถอนได้', value: s.approved || 0, hint: 'กดขอถอนด้านล่าง', bg: 'bg-green-50', color: 'text-green-700' },
    { key: 'paid', label: 'โอนแล้ว', value: s.paid || 0, hint: 'รวมทุกรอบ', bg: 'bg-[#F1F4F4]', color: 'text-[#1a1c1c]' },
  ];
});

const maxDay = computed(() => Math.max(1, ...(earnings.value?.daily || []).map((d) => d.click_amount + d.sales_amount)));

function barHeight(amount) {
  return amount ? `${Math.max(3, (amount / maxDay.value) * 100)}%` : '0';
}

function hoverText(d) {
  const parts = [`${shortDate(d.date)}`];
  if (d.clicks) parts.push(`${d.clicks} คลิก ฿${money(d.click_amount)}`);
  if (d.sales) parts.push(`จอง ${d.sales} ใบ ฿${money(d.sales_amount)}`);
  if (!d.clicks && !d.sales) parts.push('ไม่มีรายได้');
  return parts.join(' · ');
}

const kindLabel = (k) => ({ click: 'คลิกคุณภาพ', favorite: 'กดหัวใจ', booking_start: 'เริ่มจอง' }[k] || k);

function stateLabel(a) {
  if (a.state === 'waiting') return a.ready_on ? `รอตรวจถึง ${shortDate(a.ready_on)}` : 'รอตรวจ';
  return { review: 'ทีมงานกำลังตรวจ', credited: 'เข้ายอดแล้ว', not_counted: 'ไม่นับ' }[a.state] || a.state;
}

const stateClass = (s) => ({
  waiting: 'bg-[var(--color-accent-tint)] text-[var(--color-accent-mid)]',
  review: 'bg-amber-50 text-amber-700',
  credited: 'bg-green-50 text-green-700',
  not_counted: 'bg-gray-100 text-gray-500',
}[s] || 'bg-gray-100 text-gray-500');

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/partner/earnings', { params: { days: days.value } });
    earnings.value = res.data.data;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดรายได้ไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
}

async function loadActivity(page) {
  activityLoading.value = true;
  try {
    const res = await api.get('/partner/activity', { params: { page } });
    const data = res.data.data;
    activity.value = page === 1 ? data.rows : [...activity.value, ...data.rows];
    activityPage.value = data.current_page;
    activityLast.value = data.last_page;
  } catch {
    // รายการไม่บังคับ — ตัวเลขด้านบนยังบอกภาพรวมได้
  } finally {
    activityLoading.value = false;
  }
}

function setDays(d) {
  if (days.value === d) return;
  days.value = d;
  hover.value = null;
  load();
}

async function reload() {
  await Promise.all([load(), loadActivity(1)]);
}

defineExpose({ reload });
onMounted(reload);
</script>
