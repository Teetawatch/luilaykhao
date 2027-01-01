<template>
  <div class="schedule-calendar-host">
    <Teleport to="body" :disabled="!expanded">
      <!-- When expanded this wrapper becomes the modal backdrop; otherwise it's a transparent pass-through. -->
      <div
        :class="expanded
          ? 'fixed inset-0 z-[120] flex items-start sm:items-center justify-center p-3 sm:p-6 bg-black/60 backdrop-blur-md overflow-y-auto'
          : ''"
        @click.self="expanded && (expanded = false)"
      >
        <div
          class="schedule-calendar"
          :class="expanded ? 'bg-white rounded-3xl w-full max-w-lg p-5 sm:p-7 my-auto' : ''"
        >
          <!-- Modal header (expanded view only) -->
          <div v-if="expanded" class="flex items-center justify-between mb-5">
            <div class="flex items-center gap-2 min-w-0">
              <span class="material-symbols-rounded text-[var(--color-accent)]">calendar_month</span>
              <p class="font-black text-lg text-[var(--color-text-dark)] truncate">{{ $t('เลือกวันเดินทาง') }}</p>
            </div>
            <button
              type="button"
              @click="expanded = false"
              class="w-9 h-9 rounded-xl flex items-center justify-center border border-gray-200 text-gray-500 hover:border-[var(--color-accent)]/50 hover:text-[var(--color-accent)] active:scale-95 transition-all shrink-0"
              :aria-label="$t('ปิด')"
            >
              <span class="material-symbols-rounded text-[20px]">close</span>
            </button>
          </div>

          <!-- Expand trigger (inline view only) -->
          <div v-else class="flex justify-end mb-2">
            <button
              type="button"
              @click="expanded = true"
              class="flex items-center gap-1 text-[11px] font-black text-gray-400 hover:text-[var(--color-accent)] px-2 py-1 rounded-lg hover:bg-[var(--color-accent)]/8 transition-colors"
            >
              <span class="material-symbols-rounded text-[15px]">open_in_full</span>
              {{ $t('ขยายปฏิทิน') }}
            </button>
          </div>

    <!-- Month navigation -->
    <div class="flex items-center justify-between gap-2 mb-3">
      <button
        type="button"
        @click="goPrevMonth"
        :disabled="!hasPrevMonth"
        class="w-9 h-9 rounded-xl flex items-center justify-center border transition-all shrink-0"
        :class="hasPrevMonth
          ? 'bg-white border-gray-200 text-[var(--color-text-dark)] hover:border-[var(--color-accent)]/50 hover:text-[var(--color-accent)] active:scale-95'
          : 'bg-gray-50 border-gray-100 text-gray-300 cursor-not-allowed'"
        :aria-label="$t('เดือนก่อนหน้า')"
      >
        <span class="material-symbols-rounded text-[20px]">chevron_left</span>
      </button>

      <div class="text-center min-w-0">
        <p class="font-black text-[var(--color-text-dark)] text-base leading-tight truncate">{{ currentMonthLabel }}</p>
        <p class="text-[11px] font-bold leading-tight"
          :class="currentMonthAvailableDays > 0 ? 'text-[var(--color-accent)]' : 'text-gray-400'">
          {{ currentMonthAvailableDays > 0 ? $t('ว่าง {currentMonthAvailableDays} วัน', { currentMonthAvailableDays }) : $t('ไม่มีวันที่ว่าง') }}
        </p>
      </div>

      <button
        type="button"
        @click="goNextMonth"
        :disabled="!hasNextMonth"
        class="w-9 h-9 rounded-xl flex items-center justify-center border transition-all shrink-0"
        :class="hasNextMonth
          ? 'bg-white border-gray-200 text-[var(--color-text-dark)] hover:border-[var(--color-accent)]/50 hover:text-[var(--color-accent)] active:scale-95'
          : 'bg-gray-50 border-gray-100 text-gray-300 cursor-not-allowed'"
        :aria-label="$t('เดือนถัดไป')"
      >
        <span class="material-symbols-rounded text-[20px]">chevron_right</span>
      </button>
    </div>

    <!-- Weekday headers -->
    <div class="grid grid-cols-7 gap-1 sm:gap-1.5 mb-1">
      <div
        v-for="(w, i) in weekdays"
        :key="i"
        class="text-center text-[10px] sm:text-[11px] font-black uppercase tracking-wide py-1"
        :class="i === 0 ? 'text-red-400' : 'text-gray-400'"
      >{{ w }}</div>
    </div>

    <!-- Day grid -->
    <div class="grid grid-cols-7 gap-1 sm:gap-1.5">
      <template v-for="cell in calendarCells" :key="cell.key">
        <!-- Padding cell -->
        <div v-if="!cell.inMonth" :class="cellSizeClass"></div>

        <!-- Selectable day (has departure rounds) -->
        <button
          v-else-if="cell.hasSchedules"
          type="button"
          :disabled="!cell.bookable"
          @click="selectDate(cell)"
          :title="cell.holiday || undefined"
          class="rounded-xl border-2 flex flex-col items-center justify-center gap-0.5 px-0.5 py-1 transition-all duration-150 relative overflow-hidden"
          :class="[cellSizeClass, cellClass(cell)]"
        >
          <!-- Holiday marker -->
          <span
            v-if="cell.holiday"
            class="absolute top-0.5 left-0.5 w-1.5 h-1.5 rounded-full"
            :class="isAnchorCell(cell) ? 'bg-white' : 'bg-red-400'"
          ></span>
          <span
            class="text-sm sm:text-base font-black leading-none"
            :class="{ 'line-through decoration-2': !cell.bookable }"
          >{{ cell.day }}</span>

          <!-- Availability indicator -->
          <span
            v-if="cell.bookable"
            class="text-[9px] sm:text-[10px] font-black leading-none flex items-center gap-0.5"
            :class="availabilityTextClass(cell)"
          >
            <span class="w-1.5 h-1.5 rounded-full inline-block" :class="availabilityDotClass(cell)"></span>
            <span class="hidden sm:inline">{{ cellSeatLabel(cell) }}</span>
            <span class="sm:hidden">{{ cell.joinOnly ? '✓' : cell.totalAvailable }}</span>
          </span>
          <span v-else class="text-[9px] sm:text-[10px] font-black leading-none text-red-400">{{ $t('เต็ม') }}</span>

          <!-- Multi-round badge -->
          <span
            v-if="cell.roundCount > 1"
            class="absolute top-0.5 right-0.5 text-[8px] sm:text-[9px] font-black px-1 rounded-full leading-tight"
            :class="cellRangeRole(cell) === 'start' || cellRangeRole(cell) === 'single'
              ? 'bg-white/25 text-white'
              : 'bg-[var(--color-accent)]/15 text-[var(--color-accent)]'"
          >{{ cell.roundCount }}</span>
        </button>

        <!-- Covered day inside the selected multi-day trip (no own departure) -->
        <div
          v-else-if="cellInRange(cell)"
          :title="cell.holiday || undefined"
          class="rounded-xl border-2 border-[var(--color-accent)]/25 bg-[var(--color-accent)]/12 flex flex-col items-center justify-center gap-0.5"
          :class="cellSizeClass"
        >
          <span class="text-sm sm:text-base font-black leading-none text-[var(--color-accent)]">{{ cell.day }}</span>
          <span class="text-[8px] sm:text-[9px] font-black leading-none text-[var(--color-accent)]/70 flex items-center gap-0.5">
            <span class="material-symbols-rounded text-[10px] sm:text-[11px]">{{ cellRangeRole(cell) === 'end' ? 'flag' : 'more_horiz' }}</span>
            <span class="hidden sm:inline">{{ cellRangeRole(cell) === 'end' ? $t('กลับ') : $t('ระหว่างทริป') }}</span>
          </span>
        </div>

        <!-- Empty day -->
        <div
          v-else
          :title="cell.holiday || undefined"
          class="rounded-xl flex flex-col items-center justify-center gap-0.5 px-0.5 relative"
          :class="cellSizeClass"
        >
          <span
            class="text-sm font-bold leading-none"
            :class="cell.holiday ? 'text-red-400' : (cell.isPast ? 'text-gray-200' : 'text-gray-300')"
          >{{ cell.day }}</span>
          <span
            v-if="cell.holiday && expanded"
            class="text-[8px] font-bold leading-tight text-red-400/80 text-center line-clamp-2"
          >{{ cell.holiday }}</span>
          <span
            v-else-if="cell.holiday"
            class="absolute top-0.5 left-0.5 w-1.5 h-1.5 rounded-full bg-red-400"
          ></span>
        </div>
      </template>
    </div>

    <!-- Legend -->
    <div class="flex items-center justify-center flex-wrap gap-x-4 gap-y-1.5 mt-3 text-[10px] font-bold text-gray-400">
      <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-[var(--color-accent)]"></span>{{ $t('ว่าง') }}</span>
      <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-amber-400"></span>{{ $t('ใกล้เต็ม') }}</span>
      <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-red-400"></span>{{ $t('เต็ม') }}</span>
      <span class="flex items-center gap-1"><span class="w-3 h-2 rounded-sm bg-[var(--color-accent)]/20 border border-[var(--color-accent)]/30"></span>{{ $t('ช่วงทริปหลายวัน') }}</span>
      <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-red-400"></span>{{ $t('วันหยุดราชการ') }}</span>
      <span class="flex items-center gap-1"><span class="text-[var(--color-accent)] font-black">2</span>{{ $t('= จำนวนรอบ') }}</span>
    </div>

    <!-- Selected date — round picker -->
    <div v-if="activeDateSchedules.length" class="mt-4 pt-4 border-t border-gray-100 animate-fade-in">
      <div class="flex items-center gap-2 mb-3">
        <span class="material-symbols-rounded text-[var(--color-accent)] text-[18px]">event_available</span>
        <p class="font-black text-sm text-[var(--color-text-dark)]">{{ activeDateLabel }}</p>
        <span
          v-if="activeDateSchedules.length > 1"
          class="ml-auto text-[10px] font-black px-2 py-0.5 rounded-full bg-[var(--color-accent)]/10 text-[var(--color-accent)] border border-[var(--color-accent)]/15"
        >{{ $t('{length} รอบ', { length: activeDateSchedules.length }) }}</span>
      </div>

      <div class="space-y-2">
        <div
          v-for="(s, idx) in activeDateSchedules"
          :key="s.id"
          @click="chooseSchedule(s)"
          class="border-2 rounded-2xl p-3.5 transition-all duration-200"
          :class="[
            selectedSchedule?.id === s.id
              ? 'border-[var(--color-accent)] bg-[var(--color-accent)]/5 shadow-md/10'
              : isScheduleBookable(s)
                ? 'border-gray-100 bg-white hover:border-[var(--color-accent)]/40 hover:bg-[var(--color-sand)] cursor-pointer'
                : 'border-gray-100 bg-gray-50 opacity-60 cursor-not-allowed'
          ]"
        >
          <!-- สองบรรทัด: บน = เวลา/รอบ + ราคา, ล่าง = ที่ว่าง + ดูผัง.
               แถวเดียวเคยบีบป้าย "ว่าง 5 ที่" จนตัดเป็นสองบรรทัด (มือถือขยายฟอนต์ 140%) -->
          <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-2 min-w-0">
              <!-- ทัวร์ครึ่งวัน: ช่วงเวลารอบ "05:30–13:30" บอกต่างกันชัดกว่า "รอบ 1/รอบ 2" -->
              <span
                v-if="s.time_label"
                class="inline-flex items-center gap-1 text-[12px] font-black text-[var(--color-text-dark)] whitespace-nowrap shrink-0"
              ><span class="material-symbols-rounded text-[15px] text-gray-400">schedule</span>{{ s.time_label }}</span>
              <span
                v-else-if="activeDateSchedules.length > 1"
                class="text-[12px] font-black text-[var(--color-text-dark)] whitespace-nowrap shrink-0"
              >{{ $t('รอบ {v}', { v: idx + 1 }) }}</span>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
              <span class="text-[14px] font-black text-[var(--color-text-dark)] whitespace-nowrap">{{ $t('฿{Number}', { Number: scheduleFromPrice(s, selectedRegion).price.toLocaleString() }) }}</span>
              <span class="material-symbols-rounded text-[20px] transition-transform duration-300"
                :class="selectedSchedule?.id === s.id ? 'text-[var(--color-accent)] rotate-180' : 'text-gray-300'"
              >expand_more</span>
            </div>
          </div>
          <p v-if="showTravel && scheduleTravelLabel(s)" class="mt-1.5 flex items-center gap-1 text-[12px] font-bold text-[var(--color-text-mid)]">
            <span class="material-symbols-rounded text-[16px] text-gray-400">{{ scheduleTravelIcon(s) }}</span>{{ scheduleTravelLabel(s) }}
          </p>
          <div class="mt-2 flex items-center justify-between gap-2">
            <span
              class="inline-flex items-center gap-1 text-[11px] font-bold leading-none px-2 py-1 rounded-md border whitespace-nowrap min-w-0"
              :class="scheduleAvailabilityBadgeClass(s)"
            >
              <span class="material-symbols-rounded text-[14px] leading-none"
                :class="{ 'animate-pulse': !s.is_charter && (!hasAvailableSeats(s) || bookableSeats(s) <= 3) }"
              >{{ s.is_charter ? 'lock' : !hasAvailableSeats(s) ? 'block' : bookableSeats(s) <= 3 ? 'warning' : 'event_seat' }}</span>
              <span class="truncate">{{ scheduleAvailabilityLabel(s) }}</span>
            </span>
            <!-- รอบที่บินไปไม่มีผังที่นั่งให้ดู (allows_seat_selection = false) -->
            <button
              v-if="s.total_seats > 0 && s.allows_seat_selection !== false"
              @click.stop="emit('preview-seats', s)"
              class="flex items-center gap-1 text-[11px] font-bold text-gray-500 hover:text-[var(--color-accent)] transition-colors px-2 py-1 -mr-1 rounded-md hover:bg-[var(--color-accent)]/8 whitespace-nowrap shrink-0"
            >
              <span class="material-symbols-rounded text-[15px]">grid_view</span>
              {{ $t('ดูผัง') }}
            </button>
          </div>

          <!-- Expanded: pickup points -->
          <div v-if="selectedSchedule?.id === s.id" class="mt-3 pt-3 border-t border-[var(--color-accent)]/15">
            <div v-if="pickupPointsFor(s).length" class="space-y-2">
              <div v-for="pt in pickupPointsFor(s)" :key="pt.id" class="space-y-1">
                <div class="flex items-center gap-1.5">
                  <span class="material-symbols-rounded text-[13px] text-red-400 shrink-0">pin_drop</span>
                  <span class="text-[11px] font-bold text-[var(--color-text-dark)]">{{ pt.pickup_location }}</span>
                  <span v-if="pt.notes" class="text-[10px] text-gray-400 truncate">· {{ pt.notes }}</span>
                </div>
                <TransitStops v-if="pt.transit?.length" :stops="pt.transit" dense class="ml-5" />
                <a v-if="pt.map_url" :href="pt.map_url" target="_blank" @click.stop
                  class="ml-5 flex items-center gap-1 text-[10px] font-bold text-[var(--color-accent)] hover:underline"
                >
                  <span class="material-symbols-rounded text-[12px]">map</span>{{ $t('ดูแผนที่') }}
                </a>
              </div>
            </div>
            <p v-else class="text-[11px] text-gray-400 font-medium">
              {{ isTrekking ? $t('ไม่มีข้อมูลจุดรับสำหรับภูมิภาคนี้') : $t('ไม่มีข้อมูลจุดรับ') }}
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Hint when nothing selected -->
    <p v-else class="mt-3 text-center text-[11px] font-bold text-gray-400 flex items-center justify-center gap-1.5">
      <span class="material-symbols-rounded text-[15px]">touch_app</span>
      {{ $t('แตะวันที่ในปฏิทินเพื่อเลือกรอบเดินทาง') }}
    </p>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { DATE_LOCALE } from '@/i18n';
