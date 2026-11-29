<template>
  <div v-if="!seatMap || !seatMap.has_seat_map" class="text-center py-8 sm:py-12">
    <span class="material-symbols-rounded text-5xl text-gray-200 mb-3 block" style="font-variation-settings:'FILL' 0,'wght' 200">airline_seat_recline_normal</span>
    <p class="font-bold text-gray-400">{{ $t('ทริปนี้ไม่มีผังที่นั่ง') }}</p>
    <p class="text-sm text-gray-400 mt-1">{{ $t('ที่นั่งว่าง: {v} / {v2}', { v: seatMap?.available_seats ?? 0, v2: seatMap?.total_seats ?? 0 }) }}</p>
  </div>

  <div v-else class="space-y-5">
    <!-- Legend — สีต้องตรงกับที่นั่งจริงในผัง ไม่งั้นคำอธิบายกลายเป็นการเดา -->
    <div class="flex flex-wrap gap-x-5 gap-y-2 px-4 py-3 bg-gray-50 rounded-2xl border border-gray-100">
      <div class="flex items-center gap-1.5">
        <div class="w-5 h-5 rounded-lg border-2 bg-accent-tint border-accent/40"></div>
        <span class="text-[11px] font-bold text-gray-500">{{ $t('ว่าง') }}</span>
      </div>
      <div v-if="!readonly" class="flex items-center gap-1.5">
        <div class="w-5 h-5 rounded-lg border-2" :class="isWomenOnly ? 'bg-[#db2777] border-[#db2777]' : 'bg-[var(--color-accent)] border-[var(--color-accent)]'"></div>
        <span class="text-[11px] font-bold text-gray-500">{{ $t('กำลังเลือก') }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <div class="w-5 h-5 rounded-lg bg-amber-50 border-2 border-amber-200"></div>
        <span class="text-[11px] font-bold text-gray-500">{{ $t('มีคนกำลังจอง') }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <div class="w-5 h-5 rounded-lg bg-rose-50 border-2 border-rose-200 flex items-center justify-center">
          <span class="material-symbols-rounded text-rose-500" style="font-variation-settings:'FILL' 1,'wght' 500;font-size:12px">lock</span>
        </div>
        <span class="text-[11px] font-bold text-gray-500">{{ $t('จองแล้ว') }}</span>
      </div>
      <div v-if="hasOwnSeats" class="flex items-center gap-1.5">
        <div class="w-5 h-5 rounded-lg border-2 border-dashed"
          :class="isWomenOnly ? 'bg-pink-50 border-[#db2777]' : 'bg-accent-tint border-[var(--color-accent)]'"></div>
        <span class="text-[11px] font-bold text-gray-500">{{ $t('ที่นั่งของคุณ') }}</span>
      </div>
    </div>

    <!-- ที่นั่งที่ตัวเองถืออยู่ — กันความเข้าใจผิดว่า "มีคนอื่นจองไปแล้ว" -->
    <div v-if="hasOwnSeats" class="flex items-start gap-2 px-4 py-3 rounded-2xl border"
      :class="isWomenOnly ? 'bg-pink-50/60 border-pink-100' : 'bg-accent-tint/60 border-accent/15'">
      <span class="material-symbols-rounded text-[18px] shrink-0 mt-px"
        :class="isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]'"
        style="font-variation-settings:'FILL' 1,'wght' 400">how_to_reg</span>
      <span class="text-[11px] font-bold leading-relaxed" :class="isWomenOnly ? 'text-[#9d174d]' : 'text-[#0f5132]'">
        {{ $t('ที่นั่ง {join} เป็นของคุณอยู่แล้ว', { join: ownSeatIds.join(', ') }) }}
        <template v-if="ownLockedSeatIds.length">{{ $t('— แตะเพื่อเลือกอีกครั้ง หรือปล่อยไว้แล้วเลือกที่นั่งอื่นได้เลย') }}</template>
      </span>
    </div>

    <!-- Booking note -->
    <div v-if="!readonly" class="flex items-start gap-2 px-4 py-3 rounded-2xl border"
      :class="isWomenOnly ? 'bg-pink-50/60 border-pink-100' : 'bg-accent-tint/60 border-accent/15'">
      <span class="material-symbols-rounded text-[18px] shrink-0 mt-px" :class="isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]'"
        style="font-variation-settings:'FILL' 1,'wght' 400">info</span>
      <span class="text-[11px] font-bold leading-relaxed" :class="isWomenOnly ? 'text-[#9d174d]' : 'text-[#0f5132]'">
        {{ $t('การจองหลายท่าน คือต้องเลือกหลายที่นั่ง ตามจำนวนคน') }}
      </span>
    </div>

    <!-- Vehicle layout — รถมองจากด้านบน หัวรถอยู่บน คนขับฝั่งขวาแบบรถไทย
         ขอบข้าง px-3 เผื่อกระจกข้างกับล้อที่ยื่นออกนอกตัวถัง ไม่ให้ล้นจอมือถือ -->
    <div class="mx-auto px-3" :class="isBus ? 'max-w-sm' : 'max-w-[22rem]'">
      <div class="relative">
        <!-- กระจกข้าง — อยู่ระดับกระจกบังลม ใต้ตัวถัง โผล่ออกมาแค่ปีก -->
        <div class="absolute -left-2.5 w-4 h-5 rounded-l-[10px] rounded-r-sm bg-gray-300 pointer-events-none"
          :style="{ top: (isBus ? 20 : 42) + 'px' }"></div>
        <div class="absolute -right-2.5 w-4 h-5 rounded-r-[10px] rounded-l-sm bg-gray-300 pointer-events-none"
          :style="{ top: (isBus ? 20 : 42) + 'px' }"></div>

        <!-- ล้อ — เพลาหน้าข้างห้องคนขับ เพลาหลังใกล้แถวท้าย โผล่พ้นตัวถังนิดเดียว
             พอให้รู้ว่าเป็นรถ ไม่แย่งสายตาไปจากที่นั่ง -->
        <div class="absolute -left-1.5 w-3 h-12 rounded-md bg-gray-500 pointer-events-none" :style="{ top: (isBus ? 70 : 80) + 'px' }"></div>
        <div class="absolute -right-1.5 w-3 h-12 rounded-md bg-gray-500 pointer-events-none" :style="{ top: (isBus ? 70 : 80) + 'px' }"></div>
        <div class="absolute -left-1.5 bottom-[108px] w-3 h-12 rounded-md bg-gray-500 pointer-events-none"></div>
        <div class="absolute -right-1.5 bottom-[108px] w-3 h-12 rounded-md bg-gray-500 pointer-events-none"></div>

        <!-- Body shell -->
        <div class="relative z-10 bg-white border-2 border-gray-200 overflow-hidden" :style="{ borderRadius: shellRadius }">

          <!-- ฝากระโปรงหน้า + ไฟหน้า (รถบัสหน้าตัด ไม่มีฝากระโปรง) -->
          <div class="relative pointer-events-none" :class="isBus ? 'h-3' : 'h-8'">
            <template v-if="!isBus">
              <div class="absolute top-3 left-[13%] w-8 h-2.5 rounded-full bg-amber-50 border border-amber-200 -rotate-[14deg]"></div>
              <div class="absolute top-3 right-[13%] w-8 h-2.5 rounded-full bg-amber-50 border border-amber-200 rotate-[14deg]"></div>
              <div class="absolute top-4 left-1/2 -translate-x-1/2 w-12 h-1 rounded-full bg-gray-100"></div>
            </template>
            <template v-else>
              <div class="absolute top-1 left-3 w-6 h-1.5 rounded-full bg-amber-100"></div>
              <div class="absolute top-1 right-3 w-6 h-1.5 rounded-full bg-amber-100"></div>
            </template>
          </div>

          <!-- กระจกบังลม — รถตู้โค้งรับหัวรถ รถบัสเป็นผนังกระจกเรียบ -->
          <div class="relative h-9 overflow-hidden border pointer-events-none"
            :class="[
              isBus ? 'mx-2.5' : 'mx-4',
              isWomenOnly ? 'bg-gradient-to-b from-pink-200/80 to-pink-50 border-pink-200/70' : 'bg-gradient-to-b from-sky-200/80 to-sky-50 border-sky-200/70',
            ]"
            :style="{ borderRadius: isBus ? '14px 14px 6px 6px' : '48% 48% 10px 10px / 26px 26px 8px 8px' }">
            <div class="absolute -top-3 left-[22%] w-5 h-16 bg-white/50 rotate-[28deg]"></div>
            <div class="absolute -top-3 left-[30%] w-1.5 h-16 bg-white/40 rotate-[28deg]"></div>
          </div>

          <!-- Front cabin: staff + front passenger (left) · label · driver (right) -->
          <div class="flex items-end justify-between px-4 pt-4 pb-4">
            <!-- Left group: staff then front passenger seat -->
            <div class="flex items-end gap-2 shrink-0">
              <!-- Staff -->
              <div v-if="layoutConfig.show_staff" class="flex flex-col items-center gap-1 shrink-0">
                <div class="w-12 h-12 rounded-2xl flex items-center justify-center border-2"
                  :class="isWomenOnly ? 'bg-pink-50 border-pink-200' : 'bg-accent-tint border-accent/25'">
                  <span class="material-symbols-rounded text-[20px]"
                    :class="isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]'"
                    style="font-variation-settings:'FILL' 1,'wght' 400">{{ layoutConfig.staff_icon }}</span>
                </div>
                <span class="text-[10px] font-bold" :class="isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]'">{{ $t('สตาฟ') }}</span>
              </div>

              <!-- Front passenger seat -->
              <button
                v-if="frontPassengerSeat"
                :disabled="readonly || isBlocked(frontPassengerSeat)"
                @click="handleSeatClick(frontPassengerSeat)"
                class="group flex flex-col items-center gap-1 transition-all duration-200 shrink-0"
                :class="readonly ? 'cursor-default' : isBlocked(frontPassengerSeat) ? 'cursor-not-allowed' : 'cursor-pointer'"
                :title="seatTitle(frontPassengerSeat)"
              >
                <div class="relative w-12 h-12 rounded-2xl flex items-center justify-center transition-all duration-200 border-2"
                  :class="seatBgClass(frontPassengerSeat)">
                  <span class="material-symbols-rounded text-[20px] transition-all duration-200"
                    :class="seatIconClass(frontPassengerSeat)"
                    style="font-variation-settings:'FILL' 1,'wght' 400">event_seat</span>
                  <!-- ที่นั่งคู่คนขับวาดแยกจาก SeatButton จึงต้องติดไอคอนมุมเองด้วย -->
                  <span v-if="seatBadge(frontPassengerSeat)"
                    class="absolute -top-1 -right-1 w-4 h-4 rounded-full flex items-center justify-center"
                    :class="seatBadge(frontPassengerSeat).class">
                    <span class="material-symbols-rounded" style="font-variation-settings:'FILL' 1,'wght' 500;font-size:11px">{{ seatBadge(frontPassengerSeat).icon }}</span>
                  </span>
                </div>
                <span class="text-[10px] font-extrabold leading-none transition-colors" :class="seatLabelClass(frontPassengerSeat)">
                  {{ frontPassengerSeat.label ?? frontPassengerSeat.id }}
                </span>
                <span v-if="seatStatusLabel(frontPassengerSeat)"
                  class="text-[9px] font-bold -mt-0.5" :class="seatStatusLabel(frontPassengerSeat).class">
                  {{ seatStatusLabel(frontPassengerSeat).text }}
                </span>
              </button>
            </div>

            <!-- Front label -->
            <div class="flex-1 flex justify-center self-center px-1">
              <span class="px-3 py-1 rounded-full text-[10px] font-black tracking-widest uppercase transition-colors duration-300 text-center"
                :class="isWomenOnly ? 'bg-pink-50 text-[#db2777] border border-pink-100' : 'bg-accent-tint text-[var(--color-accent)] border border-accent/15'">
                {{ layoutConfig.front_label }}
              </span>
            </div>

            <!-- Driver -->
            <div v-if="layoutConfig.show_driver" class="flex flex-col items-center gap-1 shrink-0">
              <div class="w-12 h-12 rounded-2xl bg-gray-100 border-2 border-gray-200 flex items-center justify-center">
                <span class="material-symbols-rounded text-xl text-gray-500" style="font-variation-settings:'FILL' 0,'wght' 300">{{ layoutConfig.driver_icon }}</span>
              </div>
              <span class="text-[10px] font-bold text-gray-400">{{ $t('คนขับ') }}</span>
            </div>
            <div v-else class="w-12 shrink-0"></div>
          </div>

          <!-- ห้องโดยสาร — พื้นสีอ่อนแยกจากห้องคนขับ ขนาดที่นั่งคิดจากความกว้างจริงของพื้นนี้ -->
          <div ref="floorEl" class="mx-2 rounded-[1.25rem] bg-gray-50 ring-1 ring-inset ring-gray-100 py-4 px-1.5">
            <div class="space-y-3">
              <div
                v-for="(rowDef, rowIdx) in bodyRows"
                :key="rowIdx"
                class="flex items-stretch"
              >
                <!-- เลขแถว — มีเมื่อรถยาวจนนับเองไม่ไหว -->
                <div class="shrink-0 flex items-center justify-end" :style="{ width: gutterPx + 'px' }">
                  <span v-if="showRowNumbers" class="w-4 text-[10px] font-black text-gray-300 text-center">
                    {{ rowDef.row }}
                  </span>
                </div>

                <div class="flex-1 flex items-center justify-center" :style="{ gap: gapPx + 'px' }">
                  <!-- Left group -->
                  <div class="flex" :style="{ gap: gapPx + 'px' }">
                    <template v-for="seatId in rowDef.left" :key="seatId">
                      <SeatButton :seat="getSeat(seatId)" :seat-id="seatId" :size="seatPx" :is-women-only="isWomenOnly"
                        @click="handleSeatClick(getSeat(seatId))" />
                    </template>
                  </div>

                  <!-- Center group (แถวหลังนั่งเรียงกลาง ไม่มีทางเดินคั่น) -->
                  <div v-if="rowDef.center && rowDef.center.length > 0" class="flex" :style="{ gap: gapPx + 'px' }">
                    <template v-for="seatId in rowDef.center" :key="seatId">
                      <SeatButton :seat="getSeat(seatId)" :seat-id="seatId" :size="seatPx" :is-women-only="isWomenOnly"
                        @click="handleSeatClick(getSeat(seatId))" />
                    </template>
                  </div>

                  <!-- ทางเดิน — มีเมื่อมีที่นั่งอยู่ทั้งสองฝั่งจริง ๆ ไม่งั้นแถวจะถูกดันเบี้ยว -->
                  <template v-if="rowDef.right.length">
                    <div class="flex items-center justify-center shrink-0" :style="{ width: aislePx + 'px' }">
                      <div v-if="rowDef.hasAisle" class="w-px bg-gray-200 rounded-full"
                        :style="{ height: seatPx + 'px' }"></div>
                    </div>

                    <!-- Right group -->
                    <div class="flex" :style="{ gap: gapPx + 'px' }">
                      <template v-for="seatId in rowDef.right" :key="seatId">
                        <SeatButton :seat="getSeat(seatId)" :seat-id="seatId" :size="seatPx" :is-women-only="isWomenOnly"
                          @click="handleSeatClick(getSeat(seatId))" />
                      </template>
                    </div>
                  </template>
                </div>

                <!-- ถ่วงให้แถวอยู่กึ่งกลางลำตัวรถจริง ๆ ไม่ใช่กึ่งกลางของพื้นที่ที่เหลือ -->
                <div class="shrink-0" :style="{ width: gutterPx + 'px' }"></div>
              </div>
            </div>
          </div>

          <!-- ท้ายรถ: ช่องเก็บสัมภาระ -->
          <div class="mx-2 mt-2 rounded-2xl border-2 border-dashed border-gray-200 px-3 py-2.5 flex items-center justify-center gap-1.5">
            <span class="material-symbols-rounded text-[16px] text-gray-300 shrink-0" style="font-variation-settings:'FILL' 1,'wght' 400">luggage</span>
            <span class="text-gray-400 text-[10px] font-black tracking-widest uppercase text-center leading-tight">
              {{ layoutConfig.rear_label }}
            </span>
          </div>

          <!-- กระจกหลัง + ไฟท้าย -->
          <div class="relative h-7 pointer-events-none">
            <div class="absolute top-2 inset-x-[18%] h-3 border"
              :class="isWomenOnly ? 'bg-gradient-to-t from-pink-200/70 to-pink-50 border-pink-200/70' : 'bg-gradient-to-t from-sky-200/70 to-sky-50 border-sky-200/70'"
              style="border-radius: 4px 4px 12px 12px"></div>
            <div class="absolute top-1.5 left-2.5 w-2 h-4 rounded-full bg-rose-200"></div>
            <div class="absolute top-1.5 right-2.5 w-2 h-4 rounded-full bg-rose-200"></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Availability summary -->
    <div v-if="!readonly" class="flex items-center justify-between px-4 py-3 bg-gray-50 rounded-2xl border border-gray-100">
      <div class="flex items-center gap-2">
        <div class="w-2 h-2 rounded-full"
          :class="seatMap.available_seats === 0 ? 'bg-red-400' : seatMap.available_seats <= 3 ? 'bg-amber-400 animate-pulse' : 'bg-accent-light animate-pulse'"></div>
        <span class="text-xs font-bold text-gray-500">
          {{ $t('ว่าง') }} <span class="text-gray-800"
            :class="seatMap.available_seats === 0 ? 'text-red-500' : seatMap.available_seats <= 3 ? 'text-amber-600' : 'text-accent'">
            {{ seatMap.available_seats }}
          </span> {{ $t('/ {total_seats} ที่นั่ง', { total_seats: seatMap.total_seats }) }}
        </span>
      </div>
      <span v-if="seatMap.available_seats === 0" class="text-[11px] font-black text-red-500">{{ $t('เต็มแล้ว') }}</span>
      <span v-else-if="seatMap.available_seats <= 3" class="text-[11px] font-black text-amber-600 animate-pulse">{{ $t('ใกล้เต็ม!') }}</span>
      <span v-else class="text-[11px] font-bold text-gray-400">{{ $t('เลือกที่นั่งได้เลย') }}</span>
    </div>
    <div v-else class="text-center text-sm text-gray-400">
      {{ $t('ว่าง') }} <span class="font-bold" :class="isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]'">{{ seatMap.available_seats }}</span> {{ $t('/ {total_seats} ที่นั่ง', { total_seats: seatMap.total_seats }) }}
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, h, onBeforeUnmount, ref, watch } from 'vue';
import { useSeatsStore } from '../stores/seats';

