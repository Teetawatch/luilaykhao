<template>
  <div class="space-y-5">
    <div class="grid gap-5 xl:grid-cols-[1fr_1.15fr] xl:items-start">
      <PartnerShareCard :partner="partner" @build-link="scrollToBuilder" />

      <!-- สร้างลิงก์สำหรับโพสต์ -->
      <section ref="builderCard" class="pc-card p-5">
        <p class="pc-title">สร้างลิงก์สำหรับโพสต์</p>
        <p class="pc-sub mb-4">ทำลิงก์คนละอันสำหรับแต่ละทริป กลุ่ม หรือเพจ จะรู้ว่าที่ไหนมีคนกดและจองจริง</p>
        <PartnerLinkBuilder @created="loadStats" />
      </section>
    </div>

    <!-- ผลของลิงก์: แชร์ → ถูกวาง → คนกด → จอง (App\Services\PartnerLinkTracker) -->
    <section class="pc-card p-5">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="pc-title">ลิงก์ของคุณได้ผลแค่ไหน</p>
          <p class="pc-sub">นับคนจริง ไม่นับบอท ไม่นับตอนคุณกดเอง</p>
        </div>
        <div class="pc-seg">
          <button v-for="d in [7, 30, 90]" :key="d" :class="{ 'is-on': days === d }" @click="setDays(d)">{{ d }} วัน</button>
        </div>
      </div>

      <div v-if="loading && !stats" class="py-10 text-center text-[13px] text-[#8A9A92]">กำลังโหลด...</div>
      <template v-else-if="stats">
        <!-- funnel -->
        <div class="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
          <div v-for="(step, i) in funnelSteps" :key="step.key" class="relative rounded-xl bg-[#F4F7F5] p-3.5">
            <div class="flex items-center gap-1.5">
              <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">{{ step.icon }}</span>
              <span class="pc-stat-label">{{ step.label }}</span>
            </div>
            <p class="pc-stat-value mt-1">{{ step.value.toLocaleString() }}</p>
            <p class="text-[11px] leading-snug text-[#8A9A92]">{{ step.hint }}</p>
            <span v-if="i < 3" class="material-symbols-rounded absolute -right-2.5 top-1/2 z-10 hidden -translate-y-1/2 rounded-full bg-white text-[18px] text-[#B5C3BB] lg:block">chevron_right</span>
          </div>
        </div>

        <p class="mt-3 text-[13px] text-[#4A5B53]">
          <template v-if="stats.funnel.conversion !== null">คนกด 100 คน จองประมาณ <b class="text-[var(--color-primary)]">{{ stats.funnel.conversion }}</b> คน · </template>
          ยืนยันแล้ว {{ stats.funnel.confirmed }} ใบ ({{ stats.funnel.seats }} ที่นั่ง) · ค่าคอมมิชชันจากช่วงนี้ <b class="text-[var(--color-primary)]">{{ baht(stats.funnel.commission) }}</b>
        </p>
        <p v-if="stats.clicks_detail.self || stats.clicks_detail.suspect" class="mt-1 text-[12px] text-[#8A9A92]">
          ไม่นับ: <template v-if="stats.clicks_detail.self">คุณเปิดลิงก์เอง {{ stats.clicks_detail.self }} ครั้ง</template>
          <template v-if="stats.clicks_detail.self && stats.clicks_detail.suspect"> · </template>
          <template v-if="stats.clicks_detail.suspect">คลิกซ้ำจากที่เดียวกันผิดปกติ {{ stats.clicks_detail.suspect }} ครั้ง</template>
        </p>

        <div class="mt-5 grid gap-6 lg:grid-cols-[1.6fr_1fr]">
          <!-- คนกดรายวัน -->
          <div>
            <div class="flex items-baseline justify-between">
              <p class="text-[13px] font-bold text-[#4A5B53]">คนกดลิงก์รายวัน</p>
              <p class="h-4 text-[12px] text-[#8A9A92]">{{ hoverDay ? `${thaiDate(hoverDay.date)} · กด ${hoverDay.clicks} คน${hoverDay.bookings ? ` · จอง ${hoverDay.bookings} ใบ` : ''}` : '' }}</p>
            </div>
            <div class="mt-2 flex h-28 items-end gap-[2px] border-b border-[#E3E8E5]" @mouseleave="hoverDay = null">
              <div
                v-for="d in stats.daily"
                :key="d.date"
                class="relative flex h-full flex-1 cursor-default items-end"
                :title="`${thaiDate(d.date)}: กด ${d.clicks} คน · จอง ${d.bookings} ใบ`"
                @mouseenter="hoverDay = d"
                @click="hoverDay = d"
              >
                <div
                  class="w-full rounded-t-[3px] transition-colors"
                  :class="hoverDay?.date === d.date ? 'bg-[var(--color-accent)]' : 'bg-[var(--color-accent-light)]'"
                  :style="{ height: d.clicks ? `${Math.max(4, (d.clicks / maxDaily) * 100)}%` : '0' }"
                ></div>
                <span v-if="d.bookings" class="absolute -bottom-3 left-1/2 h-1.5 w-1.5 -translate-x-1/2 rounded-full bg-[var(--color-primary)]"></span>
              </div>
            </div>
            <div class="mt-3 flex justify-between text-[11px] text-[#8A9A92]">
              <span>{{ thaiDate(stats.from) }}</span>
              <span v-if="stats.daily.some((d) => d.bookings)" class="flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-[var(--color-primary)]"></span>วันที่มีคนจอง</span>
              <span>วันนี้</span>
            </div>
          </div>

          <!-- ที่มา -->
          <div>
            <p class="mb-2 text-[13px] font-bold text-[#4A5B53]">คนกดมาจากไหน</p>
            <p v-if="!stats.platforms.length" class="rounded-xl bg-[#F4F7F5] p-4 text-[13px] text-[#6B7C73]">ยังไม่มีคนกดในช่วงนี้</p>
            <div v-for="p in stats.platforms" :key="p.platform" class="mb-2.5 last:mb-0">
              <div class="flex items-center justify-between gap-2 text-[13px]">
                <span class="font-bold text-[var(--color-primary)]">{{ p.label }}</span>
                <span class="text-[#4A5B53]">กด {{ p.clicks }} คน<template v-if="p.previews"> · ถูกวาง {{ p.previews }}</template></span>
              </div>
              <div class="mt-1 h-1.5 rounded-full bg-[#EEF2F0]">
                <div class="h-1.5 rounded-full bg-[var(--color-accent)]" :style="{ width: `${maxPlatform ? (p.clicks / maxPlatform) * 100 : 0}%` }"></div>
              </div>
            </div>
            <div v-if="stats.seen_in.length" class="mt-4 rounded-xl bg-[#F2F8F4] p-3 text-[12px] text-[var(--color-primary-light)]">
              <p class="font-bold">ลิงก์ของคุณถูกวางใน{{ stats.seen_in.map((x) => x.label).join(', ') }} จริง</p>
              <p class="mt-0.5">ระบบเห็นแอปเหล่านี้มาดึงพรีวิวลิงก์ ครั้งแรก {{ thaiDateTime(stats.seen_in[0].first_at) }}</p>
            </div>
          </div>
        </div>
      </template>
    </section>

    <!-- ลิงก์แยกตามที่โพสต์ -->
    <section v-if="stats?.links?.length" class="pc-card p-5">
      <p class="pc-title mb-1">ลิงก์ทั้งหมดของคุณ</p>
      <p class="pc-sub mb-3">ผลในช่วง {{ days }} วันล่าสุด</p>

      <!-- คอม: ตาราง -->
      <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-[13px]">
          <thead>
            <tr class="border-b border-[#E3E8E5] text-[12px] text-[#6B7C73]">
              <th class="py-2 pr-3 font-bold">ลิงก์</th>
              <th class="px-2 py-2 text-right font-bold">แชร์</th>
              <th class="px-2 py-2 text-right font-bold">ถูกวาง</th>
              <th class="px-2 py-2 text-right font-bold">คนกด</th>
              <th class="px-2 py-2 text-right font-bold">จอง</th>
              <th class="py-2 pl-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="l in stats.links" :key="l.id || 'main'" class="border-b border-[#EEF2F0] last:border-0" :class="{ 'opacity-55': l.archived }">
              <td class="max-w-[320px] py-3 pr-3">
                <p class="truncate font-bold text-[var(--color-primary)]">{{ linkTitle(l) }}<span v-if="l.archived" class="ml-1 text-[11px] font-normal text-[#8A9A92]">(เอาออกแล้ว)</span></p>
                <p class="truncate text-[12px] text-[#8A9A92]">{{ linkSub(l) }}</p>
              </td>
              <td class="px-2 py-3 text-right">{{ l.shares }}</td>
              <td class="px-2 py-3 text-right">{{ l.previews }}</td>
              <td class="px-2 py-3 text-right font-bold text-[var(--color-primary)]">{{ l.clicks }}</td>
              <td class="px-2 py-3 text-right"><span :class="l.bookings ? 'font-bold text-[var(--color-accent)]' : ''">{{ l.bookings }}</span><span v-if="l.bookings" class="text-[11px] text-[#8A9A92]"> ({{ l.confirmed }})</span></td>
              <td class="py-3 pl-2">
                <div v-if="!l.archived" class="flex justify-end gap-1">
                  <button class="pc-icon-btn" :title="copied === `link-${l.id}` ? 'คัดลอกแล้ว' : 'คัดลอก'" @click="copyLink(l)">
                    <span class="material-symbols-rounded text-[17px]">{{ copied === `link-${l.id}` ? 'check' : 'content_copy' }}</span>
                  </button>
                  <button class="pc-icon-btn" title="แชร์ไป LINE" @click="shareTo('line', l.short_url || l.url, l)"><span class="pc-brand bg-[#06C755] !h-[18px] !w-[18px] !text-[11px]">L</span></button>
                  <button class="pc-icon-btn" title="แชร์ไป Facebook" @click="shareTo('facebook', l.short_url || l.url, l)"><span class="pc-brand bg-[#1877F2] !h-[18px] !w-[18px] !text-[11px]">f</span></button>
                  <button v-if="l.id" class="pc-icon-btn hover:!border-red-300 hover:!text-red-500" title="เอาออกจากรายการ" @click="archiveLink(l)">
                    <span class="material-symbols-rounded text-[17px]">delete</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- มือถือ: การ์ด -->
      <div class="divide-y divide-[#EEF2F0] md:hidden">
        <div v-for="l in stats.links" :key="l.id || 'main'" class="py-3" :class="{ 'opacity-55': l.archived }">
          <p class="truncate text-[14px] font-bold text-[var(--color-primary)]">{{ linkTitle(l) }}</p>
          <p class="truncate text-[12px] text-[#8A9A92]">{{ linkSub(l) }}</p>
          <div class="mt-1.5 flex flex-wrap gap-1.5">
            <span class="pc-chip">แชร์ {{ l.shares }}</span>
            <span class="pc-chip">ถูกวาง {{ l.previews }}</span>
            <span class="pc-chip pc-chip--accent">กด {{ l.clicks }} คน</span>
            <span class="pc-chip" :class="{ 'pc-chip--accent': l.bookings }">จอง {{ l.bookings }}</span>
          </div>
          <div v-if="!l.archived" class="mt-2 flex flex-wrap gap-1.5">
            <button class="pc-btn !px-3 !py-1 !text-[12px]" @click="copyLink(l)">{{ copied === `link-${l.id}` ? 'คัดลอกแล้ว' : 'คัดลอก' }}</button>
            <button class="pc-btn !px-3 !py-1 !text-[12px] !text-[#06C755]" @click="shareTo('line', l.short_url || l.url, l)">LINE</button>
            <button class="pc-btn !px-3 !py-1 !text-[12px] !text-[#1877F2]" @click="shareTo('facebook', l.short_url || l.url, l)">Facebook</button>
            <button v-if="l.id" class="pc-btn !px-3 !py-1 !text-[12px]" @click="archiveLink(l)">เอาออก</button>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../../lib/axios';
import { useToast } from '../../../lib/toast';
import { baht, logShare, shareTo, thaiDate, thaiDateTime, useCopy } from '../../../lib/partnerFormat';
import PartnerShareCard from './PartnerShareCard.vue';
import PartnerLinkBuilder from '../PartnerLinkBuilder.vue';
import { apiErrorMessage } from '../../../lib/apiError';

defineProps({ partner: { type: Object, required: true } });

const toast = useToast();
const { copied, copy } = useCopy((m) => toast.error(m));
const days = ref(30);
const stats = ref(null);
const loading = ref(false);
const hoverDay = ref(null);
const builderCard = ref(null);

const funnelSteps = computed(() => {
  const f = stats.value?.funnel;
  if (!f) return [];
  return [
    { key: 'shares', icon: 'share', label: 'คุณกดแชร์', value: f.shares, hint: 'ครั้ง จากเว็บ/แอป' },
    { key: 'previews', icon: 'forum', label: 'ลิงก์ถูกวาง', value: f.previews, hint: 'LINE/Facebook มาดึงพรีวิว' },
    { key: 'clicks', icon: 'ads_click', label: 'คนกดลิงก์', value: f.clicks, hint: 'คน (วันเดียวกันนับครั้งเดียว)' },
    { key: 'bookings', icon: 'confirmation_number', label: 'จองแล้ว', value: f.bookings, hint: `ใบ · ยืนยันแล้ว ${f.confirmed} ใบ` },
  ];
});

const maxDaily = computed(() => Math.max(1, ...(stats.value?.daily || []).map((d) => d.clicks)));
const maxPlatform = computed(() => Math.max(0, ...(stats.value?.platforms || []).map((p) => p.clicks)));

function linkTitle(l) {
  return l.id ? (l.label || l.trip_title || 'ลิงก์ติดตาม') : 'ลิงก์หลัก';
}

function linkSub(l) {
  const prefix = l.id && l.label && l.trip_title && !l.label.includes(l.trip_title) ? `${l.trip_title} · ` : '';
  return prefix + (l.short_url || l.url);
}

async function loadStats() {
  loading.value = true;
  try {
    const res = await api.get('/partner/stats', { params: { days: days.value } });
    stats.value = res.data.data;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดผลของลิงก์ไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
}

function setDays(d) {
  if (days.value === d) return;
  days.value = d;
  hoverDay.value = null;
  loadStats();
}

function copyLink(link) {
  copy(link.short_url || link.url, `link-${link.id}`);
  logShare('copy', link);
}

async function archiveLink(link) {
  if (!window.confirm('เอาลิงก์นี้ออกจากรายการ? คนที่กดลิงก์เดิมยังจองแล้วได้คอมมิชชันตามปกติ')) return;
  try {
    await api.delete(`/partner/links/${link.id}`);
    await loadStats();
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ลบไม่สำเร็จ'));
  }
}

function scrollToBuilder() {
  builderCard.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

onMounted(loadStats);
</script>
