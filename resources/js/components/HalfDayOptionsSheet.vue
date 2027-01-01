<template>
  <!--
    หน้าตัวเลือกทัวร์ครึ่งวันแบบ Klook: วันที่ · ภาษาไกด์ · รอบเวลา · แพ็กเกจ · วิธีออกเดินทาง
    → ราคา + "เพิ่มผู้เดินทาง" (ไปหน้าจองของรอบที่เลือก) เดสก์ท็อปเป็นกล่องกลางจอ มือถือเป็นแผ่นจากด้านล่าง
    แพ็กเกจ = ทริปอื่นในกลุ่มเดียวกัน (trip.packages) กดแล้วโหลดรอบของทริปนั้นมาแทน
  -->
  <Teleport to="body">
    <Transition name="hdo">
      <div v-if="open" class="hdo-root fixed inset-0 z-[130] flex items-end sm:items-center justify-center" role="dialog" aria-modal="true">
        <div class="absolute inset-0 bg-black/45" @click="emit('close')"></div>

        <div class="hdo-panel relative bg-white w-full sm:max-w-[780px] rounded-t-[1.75rem] sm:rounded-[1.75rem] max-h-[92vh] flex flex-col overflow-hidden">
          <!-- หัว -->
          <div class="flex items-start gap-4 px-5 sm:px-8 pt-5 sm:pt-7 pb-3">
            <h2 class="flex-1 min-w-0 text-lg sm:text-2xl font-black text-[var(--color-text-dark)] leading-snug">
              {{ activeTrip?.title }}
            </h2>
            <button type="button" class="hdo-close" :aria-label="$t('ปิด')" @click="emit('close')">
              <span class="material-symbols-rounded text-[26px]">close</span>
            </button>
          </div>

          <div class="flex-1 overflow-y-auto overscroll-contain px-5 sm:px-8 pb-6">
            <!-- ป้ายข้อเท็จจริง: นโยบายยกเลิกจริง + ระยะเวลา -->
            <div class="space-y-2 mb-6">
              <p v-if="cancelSummary" class="flex items-center gap-2.5 text-[15px] font-bold text-[var(--color-success,#0f766e)]">
                <span class="material-symbols-rounded text-[22px]">check_circle</span>
                {{ cancelSummary }}
              </p>
              <p v-if="hoursLabel" class="flex items-center gap-2.5 text-[15px] font-bold text-[var(--color-text-dark)]">
                <span class="material-symbols-rounded text-[22px]">schedule</span>
                {{ $t('ระยะเวลา {v}', { v: hoursLabel }) }}
              </p>
            </div>

            <div v-if="loading" class="py-10 text-center">
              <div class="w-8 h-8 border-4 border-gray-200 border-t-[var(--color-accent)] rounded-full animate-spin mx-auto mb-3"></div>
              <p class="text-sm font-bold text-[var(--color-text-muted)]">{{ $t('กำลังค้นหารอบเดินทาง...') }}</p>
            </div>

            <template v-else>
              <!-- วันที่ + ภาษาไกด์ -->
              <div class="grid gap-3 mb-7" :class="languages.length ? 'sm:grid-cols-2' : ''">
                <div class="relative">
                  <button type="button" class="hdo-field w-full" :class="{ 'is-open': calendarOpen }" @click="calendarOpen = !calendarOpen">
                    <span class="material-symbols-rounded text-[24px] text-[var(--color-text-dark)]">calendar_month</span>
                    <span class="font-extrabold text-[var(--color-text-dark)]">{{ $t('เลือกวันที่') }}</span>
                    <span class="ml-auto font-bold text-[var(--color-text-mid)] truncate">{{ selectedDate ? formatDay(selectedDate) : $t('ยังไม่ได้เลือก') }}</span>
                    <span class="material-symbols-rounded text-[22px] text-[var(--color-text-muted)] transition-transform" :class="{ 'rotate-180': calendarOpen }">expand_more</span>
                  </button>

                  <!-- ปฏิทินเล็ก: แตะได้เฉพาะวันที่มีรอบว่าง -->
                  <div v-if="calendarOpen" class="hdo-calendar">
                    <div class="flex items-center justify-between mb-2">
                      <button type="button" class="hdo-nav" :disabled="!canPrevMonth" @click="shiftMonth(-1)">
                        <span class="material-symbols-rounded">chevron_left</span>
                      </button>
                      <span class="font-extrabold text-[var(--color-text-dark)]">{{ monthTitle }}</span>
                      <button type="button" class="hdo-nav" :disabled="!canNextMonth" @click="shiftMonth(1)">
                        <span class="material-symbols-rounded">chevron_right</span>
                      </button>
                    </div>
                    <div class="grid grid-cols-7 gap-1 text-center">
                      <span v-for="w in weekdays" :key="w" class="text-[11px] font-bold text-[var(--color-text-muted)] py-1">{{ w }}</span>
                      <span v-for="n in leadingBlanks" :key="'b' + n"></span>
                      <button
                        v-for="day in monthDays"
                        :key="day.iso"
                        type="button"
                        class="hdo-day"
                        :class="{
                          'is-selected': day.iso === selectedDate,
                          'is-open': day.state === 'open',
                          'is-full': day.state === 'full',
                        }"
                        :disabled="day.state !== 'open'"
                        @click="pickDate(day.iso)"
                      >
                        <span>{{ day.n }}</span>
                        <small v-if="day.price" class="hdo-day-price">{{ shortPrice(day.price) }}</small>
                      </button>
                    </div>
                    <p v-if="!openDates.length" class="text-xs font-bold text-[var(--color-text-muted)] mt-3 text-center">
                      {{ $t('ยังไม่มีรอบเดินทางที่เปิดจอง') }}
                    </p>
                  </div>
                </div>

                <div v-if="languages.length" class="hdo-field relative">
                  <span class="material-symbols-rounded text-[24px] text-[var(--color-text-dark)]">record_voice_over</span>
                  <span class="font-extrabold text-[var(--color-text-dark)] shrink-0">{{ $t('ภาษาของไกด์ทัวร์') }}</span>
                  <template v-if="languages.length > 1">
                    <select v-model="guideLanguage" class="hdo-select" :aria-label="$t('ภาษาของไกด์ทัวร์')">
                      <option v-for="code in languages" :key="code" :value="code">{{ guideLanguageLabel(code) }}</option>
                    </select>
                    <span class="material-symbols-rounded text-[22px] text-[var(--color-text-muted)] pointer-events-none">expand_more</span>
                  </template>
                  <span v-else class="ml-auto font-bold text-[var(--color-text-mid)] truncate">{{ guideLanguageLabel(languages[0]) }}</span>
                </div>
              </div>

              <!-- รอบเวลา -->
              <section class="mb-7">
                <h3 class="hdo-heading">{{ $t('รอบเวลา') }}</h3>
                <div v-if="!selectedDate" class="hdo-hint">{{ $t('เลือกวันที่ก่อน แล้วรอบเวลาของวันนั้นจะขึ้นตรงนี้') }}</div>
                <div v-else class="flex flex-wrap gap-3">
                  <button
                    v-for="(round, i) in roundsOfDay"
                    :key="round.id"
                    type="button"
                    class="hdo-chip"
                    :class="{ 'is-selected': round.id === selectedRoundId }"
                    :disabled="!roundOpen(round)"
                    @click="selectedRoundId = round.id"
                  >
                    <span class="tabular-nums">{{ roundLabel(round, i) }}</span>
                    <small v-if="roundNote(round)" class="hdo-chip-note">{{ roundNote(round) }}</small>
                  </button>
                </div>
              </section>

              <!-- แพ็กเกจ (ทริปในกลุ่มเดียวกัน) -->
              <section v-if="packages.length > 1" class="mb-7">
                <h3 class="hdo-heading">{{ $t('แพ็กเกจ') }}</h3>
                <div class="flex flex-wrap gap-3">
                  <button
                    v-for="pkg in packages"
                    :key="pkg.slug"
                    type="button"
                    class="hdo-chip"
                    :class="{ 'is-selected': pkg.slug === activeTrip?.slug }"
                    :disabled="switching"
                    @click="switchPackage(pkg)"
                  >
                    <span>{{ pkg.label }}</span>
                    <small v-if="pkg.from_price" class="hdo-chip-note">{{ $t('เริ่ม ฿{v}', { v: Number(pkg.from_price).toLocaleString() }) }}</small>
                  </button>
                </div>
              </section>

              <!-- วิธีออกเดินทาง -->
              <section v-if="pickupMethods.length" class="mb-2">
                <h3 class="hdo-heading">{{ $t('วิธีออกเดินทาง') }}</h3>
                <div class="flex flex-wrap gap-3">
                  <button
                    v-for="m in pickupMethods"
                    :key="m.key"
                    type="button"
                    class="hdo-chip"
                    :class="{ 'is-selected': m.key === pickupMethod }"
                    @click="pickupMethod = m.key"
                  >
                    <span class="inline-flex items-center gap-1.5">
                      <span class="material-symbols-rounded text-[20px]">{{ m.icon }}</span>{{ m.label }}
                    </span>
                  </button>
                </div>
                <p v-if="pickupNote" class="hdo-hint mt-3">{{ pickupNote }}</p>
              </section>
            </template>
          </div>

          <!-- ท้าย: ราคา + เพิ่มผู้เดินทาง -->
          <div class="border-t border-gray-100 px-5 sm:px-8 py-4 pb-[calc(1rem+env(safe-area-inset-bottom))] flex items-center gap-4">
            <div class="flex-1 min-w-0 text-right">
              <p v-if="!selectedRound && price" class="text-[11px] font-bold text-[var(--color-text-muted)] leading-none mb-1">{{ $t('เริ่มต้น / ท่าน') }}</p>
              <p class="text-2xl sm:text-3xl font-black text-[var(--color-text-dark)] tracking-tight tabular-nums">
                <template v-if="price">{{ $t('฿{toLocaleString}', { toLocaleString: price.toLocaleString() }) }}</template>
              </p>
              <p v-if="selectedRound && price" class="text-[11px] font-bold text-[var(--color-text-muted)] leading-none mt-1">{{ $t('/ ท่าน') }}</p>
            </div>
            <button type="button" class="hdo-cta" :disabled="!canContinue" @click="continueToBooking">
              {{ $t('เพิ่มผู้เดินทาง') }}
            </button>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { $t, DATE_LOCALE, LOCALE } from '@/i18n';
