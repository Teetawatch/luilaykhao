<!--
  กล่องค้นหาที่พักชุมชน — ลอยทับขอบล่างของหัวหน้า (แบบเว็บจองที่พัก) แต่เป็นแถวเดียวบนจอใหญ่:
  ที่ไหน/ใกล้ทริปไหน | เช็คอิน–เช็คเอาต์ | ผู้เข้าพัก | ค้นหา

  ช่อง "ที่ไหน" พิมพ์ชื่อที่พัก ชุมชน จังหวัด หรือชื่อทริปก็ได้ และมีรายการทริปให้แตะ:
  ทริปที่ลูกค้าจองไว้ขึ้นก่อน แตะ "คืนก่อนไป" / "คืนที่กลับ" แล้วระบบเติมวันให้เองและค้นทันที
  (จองทริปไว้ = ผูกใบจองที่พักกับใบจองทริปด้วย booking ref)

  ไม่มีช่อง "จำนวนห้อง" — เซิร์ฟเวอร์คิดจำนวนห้องจากจำนวนคนเอง (StayAvailabilityService::roomOffer)
-->
<template>
  <div ref="rootEl" class="ssc" data-testid="stay-search-card">
    <ServiceTabs class="ssc__tabs" />

    <form class="ssc__row" @submit.prevent="submit">
      <!-- ── ที่ไหน / ใกล้ทริปไหน ─────────────────────────── -->
      <div class="ssc__cell ssc__cell--where">
        <div class="ssc__field" :class="{ 'is-open': open === 'where' }" @click="focusWhere">
          <span class="material-symbols-rounded ssc__icon">{{ state.trip ? 'hiking' : 'search' }}</span>
          <span class="min-w-0 flex-1">
            <span class="ssc__label">{{ state.trip ? $t('ใกล้ทริป') : $t('ที่ไหน') }}</span>
            <span v-if="state.trip" class="ssc__value flex items-center gap-1.5">
              <span class="truncate">{{ state.tripTitle || state.trip }}</span>
              <button type="button" class="ssc__x press" :aria-label="$t('ล้าง')" @click.stop="clearTrip">
                <span class="material-symbols-rounded icon-16">close</span>
              </button>
            </span>
            <input
              v-else
              ref="whereInput"
              v-model="state.q"
              type="search"
              class="ssc__input"
              :placeholder="$t('ชื่อที่พัก ชุมชน จังหวัด หรือชื่อทริป')"
              :aria-label="$t('ที่ไหน')"
              autocomplete="off"
              @focus="open = 'where'"
              @keydown.esc="open = ''"
            />
          </span>
        </div>

        <div v-if="open === 'where' && (myTrips.length || tripMatches.length)" class="ssc__pop ssc__pop--where" data-testid="stay-trip-panel">
          <template v-if="myTrips.length && !state.q">
            <p class="ssc__pop-head">{{ $t('ทริปที่คุณจองไว้') }}</p>
            <div v-for="t in myTrips" :key="t.booking_ref" class="ssc__trip">
              <div class="min-w-0">
                <p class="ssc__trip-title">{{ t.trip_title }}</p>
                <p class="ssc__trip-sub">{{ rangeLabel(t.departure_date, t.return_date) }}</p>
              </div>
              <div class="ssc__trip-actions">
                <button type="button" class="ssc__night press" :disabled="!nightBeforeOk(t.departure_date)"
                  @click="pickRound(t.trip_slug, t.trip_title, t.departure_date, t.return_date, 'before', t.booking_ref)">
                  {{ $t('คืนก่อนไป') }}
                </button>
                <button type="button" class="ssc__night press"
                  @click="pickRound(t.trip_slug, t.trip_title, t.departure_date, t.return_date, 'after', t.booking_ref)">
                  {{ $t('คืนที่กลับ') }}
                </button>
              </div>
            </div>
          </template>

          <template v-if="tripMatches.length">
            <p class="ssc__pop-head">{{ $t('ที่พักใกล้ทริป') }}</p>
            <div v-for="t in tripMatches" :key="t.slug">
              <button type="button" class="ssc__trip ssc__trip--btn" :aria-expanded="expanded === t.slug" @click="expanded = expanded === t.slug ? '' : t.slug">
                <span class="material-symbols-rounded ssc__trip-ico">hiking</span>
                <span class="min-w-0 flex-1 text-left">
                  <span class="ssc__trip-title block">{{ t.title }}</span>
                  <span class="ssc__trip-sub block">{{ t.rounds.length ? $t('{n} รอบที่กำลังจะออก', { n: t.rounds.length }) : $t('ยังไม่มีรอบที่เปิด') }}</span>
                </span>
                <span class="material-symbols-rounded icon-20 text-[var(--color-text-muted)] transition-transform" :class="{ 'rotate-180': expanded === t.slug }">expand_more</span>
              </button>
              <div v-if="expanded === t.slug" class="ssc__rounds">
                <div v-for="r in t.rounds" :key="r.id" class="ssc__round">
                  <span class="ssc__round-date">{{ rangeLabel(r.departure_date, r.return_date) }}</span>
                  <div class="ssc__trip-actions">
                    <button type="button" class="ssc__night press" :disabled="!nightBeforeOk(r.departure_date)"
                      @click="pickRound(t.slug, t.title, r.departure_date, r.return_date, 'before')">{{ $t('คืนก่อนไป') }}</button>
                    <button type="button" class="ssc__night press"
                      @click="pickRound(t.slug, t.title, r.departure_date, r.return_date, 'after')">{{ $t('คืนที่กลับ') }}</button>
                  </div>
                </div>
                <button type="button" class="ssc__any-date press" @click="pickTripOnly(t)">
                  {{ $t('ดูที่พักใกล้ทริปนี้ทั้งหมด (เลือกวันเอง)') }}
                </button>
              </div>
            </div>
          </template>
        </div>
      </div>

      <!-- ── วันที่ ──────────────────────────────────────── -->
      <div class="ssc__cell ssc__cell--dates">
        <button type="button" class="ssc__field ssc__field--dates" :class="{ 'is-open': open === 'dates' }" :aria-expanded="open === 'dates'" @click="toggle('dates')">
          <span class="ssc__half">
            <span class="material-symbols-rounded ssc__icon">login</span>
            <span class="min-w-0">
              <span class="ssc__label">{{ $t('เช็คอิน') }}</span>
              <span class="ssc__value" :class="{ 'is-empty': !state.checkIn }">{{ state.checkIn ? dateLabel(state.checkIn) : $t('เพิ่มวัน') }}</span>
              <span v-if="state.checkIn" class="ssc__sub">{{ weekday(state.checkIn) }}</span>
            </span>
          </span>
          <span class="ssc__divider" aria-hidden="true">
            <span v-if="nights" class="ssc__nights">{{ $t('{n} คืน', { n: nights }) }}</span>
          </span>
          <span class="ssc__half">
            <span class="material-symbols-rounded ssc__icon">logout</span>
            <span class="min-w-0">
              <span class="ssc__label">{{ $t('เช็คเอาต์') }}</span>
              <span class="ssc__value" :class="{ 'is-empty': !state.checkOut }">{{ state.checkOut ? dateLabel(state.checkOut) : $t('เพิ่มวัน') }}</span>
              <span v-if="state.checkOut" class="ssc__sub">{{ weekday(state.checkOut) }}</span>
            </span>
          </span>
        </button>
        <div v-if="open === 'dates'" class="ssc__pop ssc__pop--dates">
          <StayDateRangePicker
            v-model:check-in="state.checkIn"
            v-model:check-out="state.checkOut"
            :months="wide ? 2 : 1"
            :max-nights="maxNights"
            @done="open = ''"
          />
        </div>
      </div>

      <!-- ── ผู้เข้าพัก ───────────────────────────────────── -->
      <div class="ssc__cell ssc__cell--guests">
        <button type="button" class="ssc__field" :class="{ 'is-open': open === 'guests' }" :aria-expanded="open === 'guests'" @click="toggle('guests')">
          <span class="material-symbols-rounded ssc__icon">group</span>
          <span class="min-w-0 flex-1 text-left">
            <span class="ssc__label">{{ $t('ผู้เข้าพัก') }}</span>
            <span class="ssc__value">{{ $t('{n} คน', { n: state.guests }) }}</span>
          </span>
          <span class="material-symbols-rounded icon-20 text-[var(--color-text-muted)]">expand_more</span>
        </button>
        <div v-if="open === 'guests'" class="ssc__pop ssc__pop--guests">
          <div class="flex items-center justify-between gap-4">
            <div>
              <p class="text-[15px] font-extrabold text-[var(--color-text-dark)]">{{ $t('ผู้เข้าพัก') }}</p>
              <p class="text-[13px] text-[var(--color-text-muted)]">{{ $t('รวมเด็กด้วย ระบบจัดจำนวนห้องให้เอง') }}</p>
            </div>
            <div class="flex items-center gap-3">
              <button type="button" class="ssc__step press" :disabled="state.guests <= 1" :aria-label="$t('ลด')" @click="state.guests--">
                <span class="material-symbols-rounded icon-20">remove</span>
              </button>
              <span class="w-6 text-center text-lg font-black tabular-nums">{{ state.guests }}</span>
              <button type="button" class="ssc__step press" :disabled="state.guests >= 20" :aria-label="$t('เพิ่ม')" @click="state.guests++">
                <span class="material-symbols-rounded icon-20">add</span>
              </button>
            </div>
          </div>
          <button type="button" class="ssc__pop-done press" @click="open = ''">{{ $t('เสร็จ') }}</button>
        </div>
      </div>

      <button type="submit" class="ssc__go press" data-testid="stay-search-submit">
        <span class="material-symbols-rounded icon-22">search</span>
        <span>{{ $t('ค้นหา') }}</span>
      </button>
    </form>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { $t, DATE_LOCALE } from '@/i18n';
