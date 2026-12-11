<template>
  <div class="pb-14 sm:pb-24 bg-[var(--color-sand)] font-anuphan min-h-screen">
    <!-- หัวหน้าแบบเดียวกับหน้าทริป แล้วตามด้วยหมวดบริการ + การ์ดแพ็กเกจเรียงเป็นตาราง
         กดการ์ดเข้าหน้ารายละเอียด (/van-hire/:id) ที่มีฟอร์มขอเหมา -->
    <PageHeader
      :title="$t('เหมารถตู้พร้อมคนขับ')"
      :subtitle="$t('เหมาทั้งคันเป็นรายวัน ไปไหนก็ได้ในพื้นที่ให้บริการ รถและคนขับมีใบอนุญาตขนส่งและประกันครบ ส่งคำขอก่อน ทีมงานยืนยันรถว่างและราคาแล้วค่อยจ่าย')"
      container="max-w-[1600px] px-4 sm:px-6 md:px-8 lg:px-12"
    />

    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 md:px-8 lg:px-12 pt-6 md:pt-8">
      <!-- หมวดบริการ ใต้หัวหน้า (ไม่ใช่ชิดเมนูบนสุด) -->
      <ServiceTabs class="mb-6 md:mb-7" />

      <div v-if="loading" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" aria-hidden="true">
        <div v-for="i in 4" :key="i" class="rounded-[0.875rem] bg-white overflow-hidden">
          <div class="aspect-[3/2] bg-gray-100 animate-pulse"></div>
          <div class="p-4 space-y-2">
            <div class="h-3 w-1/2 rounded bg-gray-100 animate-pulse"></div>
            <div class="h-4 w-4/5 rounded bg-gray-100 animate-pulse"></div>
            <div class="h-6 w-1/3 rounded bg-gray-100 animate-pulse mt-4"></div>
          </div>
        </div>
      </div>

      <div v-else-if="!packages.length" class="rounded-3xl bg-white border border-[var(--color-sand-dark)] py-16 px-6 text-center" data-testid="van-empty">
        <span class="material-symbols-rounded icon-48 text-gray-300">airport_shuttle</span>
        <p class="mt-3 font-bold text-[var(--color-text-dark)]">{{ $t('ยังไม่มีแพ็กเกจเหมารถเปิดให้จองตอนนี้') }}</p>
      </div>

      <div v-else class="flex flex-col lg:flex-row gap-6 sm:gap-8 lg:gap-12">
        <!-- ตัวกรอง — การ์ดซ้ายแบบหน้าทริป (คงที่บนจอใหญ่ / กดปุ่ม "ตัวกรอง" เปิดบนมือถือ)
             กรองในหน้าเลย แพ็กเกจมีไม่กี่อัน ไม่ต้องถามเซิร์ฟเวอร์ใหม่ -->
        <aside class="lg:w-72 xl:w-80 shrink-0" :class="filtersOpen ? '' : 'hidden lg:block'" data-testid="van-filters">
          <div class="lg:sticky lg:top-28 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6">
            <button v-if="activeCount" type="button" @click="clearFilters"
              class="mb-6 w-full inline-flex items-center justify-center gap-1.5 text-xs font-bold text-[var(--color-text-muted)] hover:text-red-500 transition-colors cursor-pointer">
              <span class="material-symbols-rounded icon-16">restart_alt</span>
              {{ $t('ล้างตัวกรองทั้งหมด ({activeCount})', { activeCount }) }}
            </button>

            <section v-for="group in filterGroups" :key="group.key" class="mb-7 last:mb-0">
              <h3 class="text-sm font-extrabold text-[var(--color-text-dark)] mb-3.5 flex items-center gap-2">
                <span class="material-symbols-rounded icon-20 text-[var(--color-accent)]">{{ group.icon }}</span>
                {{ group.title }}
              </h3>
              <div class="flex flex-wrap gap-2">
                <button v-for="opt in group.options" :key="opt.value" type="button" :data-filter="`${group.key}:${opt.value}`"
                  @click="toggle(group.key, opt.value)"
                  :aria-pressed="filters[group.key] === opt.value"
                  :class="chipClass(filters[group.key] === opt.value)">
                  {{ opt.label }}
                </button>
              </div>
            </section>
          </div>
        </aside>

        <!-- ผลลัพธ์ -->
        <div class="flex-1 min-w-0">
          <div class="flex flex-wrap justify-between items-center gap-3 mb-4">
            <div class="flex items-baseline gap-2">
              <span class="text-2xl font-extrabold text-[var(--color-text-dark)] tabular-nums">{{ shown.length }}</span>
              <span class="text-[var(--color-text-muted)] text-base font-medium">{{ $t('บริการที่เปิดให้จอง') }}</span>
            </div>
            <div class="flex items-center gap-2.5">
              <button type="button" @click="filtersOpen = !filtersOpen"
                class="lg:hidden inline-flex items-center gap-2 bg-white border border-gray-200 rounded-full pl-4 pr-3 py-2.5 text-sm font-bold text-[var(--color-text-dark)] cursor-pointer">
                <span class="material-symbols-rounded icon-20">tune</span>
                {{ $t('ตัวกรอง') }}
                <span v-if="activeCount"
                  class="w-5 h-5 rounded-full bg-[var(--color-accent)] text-white text-[11px] font-black flex items-center justify-center">{{ activeCount }}</span>
              </button>
              <div class="relative">
                <select v-model="sort" :aria-label="$t('เรียงลำดับ')" data-field="sort"
                  class="appearance-none bg-white pl-5 pr-10 py-2.5 rounded-full border border-gray-200 text-base sm:text-sm font-bold text-[var(--color-text-dark)] cursor-pointer hover:border-[var(--color-accent)] transition-colors outline-none focus:ring-2 focus:ring-[var(--color-accent)]/20">
                  <option value="recommended">{{ $t('แนะนำ') }}</option>
                  <option value="price_asc">{{ $t('ราคาจากน้อยไปมาก') }}</option>
                  <option value="price_desc">{{ $t('ราคาจากมากไปน้อย') }}</option>
                </select>
                <span class="material-symbols-rounded icon-20 text-gray-400 pointer-events-none absolute right-3 top-1/2 -translate-y-1/2">keyboard_arrow_down</span>
              </div>
            </div>
          </div>

          <section v-if="shown.length" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3" data-testid="van-packages">
            <VanHireCard v-for="p in shown" :key="p.id" :pkg="p" />
          </section>
          <div v-else class="rounded-3xl bg-white border border-[var(--color-sand-dark)] py-14 px-6 text-center" data-testid="van-no-match">
            <span class="material-symbols-rounded icon-48 text-gray-300">filter_alt_off</span>
            <p class="mt-3 font-bold text-[var(--color-text-dark)]">{{ $t('ไม่มีแพ็กเกจที่ตรงกับที่เลือก') }}</p>
            <button type="button" @click="clearFilters"
              class="mt-5 inline-flex items-center gap-2 rounded-full bg-[var(--color-accent)] px-6 py-3 text-sm font-bold text-white cursor-pointer">
              <span class="material-symbols-rounded icon-20">refresh</span>{{ $t('ล้างตัวกรองและดูทั้งหมด') }}
            </button>
          </div>
        </div>
      </div>

      <!-- คำขอของฉัน -->
      <section v-if="mine.length" class="mt-10 max-w-3xl space-y-3" data-testid="van-mine">
        <h2 class="text-lg font-bold text-[var(--color-text-dark)]">{{ $t('การเหมารถของฉัน') }}</h2>
        <router-link v-for="h in mine" :key="h.ref" :to="`/van-hire/bookings/${h.ref}`"
          class="flex items-center gap-3 bg-white rounded-2xl border border-[var(--color-sand-dark)] p-4 hover:border-gray-300">
          <span class="material-symbols-rounded text-[var(--color-accent)]">airport_shuttle</span>
          <span class="flex-1 min-w-0">
            <span class="block font-bold text-gray-900 truncate">{{ h.package_title }}</span>
            <span class="block text-xs text-gray-500">{{ formatDate(h.start_date) }} · {{ $t('{count} วัน', { count: h.days }) }} · {{ h.ref }}</span>
          </span>
          <span class="text-xs font-black px-2.5 py-1 rounded-full" :class="statusClass(h.status)">{{ statusLabel(h.status) }}</span>
        </router-link>
      </section>
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import PageHeader from '../components/PageHeader.vue';
import ServiceTabs from '../components/ServiceTabs.vue';
import VanHireCard from '../components/VanHireCard.vue';
import { vanHireStatusClass as statusClass, vanHireStatusLabel as statusLabel } from '../lib/vanHire';