import api from '../lib/axios';
import { tripHoursLabel, guideLanguageLabel } from '../lib/tripDuration';
import { hasAvailableSeats, hasScheduleDeparted, bookableSeats, scheduleFromPrice } from '../lib/scheduleHelpers';
import { isHotelPickup } from '../lib/pickupZone';
import { displayYear, MONTHS_LONG } from '../lib/thaiDate';

const props = defineProps({
  open: { type: Boolean, default: false },
  trip: { type: Object, required: true },
  schedules: { type: Array, default: () => [] },
  // รอบที่เลือกไว้แล้วบนหน้าทริป — เปิดมาแล้วเลือกให้ต่อเลย
  initialScheduleId: { type: [Number, String], default: null },
});
const emit = defineEmits(['close']);
const router = useRouter();

// ทริปที่กำลังดู (เปลี่ยนเมื่อกดแพ็กเกจอื่น) + รอบของมัน — เก็บของแต่ละแพ็กเกจไว้ ไม่โหลดซ้ำ
const activeTrip = ref(props.trip);
const activeSchedules = ref(props.schedules);
const cache = new Map();
const loading = ref(false);
const switching = ref(false);

const selectedDate = ref(null);
const selectedRoundId = ref(null);
const guideLanguage = ref(null);
const pickupMethod = ref(null);
const calendarOpen = ref(false);
const monthCursor = ref(null); // 'YYYY-MM'