import ServiceTabs from '../ServiceTabs.vue';
import StayDateRangePicker from './StayDateRangePicker.vue';

const props = defineProps({
  /** reactive state ของหน้า { q, trip, tripTitle, booking, checkIn, checkOut, guests } — การ์ดแก้ตรงนี้เลย */
  state: { type: Object, required: true },
  trips: { type: Array, default: () => [] },
  myTrips: { type: Array, default: () => [] },
  maxNights: { type: Number, default: 14 },
});
const emit = defineEmits(['search']);

const rootEl = ref(null);
const whereInput = ref(null);
const open = ref('');
const expanded = ref('');
const wide = ref(typeof window !== 'undefined' && window.matchMedia('(min-width: 768px)').matches);

function parse(s) {
  const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d);
}
function ymd(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
function addDays(s, n) {
  const d = parse(s);
  d.setDate(d.getDate() + n);
  return ymd(d);
}
const today = ymd(new Date());

const dateFmt = new Intl.DateTimeFormat(DATE_LOCALE, { day: 'numeric', month: 'short', year: 'numeric' });
const shortFmt = new Intl.DateTimeFormat(DATE_LOCALE, { day: 'numeric', month: 'short' });
const wdFmt = new Intl.DateTimeFormat(DATE_LOCALE, { weekday: 'long' });
const dateLabel = (s) => dateFmt.format(parse(s));
const weekday = (s) => wdFmt.format(parse(s));
function rangeLabel(a, b) {
  if (!b || a === b) return dateFmt.format(parse(a));
  return `${shortFmt.format(parse(a))} – ${dateFmt.format(parse(b))}`;
}

const nights = computed(() => {
  if (!props.state.checkIn || !props.state.checkOut) return 0;
  return Math.round((parse(props.state.checkOut) - parse(props.state.checkIn)) / 86400000);
});

// ทริปที่ตรงคำที่พิมพ์ (ไม่พิมพ์ = ทั้งหมด)
const tripMatches = computed(() => {
  const q = (props.state.q || '').trim().toLowerCase();
  const list = q
    ? props.trips.filter((t) => `${t.title} ${t.province || ''}`.toLowerCase().includes(q))
    : props.trips;
  return list.slice(0, 8);
});

const nightBeforeOk = (dep) => addDays(dep, -1) >= today;

function pickRound(slug, title, dep, ret, which, bookingRef = '') {
  Object.assign(props.state, {
    q: '',
    trip: slug,
    tripTitle: title,
    booking: bookingRef,
    checkIn: which === 'before' ? addDays(dep, -1) : ret,
    checkOut: which === 'before' ? dep : addDays(ret, 1),
  });
  open.value = '';
  emit('search');
}

function pickTripOnly(t) {
  Object.assign(props.state, { q: '', trip: t.slug, tripTitle: t.title, booking: '' });
  open.value = 'dates';
}

function clearTrip() {
  Object.assign(props.state, { trip: '', tripTitle: '', booking: '' });
  nextTick(() => whereInput.value?.focus());
}

function focusWhere() {
  if (props.state.trip) {
    open.value = open.value === 'where' ? '' : 'where';
    return;
  }
  whereInput.value?.focus();
}

function toggle(name) {
  open.value = open.value === name ? '' : name;
}

function submit() {
  // เลือกเช็คอินแล้วยังไม่เลือกเช็คเอาต์ = ยังไม่ครบ เปิดปฏิทินค้างไว้
  if (props.state.checkIn && !props.state.checkOut) {
    open.value = 'dates';
    return;
  }
  open.value = '';
  emit('search');
}

function onDocDown(e) {
  if (open.value && rootEl.value && !rootEl.value.contains(e.target)) open.value = '';
}
let mq;
const onMq = (e) => { wide.value = e.matches; };
onMounted(() => {
  document.addEventListener('mousedown', onDocDown);
  mq = window.matchMedia('(min-width: 768px)');
  mq.addEventListener?.('change', onMq);
});
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onDocDown);
  mq?.removeEventListener?.('change', onMq);
});
</script>