import TransitStops from '@/components/pickup/TransitStops.vue';
import { ref, computed, watch, onBeforeUnmount } from 'vue';
import {
  bookableSeats,
  hasAvailableSeats,
  isScheduleBookable,
  joinTripFull,
  scheduleAvailabilityBadgeClass,
  scheduleAvailabilityLabel,
  scheduleFromPrice,
  getSortedPickupPoints,
} from '../lib/scheduleHelpers';
import { getThaiHoliday } from '../lib/thaiHolidays';
import { scheduleTravelIcon, scheduleTravelLabel } from '../lib/tripTravel';

const props = defineProps({
  schedules: { type: Array, default: () => [] },
  selectedSchedule: { type: Object, default: null },
  isTrekking: { type: Boolean, default: false },
  selectedRegion: { type: String, default: null },
  // ทริปที่บางรอบนั่งรถ บางรอบบิน — บอกวิธีไปที่ตัวรอบ
  showTravel: { type: Boolean, default: false },
});

const emit = defineEmits(['select', 'preview-seats']);

const weekdays = [$t('อา'), $t('จ'), $t('อ'), $t('พ'), $t('พฤ'), $t('ศ'), $t('ส')];

// Expand the calendar into a centred modal for a roomier date picker.
const expanded = ref(false);

