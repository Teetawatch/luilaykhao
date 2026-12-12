<template>
  <div class="font-anuphan bg-[var(--color-sand)] min-h-screen pb-14 sm:pb-24">
    <PageHero
      image="/images/landscape.webp"
      :strip="false"
      :title="$t('ที่พักชุมชนใกล้ทริป')"
      :subtitle="$t('โฮมสเตย์และที่พักของคนในพื้นที่ จองคืนก่อนหรือหลังทริปได้ในที่เดียว')"
    >
      <template #actions>
        <router-link v-if="auth.isLoggedIn" to="/my-bookings?kind=stay" class="hero-btn hero-btn--outline"> {{ $t('ที่พักที่จองไว้') }} <span class="material-symbols-rounded icon-20">arrow_forward</span>
        </router-link>
        <router-link v-if="auth.isLoggedIn" to="/stays/saved" class="hero-btn hero-btn--outline">
          <span class="material-symbols-rounded icon-20">favorite</span> {{ saved.slugs.size ? $t('ที่บันทึกไว้ {n}', { n: saved.slugs.size }) : $t('ที่บันทึกไว้') }}
        </router-link>
      </template>
    </PageHero>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 md:px-8">
      <!-- กล่องค้นหาลอยทับขอบล่างของหัวหน้า — แถบหมวดบริการอยู่หัวกล่อง (ยังอยู่ใต้หัวหน้าตามที่เจ้าของเลือก) -->
      <StaySearchCard
        class="relative z-20 -mt-10 sm:-mt-14"
        :state="search"
        :trips="tripOptions"
        :my-trips="myTrips"
        :max-nights="maxNights"
        @search="runSearch"
      />

      <!-- ตัวเลขเครือข่ายที่พัก — ไม่บอกยอดเงิน (เจ้าของไม่อยากให้ลูกค้าเห็น) -->
      <div v-if="impact && impact.stays && !searched" class="impact mt-6">
        <div class="impact__item">
          <span class="impact__num">{{ impact.stays }}</span>
          <span class="impact__label">{{ $t('ที่พักในเครือข่าย') }}</span>
        </div>
        <div v-if="impact.communities" class="impact__item">
          <span class="impact__num">{{ impact.communities }}</span>
          <span class="impact__label">{{ $t('ชุมชน') }}</span>
        </div>
        <div v-if="impact.nights_hosted" class="impact__item">
          <span class="impact__num">{{ impact.nights_hosted.toLocaleString($dateLocale) }}</span>
          <span class="impact__label">{{ $t('คืนที่ต้อนรับแขก') }}</span>
        </div>
      </div>

      <!-- หัวผลลัพธ์: จำนวนที่ว่าง + ตัวกรองรอง (จังหวัด/ประเภท) -->
      <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div v-if="!loading" class="min-w-0">
          <p class="text-lg font-extrabold text-[var(--color-text-dark)]" data-testid="stay-result-title">
            <template v-if="searched">{{ $t('ว่าง {n} แห่ง', { n: stays.length }) }}</template>
            <template v-else-if="search.trip">{{ $t('ที่พักใกล้ {trip}', { trip: search.tripTitle || search.trip }) }}</template>
            <template v-else>{{ $t('ที่พักทั้งหมด {n} แห่ง', { n: stays.length }) }}</template>
          </p>
          <p v-if="searched" class="mt-0.5 text-[13px] font-semibold text-[var(--color-text-muted)]">
            {{ searchedSummary }}
            <span v-if="searched.full_count"> · {{ $t('เต็ม {n} แห่งในช่วงนี้ ลองเลื่อนวันดูได้', { n: searched.full_count }) }}</span>
          </p>
        </div>
        <div class="flex gap-2 overflow-x-auto no-scrollbar sm:shrink-0">
          <label class="filter-pill" :class="{ 'is-set': filters.province }">
            <span class="material-symbols-rounded filter-pill__icon">map</span>
            <select v-model="filters.province" :aria-label="$t('จังหวัด')">
              <option value="">{{ $t('ทุกจังหวัด') }}</option>
              <option v-for="p in provinces" :key="p" :value="p">{{ p }}</option>
            </select>
            <span class="material-symbols-rounded filter-pill__chevron">expand_more</span>
          </label>
          <label class="filter-pill" :class="{ 'is-set': filters.type }">
            <span class="material-symbols-rounded filter-pill__icon">cottage</span>
            <select v-model="filters.type" :aria-label="$t('ประเภท')">
              <option value="">{{ $t('ทุกประเภท') }}</option>
              <option v-for="t in types" :key="t.key" :value="t.key">{{ t.label }}</option>
            </select>
            <span class="material-symbols-rounded filter-pill__chevron">expand_more</span>
          </label>
          <button v-if="hasAnyFilter" type="button" class="filter-clear press" @click="reset">
            <span class="material-symbols-rounded icon-18">close</span> {{ $t('ล้าง') }} </button>
        </div>
      </div>

      <div v-if="loading" class="mt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5" aria-hidden="true">
        <div v-for="i in 6" :key="i" class="rounded-3xl bg-white border border-[var(--color-sand-dark)] overflow-hidden">
          <div class="aspect-[4/3] shimmer"></div>
          <div class="p-5 space-y-3">
            <div class="h-4 w-1/2 rounded shimmer"></div>
            <div class="h-3 w-3/4 rounded shimmer"></div>
          </div>
        </div>
      </div>

      <div v-else-if="!stays.length" class="mt-5 rounded-3xl bg-white border border-[var(--color-sand-dark)] px-6 py-10 sm:py-16 text-center">
        <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[var(--color-accent-tint)] text-[var(--color-accent)]">
          <span class="material-symbols-rounded icon-32">cottage</span>
        </span>
        <p class="mt-4 text-lg font-extrabold text-[var(--color-text-dark)]">{{ searched ? $t('ไม่มีที่พักว่างในช่วงนี้') : $t('ยังไม่มีที่พักตามที่เลือก') }}</p>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ searched ? $t('ลองเลื่อนวันหรือลดจำนวนคนดูนะครับ') : $t('เรากำลังชวนชุมชนใหม่ ๆ มาร่วม ลองล้างตัวกรองดูก่อนนะครับ') }}</p>
        <button v-if="hasAnyFilter" type="button" class="mt-5 inline-flex items-center gap-1.5 rounded-full border border-[var(--color-sand-dark)] px-5 py-2.5 text-sm font-bold text-[var(--color-text-dark)] press" @click="reset">
          <span class="material-symbols-rounded icon-18">restart_alt</span> {{ $t('ล้างการค้นหา') }}
        </button>
      </div>

      <div v-else v-reveal.stagger class="mt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <router-link v-for="stay in stays" :key="stay.id" :to="stayLink(stay)" class="stay-card group">
          <div class="zoom-media relative aspect-[4/3] bg-[var(--color-primary)]">
            <img v-if="stay.cover_image" :src="stay.cover_image" :alt="stay.name" loading="lazy" class="h-full w-full object-cover" />
            <span v-else class="absolute inset-0 flex items-center justify-center text-white/20">
              <span class="material-symbols-rounded icon-64">cottage</span>
            </span>
            <div class="absolute inset-0 bg-gradient-to-t from-black/55 via-transparent to-transparent"></div>
            <div class="absolute left-3 top-3 flex flex-wrap gap-1.5">
              <span class="stay-chip">{{ stay.type_label }}</span>
            </div>
            <StaySaveButton :stay="stay" class="absolute right-3 top-3" />
            <p class="absolute bottom-3 left-4 right-4 flex items-center gap-1 text-[13px] font-bold text-white/90">
              <span class="material-symbols-rounded icon-16">location_on</span>
              {{ [stay.district, stay.province].filter(Boolean).join(' · ') }}
            </p>
          </div>
          <div class="flex flex-1 flex-col p-5">
            <h2 class="text-lg font-extrabold leading-snug text-[var(--color-text-dark)] group-hover:text-[var(--color-accent)] transition-colors">
              {{ stay.name }}
            </h2>
            <p v-if="stay.community_name" class="mt-0.5 text-[13px] font-bold text-[var(--color-accent)]">{{ stay.community_name }}</p>
            <p v-if="stay.distance_note" class="mt-1 text-[13px] font-semibold text-[var(--color-text-mid)]">
              <span class="material-symbols-rounded icon-16 align-[-3px]">near_me</span> {{ stay.distance_note }}
            </p>
            <p v-if="stay.summary" class="mt-1.5 text-[14px] leading-relaxed text-[var(--color-text-mid)] line-clamp-2">{{ stay.summary }}</p>
            <p v-if="stay.offer" class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] font-bold text-[var(--color-text-mid)]">
              <span class="inline-flex items-center gap-1"><span class="material-symbols-rounded icon-16 text-[var(--color-accent)]">bed</span>{{ stay.offer.units > 1 ? $t('{room} × {n}', { room: stay.offer.room_name, n: stay.offer.units }) : stay.offer.room_name }}</span>
              <span v-if="stay.offer.rooms_left <= 2" class="rounded-full bg-amber-50 px-2 py-0.5 text-[12px] font-extrabold text-amber-700">{{ $t('เหลือ {n} ห้อง', { n: stay.offer.rooms_left }) }}</span>
            </p>
            <div class="mt-auto flex items-end justify-between pt-4">
              <span v-if="stay.rating_count" class="text-[13px] font-bold text-[var(--color-text-mid)]">
                <span class="material-symbols-rounded icon-16 align-[-3px] text-amber-500">star</span>
                {{ stay.rating_avg.toFixed(1) }} ({{ stay.rating_count }})
              </span>
              <span v-else class="text-[12px] font-bold text-[var(--color-text-muted)]">{{ $t('ที่พักใหม่') }}</span>
              <span v-if="stay.offer" class="text-right" data-testid="stay-offer">
                <span class="block text-[11px] font-bold text-[var(--color-text-muted)]">{{ $t('รวม {n} คืน', { n: stay.offer.nights }) }}</span>
                <span class="text-lg font-black text-[var(--color-text-dark)]">฿{{ Math.round(stay.offer.total_amount).toLocaleString($dateLocale) }}</span>
              </span>
              <span v-else-if="stay.price_from !== null" class="text-right">
                <span class="block text-[11px] font-bold text-[var(--color-text-muted)]">{{ $t('เริ่มต้น/คืน') }}</span>
                <span class="text-lg font-black text-[var(--color-text-dark)]">฿{{ Math.round(stay.price_from).toLocaleString($dateLocale) }}</span>
              </span>
            </div>
          </div>
        </router-link>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../lib/axios';