/**
 * เหมารถตู้พร้อมคนขับรายวัน — หน้ารายการแพ็กเกจ (การ์ดแบบหน้าทริป)
 * ฟอร์มขอเหมาอยู่ที่หน้ารายละเอียด /van-hire/:id (VanHireDetailPage)
 */
const auth = useAuthStore();

const loading = ref(true);
const packages = ref([]);
const mine = ref([]);
const filtersOpen = ref(false);
const sort = ref('recommended');
const filters = reactive({ area: '', group: '', days: '' });

// จำนวนผู้โดยสาร: แพ็กเกจผ่านเมื่อมีรถขนาดที่นั่งได้ถึงจำนวนต่ำสุดของช่วง
const GROUPS = [
  { value: 'small', label: $t('1–4 คน'), min: 1 },
  { value: 'mid', label: $t('5–9 คน'), min: 5 },
  { value: 'large', label: $t('10 คนขึ้นไป'), min: 10 },
];
// จำนวนวันเหมา: ช่วงที่เลือกต้องซ้อนกับ min_days–max_days ของแพ็กเกจ
const DAYS = [
  { value: '1', label: $t('1 วัน'), min: 1, max: 1 },
  { value: '2-3', label: $t('2–3 วัน'), min: 2, max: 3 },
  { value: '4', label: $t('4 วันขึ้นไป'), min: 4, max: Infinity },
];