function onKeydown(e) {
  if (e.key === 'Escape') expanded.value = false;
}

// Lock background scroll + wire Escape while the modal is open.
watch(expanded, (open) => {
  if (typeof document === 'undefined') return;
  document.body.style.overflow = open ? 'hidden' : '';
  if (open) document.addEventListener('keydown', onKeydown);
  else document.removeEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
  if (typeof document === 'undefined') return;
  document.body.style.overflow = '';
  document.removeEventListener('keydown', onKeydown);
});

// Day cells grow when the calendar is shown inside the modal.
const cellSizeClass = computed(() =>
  expanded.value
    ? 'min-h-[62px] sm:min-h-[78px]'
    : 'aspect-square sm:aspect-auto sm:min-h-[58px]'
);

const todayKey = (() => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
})();

function dateKeyOf(schedule) {
  return String(schedule?.departure_date || '').slice(0, 10);
}

// Map of "YYYY-MM-DD" -> schedules[]
const schedulesByDate = computed(() => {
  const map = new Map();
  for (const s of props.schedules) {
    const key = dateKeyOf(s);
    if (!key) continue;
    if (!map.has(key)) map.set(key, []);
    map.get(key).push(s);
  }
  // ในวันเดียวกัน: รอบที่ตั้งเวลาออกเรียงตามเวลา (รอบเช้าก่อนรอบบ่าย) แล้วค่อยตามลำดับที่สร้าง
  for (const list of map.values()) {
    list.sort((a, b) => String(a?.departs_at || '9999').localeCompare(String(b?.departs_at || '9999'))
      || Number(a?.id || 0) - Number(b?.id || 0));
  }
  return map;
});

