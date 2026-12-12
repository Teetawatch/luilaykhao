<!--
  ปฏิทินเลือกช่วงเข้าพัก — คลิกแรก = เช็คอิน คลิกที่สอง = เช็คเอาต์ (แตะวันก่อนหน้าหรือวันเดิม = เริ่มใหม่)
  จอใหญ่โชว์สองเดือนข้างกัน จอเล็กเดือนเดียว วันที่ผ่านไปแล้วและวันที่เกินจำนวนคืนสูงสุดกดไม่ได้
  วันที่เป็นสตริง Y-m-d ของเครื่องลูกค้า (ไม่ผ่าน UTC — ดู reference_utc_date_in_spa)
-->
<template>
  <div class="drp" data-testid="stay-date-picker">
    <div class="drp__months" :class="{ 'drp__months--two': months > 1 }">
      <div v-for="(m, mi) in visibleMonths" :key="m.key" class="drp__month">
        <div class="drp__head">
          <button v-if="mi === 0" type="button" class="drp__nav press" :disabled="!canPrev" :aria-label="$t('เดือนก่อน')" @click="shift(-1)">
            <span class="material-symbols-rounded icon-20">chevron_left</span>
          </button>
          <span v-else class="drp__nav-spacer"></span>
          <p class="drp__title">{{ m.title }}</p>
          <button v-if="mi === visibleMonths.length - 1" type="button" class="drp__nav press" :disabled="!canNext" :aria-label="$t('เดือนถัดไป')" @click="shift(1)">
            <span class="material-symbols-rounded icon-20">chevron_right</span>
          </button>
          <span v-else class="drp__nav-spacer"></span>
        </div>
        <div class="drp__grid drp__grid--week" aria-hidden="true">
          <span v-for="w in weekdays" :key="w" class="drp__wd">{{ w }}</span>
        </div>
        <div class="drp__grid" role="grid">
          <span v-for="n in m.lead" :key="'l' + n"></span>
          <button
            v-for="d in m.days"
            :key="d.ymd"
            type="button"
            class="drp__day"
            :class="dayClass(d.ymd)"
            :disabled="isDisabled(d.ymd)"
            :aria-pressed="d.ymd === checkIn || d.ymd === checkOut"
            :aria-label="d.label"
            @click="pick(d.ymd)"
            @mouseenter="hover = d.ymd"
            @mouseleave="hover = ''"
          >
            <span class="drp__num">{{ d.n }}</span>
          </button>
        </div>
      </div>
    </div>

    <div class="drp__foot">
      <p class="drp__hint">
        <template v-if="checkIn && checkOut">{{ $t('{n} คืน', { n: nights }) }}</template>
        <template v-else-if="checkIn">{{ $t('เลือกวันเช็คเอาต์') }}</template>
        <template v-else>{{ $t('เลือกวันเช็คอิน') }}</template>
      </p>
      <div class="flex items-center gap-2">
        <button v-if="checkIn" type="button" class="drp__clear press" @click="clear">{{ $t('ล้าง') }}</button>
        <button type="button" class="drp__done press" :disabled="!!checkIn && !checkOut" @click="$emit('done')">{{ $t('เสร็จ') }}</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { $t, DATE_LOCALE } from '@/i18n';

const props = defineProps({
  checkIn: { type: String, default: '' },
  checkOut: { type: String, default: '' },
  months: { type: Number, default: 2 },
  maxNights: { type: Number, default: 14 },
  /** จองล่วงหน้าได้กี่วัน (ตรงกับ config stays.max_advance_days) */
  maxAdvanceDays: { type: Number, default: 365 },
});
const emit = defineEmits(['update:checkIn', 'update:checkOut', 'done']);

function ymd(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
function parse(s) {
  const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d);
}
function addDays(s, n) {
  const d = parse(s);
  d.setDate(d.getDate() + n);
  return ymd(d);
}

const today = ymd(new Date());
const lastDay = addDays(today, props.maxAdvanceDays);
const hover = ref('');

// เดือนแรกที่โชว์: เดือนของวันเช็คอิน (ถ้ามี) ไม่งั้นเดือนนี้
const start = parse(props.checkIn || today);
const cursor = ref(new Date(start.getFullYear(), start.getMonth(), 1));

const thisMonth = new Date(parse(today).getFullYear(), parse(today).getMonth(), 1);
const lastMonth = new Date(parse(lastDay).getFullYear(), parse(lastDay).getMonth(), 1);
const canPrev = computed(() => cursor.value > thisMonth);
const canNext = computed(() => {
  const end = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + props.months - 1, 1);
  return end < lastMonth;
});

function shift(n) {
  cursor.value = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + n, 1);
}

// หัวคอลัมน์ จันทร์–อาทิตย์ ตามภาษาของหน้า
const weekdays = Array.from({ length: 7 }, (_, i) =>
  new Date(2024, 0, 1 + i).toLocaleDateString(DATE_LOCALE, { weekday: 'narrow' }),
);