const packages = computed(() => (Array.isArray(props.trip?.packages) ? props.trip.packages : []));
const hoursLabel = computed(() => tripHoursLabel(activeTrip.value));
const cancelSummary = computed(() => activeTrip.value?.cancellation_policy?.summary || props.trip?.cancellation_policy?.summary || '');
const languages = computed(() => (Array.isArray(activeTrip.value?.guide_languages) ? activeTrip.value.guide_languages : []));

// รอบที่ขายได้ในหน้านี้ = ยังไม่ออก ไม่ใช่รอบเหมา/ส่วนตัว
const sellable = computed(() => (activeSchedules.value || [])
  .filter((s) => !s.is_charter && !s.is_private && !hasScheduleDeparted(s)));

function roundOpen(s) {
  return hasAvailableSeats(s) && !hasScheduleDeparted(s) && !s.is_charter;
}

function dateOf(s) {
  return String(s?.departure_date || '').slice(0, 10);
}

const openDates = computed(() => [...new Set(sellable.value.filter(roundOpen).map(dateOf))].sort());
const allDates = computed(() => [...new Set(sellable.value.map(dateOf))].sort());

// รับที่โรงแรม = จ่ายราคาของรอบ · ขึ้นที่จุดนัดรับ = จ่ายราคาของจุด (เริ่มที่จุดถูกสุด)
function roundPrice(s) {
  return pickupMethod.value === 'hotel' ? Number(s.price || 0) : scheduleFromPrice(s).price;
}

