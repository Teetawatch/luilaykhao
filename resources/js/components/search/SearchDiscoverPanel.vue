<!--
  แผงที่กางใต้ช่องค้นหาบนหัวเว็บ (แบบ Klook)

  ยังไม่พิมพ์: ประวัติการค้นหา (เก็บในเครื่อง, ถังขยะล้าง) · สิ่งที่คนอื่น ๆ ค้นหา
  (แถวเดียว กดลูกศรกางดูทั้งหมด) · การ์ด "ถูกค้นหามากที่สุด" กับ "ปลายทางที่
  กำลังมาแรง" แบบมีลำดับบนรูป — ข้อมูลจาก GET search/discover (SearchInsightService)
  พิมพ์แล้ว: แถว "ค้นหา “…”" + ทริปที่ตรงคำ (ค้นสดจาก /trips ซึ่งแคชไว้แล้ว)

  แผงไม่ได้พาไปไหนเอง: กดคำ/ค้นหา = emit('search', term) ให้คนเรียกพาไปหน้าทริป
  (และนับคำ/จำประวัติที่เดียว), กดทริป/ปลายทางเป็นลิงก์ตรง + emit('navigate') ให้ปิดแผง
-->
<template>
  <div class="sdp">
    <!-- ── พิมพ์แล้ว: ผลค้นหาสด ───────────────────────────── -->
    <template v-if="term">
      <button type="button" class="sdp-row sdp-row--query" @click="emit('search', term)">
        <span class="sdp-row-ico"><span class="material-symbols-rounded icon-20">search</span></span>
        <span class="min-w-0 flex-1 truncate">
          {{ $t('ค้นหา “{term}”', { term }) }}
        </span>
        <span class="material-symbols-rounded icon-20 text-text-muted">north_west</span>
      </button>

      <div v-if="liveLoading && !liveResults.length" class="px-3 py-2 space-y-2">
        <span v-for="n in 3" :key="n" class="block h-14 rounded-xl bg-sand animate-pulse"></span>
      </div>
      <router-link
        v-for="trip in liveResults"
        :key="trip.slug"
        :to="`/trips/${trip.slug}`"
        class="sdp-row"
        @click="emit('navigate')"
      >
        <img v-if="tripCardImage(trip)" :src="tripCardImage(trip)" :alt="trip.title" loading="lazy" class="sdp-thumb sdp-thumb--sm" />
        <span v-else class="sdp-thumb sdp-thumb--sm sdp-thumb--empty"><span class="material-symbols-rounded icon-20">image</span></span>
        <span class="min-w-0 flex-1">
          <span class="block truncate text-[14px] font-bold text-text-dark" v-html="highlight(trip.title)"></span>
          <span class="block truncate text-[12.5px] text-text-muted">{{ trip.is_international ? trip.country_label || trip.location : trip.location }}</span>
        </span>
        <span v-if="trip.min_price || trip.price_per_person" class="sdp-price">
          {{ $t('฿{money}', { money: money(trip.min_price || trip.price_per_person) }) }}
        </span>
      </router-link>
      <p v-if="!liveLoading && liveDone && !liveResults.length" class="px-4 py-4 text-center text-[13px] text-text-muted">
        {{ $t('ยังไม่เจอทริปที่ตรงกับ “{term}” — กดค้นหาเพื่อดูผลทั้งหมด', { term }) }}
      </p>
    </template>

    <!-- ── ยังไม่พิมพ์: ประวัติ + คำยอดนิยม + การ์ดอันดับ ───────── -->
    <template v-else>
      <section v-if="history.length" class="sdp-section">
        <div class="sdp-head">
          <h3 class="sdp-title">{{ $t('ประวัติการค้นหา') }}</h3>
          <button type="button" class="sdp-icon-btn" :aria-label="$t('ล้างประวัติการค้นหา')" @click="clearHistory">
            <span class="material-symbols-rounded icon-20">delete</span>
          </button>
        </div>
        <div class="sdp-chips">
          <button v-for="h in history" :key="h" type="button" class="sdp-chip" @click="emit('search', h)">{{ h }}</button>
        </div>
      </section>

      <section v-if="popularTerms.length" class="sdp-section">
        <div class="sdp-head">
          <h3 class="sdp-title">{{ $t('สิ่งที่คนอื่น ๆ ค้นหา') }}</h3>
        </div>
        <div class="flex items-start gap-2">
          <div ref="chipsEl" class="sdp-chips flex-1 min-w-0" :class="{ 'sdp-chips--clamped': !chipsOpen }">
            <button v-for="t in popularTerms" :key="t" type="button" class="sdp-chip" @click="emit('search', t)">{{ t }}</button>
          </div>
          <button
            v-if="chipsOverflow || chipsOpen"
            type="button"
            class="sdp-icon-btn"
            :aria-label="chipsOpen ? $t('ย่อ') : $t('ดูทั้งหมด')"
            :aria-expanded="chipsOpen"
            @click="chipsOpen = !chipsOpen"
          >
            <span class="material-symbols-rounded icon-22 transition-transform" :class="{ 'rotate-180': chipsOpen }">expand_more</span>
          </button>
        </div>
      </section>

      <div v-if="loading && !loaded" class="grid gap-4 md:grid-cols-2 mt-2">
        <span v-for="n in 2" :key="n" class="block h-56 rounded-2xl bg-sand animate-pulse"></span>
      </div>

      <div v-else-if="mostSearched.length || trending.length" class="sdp-boards" :class="{ 'sdp-boards--two': mostSearched.length && trending.length && !stacked }">
        <section v-if="mostSearched.length" class="sdp-board">
          <h3 class="sdp-board-title">{{ $t('ถูกค้นหามากที่สุด') }}</h3>
          <router-link
            v-for="(trip, i) in mostSearched"
            :key="trip.slug"
            :to="`/trips/${trip.slug}`"
            class="sdp-rank"
            @click="emit('navigate')"
          >
            <span class="sdp-thumb-wrap">
              <img :src="trip.image" :alt="trip.title" loading="lazy" class="sdp-thumb" />
              <span class="sdp-rank-no">{{ i + 1 }}</span>
            </span>
            <span class="min-w-0 flex-1">
              <span class="sdp-rank-title">{{ trip.title }}</span>
              <span class="mt-0.5 flex items-baseline gap-3">
                <span class="min-w-0 flex-1 truncate text-[12.5px] text-text-muted">{{ trip.location }}</span>
                <span v-if="trip.price" class="sdp-price">{{ $t('฿{money}', { money: money(trip.price) }) }}</span>
              </span>
            </span>
          </router-link>
        </section>

        <section v-if="trending.length" class="sdp-board">
          <h3 class="sdp-board-title">{{ $t('ปลายทางที่กำลังมาแรง') }}</h3>
          <button
            v-for="(place, i) in trending"
            :key="place.name"
            type="button"
            class="sdp-rank w-full text-left"
            @click="emit('search', place.name)"
          >
            <span class="sdp-thumb-wrap">
              <img :src="place.image" :alt="place.name" loading="lazy" class="sdp-thumb" />
              <span class="sdp-rank-no">{{ i + 1 }}</span>
            </span>
            <span class="min-w-0 flex-1">
              <span class="sdp-rank-title">{{ place.name }}</span>
              <span class="mt-0.5 block truncate text-[12.5px] text-text-muted">
                {{ place.from_price
                  ? $t('{count} ทริป · เริ่มต้น ฿{from}', { count: place.trips, from: money(place.from_price) })
                  : $t('{count} ทริป', { count: place.trips }) }}
              </span>
            </span>
          </button>
        </section>
      </div>
    </template>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE, LOCALE } from '@/i18n';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import api from '../../lib/axios';
