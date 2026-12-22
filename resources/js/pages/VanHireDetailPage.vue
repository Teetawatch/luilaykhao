<template>
  <div class="font-anuphan bg-[var(--color-sand)] min-h-screen pb-14 sm:pb-24">
    <div v-if="loading" class="max-w-[1280px] mx-auto px-4 sm:px-6 md:px-8 pt-8 space-y-4" aria-hidden="true">
      <div class="h-8 w-2/3 rounded-xl bg-white animate-pulse"></div>
      <div class="aspect-[16/9] rounded-3xl bg-white animate-pulse"></div>
    </div>

    <div v-else-if="!pkg" class="max-w-xl mx-auto px-4 pt-20 text-center" data-testid="van-not-found">
      <span class="material-symbols-rounded icon-48 text-gray-300">airport_shuttle</span>
      <p class="mt-3 text-lg font-bold text-[var(--color-text-dark)]">{{ $t('ไม่พบแพ็กเกจนี้ หรือปิดรับจองแล้ว') }}</p>
      <router-link to="/van-hire" class="mt-5 inline-flex items-center gap-1 font-bold text-[var(--color-accent)]">
        <span class="material-symbols-rounded icon-20">arrow_back</span>{{ $t('ดูแพ็กเกจเหมารถทั้งหมด') }}
      </router-link>
    </div>

    <template v-else>
      <PageHeader :title="pkg.title" :subtitle="headline"
        :crumbs="[{ to: '/van-hire', label: $t('เหมารถตู้พร้อมคนขับ') }]"
        container="max-w-[1280px] px-4 sm:px-6 md:px-8" />

      <div class="max-w-[1280px] mx-auto px-4 sm:px-6 md:px-8 pt-6 md:pt-8 grid gap-6 lg:gap-8 lg:grid-cols-[minmax(0,1fr)_420px] items-start">
        <!-- ซ้าย: รูป รายละเอียด คนขับ ขั้นตอน -->
        <div class="space-y-5 min-w-0">
          <div class="rounded-3xl overflow-hidden bg-[var(--color-sand-dark)] aspect-[16/9]">
            <img v-if="heroImage" :src="heroImage" :alt="pkg.title" class="w-full h-full object-cover" />
            <span v-else class="w-full h-full flex items-center justify-center text-gray-300">
              <span class="material-symbols-rounded icon-48">airport_shuttle</span>
            </span>
          </div>
          <VanHirePhotos v-if="photos.length > 1" :photos="photos" :alt="pkg.title" :testid="`van-photos-${pkg.id}`" />

          <!-- ข้อเท็จจริงของแพ็กเกจ -->
          <section class="detail-card grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div v-for="f in facts" :key="f.label" class="flex items-start gap-2.5">
              <span class="material-symbols-rounded text-[var(--color-accent)]">{{ f.icon }}</span>
              <span class="min-w-0">
                <span class="block text-xs text-[var(--color-text-muted)]">{{ f.label }}</span>
                <span class="block text-sm font-bold text-[var(--color-text-dark)]">{{ f.value }}</span>
              </span>
            </div>
          </section>

          <section v-if="pkg.description || pkg.includes?.length || pkg.excludes?.length" class="detail-card space-y-4">
            <div v-if="pkg.description">
              <h2 class="detail-h">{{ $t('เกี่ยวกับบริการนี้') }}</h2>
              <p class="text-[15px] leading-relaxed text-[var(--color-text-mid)] whitespace-pre-line">{{ pkg.description }}</p>
            </div>
            <div v-if="pkg.includes?.length || pkg.excludes?.length" class="grid sm:grid-cols-2 gap-4">
              <div v-if="pkg.includes?.length">
                <h3 class="text-sm font-bold text-[var(--color-text-dark)] mb-2">{{ $t('ราคานี้รวม') }}</h3>
                <ul class="space-y-1.5 text-sm">
                  <li v-for="line in pkg.includes" :key="line" class="flex gap-1.5 text-[var(--color-text-mid)]">
                    <span class="material-symbols-rounded icon-18 text-[var(--color-accent)]">check</span>{{ line }}
                  </li>
                </ul>
              </div>
              <div v-if="pkg.excludes?.length">
                <h3 class="text-sm font-bold text-[var(--color-text-dark)] mb-2">{{ $t('ไม่รวม') }}</h3>
                <ul class="space-y-1.5 text-sm">
                  <li v-for="line in pkg.excludes" :key="line" class="flex gap-1.5 text-[var(--color-text-muted)]">
                    <span class="material-symbols-rounded icon-18 text-gray-400">remove</span>{{ line }}
                  </li>
                </ul>
              </div>
            </div>
          </section>

          <!-- คนขับของเรา — ชื่อต้น + รูป (เบอร์ขึ้นหลังจัดรถแล้ว) -->
          <section v-if="pkg.drivers?.length" class="detail-card" :data-testid="`van-drivers-${pkg.id}`">
            <h2 class="detail-h">{{ $t('คนขับของเรา') }}</h2>
            <div class="flex gap-4 overflow-x-auto pb-1">
              <div v-for="(d, i) in pkg.drivers" :key="d.photo + i" class="flex flex-col items-center gap-1.5 shrink-0 w-16">
                <img :src="d.photo" :alt="d.name" class="w-14 h-14 rounded-full object-cover border border-gray-100" loading="lazy" />
                <span class="text-xs text-[var(--color-text-mid)] font-semibold truncate max-w-full">{{ d.name }}</span>
              </div>
            </div>
            <p class="text-xs text-[var(--color-text-muted)] mt-2">{{ $t('รถและคนขับที่จะมาให้บริการ แจ้งพร้อมทะเบียนรถหลังชำระเงิน') }}</p>
          </section>

          <!-- ขั้นตอน — ส่งคำขอก่อน ยังไม่ต้องจ่าย -->
          <section class="detail-card">
            <h2 class="detail-h">{{ $t('ขั้นตอนการเหมารถ') }}</h2>
            <ol class="grid sm:grid-cols-4 gap-4">
              <li v-for="(s, i) in steps" :key="s" class="flex sm:flex-col gap-3 sm:gap-2">
                <span class="shrink-0 w-7 h-7 rounded-full bg-[var(--color-accent)] text-white text-sm font-bold flex items-center justify-center">{{ i + 1 }}</span>
                <span class="text-sm text-[var(--color-text-mid)]">{{ s }}</span>
              </li>
            </ol>
          </section>
        </div>

        <!-- ขวา: ฟอร์มขอเหมา (ติดจอบนเดสก์ท็อป) -->
        <aside class="lg:sticky lg:top-24">
          <section ref="formEl" class="bg-white rounded-3xl p-5 md:p-6 border border-[var(--color-sand-dark)] space-y-5" data-testid="van-form">
            <div>
              <p v-if="showFrom" class="text-[13px] text-[var(--color-text-muted)]">{{ $t('เริ่มที่') }}</p>
              <p class="text-[var(--color-text-dark)]">
                <span class="text-[26px] font-extrabold tabular-nums">{{ vanPriceText(pkg.from_price, pkg.from_price_max, DATE_LOCALE) }}</span>
                <span class="ml-0.5 text-sm font-semibold text-[var(--color-text-muted)]">{{ $t('/วัน') }}</span>
              </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3 gap-3">
              <label class="block">
                <span class="field-label">{{ $t('วันเริ่ม') }}</span>
                <input v-model="form.start_date" type="date" :min="pkg.earliest_date" data-field="start-date" class="field" />
              </label>
              <label class="block">
                <span class="field-label">{{ $t('จำนวนวัน') }}</span>
                <select v-model.number="form.days" data-field="days" class="field bg-white">
                  <option v-for="d in dayOptions" :key="d" :value="d">{{ $t('{count} วัน', { count: d }) }}</option>
                </select>
              </label>
              <label class="block">
                <span class="field-label">{{ $t('เวลารับ') }}</span>
                <input v-model="form.start_time" type="time" data-field="start-time" class="field" />
              </label>
            </div>

            <div>
              <span class="field-label">{{ $t('จุดรับ') }}</span>
              <button type="button" @click="showPlace = true" data-field="pickup"
                class="w-full flex items-center gap-3 px-4 py-3 rounded-xl border text-left"
                :class="form.place ? 'border-[var(--color-accent)]/40 bg-[var(--color-accent)]/5' : 'border-dashed border-gray-300'">
                <span class="material-symbols-rounded text-[var(--color-accent)]">pin_drop</span>
                <span class="flex-1 min-w-0 text-sm" :class="form.place ? 'font-bold text-gray-900' : 'text-gray-500'">
                  {{ form.place ? form.place.label : $t('ค้นหาโรงแรมหรือปักหมุดจุดรับ') }}
                </span>
                <span class="material-symbols-rounded icon-20 text-gray-400">chevron_right</span>
              </button>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div v-for="field in ['passengers', 'luggage']" :key="field" class="rounded-xl border border-gray-200 px-4 py-3">
                <span class="block text-xs font-bold text-gray-500 mb-1">{{ field === 'passengers' ? $t('ผู้โดยสาร') : $t('กระเป๋าใหญ่') }}</span>
                <div class="flex items-center justify-between">
                  <button type="button" class="stepper" :disabled="form[field] <= (field === 'passengers' ? 1 : 0)"
                    @click="form[field]--" :aria-label="$t('ลดจำนวน')">−</button>
                  <span class="font-black tabular-nums" :data-count="field">{{ form[field] }}</span>
                  <button type="button" class="stepper" :disabled="form[field] >= 30"
                    @click="form[field]++" :aria-label="$t('เพิ่มจำนวน')">+</button>
                </div>
              </div>
            </div>

            <div class="space-y-2">
              <span class="field-label">{{ $t('ขนาดรถ') }}</span>
              <button v-for="t in pkg.vehicle_tiers" :key="t.key" type="button" :data-tier="t.key" :disabled="!fits(t)" @click="form.vehicle_key = t.key"
                class="w-full flex items-center gap-3 rounded-2xl border p-3 text-left disabled:opacity-40 disabled:cursor-not-allowed"
                :class="form.vehicle_key === t.key ? 'border-[var(--color-accent)] bg-[var(--color-accent)]/5' : 'border-gray-100'">
                <span class="material-symbols-rounded text-gray-500">airport_shuttle</span>
                <span class="flex-1">
                  <span class="block font-bold text-gray-900">{{ t.label }}</span>
                  <span class="block text-xs text-gray-500">
                    {{ $t('นั่งได้ {count} คน', { count: t.max_passengers }) }}<template v-if="t.max_luggage != null"> · {{ $t('กระเป๋าใหญ่ {count} ใบ', { count: t.max_luggage }) }}</template>
                  </span>
                </span>
                <span class="font-black tabular-nums">{{ vanPriceText(t.price, t.price_max, DATE_LOCALE) }}{{ $t('/วัน') }}</span>
              </button>
            </div>

            <!-- ค่าค้างคืนคนขับ — เหมาหลายวันเท่านั้น ลูกค้าบอกเองว่าคนขับต้องค้างคืนไหม -->
            <label v-if="overnightFee && form.days > 1" class="flex items-start gap-3 rounded-2xl border border-gray-200 p-3 cursor-pointer" data-field="overnight">
              <input v-model="form.driver_overnight" type="checkbox" class="mt-1 w-4 h-4 accent-[var(--color-accent)]" />
              <span class="min-w-0">
                <span class="block text-sm font-bold text-gray-900">{{ $t('คนขับค้างคืนด้วย') }}</span>
                <span class="block text-xs text-gray-500">{{ $t('ค่าค้างคืนคนขับ คืนละ ฿{fee} × {nights} คืน', { fee: money(overnightFee), nights: form.days - 1 }) }}</span>
              </span>
            </label>

            <label class="block">
              <span class="field-label">{{ $t('แผนเที่ยวคร่าว ๆ') }}</span>
              <textarea v-model="form.itinerary" rows="3" maxlength="2000" :placeholder="$t('เช่น วันแรกดอยสุเทพ–นิมมาน วันที่สองแม่กำปอง กลับโรงแรมก่อน 18:00')"
                class="field resize-none"></textarea>
            </label>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 gap-3">
              <label class="block">
                <span class="field-label">{{ $t('ชื่อผู้ติดต่อ') }}</span>
                <input v-model="form.contact_name" type="text" maxlength="120" class="field" />
              </label>
              <label class="block">
                <span class="field-label">{{ $t('เบอร์ที่คนขับโทรหาได้') }}</span>
                <input v-model="form.contact_phone" type="tel" maxlength="30" class="field" />
              </label>
            </div>
            <label class="block">
              <span class="field-label">{{ $t('หมายเหตุ (ถ้ามี)') }}</span>
              <textarea v-model="form.note" rows="2" maxlength="1000" :placeholder="$t('เช่น มีเด็กเล็ก ต้องการคาร์ซีท')"
                class="field resize-none"></textarea>
            </label>

            <div v-if="tier" class="rounded-2xl bg-[var(--color-sand)] p-4 text-sm space-y-1" data-testid="van-estimate">
              <div class="flex justify-between"><span class="text-gray-600">{{ $t('{label} × {days} วัน', { label: tier.label, days: form.days }) }}</span><span class="font-bold">{{ vanPriceText(tier.price * form.days, tier.price_max ? tier.price_max * form.days : null, DATE_LOCALE) }}</span></div>
              <div v-if="nights" class="flex justify-between"><span class="text-gray-600">{{ $t('ค่าค้างคืนคนขับ {nights} คืน × ฿{fee}', { nights, fee: money(overnightFee) }) }}</span><span class="font-bold">฿{{ money(nights * overnightFee) }}</span></div>
              <div v-if="nights" class="flex justify-between border-t border-gray-200 pt-1"><span class="text-gray-600">{{ $t('รวม') }}</span><span class="font-black" data-testid="van-estimate-total">{{ vanPriceText(estimateMin, estimateMax, DATE_LOCALE) }}</span></div>
              <p class="text-xs text-gray-500">{{ $t('ยังไม่ต้องจ่ายตอนนี้ ทีมงานจะเช็กรถว่างและยืนยันราคาสุดท้าย (อาจปรับถ้าไปไกลหรือมีค่าทางด่วน) แล้วแจ้งให้ชำระภายใน 24 ชั่วโมง') }}</p>
            </div>

            <p v-if="submitError" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl p-3">{{ submitError }}</p>
            <button type="button" :disabled="!canSubmit || submitting" @click="submit" data-testid="van-submit"
              class="w-full py-4 rounded-2xl font-black text-base flex items-center justify-center gap-2 bg-[var(--color-accent)] text-white hover:brightness-95 disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed">
              <span v-if="submitting" class="w-5 h-5 rounded-full border-2 border-white/30 border-t-white animate-spin"></span>
              <template v-else>{{ $t('ส่งคำขอเหมารถ') }}</template>
            </button>
          </section>
        </aside>
      </div>

      <CustomPickupModal v-if="showPlace" :title="$t('จุดรับ')" service-area
        :trip="{ pickup_mode: 'hotel', pickup_zone: pkg.service_zone, pickup_outside_fee: null }"
        :center-lat="Number(pkg.base_lat) || 13.7563" :center-lng="Number(pkg.base_lng) || 100.5018"
        :initial="form.place" @close="showPlace = false" @confirm="onPlace" />
    </template>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import { useAuthModal } from '../stores/authModal';