// ราคาต่ำสุดของวัน — โชว์ใต้เลขวันในปฏิทินแบบ Klook
const minPriceByDate = computed(() => {
  const map = {};
  sellable.value.filter(roundOpen).forEach((s) => {
    const p = roundPrice(s);
    const d = dateOf(s);
    if (p > 0 && (!map[d] || p < map[d])) map[d] = p;
  });
  return map;
});

const roundsOfDay = computed(() => sellable.value
  .filter((s) => dateOf(s) === selectedDate.value)
  .sort((a, b) => String(a.departs_at || '').localeCompare(String(b.departs_at || '')) || a.id - b.id));

const selectedRound = computed(() => roundsOfDay.value.find((s) => s.id === selectedRoundId.value) || null);

function hhmm(value) {
  const m = String(value || '').match(/(\d{2}):(\d{2})/);
  return m ? `${m[1]}:${m[2]}` : '';
}

function roundLabel(round, index) {
  if (round.time_label) return round.time_label.replace('–', ' – ');
  const start = hhmm(String(round.departs_at || '').slice(11));
  if (start) return round.return_time ? `${start} – ${hhmm(round.return_time)}` : start;
  return $t('รอบ {v}', { v: index + 1 });
}

function roundNote(round) {
  if (!roundOpen(round)) return $t('เต็ม');
  const left = bookableSeats(round);
  return left <= 5 ? $t('เหลือ {n} ที่', { n: left }) : '';
}

// ── วิธีออกเดินทาง: รับที่โรงแรม (ทริปโหมดโรงแรม) และ/หรือ จุดนัดรับ (รอบมีจุดรับ) ──
const pickupMethods = computed(() => {
  const list = [];
  if (isHotelPickup(activeTrip.value)) list.push({ key: 'hotel', icon: 'hotel', label: $t('บริการรับที่โรงแรม') });
  const round = selectedRound.value || roundsOfDay.value[0];
  const hasPoints = round
    ? (round.pickup_points || []).length > 0
    : sellable.value.some((s) => (s.pickup_points || []).length > 0);
  if (hasPoints) list.push({ key: 'point', icon: 'location_on', label: $t('ไปที่จุดนัดรับ') });
  return list;
});

const pickupNote = computed(() => {
  if (pickupMethod.value === 'hotel') {
    return activeTrip.value?.pickup_outside_fee != null
      ? $t('ปักหมุดโรงแรมในขั้นตอนถัดไป · นอกเขตรับฟรีมีค่ารับเพิ่ม ฿{v}', { v: Number(activeTrip.value.pickup_outside_fee).toLocaleString() })
      : $t('ปักหมุดโรงแรมในขั้นตอนถัดไป ระบบตรวจว่าอยู่ในเขตที่รับได้');
  }
  if (pickupMethod.value === 'point') return $t('เลือกจุดนัดรับในขั้นตอนถัดไป');
  return '';
});

watch(pickupMethods, (list) => {
  if (!list.some((m) => m.key === pickupMethod.value)) pickupMethod.value = list[0]?.key || null;
}, { immediate: true });