import { $t, DATE_LOCALE } from '@/i18n';
import { useAuthStore } from '../stores/auth';
import PageHero from '../components/PageHero.vue';
import StaySaveButton from '../components/stays/StaySaveButton.vue';
import StaySearchCard from '../components/stays/StaySearchCard.vue';
import { useSavedStaysStore } from '../stores/savedStays';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const saved = useSavedStaysStore();
const loading = ref(true);
const stays = ref([]);
const provinces = ref([]);
const types = ref([]);
const tripOptions = ref([]);
const myTrips = ref([]);
const maxNights = ref(14);
const impact = ref(null);
/** ผลการค้นหาด้วยวันที่ล่าสุดจากเซิร์ฟเวอร์ (null = ไม่ได้ค้นด้วยวัน) */
const searched = ref(null);

const qs = (k) => String(route.query[k] || '');
const filters = reactive({ province: qs('province'), type: qs('type') });
// สถานะของกล่องค้นหา — อยู่ใน URL ด้วย กดย้อนกลับ/แชร์ลิงก์แล้วได้ผลเดิม
const search = reactive({
  q: qs('q'),
  trip: qs('trip'),
  tripTitle: '',
  booking: qs('booking'),
  checkIn: qs('check_in'),
  checkOut: qs('check_out'),
  guests: Math.min(20, Math.max(1, Number(route.query.guests) || 2)),
});