const seatsStore = useSeatsStore();

const props = defineProps({
  seatMap: { type: Object, default: null },
  isWomenOnly: { type: Boolean, default: false },
  showNames: { type: Boolean, default: false },
  readonly: { type: Boolean, default: false },
});

const emit = defineEmits(['seat-click']);

// ─── Layout config ────────────────────────────────────────────────
const layoutConfig = computed(() => {
  const sm = props.seatMap;
  return {
    front_seat: sm?.front_seat ?? null,
    last_row_center: sm?.last_row_center ?? [],
    front_label: sm?.front_label || $t('หน้ารถ'),
    rear_label: sm?.rear_label || $t('ท้ายรถ (เก็บสัมภาระ)'),
    driver_icon: sm?.driver_icon || 'directions_car',
    show_driver: sm?.show_driver !== false,
    staff_icon: sm?.staff_icon || 'support_agent',
    show_staff: sm?.show_staff !== false,
    // ชนิดรถของผัง — เซิร์ฟเวอร์เติมมาเสมอ (App\Support\SeatLayoutFactory)
    // ผังรุ่นเก่าที่ไม่มีคีย์นี้ถือเป็นรถตู้
    layout_kind: sm?.layout_kind || 'van',
  };
});

const isBus = computed(() => layoutConfig.value.layout_kind === 'bus');

