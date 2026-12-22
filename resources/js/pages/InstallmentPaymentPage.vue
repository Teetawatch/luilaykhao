<template>
  <!-- Loading -->
  <div v-if="loading" class="flex items-center justify-center min-h-[60vh]">
    <div class="flex flex-col items-center gap-4">
      <div class="w-12 h-12 rounded-full border-4 border-amber-200 border-t-amber-600 animate-spin"></div>
      <p class="text-gray-500 font-heavent font-bold">{{ $t('กำลังโหลดข้อมูล...') }}</p>
    </div>
  </div>

  <!-- No booking -->
  <div v-else-if="!booking" class="flex flex-col items-center justify-center min-h-[60vh] text-gray-500 font-heavent">
    <span class="material-symbols-rounded text-6xl mb-4 text-gray-300">sentiment_dissatisfied</span>
    <p class="text-lg">{{ $t('ไม่พบข้อมูลการจอง') }}</p>
  </div>

  <!-- Main Content -->
  <div v-else class="font-heavent bg-[#f9f9f9] min-h-screen pt-6 sm:pt-8 pb-14 sm:pb-24 px-4 md:px-8 lg:px-12">

    <!-- Back Button -->
    <div class="max-w-4xl mx-auto mb-6">
      <router-link to="/my-bookings" class="inline-flex items-center gap-2 text-sm font-bold text-gray-500 hover:text-amber-700 transition-colors">
        <span class="material-symbols-rounded text-[18px]">arrow_back</span> {{ $t('กลับไปหน้าการจองของฉัน') }} </router-link>
    </div>

    <div class="max-w-4xl mx-auto space-y-6 sm:space-y-8">

      <!-- Header -->
      <div class="text-center">
        <div class="w-16 h-16 rounded-2xl bg-amber-100 flex items-center justify-center mx-auto mb-4">
          <span class="material-symbols-rounded text-amber-600 text-[36px]">calendar_month</span>
        </div>
        <h1 class="text-3xl font-black text-gray-900 mb-2">{{ $t('ชำระค่างวดผ่อน') }}</h1>
        <p class="text-gray-500 font-bold">{{ booking.schedule?.trip?.title }} · #{{ booking.booking_ref }}</p>
      </div>

      <!-- Installment Progress Card -->
      <section class="bg-white rounded-3xl p-6 md:p-8 border border-gray-100">
        <div class="flex items-center justify-between mb-6">
          <h2 class="text-lg font-black text-gray-900 flex items-center gap-2">
            <span class="material-symbols-rounded text-amber-500">credit_score</span> {{ $t('สถานะการผ่อนชำระ') }} </h2>
          <span class="text-xs font-black text-amber-600 bg-amber-100 px-3 py-1 rounded-full">
            {{ $t('{paidCount} / {installment_count} งวด', { paidCount, installment_count: booking.installment_count }) }} </span>
        </div>

        <!-- Progress Bar -->
        <div class="h-3 bg-gray-100 rounded-full overflow-hidden mb-6">
          <div class="h-full bg-gradient-to-r from-amber-400 to-amber-500 rounded-full transition-all duration-700"
            :style="{ width: (paidCount / booking.installment_count * 100) + '%' }"></div>
        </div>

        <!-- Installment Table -->
        <div class="overflow-hidden rounded-2xl border border-gray-100">
          <table class="w-full text-sm">
            <thead>
              <tr class="bg-gray-50">
                <th class="text-left px-4 py-3 font-bold text-gray-500 text-[10px] uppercase tracking-widest">{{ $t('งวดที่') }}</th>
                <th class="text-left px-4 py-3 font-bold text-gray-500 text-[10px] uppercase tracking-widest">{{ $t('ครบกำหนด') }}</th>
                <th class="text-right px-4 py-3 font-bold text-gray-500 text-[10px] uppercase tracking-widest">{{ $t('จำนวนเงิน') }}</th>
                <th class="text-center px-4 py-3 font-bold text-gray-500 text-[10px] uppercase tracking-widest">{{ $t('สถานะ') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
              <tr v-for="inst in installments" :key="inst.installment_no"
                :class="{
                  'bg-green-50/30': inst.status === 'paid',
                  'bg-amber-50/30': inst.status !== 'paid' && isNextDue(inst),
                }">
                <td class="px-4 py-3 font-bold text-gray-700">{{ $t('งวดที่ {installment_no}', { installment_no: inst.installment_no }) }}</td>
                <td class="px-4 py-3 text-gray-600">{{ formatDate(inst.due_date) }}</td>
                <td class="px-4 py-3 text-right font-black text-gray-900">฿{{ Number(inst.amount).toLocaleString() }}</td>
                <td class="px-4 py-3 text-center">
                  <span v-if="inst.status === 'paid'" class="text-[10px] font-black px-3 py-1.5 rounded-full bg-green-100 text-green-700"> {{ $t('✓ ชำระแล้ว') }} </span>
                  <span v-else-if="isNextDue(inst)" class="text-[10px] font-black px-3 py-1.5 rounded-full bg-amber-500 text-white animate-pulse"> {{ $t('→ ชำระงวดนี้') }} </span>
                  <span v-else class="text-[10px] font-black px-3 py-1.5 rounded-full bg-gray-100 text-gray-500"> {{ $t('รอชำระ') }} </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Payment Section (only if there's a next installment to pay) -->
      <section v-if="nextInstallment" class="bg-white rounded-3xl p-6 md:p-8 border border-gray-100">
        <div class="flex items-center justify-between mb-6">
          <h2 class="text-lg font-black text-gray-900">{{ $t('ชำระงวดที่ {installment_no}', { installment_no: nextInstallment.installment_no }) }}</h2>
          <div class="text-right">
            <p class="text-[10px] font-black text-gray-500 uppercase tracking-wider">{{ $t('ยอดชำระ') }}</p>
            <p class="text-2xl font-black text-amber-600">฿{{ Number(nextInstallment.amount).toLocaleString() }}</p>
          </div>
        </div>

        <!-- Due date warning -->
        <div class="p-4 rounded-2xl mb-6 flex items-start gap-3"
          :class="isOverdue(nextInstallment) ? 'bg-red-50 border border-red-200' : isDueSoon(nextInstallment) ? 'bg-amber-50 border border-amber-200' : 'bg-blue-50 border border-blue-200'">
          <span class="material-symbols-rounded mt-0.5"
            :class="isOverdue(nextInstallment) ? 'text-red-500' : 'text-amber-500'">
            {{ isOverdue(nextInstallment) ? 'warning' : 'info' }}
          </span>
          <div>
            <p class="text-sm font-black" :class="isOverdue(nextInstallment) ? 'text-red-800' : 'text-amber-800'">
              {{ isOverdue(nextInstallment) ? $t('เลยกำหนดชำระแล้ว!') : $t('กำหนดชำระ: ') + formatDate(nextInstallment.due_date) }}
            </p>
            <p v-if="!isOverdue(nextInstallment)" class="text-xs font-bold text-amber-600 mt-0.5">
              {{ getDaysUntil(nextInstallment.due_date) }}
            </p>
          </div>
        </div>

        <!-- ช่องทางชำระ — รายการแถวเดียวกับหน้าจ่ายเงินหลักและแอป แถวที่เลือกกางรายละเอียดข้างใต้ -->
        <div class="mb-6">
          <p class="text-sm font-black text-gray-700">{{ $t('ช่องทางชำระ') }}</p>
          <!-- เกตเวย์: เลือกช่องทางก่อนแล้วกดชำระ ถึงออก QR งวดนี้ — ชุดเดียวกับหน้าจ่ายเงินหลักและแอป -->
          <BeamPayPanel v-if="useBeam"
            :beam="beam"
            :amount="Number(nextInstallment.amount)"
            :methods="gateway.methods || []"
            :installment-min="Number(gateway.installment_min_amount || 0)"
            :qr-subtitle="$t('จ่ายแล้วระบบตัดงวดให้อัตโนมัติ ไม่ต้องแนบสลิป')"
            :final-step="$t('ตัดงวดที่ชำระให้อัตโนมัติ')"
            @create="createBeamCharge" />

          <div v-else class="divide-y divide-gray-100 border-b border-gray-100" role="radiogroup" :aria-label="$t('ช่องทางชำระ')">
            <PayMethodRow badge="thaiqr.png" title="QR PromptPay"
              :subtitle="$t('สแกนจ่ายผ่านแอปธนาคารหรือ e-Wallet')"
              :selected="paymentMethod === 'promptpay'" @select="paymentMethod = 'promptpay'">
              <div class="flex flex-col items-center gap-3 py-6 px-4 bg-gray-50 rounded-2xl">
                <div class="relative p-2 bg-white rounded-2xl border border-gray-100 w-full max-w-[280px]">
                  <canvas ref="qrCanvas" class="block rounded-xl w-full h-auto mx-auto"></canvas>
                </div>
                <p class="text-sm font-bold text-gray-700">{{ $t('ยอดงวดนี้') }} <span class="text-accent tabular-nums">฿{{ Number(nextInstallment.amount).toLocaleString() }}</span></p>
                <p class="text-xs font-medium text-gray-500">{{ $t('พร้อมเพย์ / e-Wallet') }} <span class="font-bold text-gray-900 tabular-nums">{{ paymentAccount.promptpay_id_display || '…' }}</span></p>
              </div>
            </PayMethodRow>

            <PayMethodRow badge="kbank" :title="$t('โอนผ่านบัญชีธนาคาร')"
              :subtitle="$t('{bank} · โอนแล้วแนบสลิปด้านล่าง', { bank: $t(paymentAccount.bank_name || 'ธนาคาร') })"
              :selected="paymentMethod === 'mobile_banking'" @select="paymentMethod = 'mobile_banking'">
              <div class="bg-gray-50 rounded-2xl p-4 space-y-2.5">
                <div class="flex items-center justify-between gap-3 px-4 py-3 bg-white rounded-xl border border-gray-100 text-sm">
                  <span class="text-xs font-bold text-gray-500">{{ $t('ธนาคาร') }}</span>
                  <span class="font-bold text-gray-900">{{ paymentAccount.bank_name ? $t(paymentAccount.bank_name) : '…' }}<template v-if="paymentAccount.bank_short"> ({{ paymentAccount.bank_short }})</template></span>
                </div>
                <div class="flex items-center justify-between gap-3 px-4 py-3 bg-white rounded-xl border border-gray-100 text-sm">
                  <span class="text-xs font-bold text-gray-500">{{ $t('ชื่อบัญชี') }}</span>
                  <span class="font-bold text-gray-900">{{ paymentAccount.account_label ? $t(paymentAccount.account_label) : '…' }}</span>
                </div>
                <div class="flex items-center justify-between gap-3 px-4 py-3 bg-white rounded-xl border border-gray-100 text-sm">
                  <span class="text-xs font-bold text-gray-500">{{ $t('เลขที่บัญชี') }}</span>
                  <span class="flex items-center gap-2">
                    <span class="font-black text-gray-900 text-base tracking-wider tabular-nums">{{ paymentAccount.bank_account || '…' }}</span>
                    <button @click="copyAccount" :aria-label="$t('คัดลอกเลขบัญชี')"
                      class="p-1.5 rounded-lg bg-accent-tint text-accent hover:bg-accent/10 active:scale-90 transition-all">
                      <span class="material-symbols-rounded icon-18">{{ accountCopied ? 'check' : 'content_copy' }}</span>
                    </button>
                  </span>
                </div>
                <p v-if="accountCopyFailed" class="text-xs font-bold text-amber-700 px-1" role="alert">{{ $t('คัดลอกอัตโนมัติไม่ได้ กรุณาจดเลขบัญชีด้านบน') }}</p>
              </div>
            </PayMethodRow>

          </div>
        </div>

        <!-- Slip Upload — โหมดเกตเวย์ไม่ต้องใช้ -->
        <div v-if="!useBeam" class="space-y-4 mb-6">
          <label class="block text-sm font-black text-gray-700">{{ $t('อัปโหลดสลิป') }} <span class="text-red-500">*</span></label>
          <div @click="slipInputRef?.click()"
            class="flex flex-col items-center justify-center gap-3 border-2 border-dashed rounded-2xl py-7 sm:py-10 px-6 cursor-pointer transition-all"
            :class="slipPreview ? 'border-green-300 bg-green-50/30' : 'border-gray-200 hover:border-amber-300 bg-gray-50/50'">
            <template v-if="!slipPreview">
              <span class="material-symbols-rounded text-3xl text-gray-400">cloud_upload</span>
              <p class="text-sm font-bold text-gray-600">{{ $t('คลิกเพื่ออัปโหลดสลิป') }}</p>
            </template>
            <template v-else>
              <img :src="slipPreview" alt="slip" class="max-h-[200px] object-contain rounded-xl" />
              <p class="text-xs font-bold text-green-600 flex items-center gap-1">
                <span class="material-symbols-rounded text-sm">check_circle</span> {{ $t('อัปโหลดแล้ว (คลิกเพื่อเปลี่ยน)') }} </p>
            </template>
          </div>
          <input ref="slipInputRef" type="file" accept="image/*" class="hidden" @change="onSlipChange" />
        </div>

        <!-- Transfer Date/Time -->
        <div v-if="!useBeam" class="grid grid-cols-2 gap-4 mb-6 sm:mb-8">
          <div>
            <label class="text-xs font-black text-gray-500 uppercase tracking-widest mb-1 block">{{ $t('วันที่โอน') }}</label>
            <input v-model="transferDate" type="date" class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white text-sm font-bold focus:border-amber-500 focus:ring-2 focus:ring-amber-500/10 outline-none" />
          </div>
          <div>
            <label class="text-xs font-black text-gray-500 uppercase tracking-widest mb-1 block">{{ $t('เวลาที่โอน') }}</label>
            <input v-model="transferTime" type="time" class="w-full px-4 py-3 rounded-xl border border-gray-100 bg-white text-sm font-bold focus:border-amber-500 focus:ring-2 focus:ring-amber-500/10 outline-none" />
          </div>
        </div>

        <!-- Submit — โหมดเกตเวย์จบที่แอปธนาคาร ไม่มีอะไรให้กดยืนยันที่นี่ -->
        <button v-if="!useBeam" @click="processPayment" :disabled="paying || !slipFile || !transferDate || !transferTime"
          class="w-full py-4 rounded-2xl font-black text-base flex items-center justify-center gap-2 transition-all disabled:bg-gray-100 disabled:text-gray-400 disabled: disabled:cursor-not-allowed bg-amber-500 text-white hover:bg-amber-600 active:scale-[0.98]">
          <template v-if="!paying">
            <span class="material-symbols-rounded text-xl">verified_user</span> {{ $t('ยืนยันชำระงวดที่ {installment_no}', { installment_no: nextInstallment.installment_no }) }}
          </template>
          <div v-else class="w-5 h-5 rounded-full border-2 border-white/30 border-t-white animate-spin"></div>
        </button>

        <div v-if="paymentError" class="mt-4 p-4 rounded-xl bg-red-50 border border-red-100 flex items-start gap-2">
          <span class="material-symbols-rounded text-red-500 text-lg shrink-0">error</span>
          <p class="text-xs font-bold text-red-600">{{ paymentError }}</p>
        </div>
      </section>

      <!-- All Paid -->
      <section v-else class="bg-green-50 rounded-3xl p-6 sm:p-8 border border-green-200 text-center">
        <span class="material-symbols-rounded text-green-500 text-5xl mb-4 block" style="font-variation-settings:'FILL' 1">task_alt</span>
        <h2 class="text-xl font-black text-green-800 mb-2">{{ $t('ชำระครบทุกงวดแล้ว!') }}</h2>
        <p class="text-sm font-bold text-green-600">{{ $t('ขอบคุณที่ชำระเงินครบถ้วน เตรียมตัวออกทริปได้เลย') }}</p>
        <router-link to="/my-bookings" class="inline-flex items-center gap-2 mt-6 px-6 py-3 bg-green-600 text-white rounded-xl font-bold text-sm hover:bg-green-700 transition-all">
          <span class="material-symbols-rounded text-lg">arrow_back</span> {{ $t('กลับหน้าการจอง') }} </router-link>
      </section>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { ref, reactive, computed, onMounted, nextTick, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import QRCode from 'qrcode';
import api from '../lib/axios';
import BeamPayPanel from '../components/BeamPayPanel.vue';
import PayMethodRow from '../components/PayMethodRow.vue';
import { useBeamCharge } from '../composables/useBeamCharge';
import { buildPromptPayPayload } from '../lib/promptpay';
import { paymentAccount, loadPaymentAccount } from '../lib/paymentAccount';
import { copyText } from '../lib/clipboard';
import { apiErrorMessage } from '../lib/apiError';
import { thaiLong as formatDate } from '../lib/thaiDate';

const route = useRoute();
const router = useRouter();

const booking = ref(null);
const loading = ref(true);
const paying = ref(false);
const paymentError = ref('');
const paymentMethod = ref('promptpay');
const slipFile = ref(null);
const slipPreview = ref(null);
const slipInputRef = ref(null);
const transferDate = ref('');
const transferTime = ref('');
const qrCanvas = ref(null);

const installments = computed(() => booking.value?.installment_payments || []);
const paidCount = computed(() => installments.value.filter(i => i.status === 'paid').length);
const nextInstallment = computed(() => installments.value.find(i => i.status !== 'paid'));

// ── Beam Checkout ────────────────────────────────────────────
const gateway = computed(() => booking.value?.payment_gateway || { provider: 'manual' });
const useBeam = computed(() => gateway.value.provider === 'beam');
// ผ่อนบัตรมีขั้นต่ำ — ค่างวดส่วนใหญ่ต่ำกว่านั้น BeamPayPanel บอกขั้นต่ำแทนการสัญญาว่าผ่อนได้

const beamCharge = useBeamCharge(async () => {
  // จ่ายงวดนี้แล้ว โหลดการจองใหม่เพื่อเลื่อนไปงวดถัดไป (หรือขึ้นหน้า "ครบแล้ว") — งวดถัดไป
  // ไม่ออก QR ให้เอง กลับไปหน้าเลือกช่องทาง ลูกค้าอาจยังไม่อยากจ่ายต่อตอนนี้
  const res = await api.get(`/bookings/${booking.value.booking_ref}`);
  booking.value = res.data.data;
  beamCharge.reset();
});
const beam = reactive(beamCharge);
const createBeamPayment = beamCharge.create;

function createBeamCharge(methodType = 'QR_PROMPT_PAY') {
  if (!booking.value || !nextInstallment.value) return;

  return createBeamPayment({
    booking_ref: booking.value.booking_ref,
    purpose: 'installment_due',
    installment_id: nextInstallment.value.id,
    payment_method_type: methodType,
  });
}

function isNextDue(inst) {
  return nextInstallment.value?.installment_no === inst.installment_no;
}

function isOverdue(inst) {
  if (!inst?.due_date) return false;
  const due = new Date(inst.due_date);
  due.setHours(23, 59, 59);
  return new Date() > due;
}

function isDueSoon(inst) {
  if (!inst?.due_date) return false;
  const due = new Date(inst.due_date);
  const diffDays = Math.ceil((due - new Date()) / (1000 * 60 * 60 * 24));
  return diffDays <= 7 && diffDays >= 0;
}

function getDaysUntil(dateStr) {
  if (!dateStr) return '';
  const diffDays = Math.ceil((new Date(dateStr) - new Date()) / (1000 * 60 * 60 * 24));
  if (diffDays < 0) return $t('เลยกำหนด');
  if (diffDays === 0) return $t('วันนี้!');
  if (diffDays === 1) return $t('พรุ่งนี้');
  return $t('อีก {diffDays} วัน', { diffDays });
}

// ปุ่มอยู่ข้าง "เลขที่บัญชี" — เดิมคัดลอกเลขพร้อมเพย์ไปแทน ลูกค้าวางในแอปธนาคารแล้วได้คนละเลข
const accountCopied = ref(false);
const accountCopyFailed = ref(false);
async function copyAccount() {
  if (!paymentAccount.bank_account_digits) return;
  const ok = await copyText(paymentAccount.bank_account_digits);
  accountCopied.value = ok;
  accountCopyFailed.value = !ok;
  setTimeout(() => { accountCopied.value = false; accountCopyFailed.value = false; }, ok ? 1800 : 4000);
}

function onSlipChange(e) {
  const file = e.target.files[0];
  if (!file) return;
  slipFile.value = file;
  const reader = new FileReader();
  reader.onload = (ev) => { slipPreview.value = ev.target.result; };
  reader.readAsDataURL(file);
}

// PromptPay QR (payload: lib/promptpay.js, เลขบัญชี: lib/paymentAccount.js)
async function generateQR() {
  await nextTick();
  if (loading.value || paymentMethod.value !== 'promptpay' || !qrCanvas.value || !nextInstallment.value) return;
  const amount = parseFloat(nextInstallment.value.amount);
  try {
    await loadPaymentAccount();
  } catch {
    return; // ไม่รู้เลขพร้อมเพย์ = ไม่วาด QR ผิดเลข
  }
  if (!qrCanvas.value) return;
  const payload = buildPromptPayPayload(paymentAccount.promptpay_id, amount, paymentAccount.merchant_name);

  const ctx = qrCanvas.value.getContext('2d');
  const bgImg = new Image();
  bgImg.onload = async () => {
    if (!qrCanvas.value) return;
    qrCanvas.value.width = bgImg.width;
    qrCanvas.value.height = bgImg.height;
    ctx.drawImage(bgImg, 0, 0);
    const tempCanvas = document.createElement('canvas');
    const qrSize = bgImg.width * 0.52;
    await QRCode.toCanvas(tempCanvas, payload, {
      width: qrSize, margin: 0,
      color: { dark: '#000000', light: '#ffffff' },
      errorCorrectionLevel: 'H'
    });
    const x = (bgImg.width - qrSize) / 2;
    const y = bgImg.height * 0.245;
    ctx.drawImage(tempCanvas, x, y);
  };
  bgImg.src = '/images/IMG_7195.JPG';
}

async function processPayment() {
  if (!slipFile.value) { paymentError.value = $t('กรุณาอัปโหลดสลิป'); return; }
  if (!transferDate.value || !transferTime.value) { paymentError.value = $t('กรุณาระบุวันเวลาที่โอน'); return; }

  paying.value = true;
  paymentError.value = '';
  try {
    const fd = new FormData();
    fd.append('booking_ref', booking.value.booking_ref);
    fd.append('installment_no', nextInstallment.value.installment_no);
    fd.append('payment_method', paymentMethod.value);
    fd.append('slip_image', slipFile.value);
    fd.append('transfer_date', transferDate.value);
    fd.append('transfer_time', transferTime.value);

    await api.post('/payments/charge-installment', fd, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });

    // Refresh booking data
    const res = await api.get(`/bookings/${booking.value.booking_ref}`);
    booking.value = res.data.data;

    // Reset form
    slipFile.value = null;
    slipPreview.value = null;
    transferDate.value = '';
    transferTime.value = '';

    if (nextInstallment.value) {
      await nextTick();
      if (paymentMethod.value === 'promptpay') generateQR();
    }
  } catch (e) {
    paymentError.value = apiErrorMessage(e, $t('การชำระเงินล้มเหลว กรุณาลองใหม่'));
  } finally {
    paying.value = false;
  }
}

watch([paymentMethod, nextInstallment, loading], ([method, installment, isLoading]) => {
  if (isLoading || method !== 'promptpay' || !installment) return;
  // โหมดเกตเวย์ออก QR ตอน mount ครั้งเดียว ไม่ต้องออกใหม่ทุกครั้งที่ watcher ยิง
  if (!useBeam.value) generateQR();
}, { flush: 'post' });

onMounted(async () => {
  loadPaymentAccount().catch(() => {});
  try {
    const res = await api.get(`/bookings/${route.params.bookingRef}`);
    booking.value = res.data.data;
  } catch (e) {
    console.error(e);
  } finally {
    loading.value = false;
  }

  // เกตเวย์ไม่ออก QR ตอนเปิดหน้า — ลูกค้าเลือกช่องทางแล้วกดชำระก่อน (BeamPayPanel)
});
</script>
