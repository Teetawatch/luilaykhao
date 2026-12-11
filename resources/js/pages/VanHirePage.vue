<template>
  <div class="font-anuphan bg-[#f9f9f9] min-h-screen pb-14 sm:pb-24">
    <div class="pt-6 sm:pt-8 px-4 md:px-8 lg:px-12">
    <div class="max-w-3xl mx-auto space-y-6">
      <header class="text-center">
        <div class="w-16 h-16 rounded-2xl bg-emerald-100 flex items-center justify-center mx-auto mb-4">
          <span class="material-symbols-rounded text-emerald-600 text-[36px]">airport_shuttle</span>
        </div>
        <h1 class="text-3xl font-black text-gray-900 mb-2">{{ $t('เหมารถตู้พร้อมคนขับ') }}</h1>
        <p class="text-sm text-gray-500 max-w-xl mx-auto">
          {{ $t('เหมาทั้งคันเป็นรายวัน ไปไหนก็ได้ในพื้นที่ให้บริการ รถและคนขับมีใบอนุญาตขนส่งและประกันครบ ส่งคำขอก่อน ทีมงานยืนยันรถว่างและราคาแล้วค่อยจ่าย') }}
        </p>
      </header>

      <!-- หมวดบริการ ใต้หัวหน้า (ไม่ใช่ชิดเมนูบนสุด) -->
      <ServiceTabs />

      <div v-if="loading" class="h-48 rounded-3xl bg-white animate-pulse"></div>
      <p v-else-if="!packages.length" class="text-center text-gray-500 py-10" data-testid="van-empty">{{ $t('ยังไม่มีแพ็กเกจเหมารถเปิดให้จองตอนนี้') }}</p>

      <!-- แพ็กเกจ -->
      <section v-else class="space-y-3">
        <div v-for="p in packages" :key="p.id" class="bg-white rounded-3xl border overflow-hidden transition-colors"
          :class="pkg?.id === p.id ? 'border-emerald-500 ring-2 ring-emerald-100' : 'border-gray-100 hover:border-gray-200'">
          <!-- รูปรถของแพ็กเกจ (ปุ่มดูรูปอยู่นอกปุ่มเลือกแพ็กเกจ) -->
          <div v-if="p.vehicle_photos?.length" class="px-3 pt-3">
            <VanHirePhotos :photos="p.vehicle_photos" :alt="p.title" :testid="`van-photos-${p.id}`" />
          </div>
        <button type="button" :data-package="p.id" @click="pick(p)" class="w-full text-left">
          <img v-if="p.cover_image && !p.vehicle_photos?.length" :src="p.cover_image" :alt="p.title" class="h-36 w-full object-cover" loading="lazy" />
          <div class="p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <h2 class="font-black text-gray-900 text-lg">{{ p.title }}</h2>
                <p class="text-xs text-gray-500 mt-0.5">
                  <template v-if="p.area">{{ p.area }} · </template>{{ $t('วันละ {hours} ชม.', { hours: p.hours_per_day }) }}
                  · {{ $t('เหมา {min}–{max} วัน', { min: p.min_days, max: p.max_days }) }}
                </p>
              </div>
              <span class="text-right whitespace-nowrap">
                <span class="block text-xs text-gray-500">{{ $t('เริ่มต้น') }}</span>
                <span class="block font-black text-emerald-700">{{ $t('฿{amount}/วัน', { amount: money(p.from_price) }) }}</span>
              </span>
            </div>
            <p v-if="p.description" class="text-sm text-gray-600 mt-2">{{ p.description }}</p>
            <div v-if="p.includes?.length || p.excludes?.length" class="mt-3 grid sm:grid-cols-2 gap-2 text-xs">
              <ul v-if="p.includes?.length" class="space-y-1">
                <li v-for="line in p.includes" :key="line" class="flex gap-1.5 text-gray-700">
                  <span class="material-symbols-rounded text-[16px] text-emerald-600">check</span>{{ line }}
                </li>
              </ul>
              <ul v-if="p.excludes?.length" class="space-y-1">
                <li v-for="line in p.excludes" :key="line" class="flex gap-1.5 text-gray-500">
                  <span class="material-symbols-rounded text-[16px] text-gray-400">remove</span>{{ line }}
                </li>
              </ul>
            </div>
            <p v-if="p.overtime_per_hour" class="text-xs text-gray-500 mt-2">{{ $t('เกินเวลา ชั่วโมงละ ฿{amount}', { amount: money(p.overtime_per_hour) }) }}</p>

            <!-- คนขับของเรา — ชื่อต้น + รูป (เบอร์ขึ้นหลังจัดรถแล้ว) -->
            <div v-if="p.drivers?.length" class="mt-3 pt-3 border-t border-gray-100" :data-testid="`van-drivers-${p.id}`">
              <p class="text-xs font-bold text-gray-700 mb-2">{{ $t('คนขับของเรา') }}</p>
              <div class="flex gap-3 overflow-x-auto pb-1">
                <div v-for="(d, i) in p.drivers" :key="d.photo + i" class="flex flex-col items-center gap-1 shrink-0 w-14">
                  <img :src="d.photo" :alt="d.name" class="w-12 h-12 rounded-full object-cover border border-gray-100" loading="lazy" />
                  <span class="text-[11px] text-gray-600 font-semibold truncate max-w-full">{{ d.name }}</span>
                </div>
              </div>
              <p class="text-[11px] text-gray-400 mt-1">{{ $t('รถและคนขับที่จะมาให้บริการ แจ้งพร้อมทะเบียนรถหลังชำระเงิน') }}</p>
            </div>
          </div>
        </button>
        </div>
      </section>

      <!-- ฟอร์มขอเหมา -->
      <section v-if="pkg" ref="formEl" class="bg-white rounded-3xl p-5 md:p-6 border border-gray-100 space-y-5" data-testid="van-form">
        <h2 class="text-lg font-black text-gray-900">{{ $t('ขอเหมารถ · {title}', { title: pkg.title }) }}</h2>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <label class="block">
            <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('วันเริ่ม') }}</span>
            <input v-model="form.start_date" type="date" :min="pkg.earliest_date" data-field="start-date"
              class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm" />
          </label>
          <label class="block">
            <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('จำนวนวัน') }}</span>
            <select v-model.number="form.days" data-field="days"
              class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm bg-white">
              <option v-for="d in dayOptions" :key="d" :value="d">{{ $t('{count} วัน', { count: d }) }}</option>
            </select>
          </label>
          <label class="block">
            <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('เวลารับ') }}</span>
            <input v-model="form.start_time" type="time" data-field="start-time"
              class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm" />
          </label>
        </div>

        <div>
          <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('จุดรับ') }}</span>
          <button type="button" @click="showPlace = true" data-field="pickup"
            class="w-full flex items-center gap-3 px-4 py-3 rounded-xl border text-left"
            :class="form.place ? 'border-emerald-300 bg-emerald-50/40' : 'border-dashed border-gray-300'">
            <span class="material-symbols-rounded text-emerald-600">pin_drop</span>
            <span class="flex-1 min-w-0 text-sm" :class="form.place ? 'font-bold text-gray-900' : 'text-gray-500'">
              {{ form.place ? form.place.label : $t('ค้นหาโรงแรมหรือปักหมุดจุดรับ') }}
            </span>
            <span class="material-symbols-rounded text-gray-400">chevron_right</span>
          </button>
        </div>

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

        <div class="space-y-2">
          <span class="block text-sm font-bold text-gray-700">{{ $t('ขนาดรถ') }}</span>
          <button v-for="t in pkg.vehicle_tiers" :key="t.key" type="button" :data-tier="t.key" :disabled="!fits(t)" @click="form.vehicle_key = t.key"
            class="w-full flex items-center gap-3 rounded-2xl border p-3 text-left disabled:opacity-40 disabled:cursor-not-allowed"
            :class="form.vehicle_key === t.key ? 'border-emerald-500 bg-emerald-50/60' : 'border-gray-100'">
            <span class="material-symbols-rounded text-gray-500">airport_shuttle</span>
            <span class="flex-1">
              <span class="block font-bold text-gray-900">{{ t.label }}</span>
              <span class="block text-xs text-gray-500">
                {{ $t('นั่งได้ {count} คน', { count: t.max_passengers }) }}<template v-if="t.max_luggage != null"> · {{ $t('กระเป๋าใหญ่ {count} ใบ', { count: t.max_luggage }) }}</template>
              </span>
            </span>
            <span class="font-black tabular-nums">{{ $t('฿{amount}/วัน', { amount: money(t.price) }) }}</span>
          </button>
        </div>

        <label class="block">
          <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('แผนเที่ยวคร่าว ๆ') }}</span>
          <textarea v-model="form.itinerary" rows="3" maxlength="2000" :placeholder="$t('เช่น วันแรกดอยสุเทพ–นิมมาน วันที่สองแม่กำปอง กลับโรงแรมก่อน 18:00')"
            class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm resize-none"></textarea>
        </label>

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
          <span class="block text-sm font-bold text-gray-700 mb-1">{{ $t('หมายเหตุ (ถ้ามี)') }}</span>
          <textarea v-model="form.note" rows="2" maxlength="1000" :placeholder="$t('เช่น มีเด็กเล็ก ต้องการคาร์ซีท')"
            class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-emerald-500 outline-none text-sm resize-none"></textarea>
        </label>

        <div v-if="tier" class="rounded-2xl bg-gray-50 p-4 text-sm space-y-1" data-testid="van-estimate">
          <div class="flex justify-between"><span class="text-gray-600">{{ $t('{label} × {days} วัน', { label: tier.label, days: form.days }) }}</span><span class="font-black">฿{{ money(tier.price * form.days) }}</span></div>
          <p class="text-xs text-gray-500">{{ $t('ยังไม่ต้องจ่ายตอนนี้ ทีมงานจะเช็กรถว่างและยืนยันราคาสุดท้าย (อาจปรับถ้าไปไกลหรือมีค่าทางด่วน) แล้วแจ้งให้ชำระภายใน 24 ชั่วโมง') }}</p>
        </div>

        <p v-if="submitError" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl p-3">{{ submitError }}</p>
        <button type="button" :disabled="!canSubmit || submitting" @click="submit" data-testid="van-submit"
          class="w-full py-4 rounded-2xl font-black text-base flex items-center justify-center gap-2 bg-emerald-600 text-white hover:bg-emerald-700 disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed">
          <span v-if="submitting" class="w-5 h-5 rounded-full border-2 border-white/30 border-t-white animate-spin"></span>
          <template v-else>{{ $t('ส่งคำขอเหมารถ') }}</template>
        </button>
      </section>

      <!-- คำขอของฉัน -->
      <section v-if="mine.length" class="space-y-3" data-testid="van-mine">
        <h2 class="text-lg font-black text-gray-900">{{ $t('การเหมารถของฉัน') }}</h2>
        <router-link v-for="h in mine" :key="h.ref" :to="`/van-hire/bookings/${h.ref}`"
          class="flex items-center gap-3 bg-white rounded-2xl border border-gray-100 p-4 hover:border-gray-200">
          <span class="material-symbols-rounded text-emerald-600">airport_shuttle</span>
          <span class="flex-1 min-w-0">
            <span class="block font-bold text-gray-900 truncate">{{ h.package_title }}</span>
            <span class="block text-xs text-gray-500">{{ formatDate(h.start_date) }} · {{ $t('{count} วัน', { count: h.days }) }} · {{ h.ref }}</span>
          </span>
          <span class="text-xs font-black px-2.5 py-1 rounded-full" :class="statusClass(h.status)">{{ statusLabel(h.status) }}</span>
        </router-link>
      </section>
    </div>

    <CustomPickupModal v-if="showPlace && pkg" :title="$t('จุดรับ')" service-area
      :trip="{ pickup_mode: 'hotel', pickup_zone: pkg.service_zone, pickup_outside_fee: null }"
      :center-lat="Number(pkg.base_lat) || 13.7563" :center-lng="Number(pkg.base_lng) || 100.5018"
      :initial="form.place" @close="showPlace = false" @confirm="onPlace" />
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import { useAuthModal } from '../stores/authModal';
import CustomPickupModal from '../components/CustomPickupModal.vue';
import ServiceTabs from '../components/ServiceTabs.vue';
import VanHirePhotos from '../components/VanHirePhotos.vue';
import { vanHireStatusClass as statusClass, vanHireStatusLabel as statusLabel } from '../lib/vanHire';