const price = computed(() => {
  if (selectedRound.value && roundPrice(selectedRound.value)) return roundPrice(selectedRound.value);
  if (selectedDate.value && minPriceByDate.value[selectedDate.value]) return minPriceByDate.value[selectedDate.value];
  const prices = Object.values(minPriceByDate.value);
  if (prices.length) return Math.min(...prices);
  return Number(activeTrip.value?.min_price ?? activeTrip.value?.price_per_person ?? 0);
});

const canContinue = computed(() => Boolean(selectedRound.value && roundOpen(selectedRound.value) && !switching.value));

// ── ปฏิทินเล็ก ──
function parseIso(iso) {
  const [y, m, d] = iso.split('-').map(Number);
  return { y, m, d };
}

const months = computed(() => [...new Set(allDates.value.map((d) => d.slice(0, 7)))]);
const canPrevMonth = computed(() => months.value.length && monthCursor.value > months.value[0]);
const canNextMonth = computed(() => months.value.length && monthCursor.value < months.value[months.value.length - 1]);

function shiftMonth(step) {
  const { y, m } = parseIso(`${monthCursor.value}-01`);
  const next = new Date(Date.UTC(y, m - 1 + step, 1));
  monthCursor.value = next.toISOString().slice(0, 7);
}

const monthTitle = computed(() => {
  if (!monthCursor.value) return '';
  const { y, m } = parseIso(`${monthCursor.value}-01`);
  return `${MONTHS_LONG[m - 1]} ${displayYear(y)}`;
});

const weekdays = computed(() => {
  const fmt = new Intl.DateTimeFormat(DATE_LOCALE, { weekday: 'narrow', timeZone: 'UTC' });
  // 2023-01-01 เป็นวันอาทิตย์
  return Array.from({ length: 7 }, (_, i) => fmt.format(new Date(Date.UTC(2023, 0, 1 + i))));
});

const leadingBlanks = computed(() => {
  if (!monthCursor.value) return 0;
  const { y, m } = parseIso(`${monthCursor.value}-01`);
  return new Date(Date.UTC(y, m - 1, 1)).getUTCDay();
});

const monthDays = computed(() => {
  if (!monthCursor.value) return [];
  const { y, m } = parseIso(`${monthCursor.value}-01`);
  const count = new Date(Date.UTC(y, m, 0)).getUTCDate();
  const open = new Set(openDates.value);
  const any = new Set(allDates.value);
  return Array.from({ length: count }, (_, i) => {
    const iso = `${monthCursor.value}-${String(i + 1).padStart(2, '0')}`;
    return {
      iso,
      n: i + 1,
      state: open.has(iso) ? 'open' : any.has(iso) ? 'full' : 'none',
      price: open.has(iso) ? minPriceByDate.value[iso] : null,
    };
  });
});

function shortPrice(value) {
  const n = Number(value || 0);
  return n >= 10000 ? `${Math.round(n / 1000)}k` : n.toLocaleString();
}