import { tripCardImage } from '../../lib/tripImage';
import { clearSearchHistory, readSearchHistory } from '../../lib/searchHistory';

const props = defineProps({
  query: { type: String, default: '' },
  /** วางการ์ดสองใบซ้อนกันแทนเคียงกัน (แผงแคบ เช่นในเมนูมือถือ) */
  stacked: { type: Boolean, default: false },
});

const emit = defineEmits(['search', 'navigate']);

// ── ข้อมูลแนะนำ — แชร์กันทุกช่องค้นหาในหน้า ถามเซิร์ฟเวอร์ไม่เกินทุก 5 นาที ──
const CACHE_MS = 5 * 60 * 1000;
const shared = (globalThis.__llkSearchDiscover ||= { data: null, at: 0, locale: null, inflight: null });

const discover = ref(shared.data);
const loading = ref(false);
const loaded = computed(() => !!discover.value);

async function loadDiscover() {
  const fresh = shared.data && shared.locale === LOCALE && Date.now() - shared.at < CACHE_MS;
  if (fresh) {
    discover.value = shared.data;
    return;
  }
  loading.value = true;
  try {
    shared.inflight ||= api.get('/search/discover').finally(() => {
      shared.inflight = null;
    });
    const res = await shared.inflight;
    shared.data = res.data?.data || null;
    shared.at = Date.now();
    shared.locale = LOCALE;
    discover.value = shared.data;
  } catch {
    /* ไม่มีข้อมูลแนะนำก็ยังค้นหาได้ตามปกติ */
  } finally {
    loading.value = false;
  }
}