<style scoped>
.ssc {
  position: relative;
  border-radius: 1.75rem;
  background: #fff;
  border: 1px solid var(--color-sand-dark);
  box-shadow: 0 24px 48px -28px rgb(13 43 30 / 0.35);
  padding: 0.75rem;
}
@media (min-width: 768px) { .ssc { padding: 1rem 1.25rem 1.25rem; } }
.ssc__tabs { padding: 0.25rem 0.25rem 0.875rem; margin-bottom: 0.875rem; border-bottom: 1px solid var(--color-sand-dark); }

.ssc__row { display: grid; gap: 0.5rem; grid-template-columns: 1fr; }
@media (min-width: 768px) {
  .ssc__row { grid-template-columns: 1fr 1fr; }
  .ssc__cell--where { grid-column: span 2; }
}
@media (min-width: 1024px) {
  .ssc__row { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1.55fr) minmax(0, 0.85fr) auto; gap: 0.5rem; }
  .ssc__cell--where { grid-column: auto; }
}
.ssc__cell { position: relative; min-width: 0; }

.ssc__field {
  display: flex; width: 100%; align-items: center; gap: 0.75rem;
  min-height: 4.25rem; padding: 0.65rem 1rem;
  border-radius: 1.15rem; border: 1.5px solid var(--color-sand-dark); background: #fff;
  text-align: left; cursor: pointer; transition: border-color 0.15s ease, background-color 0.15s ease;
}
.ssc__field:hover { border-color: #d5ddd7; }
.ssc__field.is-open, .ssc__field:focus-within { border-color: var(--color-accent); background: #fbfdfb; }
.ssc__field--dates { padding: 0.5rem 0.75rem; gap: 0; }
.ssc__half { display: flex; flex: 1 1 0; min-width: 0; align-items: center; gap: 0.65rem; padding: 0.15rem 0.35rem; }
.ssc__divider { position: relative; align-self: stretch; width: 1px; margin: 0.35rem 0.5rem; background: var(--color-sand-dark); }
.ssc__nights {
  position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%);
  white-space: nowrap; padding: 0.1rem 0.5rem; border-radius: 999px;
  background: var(--color-accent-tint); color: var(--color-accent); font-size: 11px; font-weight: 800;
}
.ssc__icon { font-size: 22px; color: var(--color-accent); flex-shrink: 0; }
.ssc__label { display: block; font-size: 12px; font-weight: 700; color: var(--color-text-muted); line-height: 1.3; }
.ssc__value { display: block; font-size: 16px; font-weight: 800; color: var(--color-text-dark); line-height: 1.35; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ssc__value.is-empty { color: #9aaca1; font-weight: 700; }
.ssc__sub { display: block; font-size: 12px; font-weight: 600; color: var(--color-text-muted); line-height: 1.3; }
.ssc__input { width: 100%; border: 0; padding: 0; background: transparent; font-size: 16px; font-weight: 700; color: var(--color-text-dark); outline: none; }
.ssc__input::placeholder { color: #9aaca1; font-weight: 600; }
.ssc__input::-webkit-search-cancel-button { cursor: pointer; }
.ssc__x { display: inline-flex; height: 1.4rem; width: 1.4rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 999px; background: var(--color-sand); color: var(--color-text-mid); }

.ssc__go {
  display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem;
  min-height: 3.5rem; padding: 0 1.75rem; border-radius: 1.15rem;
  background: var(--color-accent); color: #fff; font-size: 16px; font-weight: 800;
  transition: background-color 0.15s ease;
}
.ssc__go:hover { background: var(--color-accent-mid); }
@media (min-width: 768px) { .ssc__go { grid-column: span 2; } }
@media (min-width: 1024px) { .ssc__go { grid-column: auto; min-height: 4.25rem; } }

.ssc__pop {
  position: absolute; z-index: 40; top: calc(100% + 0.5rem); left: 0;
  background: #fff; border: 1px solid var(--color-sand-dark); border-radius: 1.5rem;
  box-shadow: 0 24px 48px -20px rgb(13 43 30 / 0.3);
  animation: sscIn 0.18s ease-out both;
}
.ssc__pop--where { width: 100%; min-width: min(28rem, calc(100vw - 2rem)); max-height: 26rem; overflow-y: auto; padding: 0.5rem; }
.ssc__pop--dates { width: min(46rem, calc(100vw - 4rem)); }
.ssc__pop--guests { right: 0; left: auto; width: min(22rem, calc(100vw - 2rem)); padding: 1.25rem; }
@media (max-width: 767px) {
  .ssc__pop--dates { width: 100%; }
  .ssc__pop--guests { left: 0; right: auto; width: 100%; }
}
@media (min-width: 1024px) {
  .ssc__pop--dates { left: 50%; transform: translateX(-50%); animation-name: sscInCenter; }
}
@keyframes sscIn { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
@keyframes sscInCenter { from { opacity: 0; transform: translate(-50%, -4px); } to { opacity: 1; transform: translate(-50%, 0); } }

.ssc__pop-head { padding: 0.75rem 0.75rem 0.35rem; font-size: 12px; font-weight: 800; color: var(--color-text-muted); letter-spacing: 0.02em; }
.ssc__trip { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.65rem 0.75rem; border-radius: 1rem; }
.ssc__trip--btn { width: 100%; justify-content: flex-start; }
.ssc__trip--btn:hover { background: var(--color-sand); }
.ssc__trip-ico { display: inline-flex; height: 2.25rem; width: 2.25rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 0.8rem; background: var(--color-accent-tint); color: var(--color-accent); font-size: 20px; }
.ssc__trip-title { font-size: 14px; font-weight: 800; color: var(--color-text-dark); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ssc__trip-sub { font-size: 12px; font-weight: 600; color: var(--color-text-muted); }
.ssc__trip-actions { display: flex; flex-shrink: 0; gap: 0.35rem; }
.ssc__night { padding: 0.4rem 0.75rem; border-radius: 999px; border: 1.5px solid var(--color-accent); color: var(--color-accent); font-size: 12px; font-weight: 800; white-space: nowrap; }
.ssc__night:hover:not(:disabled) { background: var(--color-accent); color: #fff; }
.ssc__night:disabled { opacity: 0.35; cursor: default; }
.ssc__rounds { margin: 0 0.5rem 0.5rem 3.6rem; }
.ssc__round { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; padding: 0.5rem 0; border-top: 1px dashed var(--color-sand-dark); }
.ssc__round-date { font-size: 13px; font-weight: 700; color: var(--color-text-mid); }
.ssc__any-date { margin-top: 0.25rem; padding: 0.5rem 0; font-size: 13px; font-weight: 800; color: var(--color-accent); }
.ssc__step { display: inline-flex; height: 2.4rem; width: 2.4rem; align-items: center; justify-content: center; border-radius: 999px; border: 1.5px solid var(--color-sand-dark); color: var(--color-text-dark); }
.ssc__step:hover:not(:disabled) { border-color: var(--color-accent); color: var(--color-accent); }
.ssc__step:disabled { opacity: 0.3; }
.ssc__pop-done { margin-top: 1rem; width: 100%; padding: 0.7rem; border-radius: 999px; background: var(--color-accent); color: #fff; font-size: 14px; font-weight: 800; }
</style>