const maxPassengers = (p) => Math.max(0, ...(p.vehicle_tiers || []).map((t) => Number(t.max_passengers) || 0));

const areas = computed(() => [...new Set(packages.value.map((p) => (p.area || '').trim()).filter(Boolean))]);

// ซ่อนตัวเลือกที่กดแล้วไม่เจออะไรเลย (เหมือนหน้าทริป — ไม่มีปุ่มที่พาไปหน้าว่าง)
const filterGroups = computed(() => [
  areas.value.length
    ? { key: 'area', icon: 'location_on', title: $t('พื้นที่ให้บริการ'), options: areas.value.map((a) => ({ value: a, label: a })) }
    : null,
  {
    key: 'group',
    icon: 'groups',
    title: $t('จำนวนผู้โดยสาร'),
    options: GROUPS.filter((g) => packages.value.some((p) => maxPassengers(p) >= g.min)),
  },
  {
    key: 'days',
    icon: 'date_range',
    title: $t('จำนวนวันเหมา'),
    options: DAYS.filter((d) => packages.value.some((p) => p.max_days >= d.min && p.min_days <= d.max)),
  },
].filter((g) => g && g.options.length));

const activeCount = computed(() => Object.values(filters).filter(Boolean).length);

const shown = computed(() => {
  const group = GROUPS.find((g) => g.value === filters.group);
  const days = DAYS.find((d) => d.value === filters.days);
  const list = packages.value.filter((p) => (!filters.area || (p.area || '').trim() === filters.area)
    && (!group || maxPassengers(p) >= group.min)
    && (!days || (p.max_days >= days.min && p.min_days <= days.max)));
  if (sort.value === 'price_asc') return [...list].sort((a, b) => a.from_price - b.from_price);
  if (sort.value === 'price_desc') return [...list].sort((a, b) => b.from_price - a.from_price);
  return list;
});

function toggle(key, value) {
  filters[key] = filters[key] === value ? '' : value;
}

function clearFilters() {
  filters.area = '';
  filters.group = '';
  filters.days = '';
}

function chipClass(active) {
  return [
    'rounded-full px-4 py-2.5 text-sm font-bold border transition-colors duration-300 cursor-pointer',
    active
      ? 'bg-[var(--color-accent)] border-[var(--color-accent)] text-white'
      : 'bg-white border-gray-200 text-[var(--color-text-mid)] hover:border-[var(--color-accent)]',
  ];
}

function formatDate(d) {
  return d ? new Date(`${d}T12:00:00`).toLocaleDateString(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short' }) : '';
}

async function loadMine() {
  if (!auth.isLoggedIn) return;
  try {
    const res = await api.get('/van-hires');
    mine.value = res.data.data || [];
  } catch {
    mine.value = [];
  }
}

onMounted(async () => {
  try {
    const res = await api.get('/van-hire/packages');
    packages.value = res.data.data || [];
  } catch {
    packages.value = [];
  } finally {
    loading.value = false;
  }
  loadMine();
});
</script>