function formatDay(iso) {
  const { y, m, d } = parseIso(iso);
  return new Intl.DateTimeFormat(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' })
    .format(new Date(Date.UTC(y, m - 1, d)))
    + (y !== new Date().getFullYear() ? ` ${displayYear(y)}` : '');
}

function pickDate(iso) {
  selectedDate.value = iso;
  calendarOpen.value = false;
}

// เปลี่ยนวัน → เลือกรอบแรกที่ยังว่างให้เลย (วันละรอบเดียวก็ไม่ต้องกดซ้ำ)
watch([selectedDate, activeSchedules], () => {
  if (selectedRound.value && roundOpen(selectedRound.value)) return;
  selectedRoundId.value = roundsOfDay.value.find(roundOpen)?.id ?? null;
});

watch(selectedDate, (iso) => {
  if (iso) monthCursor.value = iso.slice(0, 7);
});

// ภาษาไกด์เริ่มต้น = ภาษาหน้าเว็บถ้าไกด์พูดได้ ไม่งั้นภาษาแรกของทริป
watch(languages, (list) => {
  if (list.includes(guideLanguage.value)) return;
  guideLanguage.value = list.includes(LOCALE) ? LOCALE : (list[0] || null);
}, { immediate: true });

function resetSelection(preferDate = null, preferRoundId = null) {
  const preferred = preferRoundId != null
    ? sellable.value.find((s) => String(s.id) === String(preferRoundId))
    : null;
  if (preferred) {
    selectedDate.value = dateOf(preferred);
    selectedRoundId.value = preferred.id;
  } else if (preferDate && openDates.value.includes(preferDate)) {
    selectedDate.value = preferDate;
    selectedRoundId.value = null;
  } else {
    selectedDate.value = openDates.value[0] || null;
    selectedRoundId.value = null;
  }
  // watch ของ selectedDate เลือกรอบแรกที่ว่างให้เมื่อยังไม่มี
  if (selectedRoundId.value == null) selectedRoundId.value = roundsOfDay.value.find(roundOpen)?.id ?? null;
  monthCursor.value = (selectedDate.value || allDates.value[0] || new Date().toISOString().slice(0, 10)).slice(0, 7);
}

async function loadTrip(slug) {
  if (cache.has(slug)) return cache.get(slug);
  const res = await api.get(`/trips/${slug}`);
  const trip = res.data?.data || {};
  let rounds = Array.isArray(trip.schedules) ? trip.schedules : [];
  if (!rounds.length || !rounds.every((s) => 'vehicle' in s)) {
    const r = await api.get(`/trips/${slug}/schedules`);
    rounds = r.data?.data || [];
  }
  const entry = { trip, schedules: rounds };
  cache.set(slug, entry);
  return entry;
}

async function switchPackage(pkg) {
  if (!pkg?.slug || pkg.slug === activeTrip.value?.slug) return;
  const keepDate = selectedDate.value;
  switching.value = true;
  loading.value = true;
  try {
    const entry = await loadTrip(pkg.slug);
    activeTrip.value = entry.trip;
    activeSchedules.value = entry.schedules;
    resetSelection(keepDate);
  } catch {
    // โหลดไม่ได้ — อยู่แพ็กเกจเดิม
  } finally {
    switching.value = false;
    loading.value = false;
  }
}

function continueToBooking() {
  if (!canContinue.value) return;
  const query = {};
  if (guideLanguage.value && languages.value.length) query.guide_language = guideLanguage.value;
  if (pickupMethod.value && pickupMethods.value.length > 1) query.pickup = pickupMethod.value;
  emit('close');
  router.push({ path: `/booking/${selectedRound.value.id}`, query });
}

// Esc ปิด + ล็อกการเลื่อนหน้าข้างหลังระหว่างเปิด
function onKey(e) {
  if (e.key === 'Escape') emit('close');
}
function lockPage(on) {
  if (typeof document === 'undefined') return;
  document.body.style.overflow = on ? 'hidden' : '';
  if (on) document.addEventListener('keydown', onKey);
  else document.removeEventListener('keydown', onKey);
}
onBeforeUnmount(() => lockPage(false));

// เปิดใหม่ทุกครั้ง: เริ่มที่ทริปของหน้า + รอบที่หน้าเลือกไว้
watch(() => props.open, (isOpen) => {
  lockPage(isOpen);
  if (!isOpen) return;
  cache.set(props.trip.slug, { trip: props.trip, schedules: props.schedules });
  activeTrip.value = props.trip;
  activeSchedules.value = props.schedules;
  calendarOpen.value = false;
  resetSelection(null, props.initialScheduleId);
}, { immediate: true });

// หน้าทริปดึงรอบใหม่ทุก 25 วิ — ตามมาด้วยถ้ายังดูแพ็กเกจของหน้าอยู่
watch(() => props.schedules, (rounds) => {
  if (activeTrip.value?.slug === props.trip?.slug) activeSchedules.value = rounds;
});
</script>

<style scoped>
.hdo-panel {
  box-shadow: 0 -8px 40px rgba(15, 23, 42, 0.12);
}
.hdo-close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  border-radius: 999px;
  color: var(--color-text-dark);
  flex-shrink: 0;
}
.hdo-close:hover {
  background: var(--color-sand);
}
.hdo-field {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  min-height: 60px;
  padding: 0 1.1rem;
  border: 1px solid #e5e7eb;
  border-radius: 1rem;
  background: #fff;
  text-align: left;
}
.hdo-field.is-open,
button.hdo-field:hover {
  border-color: var(--color-accent);
}
.hdo-select {
  margin-left: auto;
  min-width: 0;
  appearance: none;
  background: transparent;
  border: 0;
  font-weight: 700;
  color: var(--color-text-mid);
  text-align: right;
  padding-right: 0.25rem;
  cursor: pointer;
}
.hdo-select:focus {
  outline: none;
}
.hdo-calendar {
  position: absolute;
  z-index: 5;
  top: calc(100% + 0.5rem);
  left: 0;
  width: min(100%, 360px);
  min-width: 300px;
  padding: 0.9rem;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 1.1rem;
  box-shadow: 0 12px 32px rgba(15, 23, 42, 0.12);
}
.hdo-nav {
  width: 34px;
  height: 34px;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: var(--color-text-dark);
}
.hdo-nav:disabled {
  opacity: 0.3;
}
.hdo-nav:not(:disabled):hover {
  background: var(--color-sand);
}
.hdo-day {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  border-radius: 0.7rem;
  font-weight: 700;
  font-size: 14px;
  color: #c4c7cc;
  line-height: 1.1;
}
.hdo-day.is-open {
  color: var(--color-text-dark);
}
.hdo-day.is-open:hover {
  background: var(--color-sand);
}
.hdo-day.is-full span {
  text-decoration: line-through;
}
.hdo-day.is-selected {
  background: var(--color-accent);
  color: #fff;
}
.hdo-day-price {
  font-size: 10px;
  font-weight: 700;
  color: var(--color-accent);
}
.hdo-day.is-selected .hdo-day-price {
  color: #fff;
}
.hdo-heading {
  font-size: 1.15rem;
  font-weight: 900;
  color: var(--color-text-dark);
  margin-bottom: 0.9rem;
}
.hdo-hint {
  font-size: 13px;
  font-weight: 600;
  color: var(--color-text-muted);
}
.hdo-chip {
  display: inline-flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.15rem;
  min-height: 56px;
  justify-content: center;
  padding: 0.6rem 1.3rem;
  border: 1px solid #e5e7eb;
  border-radius: 1rem;
  background: #fff;
  font-size: 16px;
  font-weight: 800;
  color: var(--color-text-dark);
  text-align: left;
  transition: border-color 0.15s, background-color 0.15s, color 0.15s;
}
.hdo-chip:not(:disabled):hover {
  border-color: var(--color-accent);
}
.hdo-chip.is-selected {
  border-color: var(--color-accent);
  background: var(--color-accent-tint);
  color: var(--color-accent);
}
.hdo-chip:disabled {
  color: #b8bcc3;
  background: #f8f8f8;
  cursor: not-allowed;
}
.hdo-chip:disabled > span:first-child {
  text-decoration: line-through;
}
.hdo-chip-note {
  font-size: 11px;
  font-weight: 700;
  color: var(--color-text-muted);
}
.hdo-chip.is-selected .hdo-chip-note {
  color: var(--color-accent);
}
.hdo-cta {
  flex-shrink: 0;
  min-width: 46%;
  padding: 1rem 1.5rem;
  border-radius: 1rem;
  background: var(--color-accent);
  color: #fff;
  font-size: 1.1rem;
  font-weight: 900;
  transition: opacity 0.15s, transform 0.15s;
}
.hdo-cta:not(:disabled):active {
  transform: scale(0.98);
}
.hdo-cta:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.hdo-enter-active,
.hdo-leave-active {
  transition: opacity 0.2s ease;
}
.hdo-enter-active .hdo-panel,
.hdo-leave-active .hdo-panel {
  transition: transform 0.25s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.hdo-enter-from,
.hdo-leave-to {
  opacity: 0;
}
.hdo-enter-from .hdo-panel,
.hdo-leave-to .hdo-panel {
  transform: translateY(24px);
}
@media (max-width: 639px) {
  .hdo-enter-from .hdo-panel,
  .hdo-leave-to .hdo-panel {
    transform: translateY(100%);
  }
  .hdo-cta {
    min-width: 0;
    flex: 1;
  }
  .hdo-calendar {
    width: 100%;
    min-width: 0;
  }
}
</style>