import CustomPickupModal from '../components/CustomPickupModal.vue';
import PageHeader from '../components/PageHeader.vue';
import VanHirePhotos from '../components/VanHirePhotos.vue';
import { vanPriceText } from '../lib/vanHire';
import { money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';

/**
 * หน้ารายละเอียดแพ็กเกจเหมารถตู้ + ฟอร์มขอเหมา (VanHireService) — กดจากการ์ดใน /van-hire
 * ส่งคำขอก่อน ทีมงานยืนยันรถว่างและราคา แล้วลูกค้าจ่ายที่ /van-hire/bookings/:ref
 * เซิร์ฟเวอร์ตัดสินทุกกติกา หน้านี้แค่กันกดผิด
 */
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const loading = ref(true);
const pkg = ref(null);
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
  driver_overnight: true,
});

const overnightFee = computed(() => Number(pkg.value?.driver_overnight_fee) || 0);
const nights = computed(() => (overnightFee.value && form.days > 1 && form.driver_overnight ? form.days - 1 : 0));
const estimateMin = computed(() => (tier.value ? tier.value.price * form.days + nights.value * overnightFee.value : 0));
const estimateMax = computed(() => (tier.value?.price_max ? tier.value.price_max * form.days + nights.value * overnightFee.value : null));
const showFrom = computed(() => (pkg.value?.vehicle_tiers || []).length > 1 || !pkg.value?.from_price_max);

