<template>
  <div v-if="loading" class="flex items-center justify-center min-h-[60vh]">
    <div class="w-12 h-12 rounded-full border-4 border-sky-200 border-t-sky-600 animate-spin"></div>
  </div>

  <div v-else-if="loadError" class="flex flex-col items-center justify-center min-h-[60vh] text-gray-500 font-heavent px-4 text-center">
    <span class="material-symbols-rounded text-6xl mb-4 text-gray-300">sentiment_dissatisfied</span>
    <p class="text-lg">{{ loadError }}</p>
  </div>

  <div v-else class="font-heavent bg-[#f9f9f9] min-h-screen pt-6 sm:pt-8 pb-14 sm:pb-24 px-4 md:px-8 lg:px-12">
    <div class="max-w-2xl mx-auto mb-6">
      <router-link :to="`/confirmation/${ref_}`" class="inline-flex items-center gap-2 text-sm font-bold text-gray-500 hover:text-sky-700 transition-colors">
        <span class="material-symbols-rounded text-[18px]">arrow_back</span> {{ $t('กลับไปหน้าการจอง') }}
      </router-link>
    </div>

    <div class="max-w-2xl mx-auto space-y-6">
      <div class="text-center">
        <div class="w-16 h-16 rounded-2xl bg-sky-100 flex items-center justify-center mx-auto mb-4">
          <span class="material-symbols-rounded text-sky-600 text-[36px]">hiking</span>
        </div>
        <h1 class="text-3xl font-black text-gray-900 mb-2">{{ $t('เช่าอุปกรณ์เพิ่ม') }}</h1>
        <p class="text-gray-500 font-bold">#{{ ref_ }}</p>
      </div>

      <div v-if="!overview.open" class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm font-bold text-amber-800" data-testid="rental-closed">
        {{ overview.closed_reason || $t('ปิดรับเช่าอุปกรณ์เพิ่มแล้ว') }}
      </div>
      <p v-else-if="overview.last_day_label" class="text-sm font-bold text-gray-500 text-center">
        {{ $t('สั่งเพิ่มได้ถึง {date} · ยอดเช่าเข้าเป็นยอดเพิ่มเติมของการจอง ชำระแล้วรายการจึงยืนยัน', { date: overview.last_day_label }) }}
      </p>

      <!-- ก้อนที่ยังไม่จ่ายมีได้ทีละก้อน -->
      <section v-if="unpaid" class="rounded-3xl bg-amber-50 border border-amber-200 p-5 space-y-3" data-testid="rental-unpaid">
        <p class="text-sm font-bold text-amber-900">
          {{ $t('มีรายการเช่ารอชำระ ฿{amount} — ชำระหรือยกเลิกก่อนสั่งเพิ่ม · ไม่ชำระภายในวันสุดท้าย รายการจะถูกยกเลิกเอง', { amount: money(unpaid.amount) }) }}
        </p>
        <router-link :to="{ path: `/extra-payment/${ref_}`, query: { for: 'rental' } }"
          class="w-full py-3 rounded-2xl bg-amber-500 text-white font-black text-sm hover:bg-amber-600 flex items-center justify-center gap-2">
          <span class="material-symbols-rounded text-[18px]">payments</span> {{ $t('ชำระ ฿{amount}', { amount: money(overview.extra_due > 0 ? overview.extra_due : unpaid.amount) }) }}
        </router-link>
      </section>

      <!-- แคตตาล็อก -->
      <section v-if="overview.open && !unpaid" class="bg-white rounded-3xl p-5 md:p-6 border border-gray-100 space-y-3">
        <h2 class="text-lg font-black text-gray-900">{{ $t('เลือกอุปกรณ์') }}</h2>
        <p v-if="!catalog.length" class="text-sm text-gray-500">{{ $t('ทริปนี้ไม่มีอุปกรณ์ให้เช่าเพิ่ม') }}</p>
        <div v-for="item in catalog" :key="item.key" :data-rental="item.key"
          class="flex items-center gap-3 rounded-2xl border p-3 transition-colors"
          :class="(picks[item.key] || 0) > 0 ? 'border-sky-500 bg-sky-50/60' : 'border-gray-100'">
          <img v-if="item.image_url" :src="item.image_url" alt="" class="w-14 h-14 rounded-xl object-cover shrink-0" loading="lazy" />
          <div class="flex-1 min-w-0">
            <p class="font-bold text-gray-900">{{ item.name }}</p>
            <RentalSpecChips :item="item" class="my-1" />
            <p class="text-xs text-gray-500">{{ $t('฿{amount} ต่อชิ้น', { amount: money(item.price) }) }}</p>
            <p v-if="item.description" class="text-xs text-gray-500 line-clamp-2">{{ item.description }}</p>
            <p v-if="partsOf(item)" class="text-xs text-sky-700 mt-0.5">{{ $t('ในชุดมี {parts}', { parts: partsOf(item) }) }}</p>
            <button v-if="rentalHasDetails(item)" type="button" @click="detail = item" :data-rental-detail="item.key"
              class="mt-0.5 inline-flex items-center gap-0.5 text-xs font-bold text-sky-700 underline underline-offset-2 hover:text-sky-800">
              {{ $t('ดูรายละเอียด') }}
              <span class="material-symbols-rounded" style="font-size:14px;" aria-hidden="true">chevron_right</span>
            </button>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button type="button" class="w-8 h-8 rounded-full border border-sky-200 text-sky-700 disabled:opacity-30" data-step="-1"
              :disabled="(picks[item.key] || 0) <= 0" :aria-label="$t('ลดจำนวน')" @click="step(item, -1)">−</button>
            <span class="w-5 text-center font-black tabular-nums">{{ picks[item.key] || 0 }}</span>
            <button type="button" class="w-8 h-8 rounded-full border border-sky-200 text-sky-700 disabled:opacity-30" data-step="1"
              :disabled="(picks[item.key] || 0) >= MAX_QTY" :aria-label="$t('เพิ่มจำนวน')" @click="step(item, 1)">+</button>
          </div>
        </div>

        <p v-if="submitError" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl p-3">{{ submitError }}</p>
        <button type="button" :disabled="pickedTotal <= 0 || submitting" @click="submit" data-testid="rental-submit"
          class="w-full py-4 rounded-2xl font-black text-base flex items-center justify-center gap-2 bg-sky-600 text-white hover:bg-sky-700 disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed">
          <span v-if="submitting" class="w-5 h-5 rounded-full border-2 border-white/30 border-t-white animate-spin"></span>
          <template v-else>{{ pickedTotal > 0 ? $t('สั่งเช่าและชำระ · ฿{amount}', { amount: money(pickedTotal) }) : $t('เลือกอุปกรณ์อย่างน้อย 1 ชิ้น') }}</template>
        </button>
      </section>

      <!-- รายการที่สั่งแล้ว -->
      <section v-if="orders.length" class="space-y-3">
        <h2 class="text-lg font-black text-gray-900">{{ $t('รายการที่สั่งแล้ว') }}</h2>
        <div v-for="order in orders" :key="order.id" :data-order="order.id" class="bg-white rounded-2xl border border-gray-100 p-4">
          <div class="flex items-center justify-between gap-3">
            <p class="font-black text-gray-900 tabular-nums">฿{{ money(order.amount) }}</p>
            <span class="text-xs font-black px-2.5 py-1 rounded-full" :class="statusClass(order.status)">{{ statusLabel(order.status) }}</span>
          </div>
          <ul class="mt-2 text-sm text-gray-600 space-y-0.5">
            <li v-for="i in order.items" :key="i.key">{{ i.name }} × {{ i.quantity }}</li>
          </ul>
          <p v-if="order.status === 'cancelled' && order.cancel_reason" class="mt-2 text-xs text-gray-400">{{ order.cancel_reason }}</p>
          <button v-if="order.status === 'awaiting_payment'" type="button" @click="cancel(order)" :disabled="cancelling" data-testid="rental-cancel"
            class="mt-3 px-4 py-2 rounded-xl border border-gray-200 text-sm font-bold text-gray-600 hover:bg-gray-50">
            {{ $t('ยกเลิกรายการนี้') }}
          </button>
        </div>
      </section>
    </div>

    <!-- รายละเอียดอุปกรณ์: สเปก + ของในชุด + ปรับจำนวนได้ในตัว -->
    <RentalItemDetailModal :item="detail" @close="detail = null"
      :price-label="detail ? $t('฿{amount} ต่อชิ้น', { amount: money(detail.price) }) : ''">
      <div v-if="detail && overview.open && !unpaid" class="flex items-center justify-between gap-3 pt-3 border-t border-gray-100">
        <span class="text-sm font-bold text-gray-600">{{ $t('จำนวนที่เช่า') }}</span>
        <div class="flex items-center gap-3">
          <button type="button" class="w-9 h-9 rounded-full border border-sky-200 text-sky-700 disabled:opacity-30"
            :disabled="(picks[detail.key] || 0) <= 0" :aria-label="$t('ลดจำนวน')" @click="step(detail, -1)">−</button>
          <span class="w-6 text-center text-base font-black tabular-nums">{{ picks[detail.key] || 0 }}</span>
          <button type="button" class="w-9 h-9 rounded-full border border-sky-200 text-sky-700 disabled:opacity-30"
            :disabled="(picks[detail.key] || 0) >= MAX_QTY" :aria-label="$t('เพิ่มจำนวน')" @click="step(detail, 1)">+</button>
        </div>
      </div>
    </RentalItemDetailModal>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { ref, computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../lib/axios';
import { useSwal } from '../lib/swal';
import { money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';
import { rentalHasDetails } from '../lib/rentalSpecs';
import RentalSpecChips from '../components/rentals/RentalSpecChips.vue';
import RentalItemDetailModal from '../components/rentals/RentalItemDetailModal.vue';

/**
 * เช่าอุปกรณ์เพิ่มหลังจอง (RentalOrderService) — เปิดถึงสิ้นวัน D-N
 * สั่งแล้วของ+ยอดเข้าใบจองทันทีเป็นยอดเพิ่มเติม จ่ายต่อที่ /extra-payment (purpose extra)
 * ราคา 0 ไม่ขายในหน้านี้ (ของฟรีเลือกได้ตอนจองเท่านั้น) — ตรงกับแอปและ LIFF
 */
const MAX_QTY = 20;
// อุปกรณ์ที่เปิดดูรายละเอียดอยู่ (null = ปิด)
const detail = ref(null);

const route = useRoute();
const router = useRouter();
const swal = useSwal();
const ref_ = route.params.bookingRef;

const loading = ref(true);
const loadError = ref('');
const overview = ref({});
const picks = ref({});
const submitting = ref(false);
const submitError = ref('');
const cancelling = ref(false);

const catalog = computed(() => (overview.value.catalog || []).filter((i) => Number(i.price || 0) > 0));
const orders = computed(() => overview.value.orders || []);
const unpaid = computed(() => orders.value.find((o) => o.status === 'awaiting_payment'));
const pickedTotal = computed(() => catalog.value.reduce((sum, i) => sum + Number(i.price || 0) * (picks.value[i.key] || 0), 0));

function partsOf(item) {
  if (!Array.isArray(item.parts) || !item.parts.length) return '';
  return item.parts.map((p) => (typeof p === 'string' ? p : `${p.name || ''} ${p.quantity || ''}`.trim())).join(' · ');
}

function statusLabel(status) {
  return { awaiting_payment: $t('รอชำระ'), paid: $t('ชำระแล้ว'), cancelled: $t('ยกเลิกแล้ว') }[status] || status;
}

function statusClass(status) {
  return {
    awaiting_payment: 'bg-amber-100 text-amber-800',
    paid: 'bg-green-100 text-green-700',
    cancelled: 'bg-gray-100 text-gray-500',
  }[status] || 'bg-gray-100 text-gray-500';
}

function step(item, delta) {
  const next = Math.max(0, Math.min(MAX_QTY, (picks.value[item.key] || 0) + delta));
  picks.value = { ...picks.value, [item.key]: next };
  submitError.value = '';
}

async function load() {
  try {
    const res = await api.get(`/bookings/${ref_}/rentals`);
    overview.value = res.data.data;
  } catch (e) {
    loadError.value = apiErrorMessage(e, $t('ไม่พบข้อมูลการจอง'));
  } finally {
    loading.value = false;
  }
}

async function submit() {
  const items = Object.entries(picks.value)
    .filter(([, quantity]) => quantity > 0)
    .map(([key, quantity]) => ({ key, quantity }));
  if (!items.length || submitting.value) return;
  submitting.value = true;
  submitError.value = '';
  try {
    await api.post(`/bookings/${ref_}/rentals`, { items });
    router.push({ path: `/extra-payment/${ref_}`, query: { for: 'rental' } });
  } catch (e) {
    submitError.value = apiErrorMessage(e, $t('สั่งเช่าไม่สำเร็จ ลองใหม่อีกครั้ง'));
  } finally {
    submitting.value = false;
  }
}

async function cancel(order) {
  const { isConfirmed } = await swal.confirm({
    title: $t('ยกเลิกรายการเช่า'),
    text: $t('ยกเลิกรายการเช่า ฿{amount} ใช่ไหม? ยอดจะถูกหักออกจากการจอง', { amount: money(order.amount) }),
    icon: 'warning',
    confirmText: $t('ยกเลิกรายการ'),
    cancelText: $t('ไม่ใช่'),
  });
  if (!isConfirmed) return;
  cancelling.value = true;
  try {
    const res = await api.delete(`/bookings/${ref_}/rentals/orders/${order.id}`);
    overview.value = res.data.data.overview;
  } catch (e) {
    swal.error($t('ยกเลิกไม่สำเร็จ'), apiErrorMessage(e, ''));
  } finally {
    cancelling.value = false;
  }
}

onMounted(load);
</script>