// Sorted "YYYY-M" month keys that contain at least one schedule
const availableMonths = computed(() => {
  const set = new Set();
  for (const key of schedulesByDate.value.keys()) {
    const d = new Date(key + 'T00:00:00');
    set.add(`${d.getFullYear()}-${d.getMonth()}`);
  }
  return [...set].sort((a, b) => {
    const [ay, am] = a.split('-').map(Number);
    const [by, bm] = b.split('-').map(Number);
    return ay - by || am - bm;
  });
});

const currentMonthKey = ref(null);

function pickDefaultMonth(months) {
  if (!months.length) return null;
  const now = new Date();
  const nowKey = `${now.getFullYear()}-${now.getMonth()}`;
  if (months.includes(nowKey)) return nowKey;
  const future = months.find((m) => {
    const [y, mo] = m.split('-').map(Number);
    return new Date(y, mo, 1) >= new Date(now.getFullYear(), now.getMonth(), 1);
  });
  return future || months[0];
}

// Keep current month valid as the schedule list / region changes
watch(availableMonths, (months) => {
  if (!months.length) {
    currentMonthKey.value = null;
    return;
  }
  if (currentMonthKey.value && months.includes(currentMonthKey.value)) return;
  currentMonthKey.value = pickDefaultMonth(months);
}, { immediate: true });