const popularTerms = computed(() => discover.value?.popular_terms || []);
const mostSearched = computed(() => discover.value?.most_searched || []);
const trending = computed(() => discover.value?.trending_destinations || []);

// ── ประวัติ ──
const history = ref(readSearchHistory());

function clearHistory() {
  clearSearchHistory();
  history.value = [];
}

// ── คำยอดนิยม: แถวเดียว + ลูกศรกาง (โชว์ลูกศรเฉพาะเมื่อมีชิปล้นจริง) ──
const chipsEl = ref(null);
const chipsOpen = ref(false);
const chipsOverflow = ref(false);

function measureChips() {
  const el = chipsEl.value;
  chipsOverflow.value = !!el && el.scrollHeight > el.clientHeight + 2;
}

let resizeObserver = null;
watch(chipsEl, (el) => {
  resizeObserver?.disconnect();
  if (el && 'ResizeObserver' in window) {
    resizeObserver = new ResizeObserver(measureChips);
    resizeObserver.observe(el);
  }
});
watch(popularTerms, () => nextTick(measureChips));

// ── ค้นหาสดระหว่างพิมพ์ ──
const term = computed(() => props.query.trim());
const liveResults = ref([]);
const liveLoading = ref(false);
const liveDone = ref(false);
let liveTimer = null;
let liveSeq = 0;

watch(
  term,
  (q) => {
    clearTimeout(liveTimer);
    liveDone.value = false;
    if (q.length < 2) {
      liveResults.value = [];
      liveLoading.value = false;
      return;
    }
    liveLoading.value = true;
    liveTimer = setTimeout(async () => {
      const seq = ++liveSeq;
      try {
        const res = await api.get('/trips', { params: { search: q, per_page: 6 } });
        if (seq !== liveSeq) return;
        liveResults.value = res.data?.data || [];
      } catch {
        if (seq === liveSeq) liveResults.value = [];
      } finally {
        if (seq === liveSeq) {
          liveLoading.value = false;
          liveDone.value = true;
        }
      }
    }, 250);
  },
  { immediate: true },
);

// ── ข้อความ ──
function money(value) {
  return Number(value || 0).toLocaleString(DATE_LOCALE, { maximumFractionDigits: 0 });
}

function escapeHtml(s) {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

/** ตัวหนาส่วนที่ตรงคำค้น — escape ก่อนเสมอ (ชื่อทริปมาจากแอดมิน แต่อย่าไว้ใจ v-html) */
function highlight(text) {
  const safe = escapeHtml(text);
  const q = escapeHtml(term.value);
  if (!q) return safe;
  const at = safe.toLowerCase().indexOf(q.toLowerCase());
  if (at < 0) return safe;
  return `${safe.slice(0, at)}<mark class="sdp-mark">${safe.slice(at, at + q.length)}</mark>${safe.slice(at + q.length)}`;
}

onMounted(() => {
  loadDiscover();
  nextTick(measureChips);
});

onBeforeUnmount(() => {
  clearTimeout(liveTimer);
  resizeObserver?.disconnect();
});
</script>

<style scoped>
.sdp {
  font-family: var(--font-anuphan);
}

.sdp-section + .sdp-section {
  margin-top: 1.25rem;
}
.sdp-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 0.625rem;
}
.sdp-title {
  font-size: 1rem;
  font-weight: 800;
  color: var(--color-text-dark);
}
.sdp-icon-btn {
  flex-shrink: 0;
  width: 2rem;
  height: 2rem;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 9999px;
  color: var(--color-text-dark);
  transition: background-color 0.15s ease, color 0.15s ease;
}
.sdp-icon-btn:hover {
  background: var(--color-sand);
  color: var(--color-accent);
}