// รถตู้หัวมนรับฝากระโปรง ท้ายมนน้อยกว่า · รถบัสเป็นกล่องเหลี่ยมมุมมน
const shellRadius = computed(() =>
  isBus.value ? '28px 28px 22px 22px' : '72px 72px 30px 30px / 60px 60px 30px 30px'
);


// ─── Own seats ────────────────────────────────────────────────────
// ที่นั่งที่ผู้ใช้คนนี้ถืออยู่เอง (ล็อกไว้ หรืออยู่ในใบจองของตัวเอง) — ต้องแยกให้ออก
// จากที่นั่งของคนอื่น ไม่งั้นลูกค้าที่ล็อกที่นั่งไว้เองจะเห็นว่า "มีคนจองไปแล้ว"
function isOwnLock(seat) {
  if (props.readonly) return false;
  return seat?.status === 'locked' && seat?.locked_by_current_user === true;
}

function isOwnBooking(seat) {
  if (props.readonly) return false;
  return seat?.status === 'booked' && seat?.booked_by_current_user === true;
}

function isBlocked(seat) {
  if (!seat) return true;
  if (isOwnLock(seat)) return false; // ล็อกของตัวเอง เลือกซ้ำได้
  return seat.status === 'booked' || seat.status === 'locked';
}

const ownLockedSeatIds = computed(() =>
  (props.seatMap?.seats || []).filter(isOwnLock).map(s => s.id)
);

