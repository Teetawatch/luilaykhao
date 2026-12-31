<template>
  <section v-if="available" class="bg-white rounded-3xl border border-gray-100 overflow-hidden">
    <button type="button" :aria-expanded="open" @click="open = !open"
      class="w-full px-6 py-4 flex items-center gap-3 text-left cursor-pointer">
      <span class="material-symbols-rounded text-accent text-[22px] shrink-0" style="font-variation-settings:'FILL' 0,'wght' 400">person_search</span>
      <span class="flex-1 min-w-0">
        <span class="block text-base font-black text-gray-900">{{ $t('ช่วยเลือกที่นั่ง') }}</span>
        <span class="block text-sm text-gray-500 font-medium">{{ $t('บอกสิ่งที่ต้องการ แล้วเราจะแนะนำที่ว่างที่เหมาะกับคุณ') }}</span>
      </span>
      <span class="material-symbols-rounded text-gray-400 text-[22px] shrink-0">{{ open ? 'expand_less' : 'expand_more' }}</span>
    </button>

    <div v-if="open" class="px-6 pb-6 space-y-5 border-t border-gray-100 pt-5">
      <div class="flex items-center justify-between gap-4">
        <span class="text-sm font-bold text-gray-900">{{ $t('เดินทางกี่คน') }}</span>
        <div class="flex items-center gap-1">
          <button type="button" class="advisor-step" :disabled="people <= 1" :aria-label="$t('ลดจำนวนคน')" @click="setPeople(people - 1)">
            <span class="material-symbols-rounded text-[20px]">remove</span>
          </button>
          <span class="w-10 text-center text-base font-black text-gray-900" aria-live="polite">{{ people }}</span>
          <button type="button" class="advisor-step" :disabled="people >= maxPeople" :aria-label="$t('เพิ่มจำนวนคน')" @click="setPeople(people + 1)">
            <span class="material-symbols-rounded text-[20px]">add</span>
          </button>
        </div>
      </div>

      <div>
        <p class="text-sm font-bold text-gray-900 mb-2.5">{{ $t('ต้องการแบบไหน (เลือกได้หลายข้อ)') }}</p>
        <div class="grid grid-cols-2 gap-2">
          <button v-for="choice in choices" :key="choice.key" type="button" :aria-pressed="prefs.includes(choice.key)"
            :disabled="choice.key === 'together' && maxPeople < 2" @click="togglePref(choice.key)"
            class="min-h-11 px-3 py-2 rounded-xl border text-sm font-bold flex items-center gap-2 text-left transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
            :class="prefs.includes(choice.key) ? 'bg-accent border-accent text-white' : 'bg-white border-gray-300 text-gray-700 hover:border-accent'">
            <span class="material-symbols-rounded text-[18px] shrink-0">{{ choice.icon }}</span>
            <span class="leading-tight">{{ choice.label }}</span>
          </button>
        </div>
      </div>

      <div v-if="prefs.length" aria-live="polite" class="space-y-3">
        <p v-if="!result.exact" class="text-sm font-medium text-amber-700">{{ $t('ไม่มีที่ว่างที่ตรงทุกข้อ ที่ใกล้เคียงที่สุดคือ') }}</p>
        <div v-for="(option, i) in result.options" :key="option.ids.join()" class="flex items-center gap-3 p-3 rounded-2xl border border-gray-200">
          <span class="shrink-0 w-6 h-6 rounded-full bg-gray-900 text-white text-xs font-black flex items-center justify-center">{{ i + 1 }}</span>
          <div class="flex-1 min-w-0">
            <p class="text-sm font-black text-gray-900">{{ $t('ที่นั่ง {v}', { v: option.seats.map((seat) => seat.label ?? seat.id).join(', ') }) }}</p>
            <p class="text-xs text-gray-600 font-medium leading-snug mt-0.5">{{ optionFacts(option.seats).join(' · ') }}</p>
          </div>
          <span v-if="isChosen(option)" class="shrink-0 text-sm font-bold text-accent flex items-center gap-1">
            <span class="material-symbols-rounded text-[18px]">check</span>{{ $t('เลือกแล้ว') }}
          </span>
          <button v-else type="button" @click="seatsStore.setSelection(option.seats)"
            class="shrink-0 min-h-11 px-4 rounded-xl bg-accent text-white text-sm font-bold hover:bg-accent-mid transition-colors cursor-pointer">
            {{ $t('เลือก') }}
          </button>
        </div>
        <p class="text-xs text-gray-500 leading-relaxed">{{ $t('แนะนำจากตำแหน่งในผังที่นั่ง ไม่ได้รับประกันว่าจะไม่{motion}', { motion: motionWord(isBoat) }) }}</p>
      </div>
    </div>
  </section>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { canAdviseSeats, recommendSeats } from '../lib/seatAdvisor';