/* ── ชิปคำค้น ── */
.sdp-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
/* แถวเดียว: ความสูงชิป (2rem) — ที่เหลือซ่อนไว้จนกดลูกศร */
.sdp-chips--clamped {
  max-height: 2rem;
  overflow: hidden;
}
.sdp-chip {
  height: 2rem;
  max-width: 14rem;
  padding: 0 0.8rem;
  border-radius: 9999px;
  background: rgb(0 0 0 / 0.045);
  color: var(--color-text-dark);
  font-size: 13.5px;
  font-weight: 500;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: background-color 0.15s ease, color 0.15s ease;
}
.sdp-chip:hover {
  background: var(--color-accent-tint);
  color: var(--color-accent);
}

/* ── การ์ดอันดับ ── */
.sdp-boards {
  display: grid;
  gap: 0.875rem;
  margin-top: 1.25rem;
}
@media (min-width: 768px) {
  .sdp-boards--two {
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
  }
}
.sdp-board {
  border: 1px solid rgb(0 0 0 / 0.07);
  border-radius: 1rem;
  padding: 0.8rem 0.75rem 0.4rem;
  /* หัวการ์ดไล่จากเสจของแบรนด์ลงขาว (แบบ Klook แต่สีเรา) */
  background: linear-gradient(180deg, var(--color-accent-tint) 0, #fff 4.5rem);
}
.sdp-board-title {
  font-size: 0.9375rem;
  font-weight: 800;
  color: var(--color-text-dark);
  padding: 0 0.25rem 0.5rem;
}

.sdp-rank {
  display: flex;
  align-items: flex-start;
  gap: 0.7rem;
  padding: 0.375rem 0.25rem;
  border-radius: 0.875rem;
  transition: background-color 0.15s ease;
}
.sdp-rank + .sdp-rank {
  margin-top: 0.125rem;
}
.sdp-rank:hover {
  background: rgb(0 0 0 / 0.03);
}
.sdp-rank:hover .sdp-rank-title {
  color: var(--color-accent);
}
.sdp-rank-title {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  font-size: 14px;
  font-weight: 700;
  line-height: 1.35;
  color: var(--color-text-dark);
  transition: color 0.15s ease;
}

.sdp-thumb-wrap {
  position: relative;
  flex-shrink: 0;
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 0.625rem;
  overflow: hidden;
  background: var(--color-sand);
}
.sdp-thumb {
  width: 2.75rem;
  height: 2.75rem;
  object-fit: cover;
  flex-shrink: 0;
  border-radius: 0.625rem;
}
.sdp-thumb--sm {
  width: 2.5rem;
  height: 2.5rem;
  background: var(--color-sand);
}
.sdp-thumb--empty {
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--color-text-muted);
}
.sdp-rank-no {
  position: absolute;
  top: 0;
  left: 0;
  min-width: 1.125rem;
  height: 1.2rem;
  padding: 0 0.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  border-bottom-right-radius: 0.4rem;
  background: var(--color-accent);
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  line-height: 1;
}

.sdp-price {
  flex-shrink: 0;
  font-size: 13.5px;
  font-weight: 700;
  color: var(--color-accent);
  font-variant-numeric: tabular-nums;
}

/* ── ผลค้นหาสด ── */
.sdp-row {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  width: 100%;
  padding: 0.4rem 0.6rem;
  border-radius: 0.875rem;
  text-align: left;
  transition: background-color 0.15s ease;
}
.sdp-row:hover {
  background: rgb(0 0 0 / 0.04);
}
.sdp-row--query {
  font-size: 14px;
  font-weight: 700;
  color: var(--color-text-dark);
}
.sdp-row-ico {
  width: 2.5rem;
  height: 2.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--color-accent);
}
.sdp :deep(.sdp-mark) {
  background: transparent;
  color: var(--color-accent);
}
</style>
