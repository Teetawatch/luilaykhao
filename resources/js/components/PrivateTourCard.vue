<template>
  <!-- ทัวร์ส่วนตัว — เลือกวัน เวลา จำนวนคน แล้วไปหน้าจองได้ทันที (ไม่ต้องรอใบเสนอราคา) -->
  <div class="rounded-[1.5rem] border border-violet-100 bg-white p-5">
    <div class="flex items-start gap-3">
      <span class="material-symbols-rounded text-[24px] text-violet-600 shrink-0 mt-0.5">airport_shuttle</span>
      <div class="min-w-0 flex-1">
        <p class="text-base font-extrabold text-[var(--color-text-dark)]">{{ $t('ทัวร์ส่วนตัว') }}</p>
        <p class="text-xs font-medium text-[var(--color-text-muted)] mt-0.5 leading-relaxed">
          {{ $t('รถและไกด์ทั้งคันเป็นของกลุ่มคุณ เลือกวันและเวลาเอง · กลุ่มละ {min}–{max} คน', { min: tour.min_people, max: tour.max_people }) }}
        </p>
        <p class="mt-2 text-sm font-extrabold text-violet-700">
          {{ $t('เริ่มต้นคนละ ฿{price}', { price: Number(tour.from_price).toLocaleString() }) }}
        </p>
      </div>
    </div>

    <div class="mt-4 space-y-3">
      <label class="block">
        <span class="text-xs font-bold text-[var(--color-text-muted)] block mb-1">{{ $t('วันเดินทาง') }}</span>
        <input
          v-model="date"
          type="date"
          :min="minDate"
          :max="maxDate"
          class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm font-bold"
        />
      </label>

      <div>
        <span class="text-xs font-bold text-[var(--color-text-muted)] block mb-1">{{ $t('เวลาออก') }}</span>
        <div class="flex flex-wrap gap-2">
          <button
            v-for="slot in slots"
            :key="slot.time"
            type="button"
            :disabled="!slot.available"
            class="rounded-full border px-4 py-1.5 text-sm font-bold transition-colors disabled:opacity-40 disabled:line-through"
            :class="time === slot.time ? 'border-violet-600 bg-violet-600 text-white' : 'border-gray-200 text-[var(--color-text-dark)] hover:border-violet-300'"
            @click="time = slot.time"
          >
            {{ slot.time }}
          </button>
        </div>
      </div>

      <div class="flex items-center justify-between gap-3">
        <span class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('จำนวนคน') }}</span>
        <div class="inline-flex items-center gap-3">
          <button type="button" class="stepper-btn" :disabled="people <= tour.min_people" @click="people--">
            <span class="material-symbols-rounded text-[18px]">remove</span>
          </button>
          <span class="w-8 text-center text-base font-black tabular-nums">{{ people }}</span>
          <button type="button" class="stepper-btn" :disabled="people >= tour.max_people" @click="people++">
            <span class="material-symbols-rounded text-[18px]">add</span>
          </button>
        </div>
      </div>

      <div class="flex items-baseline justify-between gap-3 rounded-xl bg-violet-50 px-4 py-3">
        <span class="text-xs font-bold text-violet-700">
          {{ $t('คนละ ฿{price} × {n} คน', { price: perPerson.toLocaleString(), n: people }) }}
        </span>
        <span class="text-lg font-black text-violet-800 tabular-nums">{{ $t('฿{toLocaleString}', { toLocaleString: (perPerson * people).toLocaleString() }) }}</span>
      </div>

      <p v-if="problem" class="text-xs font-bold text-amber-700">{{ problem }}</p>

      <button
        type="button"
        :disabled="busy || !canBook"
        class="w-full rounded-xl bg-violet-600 py-3 text-sm font-extrabold text-white disabled:opacity-40"
        @click="book"
      >
        {{ busy ? $t('กำลังกันคิว...') : $t('จองแบบส่วนตัว') }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import { useAuthModal } from '../stores/authModal';
import { useToast } from '../lib/toast';
import { privateTourPricePerPerson } from '../lib/privateTour';
import { apiErrorMessage } from '../lib/apiError';

const props = defineProps({
  trip: { type: Object, required: true },
});

const router = useRouter();
const auth = useAuthStore();
const toast = useToast();

const tour = computed(() => props.trip.private_tour);

// วันที่ตามเวลาไทย — ปฏิทินของเบราว์เซอร์อยู่โซนไหนก็ได้
function bangkokDate(offsetDays = 0) {
  const now = new Date(Date.now() + 7 * 3600 * 1000 + offsetDays * 86400 * 1000);
  return now.toISOString().slice(0, 10);
}
const minDate = computed(() => bangkokDate(Number(tour.value.min_days_ahead) || 0));
const maxDate = bangkokDate(180);

const date = ref(minDate.value);
const time = ref(tour.value.times?.[0] || '');
const people = ref(Number(tour.value.min_people) || 1);
const availability = ref(null);
const busy = ref(false);

const perPerson = computed(() => privateTourPricePerPerson(tour.value, people.value) || 0);
const slots = computed(() => {
  const fromServer = availability.value?.date === date.value ? availability.value.slots : null;
  return (tour.value.times || []).map(t => ({
    time: t,
    available: fromServer ? !!fromServer.find(s => s.time === t)?.available : true,
  }));
});
const problem = computed(() => (availability.value?.date === date.value && !availability.value.bookable)
  ? availability.value.reason
  : '');
const canBook = computed(() => !!date.value && !!time.value && perPerson.value > 0 && !problem.value
  && slots.value.some(s => s.time === time.value && s.available));

async function loadAvailability() {
  if (!date.value) return;
  const asked = date.value;
  try {
    const res = await api.get(`/trips/${props.trip.slug}/private-tour/availability`, { params: { date: asked } });
    if (date.value === asked) availability.value = res.data?.data || null;
  } catch {
    availability.value = null;
  }
}
watch(date, loadAvailability, { immediate: true });

async function book() {
  if (!auth.isLoggedIn) {
    const ok = await useAuthModal().show({ redirect: router.currentRoute.value.fullPath });
    if (!ok) return;
  }
  busy.value = true;
  try {
    const res = await api.post(`/trips/${props.trip.slug}/private-tour/hold`, {
      date: date.value,
      time: time.value,
      people: people.value,
    });
    const scheduleId = res.data?.data?.id;
    if (scheduleId) router.push(`/booking/${scheduleId}`);
  } catch (err) {
    toast.error(apiErrorMessage(err, $t('กันคิวไม่สำเร็จ กรุณาลองใหม่')));
    loadAvailability();
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.stepper-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border-radius: 9999px;
  border: 1px solid rgb(229 231 235);
  color: var(--color-text-dark);
}
.stepper-btn:disabled {
  opacity: 0.35;
}
</style>