const ownSeatIds = computed(() =>
  (props.seatMap?.seats || []).filter(s => isOwnLock(s) || isOwnBooking(s)).map(s => s.id)
);

const hasOwnSeats = computed(() => !props.readonly && ownSeatIds.value.length > 0);

// ─── Seat style helpers ───────────────────────────────────────────
function seatBgClass(seat) {
  if (!seat) return 'bg-gray-50 border-gray-100';
  if (isOwnBooking(seat)) {
    return props.isWomenOnly
      ? 'bg-pink-50 border-[#db2777] border-dashed'
      : 'bg-accent-tint border-[var(--color-accent)] border-dashed';
  }
  // ไฟจราจร: ว่าง = เขียว, จองแล้ว = แดง + ไอคอนล็อค — อ่านออกตั้งแต่ระยะสายตาแรก
  // โดยไม่ต้องอ่านคำอธิบายสี
  if (seat.status === 'booked') return 'bg-rose-50 border-rose-200';
  if (isSelected(seat)) {
    return props.isWomenOnly
      ? 'bg-[#db2777] border-[#db2777] scale-105'
      : 'bg-[var(--color-accent)] border-[var(--color-accent)] scale-105';
  }
  if (isOwnLock(seat)) {
    return props.isWomenOnly
      ? 'bg-pink-50 border-[#db2777] border-dashed group-hover:bg-pink-100'
      : 'bg-accent-tint border-[var(--color-accent)] border-dashed group-hover:bg-accent/10';
  }
  if (seat.status === 'locked') return 'bg-amber-50 border-amber-200';
  if (props.readonly) return 'bg-accent-tint border-accent/25';
  return 'bg-accent-tint border-accent/40 group-hover:border-accent group-hover:bg-accent/10 group-hover:scale-105';
}