import { motionWord, optionFacts } from '../lib/seatLabels';
import { useSeatsStore } from '../stores/seats';

const props = defineProps({ seatMap: { type: Object, default: null } });
/** { seatId: หมายเลขตัวเลือก } ให้ผังวาดเลขเดียวกับรายการ */
const emit = defineEmits(['highlight']);

const seatsStore = useSeatsStore();
const open = ref(false);
const people = ref(1);
const prefs = ref([]);

const isBoat = computed(() => props.seatMap?.layout_kind === 'boat');

const freeSeats = computed(() => (props.seatMap?.seats || []).filter((seat) =>
  seat.status === 'available' || (seat.status === 'locked' && seat.locked_by_current_user === true)));

const available = computed(() => canAdviseSeats(props.seatMap) && freeSeats.value.length > 0);
const maxPeople = computed(() => Math.min(10, freeSeats.value.length));

const choices = computed(() => [
  { key: 'motion', icon: 'sick', label: isBoat.value ? $t('เมาเรือง่าย') : $t('เมารถง่าย') },
  { key: 'window', icon: 'window', label: $t('ริมหน้าต่าง') },
  { key: 'aisle', icon: 'directions_walk', label: $t('ลุกสะดวก') },
  { key: 'together', icon: 'group', label: $t('นั่งติดกัน') },
]);

const result = computed(() => recommendSeats(freeSeats.value, { people: people.value, prefs: prefs.value }));

const without = (key) => prefs.value.filter((pref) => pref !== key);

// "นั่งติดกัน" มีความหมายเมื่อไปมากกว่าหนึ่งคน จำนวนคนกับข้อนี้จึงเปลี่ยนตามกัน
function setPeople(next) {
  const before = people.value;
  people.value = Math.min(maxPeople.value, Math.max(1, next));
  if (before === 1 && people.value > 1) prefs.value = [...without('together'), 'together'];
  if (people.value === 1) prefs.value = without('together');
}

function togglePref(key) {
  if (prefs.value.includes(key)) {
    prefs.value = without(key);
    return;
  }
  prefs.value = [...prefs.value, key];
  if (key === 'together' && people.value === 1) people.value = 2;
}

function isChosen(option) {
  const chosen = seatsStore.selectedSeatIds;
  return chosen.length === option.ids.length && option.ids.every((id) => chosen.includes(id));
}

// เปิดครั้งแรกเริ่มจากจำนวนที่นั่งที่เลือกไว้แล้ว
watch(open, (isOpen) => {
  if (isOpen && !prefs.value.length) setPeople(seatsStore.selectedSeats.length || 1);
});

// ที่ว่างลดลงระหว่างที่เปิดหน้าอยู่
watch(maxPeople, (max) => {
  if (max > 0 && people.value > max) setPeople(max);
});

const highlights = computed(() => {
  if (!open.value || !available.value) return {};
  return Object.fromEntries(result.value.options.flatMap((option, i) => option.ids.map((id) => [id, i + 1])));
});
watch(highlights, (value) => emit('highlight', value));
onBeforeUnmount(() => emit('highlight', {}));
</script>

<style scoped>
.advisor-step {
  width: 44px;
  height: 44px;
  border: 1px solid #d1d5db;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #374151;
  cursor: pointer;
}

.advisor-step:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}
</style>
