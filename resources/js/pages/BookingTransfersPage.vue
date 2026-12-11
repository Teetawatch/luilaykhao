<template>
  <div v-if="loading" class="flex items-center justify-center min-h-[60vh]">
    <div class="w-12 h-12 rounded-full border-4 border-emerald-200 border-t-emerald-600 animate-spin"></div>
  </div>

  <div v-else-if="loadError" class="flex flex-col items-center justify-center min-h-[60vh] text-gray-500 font-anuphan px-4 text-center">
    <span class="material-symbols-rounded text-6xl mb-4 text-gray-300">sentiment_dissatisfied</span>
    <p class="text-lg">{{ loadError }}</p>
  </div>

  <div v-else class="font-anuphan bg-[#f9f9f9] min-h-screen pt-6 sm:pt-8 pb-14 sm:pb-24 px-4 md:px-8 lg:px-12">
    <div class="max-w-2xl mx-auto mb-6">
      <router-link :to="`/confirmation/${ref_}`" class="inline-flex items-center gap-2 text-sm font-bold text-gray-500 hover:text-emerald-700 transition-colors">
        <span class="material-symbols-rounded text-[18px]">arrow_back</span> {{ $t('กลับไปหน้าการจอง') }}
      </router-link>
    </div>

    <div class="max-w-2xl mx-auto space-y-6">
      <div class="text-center">
        <div class="w-16 h-16 rounded-2xl bg-emerald-100 flex items-center justify-center mx-auto mb-4">
          <span class="material-symbols-rounded text-emerald-600 text-[36px]">airport_shuttle</span>
        </div>
        <h1 class="text-3xl font-black text-gray-900 mb-2">{{ $t('รถรับส่ง') }}</h1>
        <p class="text-gray-500 font-bold">#{{ ref_ }}</p>
        <p class="text-sm text-gray-500 mt-2">{{ $t('รถส่วนตัวรับ-ส่งระหว่างที่พักกับสนามบินหรือจุดนัด ราคาต่อคัน ไม่แชร์กับคนอื่น') }}</p>
      </div>

      <div v-if="!overview.open" class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm font-bold text-amber-800" data-testid="transfer-closed">
        {{ overview.closed_reason }}
      </div>

      <!-- เที่ยวที่ยังไม่จ่ายมีได้ทีละเที่ยว -->
      <section v-if="unpaid" class="rounded-3xl bg-amber-50 border border-amber-200 p-5 space-y-3" data-testid="transfer-unpaid">
        <p class="text-sm font-bold text-amber-900">
          {{ $t('มีรถรับส่งรอชำระ ฿{amount} — ชำระภายใน 24 ชั่วโมงเพื่อยืนยัน ไม่เช่นนั้นระบบจะยกเลิกให้', { amount: money(unpaid.price) }) }}
        </p>
        <router-link :to="{ path: `/extra-payment/${ref_}`, query: { for: 'transfer' } }"
          class="w-full py-3 rounded-2xl bg-amber-500 text-white font-black text-sm hover:bg-amber-600 flex items-center justify-center gap-2">
          <span class="material-symbols-rounded text-[18px]">payments</span>
          {{ $t('ชำระ ฿{amount}', { amount: money(overview.extra_due > 0 ? overview.extra_due : unpaid.price) }) }}
        </router-link>
      </section>

      <!-- ฟอร์มจอง -->
      <section v-if="overview.open && !unpaid" class="bg-white rounded-3xl p-5 md:p-6 border border-gray-100 space-y-5">
        <div class="space-y-2">
          <h2 class="text-lg font-black text-gray-900">{{ $t('เลือกบริการ') }}</h2>
          <button v-for="s in services" :key="s.id" type="button" :data-service="s.id" @click="pickService(s)"
            class="w-full text-left flex items-start gap-3 rounded-2xl border p-3 transition-colors"
            :class="service?.id === s.id ? 'border-emerald-500 bg-emerald-50/60' : 'border-gray-100 hover:border-gray-200'">
            <span class="material-symbols-rounded text-emerald-600 text-[26px] mt-0.5">{{ s.kind === 'airport' ? 'flight' : 'hotel' }}</span>
            <span class="flex-1 min-w-0">
              <span class="block font-bold text-gray-900">{{ s.title }}</span>
              <span class="block text-xs text-gray-500">{{ s.destination_name }}<template v-if="s.duration_minutes"> · {{ $t('ประมาณ {min} นาที', { min: s.duration_minutes }) }}</template></span>
              <span v-if="s.description" class="block text-xs text-gray-500 mt-0.5">{{ s.description }}</span>
            </span>
            <span class="text-sm font-black text-emerald-700 whitespace-nowrap">{{ $t('เริ่ม ฿{amount}', { amount: money(s.from_price) }) }}</span>
          </button>
        </div>

        <template v-if="service">
          <!-- ทิศทาง -->
          <div v-if="service.directions.length > 1" class="grid grid-cols-2 gap-2">
            <button v-for="d in service.directions" :key="d" type="button" @click="form.direction = d" :data-direction="d"
              class="py-3 px-2 rounded-2xl border text-sm font-bold"
              :class="form.direction === d ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-gray-200 text-gray-600'">
              {{ directionLabel(d) }}
            </button>
          </div>
          <p v-else class="text-sm font-bold text-gray-700">{{ directionLabel(form.direction) }}</p>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="block">
              <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('วันที่') }}</span>
              <input v-model="form.service_date" type="date" :min="minDate" :max="overview.window?.to" data-field="date"
                class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm" />
            </label>
            <template v-if="isAirport">
              <label class="block">
                <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('เลขเที่ยวบิน') }}</span>
                <input v-model="form.flight_number" type="text" maxlength="12" placeholder="FD3435" data-field="flight"
                  class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm uppercase" />
              </label>
              <label class="block">
                <span class="block text-sm font-bold text-gray-700 mb-1">{{ form.direction === 'from' ? $t('เวลาเครื่องลง') : $t('เวลาเครื่องออก') }}</span>
                <input v-model="form.flight_time" type="time" data-field="flight-time"
                  class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm" />
              </label>
            </template>
            <label v-if="needsPickupTime" class="block">
              <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('เวลาให้รถไปรับที่ที่พัก') }}</span>
              <input v-model="form.pickup_time" type="time" data-field="pickup-time"
                class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm" />
              <span v-if="latestPickup" class="block text-xs text-gray-500 mt-1">{{ $t('รับไม่เกิน {time} น. เพื่อถึงสนามบินก่อนเครื่องออก 2 ชั่วโมง', { time: latestPickup }) }}</span>
            </label>
          </div>
          <p v-if="isAirport && form.direction === 'from'" class="text-xs text-gray-500 -mt-2">
            {{ $t('รถรอรับตามเวลาเครื่องลง และรอฟรี {min} นาที — ถ้าเครื่องดีเลย์ แจ้งทีมงานในแชทได้เลย', { min: service.free_wait_minutes }) }}
          </p>

          <!-- ที่พัก -->
          <div>
            <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('โรงแรม / ที่พัก') }}</span>
            <button type="button" @click="showPlace = true" data-field="place"
              class="w-full flex items-center gap-3 px-4 py-3 rounded-xl border text-left"
              :class="form.place ? 'border-emerald-300 bg-emerald-50/40' : 'border-dashed border-gray-300'">
              <span class="material-symbols-rounded text-emerald-600">hotel</span>
              <span class="flex-1 min-w-0 text-sm" :class="form.place ? 'font-bold text-gray-900' : 'text-gray-500'">
                {{ form.place ? form.place.label : $t('ค้นหาหรือปักหมุดโรงแรม') }}
              </span>
              <span class="material-symbols-rounded text-gray-400">chevron_right</span>
            </button>
          </div>

          <!-- จำนวนคน กระเป๋า -->
          <div class="grid grid-cols-2 gap-3">
            <div v-for="field in ['passengers', 'luggage']" :key="field" class="rounded-xl border border-gray-200 px-4 py-3">
              <span class="block text-xs font-bold text-gray-500 mb-1">{{ field === 'passengers' ? $t('ผู้โดยสาร') : $t('กระเป๋าใหญ่') }}</span>
              <div class="flex items-center justify-between">
                <button type="button" class="w-8 h-8 rounded-full border border-emerald-200 text-emerald-700 disabled:opacity-30"
                  :disabled="form[field] <= (field === 'passengers' ? 1 : 0)" @click="form[field]--" :aria-label="$t('ลดจำนวน')">−</button>
                <span class="font-black tabular-nums" :data-count="field">{{ form[field] }}</span>
                <button type="button" class="w-8 h-8 rounded-full border border-emerald-200 text-emerald-700 disabled:opacity-30"
                  :disabled="form[field] >= 30" @click="form[field]++" :aria-label="$t('เพิ่มจำนวน')">+</button>
              </div>
            </div>
          </div>

          <!-- ขนาดรถ -->
          <div class="space-y-2">
            <span class="block text-sm font-bold text-gray-700">{{ $t('ขนาดรถ') }}</span>
            <button v-for="t in service.vehicle_tiers" :key="t.key" type="button" :data-tier="t.key" :disabled="!fits(t)" @click="form.vehicle_key = t.key"
              class="w-full flex items-center gap-3 rounded-2xl border p-3 text-left disabled:opacity-40 disabled:cursor-not-allowed"
              :class="form.vehicle_key === t.key ? 'border-emerald-500 bg-emerald-50/60' : 'border-gray-100'">
              <span class="material-symbols-rounded text-gray-500">{{ t.max_passengers > 4 ? 'airport_shuttle' : 'local_taxi' }}</span>
              <span class="flex-1">
                <span class="block font-bold text-gray-900">{{ t.label }}</span>
                <span class="block text-xs text-gray-500">
                  {{ $t('นั่งได้ {count} คน', { count: t.max_passengers }) }}<template v-if="t.max_luggage != null"> · {{ $t('กระเป๋าใหญ่ {count} ใบ', { count: t.max_luggage }) }}</template>
                </span>
              </span>
              <span class="font-black tabular-nums">฿{{ money(t.price) }}</span>
            </button>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="block">
              <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('ชื่อผู้ติดต่อ') }}</span>
              <input v-model="form.contact_name" type="text" maxlength="120"
                class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm" />
            </label>
            <label class="block">
              <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('เบอร์ที่คนขับโทรหาได้') }}</span>
              <input v-model="form.contact_phone" type="tel" maxlength="30"
                class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm" />
            </label>
          </div>
          <label class="block">
            <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('หมายเหตุถึงคนขับ (ถ้ามี)') }}</span>
            <textarea v-model="form.note" rows="2" maxlength="500" :placeholder="$t('เช่น มีรถเข็นเด็ก 1 คัน')"
              class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm resize-none"></textarea>
          </label>

          <p v-if="service.meeting_instructions" class="text-xs text-gray-600 bg-gray-50 rounded-xl p-3 flex gap-2">
            <span class="material-symbols-rounded text-[18px] text-emerald-600">pin_drop</span>{{ service.meeting_instructions }}
          </p>

          <p v-if="submitError" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl p-3">{{ submitError }}</p>
          <button type="button" :disabled="!canSubmit || submitting" @click="submit" data-testid="transfer-submit"
            class="w-full py-4 rounded-2xl font-black text-base flex items-center justify-center gap-2 bg-emerald-600 text-white hover:bg-emerald-700 disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed">
            <span v-if="submitting" class="w-5 h-5 rounded-full border-2 border-white/30 border-t-white animate-spin"></span>
            <template v-else>{{ tier ? $t('จองและชำระ · ฿{amount}', { amount: money(tier.price) }) : $t('เลือกขนาดรถ') }}</template>
          </button>
        </template>
      </section>

      <!-- รายการที่จองแล้ว -->
      <section v-if="orders.length" class="space-y-3">
        <h2 class="text-lg font-black text-gray-900">{{ $t('รถรับส่งที่จองไว้') }}</h2>
        <div v-for="o in orders" :key="o.id" :data-order="o.id" class="bg-white rounded-2xl border border-gray-100 p-4 space-y-2">
          <div class="flex items-center justify-between gap-3">
            <p class="font-black text-gray-900">{{ o.service_title }}</p>
            <span class="text-xs font-black px-2.5 py-1 rounded-full" :class="statusClass(o)">{{ statusLabel(o) }}</span>
          </div>
          <p class="text-sm text-gray-700 flex items-center gap-1.5">
            <span class="material-symbols-rounded text-[18px] text-emerald-600">schedule</span>
            {{ formatDate(o.service_date) }} · {{ o.pickup_time }}
          </p>
          <p class="text-sm text-gray-700">{{ o.direction === 'to' ? `${o.place_name} → ${o.destination_name}` : `${o.destination_name} → ${o.place_name}` }}</p>
          <p v-if="o.flight_number" class="text-sm text-gray-600 flex items-center gap-1.5">
            <span class="material-symbols-rounded text-[18px]">flight</span>
            {{ o.flight_number }} · {{ o.direction === 'from' ? $t('เครื่องลง {time}', { time: o.flight_time }) : $t('เครื่องออก {time}', { time: o.flight_time }) }}
          </p>
          <p class="text-xs text-gray-500">{{ $t('{count} คน', { count: o.passengers }) }} · {{ o.vehicle_label }} · ฿{{ money(o.price) }}</p>
          <div v-if="o.assigned" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900 space-y-0.5">
            <p class="font-black">{{ $t('ทะเบียน {plate}', { plate: o.vehicle_plate }) }}<template v-if="o.vehicle_desc"> · {{ o.vehicle_desc }}</template></p>
            <p>{{ $t('คนขับ {name}', { name: o.driver_name }) }} · <a :href="`tel:${o.driver_phone}`" class="underline font-bold">{{ o.driver_phone }}</a></p>
          </div>
          <p v-else-if="o.status === 'confirmed'" class="text-xs text-gray-500">{{ $t('ทีมงานจะแจ้งทะเบียนรถและเบอร์คนขับก่อนวันเดินทาง') }}</p>
          <p v-if="o.meeting_instructions && ['confirmed', 'awaiting_payment'].includes(o.status)" class="text-xs text-gray-600 bg-gray-50 rounded-xl p-3">{{ o.meeting_instructions }}</p>
          <p v-if="o.status === 'cancelled' && o.cancel_reason" class="text-xs text-gray-400">{{ o.cancel_reason }}</p>
          <button v-if="o.status === 'awaiting_payment'" type="button" @click="cancel(o)" :disabled="cancelling" data-testid="transfer-cancel"
            class="px-4 py-2 rounded-xl border border-gray-200 text-sm font-bold text-gray-600 hover:bg-gray-50">
            {{ $t('ยกเลิกรายการนี้') }}
          </button>
        </div>
      </section>
    </div>

    <CustomPickupModal v-if="showPlace && service" :title="$t('โรงแรม / ที่พัก')" service-area
      :trip="{ pickup_mode: 'hotel', pickup_zone: service.pickup_zone, pickup_outside_fee: null }"
      :center-lat="centerLat" :center-lng="centerLng"
      :initial="form.place" @close="showPlace = false" @confirm="onPlace" />
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { ref, computed, reactive, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../lib/axios';
import { useSwal } from '../lib/swal';
import CustomPickupModal from '../components/CustomPickupModal.vue';

/**
 * รถรับส่งโรงแรม ↔ สถานที่ท่องเที่ยว / สนามบิน (TransferBookingService)
 * ขายคู่ใบจองที่ยืนยันแล้ว ยอดเข้าเป็นยอดเพิ่มเติม จ่ายต่อที่ /extra-payment?for=transfer
 * เซิร์ฟเวอร์ตัดสินทุกกติกา (เขต เวลาเที่ยวบิน ขนาดรถ) — หน้านี้แค่กันกดผิดก่อน
 */
const AIRPORT_CHECKIN_MINUTES = 120;

const route = useRoute();
const router = useRouter();
const swal = useSwal();
const ref_ = route.params.bookingRef;

const loading = ref(true);
const loadError = ref('');
const overview = ref({});
const service = ref(null);
const showPlace = ref(false);
const submitting = ref(false);
const submitError = ref('');
const cancelling = ref(false);

const form = reactive({
  direction: 'from',
  service_date: '',
  pickup_time: '',
  flight_number: '',
  flight_time: '',
  place: null,
  passengers: 1,
  luggage: 0,
  vehicle_key: '',
  contact_name: '',
  contact_phone: '',
  note: '',
});

const services = computed(() => overview.value.services || []);
const orders = computed(() => overview.value.orders || []);
const unpaid = computed(() => orders.value.find((o) => o.status === 'awaiting_payment'));
const isAirport = computed(() => service.value?.kind === 'airport');
const needsPickupTime = computed(() => !isAirport.value || form.direction === 'to');
const tier = computed(() => service.value?.vehicle_tiers.find((t) => t.key === form.vehicle_key) || null);
const minDate = computed(() => {
  const today = new Date().toISOString().slice(0, 10);
  const from = overview.value.window?.from || today;
  return from > today ? from : today;
});
const centerLat = computed(() => Number(service.value?.destination_lat) || 13.7563);
const centerLng = computed(() => Number(service.value?.destination_lng) || 100.5018);

const latestPickup = computed(() => {
  if (!isAirport.value || form.direction !== 'to' || !/^\d{2}:\d{2}$/.test(form.flight_time)) return '';
  const [h, m] = form.flight_time.split(':').map(Number);
  const minutes = h * 60 + m - AIRPORT_CHECKIN_MINUTES - (service.value.duration_minutes || 60);
  if (minutes < 0) return '';
  return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
});

const canSubmit = computed(() => {
  if (!service.value || !tier.value || !form.service_date || !form.place) return false;
  if (!form.contact_name.trim() || !form.contact_phone.trim()) return false;
  if (isAirport.value && (!form.flight_number.trim() || !form.flight_time)) return false;
  if (needsPickupTime.value && !form.pickup_time) return false;
  return fits(tier.value);
});

function money(n) {
  return Number(n || 0).toLocaleString();
}

function formatDate(d) {
  return d ? new Date(`${d}T12:00:00`).toLocaleDateString(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short' }) : '';
}

function directionLabel(d) {
  const s = service.value;
  if (!s) return '';
  if (s.kind === 'airport') return d === 'from' ? $t('รับจากสนามบิน') : $t('ส่งไปสนามบิน');
  return d === 'to' ? $t('ที่พัก → {place}', { place: s.destination_name }) : $t('{place} → ที่พัก', { place: s.destination_name });
}

function fits(t) {
  return form.passengers <= t.max_passengers && (t.max_luggage == null || form.luggage <= t.max_luggage);
}

function statusLabel(o) {
  if (o.status === 'confirmed') return o.assigned ? $t('จัดรถแล้ว') : $t('ยืนยันแล้ว');
  return { awaiting_payment: $t('รอชำระ'), completed: $t('เสร็จแล้ว'), cancelled: $t('ยกเลิกแล้ว') }[o.status] || o.status;
}

function statusClass(o) {
  return {
    awaiting_payment: 'bg-amber-100 text-amber-800',
    confirmed: 'bg-green-100 text-green-700',
    completed: 'bg-sky-100 text-sky-700',
    cancelled: 'bg-gray-100 text-gray-500',
  }[o.status] || 'bg-gray-100 text-gray-500';
}

function pickService(s) {
  service.value = s;
  if (!s.directions.includes(form.direction)) form.direction = s.directions[0];
  form.vehicle_key = (s.vehicle_tiers.find((t) => fits(t)) || {}).key || '';
  submitError.value = '';
}

function onPlace(place) {
  form.place = place;
  showPlace.value = false;
}

// จำนวนคน/กระเป๋าเปลี่ยน — ถ้ารถที่เลือกไว้ไม่พอ เลื่อนไปคันเล็กสุดที่พอ
watch(() => [form.passengers, form.luggage], () => {
  if (service.value && (!tier.value || !fits(tier.value))) {
    form.vehicle_key = (service.value.vehicle_tiers.find((t) => fits(t)) || {}).key || '';
  }
});

async function load() {
  try {
    const res = await api.get(`/bookings/${ref_}/transfers`);
    overview.value = res.data.data;
    const d = overview.value.defaults || {};
    form.contact_name = form.contact_name || d.contact_name || '';
    form.contact_phone = form.contact_phone || d.contact_phone || '';
    form.passengers = d.passengers || 1;
    if (!service.value && services.value.length === 1) pickService(services.value[0]);
  } catch (e) {
    loadError.value = e?.response?.data?.message || $t('ไม่พบข้อมูลการจอง');
  } finally {
    loading.value = false;
  }
}

async function submit() {
  if (!canSubmit.value || submitting.value) return;
  submitting.value = true;
  submitError.value = '';
  try {
    await api.post(`/bookings/${ref_}/transfers`, {
      transfer_service_id: service.value.id,
      direction: form.direction,
      service_date: form.service_date,
      pickup_time: needsPickupTime.value ? form.pickup_time : null,
      flight_number: isAirport.value ? form.flight_number : null,
      flight_time: isAirport.value ? form.flight_time : null,
      place_name: form.place.label,
      place_address: form.place.note || null,
      place_lat: form.place.lat,
      place_lng: form.place.lng,
      passengers: form.passengers,
      luggage: form.luggage,
      vehicle_key: form.vehicle_key,
      contact_name: form.contact_name,
      contact_phone: form.contact_phone,
      note: form.note || null,
    });
    router.push({ path: `/extra-payment/${ref_}`, query: { for: 'transfer' } });
  } catch (e) {
    submitError.value = e?.response?.data?.message || $t('จองรถรับส่งไม่สำเร็จ ลองใหม่อีกครั้ง');
  } finally {
    submitting.value = false;
  }
}

async function cancel(order) {
  const { isConfirmed } = await swal.confirm({
    title: $t('ยกเลิกรถรับส่ง'),
    text: $t('ยกเลิกรถรับส่ง ฿{amount} ใช่ไหม? ยอดจะถูกหักออกจากการจอง', { amount: money(order.price) }),
    icon: 'warning',
    confirmText: $t('ยกเลิกรายการ'),
    cancelText: $t('ไม่ใช่'),
  });
  if (!isConfirmed) return;
  cancelling.value = true;
  try {
    const res = await api.delete(`/bookings/${ref_}/transfers/${order.id}`);
    overview.value = res.data.data.overview;
  } catch (e) {
    swal.error($t('ยกเลิกไม่สำเร็จ'), e?.response?.data?.message || '');
  } finally {
    cancelling.value = false;
  }
}

onMounted(load);
</script>