function seatIconClass(seat) {
  if (!seat) return 'text-gray-200';
  if (isOwnBooking(seat)) return props.isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]';
  if (seat.status === 'booked') return 'text-rose-400';
  if (isSelected(seat)) return 'text-white';
  if (isOwnLock(seat)) return props.isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]';
  if (seat.status === 'locked') return 'text-amber-400';
  return 'text-accent';
}

function seatLabelClass(seat) {
  if (!seat) return 'text-gray-300';
  if (isOwnBooking(seat)) return props.isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]';
  if (seat.status === 'booked') return 'text-rose-400';
  if (isSelected(seat)) return props.isWomenOnly ? 'text-[#db2777] font-black' : 'text-[var(--color-accent)] font-black';
  if (isOwnLock(seat)) return props.isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]';
  if (seat.status === 'locked') return 'text-amber-500';
  if (props.readonly) return 'text-gray-400';
  return 'text-gray-400 group-hover:text-accent';
}

// ─── Front passenger seat ─────────────────────────────────────────
const frontPassengerSeat = computed(() => {
  const frontId = layoutConfig.value.front_seat;
  if (!frontId || !props.seatMap?.seats) return null;
  return props.seatMap.seats.find(s => s.id === frontId) ?? null;
});

// ─── Build rows ───────────────────────────────────────────────────
const centerSeatIds = computed(() => new Set(layoutConfig.value.last_row_center || []));