const photos = computed(() => {
  const list = [...(pkg.value?.vehicle_photos || [])];
  if (pkg.value?.cover_image && !list.includes(pkg.value.cover_image)) list.unshift(pkg.value.cover_image);
  return list;
});
const heroImage = computed(() => photos.value[0] || null);

const headline = computed(() => {
  const p = pkg.value;
  if (!p) return '';
  return [p.area, $t('วันละ {hours} ชม.', { hours: p.hours_per_day })].filter(Boolean).join(' · ');
});

const maxPassengers = computed(() => Math.max(0, ...(pkg.value?.vehicle_tiers || []).map((t) => Number(t.max_passengers) || 0)));

const facts = computed(() => {
  const p = pkg.value;
  if (!p) return [];
  const out = [
    { icon: 'schedule', label: $t('ใช้รถได้'), value: $t('วันละ {hours} ชม.', { hours: p.hours_per_day }) },
    {
      icon: 'date_range',
      label: $t('ระยะเวลาเหมา'),
      value: p.min_days === p.max_days ? $t('{count} วัน', { count: p.min_days }) : $t('{min}–{max} วัน', { min: p.min_days, max: p.max_days }),
    },
    { icon: 'event_available', label: $t('จองล่วงหน้า'), value: $t('อย่างน้อย {count} วัน', { count: p.min_days_ahead }) },
  ];
  if (maxPassengers.value) out.push({ icon: 'groups', label: $t('ผู้โดยสาร'), value: $t('สูงสุด {count} คน', { count: maxPassengers.value }) });
  if (p.overtime_per_hour) out.push({ icon: 'more_time', label: $t('เกินเวลา'), value: $t('ชั่วโมงละ ฿{amount}', { amount: money(p.overtime_per_hour) }) });
  if (p.driver_overnight_fee) out.push({ icon: 'bedtime', label: $t('คนขับค้างคืน'), value: $t('คืนละ ฿{amount}', { amount: money(p.driver_overnight_fee) }) });
  return out;
});

