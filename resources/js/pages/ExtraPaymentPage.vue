<template>
  <div v-if="loading" class="flex items-center justify-center min-h-[60vh]">
    <div class="flex flex-col items-center gap-4">
      <div class="w-12 h-12 rounded-full border-4 border-amber-200 border-t-amber-600 animate-spin"></div>
      <p class="text-gray-500 font-heavent font-bold">{{ $t('กำลังโหลดข้อมูล...') }}</p>
    </div>
  </div>

  <div v-else-if="!booking" class="flex flex-col items-center justify-center min-h-[60vh] text-gray-500 font-heavent">
    <span class="material-symbols-rounded text-6xl mb-4 text-gray-300">sentiment_dissatisfied</span>
    <p class="text-lg">{{ $t('ไม่พบข้อมูลการจอง') }}</p>
  </div>

  <div v-else class="font-heavent bg-[#f9f9f9] min-h-screen pt-6 sm:pt-8 pb-14 sm:pb-24 px-4 md:px-8 lg:px-12">
    <div class="max-w-2xl mx-auto mb-6">
      <router-link :to="`/confirmation/${booking.booking_ref}`" class="inline-flex items-center gap-2 text-sm font-bold text-gray-500 hover:text-amber-700 transition-colors">
        <span class="material-symbols-rounded text-[18px]">arrow_back</span> {{ $t('กลับไปหน้าการจอง') }}
      </router-link>
    </div>

    <div class="max-w-2xl mx-auto space-y-6">
      <div class="text-center">
        <div class="w-16 h-16 rounded-2xl bg-amber-100 flex items-center justify-center mx-auto mb-4">
          <span class="material-symbols-rounded text-amber-600 text-[36px]">{{ forRental ? 'hiking' : forTransfer ? 'airport_shuttle' : 'receipt_long' }}</span>
        </div>
        <h1 class="text-3xl font-black text-gray-900 mb-2">{{ forRental ? $t('ชำระค่าเช่าอุปกรณ์') : forTransfer ? $t('ชำระค่ารถรับส่ง') : $t('ชำระยอดเพิ่มเติม') }}</h1>
        <p class="text-gray-500 font-bold">{{ booking.schedule?.trip?.title }} · #{{ booking.booking_ref }}</p>
      </div>

      <!-- จ่ายครบแล้ว -->
      <section v-if="amount <= 0" class="bg-green-50 rounded-3xl p-6 sm:p-8 border border-green-200 text-center" data-testid="extra-paid">
        <span class="material-symbols-rounded text-green-500 text-5xl mb-4 block" style="font-variation-settings:'FILL' 1">task_alt</span>
        <h2 class="text-xl font-black text-green-800 mb-2">{{ $t('ไม่มียอดเพิ่มเติมค้างชำระ') }}</h2>
        <p class="text-sm font-bold text-green-600">{{ justPaid ? $t('ได้รับการชำระแล้ว ขอบคุณครับ') : $t('การจองนี้ชำระครบแล้ว') }}</p>
        <router-link :to="`/confirmation/${booking.booking_ref}`" class="inline-flex items-center gap-2 mt-6 px-6 py-3 bg-green-600 text-white rounded-xl font-bold text-sm hover:bg-green-700 transition-all">
          <span class="material-symbols-rounded text-lg">arrow_back</span> {{ $t('กลับหน้าการจอง') }}
        </router-link>
      </section>

      <section v-else class="bg-white rounded-3xl p-6 md:p-8 border border-gray-100">
        <div class="flex items-center justify-between mb-4">
          <h2 class="text-lg font-black text-gray-900">{{ $t('ยอดที่ต้องชำระ') }}</h2>
          <p class="text-2xl font-black text-amber-600 tabular-nums" data-testid="extra-amount">฿{{ money(amount) }}</p>
        </div>

        <!-- ยอดนี้มาจากอะไรบ้าง — ลูกค้าเห็นยอดใหม่โผล่มาหลังจองแล้ว ต้องรู้ว่าเป็นค่าอะไร -->
        <ul v-if="reasons.length" class="mb-6 rounded-2xl bg-amber-50/60 border border-amber-100 p-4 space-y-1.5 text-sm">
          <li v-for="r in reasons" :key="r" class="flex items-start gap-2 text-amber-900 font-bold">
            <span class="material-symbols-rounded text-[18px] text-amber-500">info</span>{{ r }}
          </li>
        </ul>

        <p class="text-sm font-black text-gray-700 mb-2">{{ $t('ช่องทางชำระ') }}</p>
        <BeamPayPanel v-if="useBeam"
          :beam="beam"
          :amount="amount"
          :methods="gateway.methods || []"
          :installment-min="Number(gateway.installment_min_amount || 0)"
          :final-step="$t('บันทึกยอดที่ชำระให้อัตโนมัติ')"
          @create="createBeamCharge" />

        <template v-else>
          <div class="flex flex-col items-center gap-3 py-6 px-4 bg-gray-50 rounded-2xl mb-4">
            <div v-if="qr?.qr_data_uri" class="p-3 bg-white rounded-2xl border border-gray-100">
              <img :src="qr.qr_data_uri" alt="PromptPay QR" class="w-56 h-56" />
            </div>
            <div v-else-if="qrError" class="text-sm font-bold text-red-600">{{ qrError }}</div>
            <div v-else class="w-10 h-10 rounded-full border-4 border-amber-200 border-t-amber-600 animate-spin"></div>
            <p class="text-sm font-bold text-gray-700">{{ $t('สแกนจ่ายผ่านแอปธนาคารหรือ e-Wallet') }}</p>
            <p v-if="qr?.promptpay_id" class="text-xs font-medium text-gray-500">{{ $t('พร้อมเพย์ / e-Wallet') }} <span class="font-bold text-gray-900 tabular-nums">{{ qr.promptpay_id }}</span></p>
          </div>

          <div v-if="qr?.bank_account" class="bg-gray-50 rounded-2xl p-4 space-y-2 mb-6 text-sm">
            <p class="text-xs font-black text-gray-500">{{ $t('หรือโอนเข้าบัญชีธนาคาร') }}</p>
            <div class="flex justify-between gap-3"><span class="text-gray-500 font-bold">{{ $t('ธนาคาร') }}</span><span class="font-bold text-gray-900">{{ qr.bank_name }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500 font-bold">{{ $t('ชื่อบัญชี') }}</span><span class="font-bold text-gray-900">{{ qr.bank_holder }}</span></div>
            <div class="flex justify-between gap-3 items-center">
              <span class="text-gray-500 font-bold">{{ $t('เลขที่บัญชี') }}</span>
              <span class="flex items-center gap-2">
                <span class="font-black text-gray-900 tracking-wider tabular-nums">{{ qr.bank_account }}</span>
                <button type="button" @click="copyAccount" :aria-label="$t('คัดลอกเลขบัญชี')"
                  class="p-1.5 rounded-lg bg-accent-tint text-accent hover:bg-accent/10 active:scale-90 transition-all">
                  <span class="material-symbols-rounded icon-18">{{ accountCopied ? 'check' : 'content_copy' }}</span>
                </button>
              </span>
            </div>
          </div>

          <label class="block text-sm font-black text-gray-700 mb-2">{{ $t('อัปโหลดสลิป') }} <span class="text-red-500">*</span></label>
          <div @click="slipInputRef?.click()"
            class="flex flex-col items-center justify-center gap-3 border-2 border-dashed rounded-2xl py-7 px-6 cursor-pointer transition-all mb-4"
            :class="slipPreview ? 'border-green-300 bg-green-50/30' : 'border-gray-200 hover:border-amber-300 bg-gray-50/50'">
            <template v-if="!slipPreview">
              <span class="material-symbols-rounded text-3xl text-gray-400">cloud_upload</span>
              <p class="text-sm font-bold text-gray-600">{{ $t('คลิกเพื่ออัปโหลดสลิป') }}</p>
            </template>
            <template v-else>
              <img :src="slipPreview" alt="slip" class="max-h-[200px] object-contain rounded-xl" />
              <p class="text-xs font-bold text-green-600">{{ $t('อัปโหลดแล้ว (คลิกเพื่อเปลี่ยน)') }}</p>
            </template>
          </div>
          <input ref="slipInputRef" type="file" accept="image/*" class="hidden" data-testid="extra-slip" @change="onSlipChange" />

          <div class="grid grid-cols-2 gap-4 mb-6">
            <div>
              <label class="text-xs font-black text-gray-400 uppercase tracking-widest mb-1 block">{{ $t('วันที่โอน') }}</label>
              <input v-model="transferDate" type="date" class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white text-sm font-bold focus:border-amber-500 outline-none" />
            </div>
            <div>
              <label class="text-xs font-black text-gray-400 uppercase tracking-widest mb-1 block">{{ $t('เวลาที่โอน') }}</label>
              <input v-model="transferTime" type="time" class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white text-sm font-bold focus:border-amber-500 outline-none" />
            </div>
          </div>

          <button @click="submitSlip" :disabled="paying || !slipFile" data-testid="extra-submit"
            class="w-full py-4 rounded-2xl font-black text-base flex items-center justify-center gap-2 transition-all disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed bg-amber-500 text-white hover:bg-amber-600 active:scale-[0.98]">
            <template v-if="!paying">
              <span class="material-symbols-rounded text-xl">verified_user</span> {{ $t('ส่งสลิป ฿{amount}', { amount: money(amount) }) }}
            </template>
            <div v-else class="w-5 h-5 rounded-full border-2 border-white/30 border-t-white animate-spin"></div>
          </button>
          <p class="mt-3 text-xs font-bold text-gray-500 text-center">{{ $t('ทีมงานตรวจยอดโอนจากสลิปให้อีกครั้ง') }}</p>
        </template>

        <div v-if="paymentError" class="mt-4 p-4 rounded-xl bg-red-50 border border-red-100 flex items-start gap-2">
          <span class="material-symbols-rounded text-red-500 text-lg shrink-0">error</span>
          <p class="text-xs font-bold text-red-600">{{ paymentError }}</p>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { ref, reactive, computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import api from '../lib/axios';
import BeamPayPanel from '../components/BeamPayPanel.vue';
import { useBeamCharge } from '../composables/useBeamCharge';
import { money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';

/**
 * ยอดเพิ่มเติมบนใบที่ยืนยันแล้ว (booking.extra_due) — ค่าทำ Border Pass ที่เพิ่มทีหลัง,
 * ค่าเช่าอุปกรณ์ที่สั่งเพิ่ม, หรือใบที่ทีมงานจองให้แล้วให้จ่ายทีหลัง
 *
 * ยอดอ่านจาก extra_due ตัวเดียว ห้ามคิด total − paid เอง (ยอดคงเหลือมัดจำและงวดผ่อน
 * มีหน้าของมันแยกอยู่แล้ว) — QR ก็ขอจากเซิร์ฟเวอร์ด้วย purpose=extra ยอดจึงตรงกันเสมอ
 */
const route = useRoute();
const booking = ref(null);
const loading = ref(true);
const paying = ref(false);
const justPaid = ref(false);
const paymentError = ref('');
const qr = ref(null);
const qrError = ref('');
const slipFile = ref(null);
const slipPreview = ref(null);
const slipInputRef = ref(null);
const transferDate = ref('');
const transferTime = ref('');
const accountCopied = ref(false);

const forRental = computed(() => route.query.for === 'rental');
const forTransfer = computed(() => route.query.for === 'transfer');
const amount = computed(() => Number(booking.value?.extra_due?.amount || 0));
const gateway = computed(() => booking.value?.payment_gateway || { provider: 'manual' });
const useBeam = computed(() => gateway.value.provider === 'beam');

const reasons = computed(() => {
  const b = booking.value;
  if (!b) return [];
  const out = [];
  if (Number(b.border_pass_total || 0) > 0) {
    out.push($t('รวมค่าทำ Border Pass ฿{amount}', { amount: money(b.border_pass_total) }));
  }
  if (forRental.value) out.push($t('รวมค่าเช่าอุปกรณ์ที่สั่งเพิ่ม — ชำระแล้วรายการเช่าจึงยืนยัน'));
  if (forTransfer.value) out.push($t('รวมค่ารถรับส่งที่จองเพิ่ม — ชำระแล้วรถรับส่งจึงยืนยัน'));
  return out;
});

async function reload() {
  const res = await api.get(`/bookings/${route.params.bookingRef}`);
  booking.value = res.data.data;
}

const beamCharge = useBeamCharge(async () => {
  await reload();
  justPaid.value = true;
  beamCharge.reset();
});
const beam = reactive(beamCharge);

function createBeamCharge(methodType = 'QR_PROMPT_PAY') {
  if (!booking.value || amount.value <= 0) return;
  return beamCharge.create({
    booking_ref: booking.value.booking_ref,
    purpose: 'extra',
    payment_method_type: methodType,
  });
}

async function loadQr() {
  qr.value = null;
  qrError.value = '';
  try {
    const res = await api.get(`/payments/${booking.value.booking_ref}/promptpay`, { params: { purpose: 'extra' } });
    qr.value = res.data.data;
  } catch (e) {
    qrError.value = apiErrorMessage(e, $t('สร้าง QR ไม่สำเร็จ ลองโหลดหน้าใหม่อีกครั้ง'));
  }
}

function copyAccount() {
  navigator.clipboard?.writeText(String(qr.value?.bank_account || '').replace(/\D/g, ''));
  accountCopied.value = true;
  setTimeout(() => { accountCopied.value = false; }, 1800);
}

function onSlipChange(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  slipFile.value = file;
  const reader = new FileReader();
  reader.onload = (ev) => { slipPreview.value = ev.target.result; };
  reader.readAsDataURL(file);
}

async function submitSlip() {
  if (!slipFile.value) { paymentError.value = $t('กรุณาอัปโหลดสลิป'); return; }
  paying.value = true;
  paymentError.value = '';
  try {
    const fd = new FormData();
    fd.append('booking_ref', booking.value.booking_ref);
    fd.append('payment_method', 'promptpay');
    fd.append('slip_image', slipFile.value);
    if (transferDate.value) fd.append('transfer_date', transferDate.value);
    if (transferTime.value) fd.append('transfer_time', transferTime.value);
    const res = await api.post('/payments/charge-extra', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    if (res.data?.data?.booking) booking.value = res.data.data.booking;
    else await reload();
    justPaid.value = true;
    slipFile.value = null;
    slipPreview.value = null;
  } catch (e) {
    paymentError.value = apiErrorMessage(e, $t('การชำระเงินล้มเหลว กรุณาลองใหม่'));
  } finally {
    paying.value = false;
  }
}

onMounted(async () => {
  try {
    await reload();
  } catch (e) {
    booking.value = null;
  } finally {
    loading.value = false;
  }
  if (booking.value && amount.value > 0 && !useBeam.value) loadQr();
});
</script>