const allRows = computed(() => {
  if (!props.seatMap?.seats) return [];
  const rows = props.seatMap.rows ?? 0;
  const columns = props.seatMap.columns ?? [];
  const result = [];
  for (let r = 1; r <= rows; r++) {
    const left = [], right = [], center = [];
    let hasAisle = false, inRight = false;
    for (const col of columns) {
      if (col === '') { hasAisle = true; inRight = true; continue; }
      const seatId = col + r;
      // ที่นั่งคู่คนขับถูกวาดแยกไว้ที่หัวรถแล้ว
      if (seatId === layoutConfig.value.front_seat) continue;
      if (!props.seatMap.seats.some(s => s.id === seatId)) continue;
      if (centerSeatIds.value.has(seatId)) center.push(seatId);
      else if (inRight) right.push(seatId);
      else left.push(seatId);
    }
    if (!left.length && !right.length && !center.length) continue;
    result.push({ row: r, left, right, center, hasAisle: hasAisle && right.length > 0 });
  }
  return result;
});

const bodyRows = computed(() => allRows.value);

// ─── Fit to the body width ────────────────────────────────────────
// รถบัส 2+2 และแถวหลัง 5 ที่ กว้างเกินพื้นห้องโดยสารถ้าวาดที่นั่งขนาดเต็ม — ย่อ
// ที่นั่งให้ทั้งคันพอดี วัดจากความกว้างจริงของพื้นบนจอ (มือถือแคบกว่าที่เดาไว้)
// ค่าตั้งต้นใช้แค่ตอนยังวัดไม่ได้ (ก่อน mount / เบราว์เซอร์ไม่มี ResizeObserver)
const floorEl = ref(null);
const floorWidth = ref(0);
let floorObserver = null;