const currentMonthIndex = computed(() => availableMonths.value.indexOf(currentMonthKey.value));
const hasPrevMonth = computed(() => currentMonthIndex.value > 0);
const hasNextMonth = computed(() =>
  currentMonthIndex.value >= 0 && currentMonthIndex.value < availableMonths.value.length - 1
);

function goPrevMonth() {
  if (hasPrevMonth.value) currentMonthKey.value = availableMonths.value[currentMonthIndex.value - 1];
}
function goNextMonth() {
  if (hasNextMonth.value) currentMonthKey.value = availableMonths.value[currentMonthIndex.value + 1];
}

const currentMonthLabel = computed(() => {
  if (!currentMonthKey.value) return '';
  const [y, m] = currentMonthKey.value.split('-').map(Number);
  return new Date(y, m, 1).toLocaleDateString(DATE_LOCALE, { month: 'long', year: 'numeric' });
});

const calendarCells = computed(() => {
  if (!currentMonthKey.value) return [];
  const [year, month] = currentMonthKey.value.split('-').map(Number);
  const startOffset = new Date(year, month, 1).getDay(); // 0 = Sunday
  const daysInMonth = new Date(year, month + 1, 0).getDate();

  const cells = [];
  for (let i = 0; i < startOffset; i++) cells.push({ key: `pad-${i}`, inMonth: false });

  for (let day = 1; day <= daysInMonth; day++) {
    const dateKey = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    const daySchedules = schedulesByDate.value.get(dateKey) || [];
    const bookable = daySchedules.some(isScheduleBookable);
    const totalAvailable = daySchedules.reduce(
      (sum, s) => sum + (s.is_charter ? 0 : bookableSeats(s)),
      0
    );
    const joinOnly = bookable && totalAvailable === 0
      && daySchedules.some((s) => s.join_trip_enabled && !joinTripFull(s));

    cells.push({
      key: dateKey,
      inMonth: true,
      day,
      dateKey,
      schedules: daySchedules,
      hasSchedules: daySchedules.length > 0,
      roundCount: daySchedules.length,
      bookable,
      totalAvailable,
      joinOnly,
      isPast: dateKey < todayKey,
      holiday: getThaiHoliday(dateKey),
    });
  }
  return cells;
});