const hasAnyFilter = computed(() => !!(filters.province || filters.type || search.trip || search.q || search.checkIn));

function parse(s) {
  const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d);
}
const shortFmt = new Intl.DateTimeFormat(DATE_LOCALE, { day: 'numeric', month: 'short' });
const searchedSummary = computed(() => {
  const s = searched.value;
  if (!s) return '';
  return [
    `${shortFmt.format(parse(s.check_in))} – ${shortFmt.format(parse(s.check_out))}`,
    $t('{n} คืน', { n: s.nights }),
    $t('{n} คน', { n: s.guests }),
  ].join(' · ');
});

function stayLink(stay) {
  const query = {};
  if (searched.value) {
    query.check_in = searched.value.check_in;
    query.check_out = searched.value.check_out;
    query.guests = searched.value.guests;
  }
  if (search.booking) query.booking = search.booking;
  return { path: `/stays/${stay.slug}`, query };
}

function syncUrl() {
  const query = {
    q: search.q || undefined,
    trip: search.trip || undefined,
    booking: search.booking || undefined,
    check_in: search.checkIn && search.checkOut ? search.checkIn : undefined,
    check_out: search.checkIn && search.checkOut ? search.checkOut : undefined,
    guests: search.checkIn && search.checkOut && search.guests !== 2 ? search.guests : undefined,
    province: filters.province || undefined,
    type: filters.type || undefined,
  };
  router.replace({ query: Object.fromEntries(Object.entries(query).filter(([, v]) => v !== undefined)) }).catch(() => {});
}