watch(floorEl, (el) => {
  floorObserver?.disconnect();
  floorObserver = null;
  if (!el || typeof ResizeObserver === 'undefined') return;
  floorObserver = new ResizeObserver(([entry]) => {
    floorWidth.value = Math.floor(entry.contentRect.width);
  });
  floorObserver.observe(el);
}, { flush: 'post' });

onBeforeUnmount(() => floorObserver?.disconnect());

const bodyWidth = computed(() => floorWidth.value || (isBus.value ? 300 : 272));

const maxSeatsAcross = computed(() =>
  bodyRows.value.reduce(
    (widest, row) => Math.max(widest, row.left.length + row.center.length + row.right.length),
    3
  )
);

const showRowNumbers = computed(() => bodyRows.value.length >= 6);

const gapPx = computed(() => (maxSeatsAcross.value >= 5 ? 6 : 10));

const aislePx = computed(() => (maxSeatsAcross.value >= 5 ? 26 : 40));

// ช่องเลขแถวฝั่งซ้ายถูกถ่วงด้วยช่องเปล่าฝั่งขวาเท่ากัน แถวจึงอยู่กึ่งกลางลำตัวรถ
// จริง ไม่ใช่กึ่งกลางของพื้นที่ที่เหลือจากเลขแถว
const gutterPx = computed(() => (showRowNumbers.value ? 20 : 0));

const seatPx = computed(() => {
  const n = maxSeatsAcross.value;
  const budget =
    bodyWidth.value - gutterPx.value * 2 - aislePx.value - n * gapPx.value;

  return Math.max(32, Math.min(48, Math.floor(budget / n)));
});

function getSeat(id) {
  return props.seatMap?.seats?.find(s => s.id === id) || null;
}

function isSelected(seat) {
  if (props.readonly) return false;
  return seatsStore.selectedSeats.some(s => s.id === seat?.id);
}

function handleSeatClick(seat) {
  if (props.readonly) return;
  if (isBlocked(seat)) return;
  seatsStore.toggleSeat(seat);
  emit('seat-click', seat);
}

// คำกำกับใต้ที่นั่งเหลือไว้เฉพาะที่นั่งของตัวเอง — เขียน "จองแล้ว" ใต้ที่นั่ง
// ทุกที่ที่คนอื่นจองไป คือคำเดิมสิบรอบบนหน้าจอเดียว สถานะที่เหลือใช้สีกับไอคอนมุมบอก
function seatStatusLabel(seat) {
  if (isOwnBooking(seat)) return { text: $t('คุณจองแล้ว'), class: props.isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]' };
  if (isOwnLock(seat)) return { text: $t('ของคุณ'), class: props.isWomenOnly ? 'text-[#db2777]' : 'text-[var(--color-accent)]' };
  return null;
}