const currentMonthAvailableDays = computed(() =>
  calendarCells.value.filter((c) => c.inMonth && c.bookable).length
);

// ── Selection / highlight ──
// Exactly one day-range is ever highlighted: the active (tapped) day wins, and
// when its chosen round spans several days the whole departure→return is covered.
const activeDateKey = ref(null);

const selectedRange = computed(() => {
  const s = props.selectedSchedule;
  const selectedKey = s && s.departure_date ? dateKeyOf(s) : null;

  // The tapped day is the anchor. Cover the full trip span only when the
  // selected round actually belongs to that same day.
  if (activeDateKey.value) {
    if (selectedKey === activeDateKey.value) return spanOf(s);
    return { start: activeDateKey.value, end: activeDateKey.value };
  }

  // No tap yet but something is selected externally (e.g. a query param).
  if (selectedKey) return spanOf(s);
  return null;
});

function spanOf(schedule) {
  const start = dateKeyOf(schedule);
  const end = schedule?.return_date ? String(schedule.return_date).slice(0, 10) : start;
  return { start, end: end > start ? end : start };
}

function cellInRange(cell) {
  const r = selectedRange.value;
  return !!r && cell.dateKey >= r.start && cell.dateKey <= r.end;
}

function cellRangeRole(cell) {
  const r = selectedRange.value;
  if (!r || cell.dateKey < r.start || cell.dateKey > r.end) return null;
  if (r.start === r.end) return 'single';
  if (cell.dateKey === r.start) return 'start';
  if (cell.dateKey === r.end) return 'end';
  return 'middle';
}