function reset() {
  Object.assign(search, { q: '', trip: '', tripTitle: '', booking: '', checkIn: '', checkOut: '', guests: 2 });
  filters.province = '';
  filters.type = '';
  runSearch();
}

let seq = 0;
async function load() {
  const mine = ++seq;
  loading.value = true;
  const withDates = search.checkIn && search.checkOut;
  try {
    const res = await api.get('/stays', {
      params: {
        q: search.q.trim() || undefined,
        trip: search.trip || undefined,
        province: filters.province || undefined,
        type: filters.type || undefined,
        check_in: withDates ? search.checkIn : undefined,
        check_out: withDates ? search.checkOut : undefined,
        guests: withDates ? search.guests : undefined,
      },
    });
    if (mine !== seq) return;
    const data = res.data?.data || {};
    stays.value = data.stays || [];
    searched.value = data.search || null;
    provinces.value = data.filters?.provinces || [];
    types.value = data.filters?.types || [];
    tripOptions.value = data.filters?.trips || [];
    maxNights.value = data.filters?.max_nights || 14;
    myTrips.value = data.my_trips || [];
    impact.value = data.impact || null;
    // ลิงก์ ?trip= จากหน้าทริป — เติมชื่อทริปให้ช่อง "ใกล้ทริป"
    if (search.trip && !search.tripTitle) {
      search.tripTitle = tripOptions.value.find((t) => t.slug === search.trip)?.title
        || myTrips.value.find((t) => t.trip_slug === search.trip)?.trip_title || '';
    }
  } catch {
    // วันที่ใน URL เก่าเกินหรือผิดรูป — ล้างวันแล้วโหลดใหม่ ไม่ทิ้งหน้าว่าง
    if (mine === seq && withDates) {
      search.checkIn = '';
      search.checkOut = '';
      syncUrl();
      return load();
    }
  } finally {
    if (mine === seq) loading.value = false;
  }
}

function runSearch() {
  syncUrl();
  load();
}

watch(() => [filters.province, filters.type], runSearch);
onMounted(load);
</script>

<style scoped>
.filter-bar { padding: 0.5rem; border-radius: 1.5rem; border: 1px solid var(--color-sand-dark); background-color: #fff; }
.filter-pill { position: relative; display: inline-flex; flex-shrink: 0; align-items: center; border-radius: 999px; background-color: var(--color-sand); }
.filter-pill.is-set { background-color: var(--color-accent); color: #fff; }
.filter-pill select { appearance: none; background: transparent; border: 0; padding: 0.6rem 2.2rem 0.6rem 2.4rem; font-size: 14px; font-weight: 700; color: inherit; cursor: pointer; }
.filter-pill__icon { position: absolute; left: 0.8rem; font-size: 18px; pointer-events: none; }
.filter-pill__chevron { position: absolute; right: 0.7rem; font-size: 18px; pointer-events: none; }
.filter-clear { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0 1rem; border-radius: 999px; font-size: 14px; font-weight: 700; color: var(--color-text-mid); flex-shrink: 0; }
.impact { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 0.75rem; }
.impact__item { padding: 1rem 1.25rem; border-radius: 1.25rem; background: #fff; border: 1px solid var(--color-sand-dark); }
.impact__num { display: block; font-size: 1.5rem; font-weight: 900; color: var(--color-accent); font-variant-numeric: tabular-nums; }
.impact__label { font-size: 13px; font-weight: 700; color: var(--color-text-muted); }
.stay-card { display: flex; flex-direction: column; overflow: hidden; border-radius: 1.5rem; border: 1px solid var(--color-sand-dark); background: #fff; }
.stay-chip { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.25rem 0.65rem; border-radius: 999px; background: rgba(255,255,255,.92); font-size: 12px; font-weight: 800; color: var(--color-text-dark); }
</style>