/// ไอคอนมุมที่นั่ง — แทนคำว่า "จองแล้ว" / "ล็อค" ที่เคยเขียนใต้ทุกที่นั่ง
function seatBadge(seat) {
  if (!seat) return null;
  if (isSelected(seat)) return { icon: 'check', class: 'bg-white text-[var(--color-accent)]' };
  if (isOwnBooking(seat) || isOwnLock(seat)) {
    return { icon: 'person', class: props.isWomenOnly ? 'bg-[#db2777] text-white' : 'bg-[var(--color-accent)] text-white' };
  }
  if (seat.status === 'booked') return { icon: 'lock', class: 'bg-rose-500 text-white' };
  if (seat.status === 'locked') return { icon: 'schedule', class: 'bg-amber-400 text-white' };
  return null;
}

function seatTitle(seat) {
  if (props.readonly) return '';
  if (isOwnBooking(seat)) {
    return seat.booking_ref ? $t('อยู่ในการจอง {booking_ref} ของคุณ', { booking_ref: seat.booking_ref }) : $t('อยู่ในการจองของคุณ');
  }
  if (seat?.status === 'booked') return $t('จองแล้ว');
  if (isOwnLock(seat)) return $t('คุณล็อคที่นั่งนี้ไว้ — คลิกเพื่อเลือกอีกครั้ง');
  if (seat?.status === 'locked') return $t('มีผู้ใช้อื่นกำลังจอง...');
  return $t('คลิกเพื่อเลือก');
}

// ─── Inline SeatButton ────────────────────────────────────────────
const SeatButton = (btnProps, { emit: btnEmit }) => {
  const seat = btnProps.seat;
  const seatId = btnProps.seatId;
  const size = btnProps.size || 48;
  const disabled = props.readonly || isBlocked(seat);

  const statusText = () => {
    const label = seatStatusLabel(seat);
    if (!label) return null;
    return h('span', { class: ['text-[9px] font-bold leading-none', label.class] }, label.text);
  };

  const badge = seatBadge(seat);

  return h('div', { class: 'relative group' }, [
    h('button', {
      disabled,
      onClick: () => { if (!disabled) btnEmit('click'); },
      class: [
        'group flex flex-col items-center gap-1 transition-all duration-200',
        props.readonly ? 'cursor-default' : disabled ? 'cursor-not-allowed' : 'cursor-pointer',
      ],
      title: seatTitle(seat),
    }, [
      h('div', {
        class: ['relative rounded-2xl flex items-center justify-center transition-all duration-200 border-2', seatBgClass(seat)],
        style: { width: `${size}px`, height: `${size}px` },
      }, [
        h('span', {
          class: ['material-symbols-rounded transition-all duration-200', seatIconClass(seat)],
          style: `font-variation-settings:'FILL' 1,'wght' 400;font-size:${Math.round(size * 0.46)}px`,
        }, 'event_seat'),
        badge ? h('span', {
          class: ['absolute -top-1 -right-1 rounded-full flex items-center justify-center', badge.class],
          style: 'width:16px;height:16px',
        }, [
          h('span', {
            class: 'material-symbols-rounded',
            style: "font-variation-settings:'FILL' 1,'wght' 500;font-size:11px",
          }, badge.icon),
        ]) : null,
      ]),
      h('span', {
        class: ['text-[10px] font-extrabold leading-none transition-colors', seatLabelClass(seat)],
      }, seat?.label ?? seatId),
      statusText(),
    ]),
    (props.showNames && seat?.passenger_name) ? h('div', {
      class: 'absolute bottom-full left-1/2 -translate-x-1/2 mb-2 px-2.5 py-1.5 bg-gray-900 text-white text-[10px] rounded-xl opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none whitespace-nowrap z-50 font-bold'
    }, seat.passenger_name) : null
  ]);
};
SeatButton.props = { seat: Object, seatId: String, size: Number, isWomenOnly: Boolean };
SeatButton.emits = ['click'];
</script>

<style scoped>
:deep(.material-symbols-rounded) {
  font-family: 'Material Symbols Rounded' !important;
  font-weight: normal !important;
  font-style: normal !important;
  line-height: 1;
  letter-spacing: normal;
  text-transform: none;
  white-space: nowrap;
  word-wrap: normal;
  direction: ltr;
  -webkit-font-smoothing: antialiased;
  text-rendering: optimizeLegibility;
  font-feature-settings: 'liga';
}
</style>