/**
 * เหมารถตู้พร้อมคนขับรายวัน (VanHireService) — ส่งคำขอก่อน ทีมงานยืนยันรถว่างและราคา
 * แล้วลูกค้าจ่ายที่ /van-hire/bookings/:ref · เซิร์ฟเวอร์ตัดสินทุกกติกา หน้านี้แค่กันกดผิด
 */
const router = useRouter();
const auth = useAuthStore();

const loading = ref(true);
const packages = ref([]);
const pkg = ref(null);
const mine = ref([]);
const showPlace = ref(false);
const submitting = ref(false);
const submitError = ref('');
const formEl = ref(null);

const form = reactive({
  start_date: '',
  days: 1,
  start_time: '08:00',
  place: null,
  passengers: 2,
  luggage: 0,
  vehicle_key: '',
  itinerary: '',
  contact_name: '',
  contact_phone: '',
  note: '',
});

const dayOptions = computed(() => {
  if (!pkg.value) return [];
  const out = [];
  for (let d = pkg.value.min_days; d <= pkg.value.max_days; d++) out.push(d);
  return out;
});
const tier = computed(() => pkg.value?.vehicle_tiers.find((t) => t.key === form.vehicle_key) || null);
const canSubmit = computed(() => Boolean(
  pkg.value && tier.value && fits(tier.value) && form.start_date && form.start_date >= pkg.value.earliest_date
  && /^\d{2}:\d{2}$/.test(form.start_time) && form.place && form.contact_name.trim() && form.contact_phone.trim(),
));