function isAnchorCell(cell) {
  const role = cellRangeRole(cell);
  return role === 'start' || role === 'single';
}

function cellClass(cell) {
  if (!cell.bookable) {
    return 'border-gray-100 bg-gray-50 text-gray-300 cursor-not-allowed';
  }
  if (isAnchorCell(cell)) {
    return 'border-[var(--color-accent)] bg-[var(--color-accent)] text-white shadow-md/20';
  }
  if (cellInRange(cell)) {
    return 'border-[var(--color-accent)]/30 bg-[var(--color-accent)]/12 text-[var(--color-accent)]';
  }
  return 'border-gray-100 bg-white text-[var(--color-text-dark)] hover:border-[var(--color-accent)]/50 hover:bg-[var(--color-sand)] active:scale-95 cursor-pointer';
}

function availabilityDotClass(cell) {
  if (isAnchorCell(cell)) return 'bg-white';
  if (cell.joinOnly) return 'bg-[var(--color-accent)]';
  if (cell.totalAvailable <= 3) return 'bg-amber-400';
  return 'bg-[var(--color-accent)]';
}

function availabilityTextClass(cell) {
  if (isAnchorCell(cell)) return 'text-white';
  if (cell.totalAvailable <= 3 && !cell.joinOnly) return 'text-amber-600';
  return 'text-[var(--color-accent)]';
}

function cellSeatLabel(cell) {
  if (cell.joinOnly) return $t('จองได้');
  return $t('ว่าง {totalAvailable}', { totalAvailable: cell.totalAvailable });
}

// Pick a concrete round and, when expanded, collapse the modal back to the
// booking panel so the chosen round is visible there.
function chooseSchedule(s) {
  if (!isScheduleBookable(s)) return;
  emit('select', s);
  expanded.value = false;
}

function selectDate(cell) {
  if (!cell.bookable) return;
  activeDateKey.value = cell.dateKey;
  const bookables = cell.schedules.filter(isScheduleBookable);
  if (bookables.length === 1) {
    // Single round: select it outright.
    chooseSchedule(bookables[0]);
  } else if (props.selectedSchedule && dateKeyOf(props.selectedSchedule) !== cell.dateKey) {
    // Moved to a different multi-round day — clear the stale selection so the
    // booking panel and the green highlight stay on this one day only.
    emit('select', null);
  }
}

const activeDateSchedules = computed(() => {
  if (!activeDateKey.value) return [];
  return schedulesByDate.value.get(activeDateKey.value) || [];
});

const activeDateLabel = computed(() => {
  if (!activeDateKey.value) return '';
  return new Date(activeDateKey.value + 'T00:00:00')
    .toLocaleDateString(DATE_LOCALE, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
});

function pickupPointsFor(schedule) {
  let points = schedule?.pickup_points || [];
  if (props.isTrekking && props.selectedRegion) {
    points = points.filter((pt) => pt.region === props.selectedRegion);
  }
  return getSortedPickupPoints(points);
}

// Reflect an externally-selected schedule (e.g. from a query param) by opening its month + date
watch(() => props.selectedSchedule, (s) => {
  if (s && s.departure_date) {
    const key = dateKeyOf(s);
    activeDateKey.value = key;
    const d = new Date(key + 'T00:00:00');
    currentMonthKey.value = `${d.getFullYear()}-${d.getMonth()}`;
  }
}, { immediate: true });

// When the schedule set changes (e.g. region switch), drop an active date that no longer exists
watch(schedulesByDate, (map) => {
  if (activeDateKey.value && !map.has(activeDateKey.value)) {
    activeDateKey.value = null;
  }
});
</script>

<style scoped>
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(6px); }
  to { opacity: 1; transform: translateY(0); }
}
.animate-fade-in {
  animation: fadeIn 0.3s ease-out forwards;
}
</style>