const labelFmt = new Intl.DateTimeFormat(DATE_LOCALE, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

const visibleMonths = computed(() =>
  Array.from({ length: props.months }, (_, i) => {
    const first = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + i, 1);
    const count = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    return {
      key: `${first.getFullYear()}-${first.getMonth()}`,
      title: first.toLocaleDateString(DATE_LOCALE, { month: 'long', year: 'numeric' }),
      lead: (first.getDay() + 6) % 7, // เริ่มสัปดาห์วันจันทร์
      days: Array.from({ length: count }, (_, k) => {
        const d = new Date(first.getFullYear(), first.getMonth(), k + 1);
        return { ymd: ymd(d), n: k + 1, label: labelFmt.format(d) };
      }),
    };
  }),
);

const selectingOut = computed(() => !!props.checkIn && !props.checkOut);
const nights = computed(() => {
  if (!props.checkIn || !props.checkOut) return 0;
  return Math.round((parse(props.checkOut) - parse(props.checkIn)) / 86400000);
});

function isDisabled(d) {
  if (d < today || d > lastDay) return true;
  // ระหว่างเลือกเช็คเอาต์ วันที่เกินจำนวนคืนสูงสุดกดไม่ได้ (วันก่อนเช็คอินยังกดได้ = เริ่มใหม่)
  if (selectingOut.value && d > addDays(props.checkIn, props.maxNights)) return true;
  return false;
}

function dayClass(d) {
  const end = props.checkOut || (selectingOut.value && hover.value > props.checkIn ? hover.value : '');
  return {
    'is-start': d === props.checkIn,
    'band-right': d === props.checkIn && !!end,
    'band-left': !!props.checkIn && !!end && d === end,
    'is-end': d === props.checkOut,
    'is-range': !!props.checkIn && !!end && d > props.checkIn && d < end,
    'is-preview-end': !props.checkOut && d === end,
    'is-today': d === today,
    'is-weekend': [0, 6].includes(parse(d).getDay()),
  };
}

function pick(d) {
  if (selectingOut.value && d > props.checkIn) {
    emit('update:checkOut', d);
    return;
  }
  emit('update:checkIn', d);
  emit('update:checkOut', '');
}

function clear() {
  emit('update:checkIn', '');
  emit('update:checkOut', '');
}
</script>

<style scoped>
.drp { padding: 1.25rem 1.25rem 1rem; }
.drp__months { display: grid; gap: 2rem; }
.drp__months--two { grid-template-columns: 1fr; }
@media (min-width: 768px) {
  .drp__months--two { grid-template-columns: 1fr 1fr; }
}
.drp__head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem; }
.drp__title { font-size: 15px; font-weight: 800; color: var(--color-text-dark); }
.drp__nav { display: inline-flex; height: 2.25rem; width: 2.25rem; align-items: center; justify-content: center; border-radius: 999px; color: var(--color-text-dark); }
.drp__nav:hover:not(:disabled) { background: var(--color-sand); }
.drp__nav:disabled { opacity: 0.25; cursor: default; }
.drp__nav-spacer { width: 2.25rem; }
.drp__grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); row-gap: 2px; }
.drp__grid--week { margin-bottom: 0.25rem; }
.drp__wd { text-align: center; font-size: 12px; font-weight: 700; color: var(--color-text-muted); padding: 0.25rem 0; }
.drp__day { position: relative; height: 2.6rem; display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 600; color: var(--color-text-dark); }
.drp__num { position: relative; z-index: 1; display: inline-flex; height: 2.4rem; width: 2.4rem; align-items: center; justify-content: center; border-radius: 999px; transition: background-color 0.15s ease, color 0.15s ease; }
.drp__day:hover:not(:disabled) .drp__num { background: var(--color-accent-tint); }
.drp__day:disabled { color: #c7cfc9; cursor: default; }
.drp__day.is-today .drp__num { box-shadow: inset 0 0 0 1.5px var(--color-sand-dark); }
.drp__day.is-range { background: var(--color-accent-tint); }
.drp__day.is-range:hover:not(:disabled) .drp__num { background: #d6e3d9; }
/* แถบช่วงต่อเนื่องจากวงกลมวันเริ่มถึงวันจบ */
.drp__day.band-right::before,
.drp__day.band-left::before { content: ''; position: absolute; top: 0.1rem; bottom: 0.1rem; background: var(--color-accent-tint); }
.drp__day.band-right::before { left: 50%; right: 0; }
.drp__day.band-left::before { left: 0; right: 50%; }
.drp__day.is-start .drp__num,
.drp__day.is-end .drp__num { background: var(--color-accent); color: #fff; font-weight: 800; }
.drp__day.is-preview-end .drp__num { box-shadow: inset 0 0 0 2px var(--color-accent); }
.drp__foot { margin-top: 1rem; padding-top: 0.875rem; border-top: 1px solid var(--color-sand-dark); display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.drp__hint { font-size: 14px; font-weight: 700; color: var(--color-text-mid); }
.drp__clear { padding: 0.55rem 1rem; border-radius: 999px; font-size: 14px; font-weight: 700; color: var(--color-text-mid); }
.drp__clear:hover { background: var(--color-sand); }
.drp__done { padding: 0.55rem 1.4rem; border-radius: 999px; font-size: 14px; font-weight: 800; color: #fff; background: var(--color-accent); }
.drp__done:disabled { opacity: 0.4; }
</style>