function money(n) {
  return Number(n || 0).toLocaleString();
}

function formatDate(d) {
  return d ? new Date(`${d}T12:00:00`).toLocaleDateString(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short' }) : '';
}

function fits(t) {
  return form.passengers <= t.max_passengers && (t.max_luggage == null || form.luggage <= t.max_luggage);
}

function refit() {
  if (pkg.value && (!tier.value || !fits(tier.value))) {
    form.vehicle_key = (pkg.value.vehicle_tiers.find((t) => fits(t)) || {}).key || '';
  }
}

async function pick(p, scroll = true) {
  pkg.value = p;
  form.vehicle_key = '';
  form.place = null;
  if (!form.start_date || form.start_date < p.earliest_date) form.start_date = p.earliest_date;
  form.days = Math.min(Math.max(form.days, p.min_days), p.max_days);
  submitError.value = '';
  refit();
  if (!scroll) return;
  await nextTick();
  formEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function onPlace(place) {
  form.place = place;
  showPlace.value = false;
}

watch(() => [form.passengers, form.luggage], refit);

function fillContact() {
  const u = auth.user;
  if (!u) return;
  form.contact_name = form.contact_name || u.name || '';
  form.contact_phone = form.contact_phone || u.phone || '';
}

async function loadMine() {
  if (!auth.isLoggedIn) return;
  try {
    const res = await api.get('/van-hires');
    mine.value = res.data.data || [];
  } catch {
    mine.value = [];
  }
}

async function submit() {
  if (!canSubmit.value || submitting.value) return;
  if (!auth.isLoggedIn) {
    const ok = await useAuthModal().show({ redirect: null });
    if (!ok) return;
    fillContact();
  }
  submitting.value = true;
  submitError.value = '';
  try {
    const res = await api.post('/van-hires', {
      van_hire_package_id: pkg.value.id,
      start_date: form.start_date,
      days: form.days,
      start_time: form.start_time,
      pickup_name: form.place.label,
      pickup_address: form.place.note || null,
      pickup_lat: form.place.lat,
      pickup_lng: form.place.lng,
      itinerary: form.itinerary || null,
      passengers: form.passengers,
      luggage: form.luggage,
      vehicle_key: form.vehicle_key,
      contact_name: form.contact_name,
      contact_phone: form.contact_phone,
      note: form.note || null,
    });
    router.push(`/van-hire/bookings/${res.data.data.ref}`);
  } catch (e) {
    submitError.value = e?.response?.data?.message || $t('ส่งคำขอไม่สำเร็จ ลองใหม่อีกครั้ง');
  } finally {
    submitting.value = false;
  }
}

onMounted(async () => {
  fillContact();
  try {
    const res = await api.get('/van-hire/packages');
    packages.value = res.data.data || [];
    if (packages.value.length === 1) pick(packages.value[0], false);
  } catch {
    packages.value = [];
  } finally {
    loading.value = false;
  }
  loadMine();
});
</script>