const steps = [
  $t('ส่งคำขอพร้อมวันและจุดรับ ยังไม่ต้องจ่าย'),
  $t('ทีมงานเช็กรถว่างและยืนยันราคาสุดท้าย'),
  $t('ชำระเงินภายใน 24 ชั่วโมง'),
  $t('รับชื่อคนขับและทะเบียนรถก่อนวันเดินทาง'),
];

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

function fits(t) {
  return form.passengers <= t.max_passengers && (t.max_luggage == null || form.luggage <= t.max_luggage);
}

function refit() {
  if (pkg.value && (!tier.value || !fits(tier.value))) {
    form.vehicle_key = (pkg.value.vehicle_tiers.find((t) => fits(t)) || {}).key || '';
  }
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
      driver_overnight: nights.value > 0,
    });
    router.push(`/van-hire/bookings/${res.data.data.ref}`);
  } catch (e) {
    submitError.value = apiErrorMessage(e, $t('ส่งคำขอไม่สำเร็จ ลองใหม่อีกครั้ง'));
  } finally {
    submitting.value = false;
  }
}

onMounted(async () => {
  fillContact();
  try {
    const res = await api.get(`/van-hire/packages/${route.params.id}`);
    const p = res.data.data;
    pkg.value = p;
    form.start_date = p.earliest_date;
    form.days = p.min_days;
    refit();
    document.title = $t('{title} | เหมารถตู้พร้อมคนขับ | ลุยเลเขา', { title: p.title });
  } catch {
    pkg.value = null;
  } finally {
    loading.value = false;
  }
});
</script>

<style scoped>
.detail-card {
  background-color: #fff;
  border: 1px solid var(--color-sand-dark);
  border-radius: 1.5rem;
  padding: 1.25rem;
}
@media (min-width: 768px) {
  .detail-card { padding: 1.5rem; }
}
.detail-h {
  font-size: 1.125rem;
  font-weight: 700;
  color: var(--color-text-dark);
  margin-bottom: 0.75rem;
}
.field-label {
  display: block;
  font-size: 0.875rem;
  font-weight: 700;
  color: #374151;
  margin-bottom: 0.25rem;
}
.field {
  width: 100%;
  padding: 0.75rem 1rem;
  border-radius: 0.75rem;
  border: 1px solid #e5e7eb;
  font-size: 0.875rem;
  outline: none;
}
.field:focus {
  border-color: var(--color-accent);
}
.stepper {
  width: 2rem;
  height: 2rem;
  border-radius: 9999px;
  border: 1px solid color-mix(in srgb, var(--color-accent) 30%, transparent);
  color: var(--color-accent);
}
.stepper:disabled {
  opacity: 0.3;
}
</style>
