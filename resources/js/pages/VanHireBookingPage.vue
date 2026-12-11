<template>
  <div class="font-anuphan bg-[#f9f9f9] min-h-screen pt-6 sm:pt-8 pb-14 sm:pb-24 px-4">
    <div class="max-w-2xl mx-auto">
      <router-link to="/van-hire" class="inline-flex items-center gap-1 text-sm font-bold text-gray-500 hover:text-emerald-700">
        <span class="material-symbols-rounded text-[18px]">arrow_back</span> {{ $t('เหมารถตู้') }}
      </router-link>

      <div v-if="loading" class="mt-6 h-64 rounded-3xl bg-white animate-pulse"></div>
      <div v-else-if="!h" class="mt-10 text-center text-gray-500">{{ $t('ไม่พบใบเหมารถนี้') }}</div>

      <div v-else class="mt-4 space-y-4">
        <!-- หัวใบ -->
        <section class="bg-white rounded-3xl border border-gray-100 p-5">
          <span class="text-xs font-black px-2.5 py-1 rounded-full" :class="statusClass(h.status)" data-testid="van-status">{{ statusLabel(h.status) }}</span>
          <h1 class="mt-2 text-2xl font-black text-gray-900">{{ h.package_title }}</h1>
          <p class="text-sm text-gray-500">{{ h.ref }}</p>
          <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
            <div class="rounded-2xl bg-gray-50 p-3">
              <span class="block text-xs font-bold text-gray-500">{{ $t('วันที่') }}</span>
              <strong class="block text-gray-900">{{ dateRange }}</strong>
              <small class="text-gray-500">{{ $t('{count} วัน · วันละ {hours} ชม.', { count: h.days, hours: h.hours_per_day }) }}</small>
            </div>
            <div class="rounded-2xl bg-gray-50 p-3">
              <span class="block text-xs font-bold text-gray-500">{{ $t('เวลารับ') }}</span>
              <strong class="block text-gray-900">{{ h.start_time }}</strong>
              <small class="text-gray-500">{{ h.vehicle_label }} · {{ $t('{count} คน', { count: h.passengers }) }}</small>
            </div>
          </div>
          <p class="mt-3 text-sm text-gray-700 flex gap-1.5">
            <span class="material-symbols-rounded text-[18px] text-emerald-600">pin_drop</span>
            <span>{{ h.pickup_name }}<template v-if="h.pickup_address"> · {{ h.pickup_address }}</template></span>
          </p>
          <p v-if="h.itinerary" class="mt-2 text-sm text-gray-600 whitespace-pre-line">{{ h.itinerary }}</p>
        </section>

        <!-- ขั้นต่อไป -->
        <section v-if="h.status === 'requested'" class="notice">
          <span class="material-symbols-rounded">hourglass_top</span>
          <p>{{ $t('ส่งคำขอแล้ว ทีมงานกำลังเช็กรถว่างและยืนยันราคา จะแจ้งให้ชำระเงินภายหลัง — ตอนนี้ยังไม่ต้องจ่ายอะไรครับ') }}</p>
        </section>
        <section v-if="h.status === 'declined'" class="notice notice--bad">
          <span class="material-symbols-rounded">event_busy</span>
          <p>{{ $t('ขออภัย รถไม่ว่างตามที่ขอ') }}<template v-if="h.decline_reason"> — {{ h.decline_reason }}</template></p>
        </section>
        <section v-if="h.status === 'expired'" class="notice notice--bad">
          <span class="material-symbols-rounded">timer_off</span>
          <p>{{ $t('ใบนี้หมดเวลาแล้ว ถ้ายังต้องการ ส่งคำขอใหม่ได้เลย') }} <router-link to="/van-hire" class="underline font-bold">{{ $t('ขอใหม่') }}</router-link></p>
        </section>
        <section v-if="h.status === 'payment_review'" class="notice">
          <span class="material-symbols-rounded">fact_check</span>
          <p>{{ $t('ได้รับสลิปแล้ว ทีมงานกำลังตรวจยอดโอน จะยืนยันให้เร็วที่สุดครับ') }}</p>
        </section>

        <!-- ชำระเงิน -->
        <section v-if="h.can_pay" class="bg-white rounded-3xl border border-gray-100 p-5" data-testid="van-pay">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h2 class="text-lg font-black text-gray-900">{{ $t('รถว่าง ชำระเงินเพื่อจองรถ') }}</h2>
              <p v-if="h.payment_due_at" class="text-[13px] font-bold text-amber-700">{{ $t('ภายใน {dueText}', { dueText }) }}</p>
            </div>
            <p class="text-2xl font-black text-emerald-700">฿{{ money(h.total_amount) }}<template v-if="h.total_amount_max">–{{ money(h.total_amount_max) }}</template></p>
          </div>
          <p v-if="h.quote_note" class="mt-2 text-sm text-gray-600">{{ h.quote_note }}</p>
          <p v-if="h.slip_reject_reason" class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-bold text-red-700">{{ $t('สลิปก่อนหน้าไม่ผ่าน: {payment_note}', { payment_note: h.slip_reject_reason }) }}</p>

          <template v-if="useBeam && !manualPay">
            <div class="mt-4">
              <BeamPayPanel
                :beam="beam"
                :amount="Number(h.total_amount)"
                :methods="gateway.methods || []"
                :installment-min="Number(gateway.installment_min_amount || 0)"
                :qr-subtitle="$t('จ่ายแล้วระบบยืนยันการเหมารถให้อัตโนมัติ ไม่ต้องแนบสลิป')"
                :final-step="$t('ยืนยันการเหมารถตู้ของคุณอัตโนมัติ')"
                @create="createBeamCharge" />
            </div>
            <button class="mt-3 text-[13px] font-bold text-gray-500 underline" @click="manualPay = true">{{ $t('โอนเองแล้วแนบสลิปแทน') }}</button>
          </template>

          <template v-else>
            <div v-if="h.payment" class="mt-4 flex flex-col items-center gap-2 rounded-2xl bg-gray-50 p-4">
              <img :src="h.payment.qr_data_uri" :alt="$t('QR พร้อมเพย์')" class="w-56 rounded-xl bg-white p-2" />
              <p class="text-[13px] font-semibold text-gray-600">{{ $t('สแกนจ่ายด้วยแอปธนาคาร · {merchant_name}', { merchant_name: h.payment.merchant_name }) }}</p>
              <p v-if="h.payment.bank_account" class="text-[13px] text-gray-500">{{ $t('หรือโอน {bank_name} {bank_account} ({bank_holder})', { bank_name: h.payment.bank_name, bank_account: h.payment.bank_account, bank_holder: h.payment.bank_holder }) }}</p>
            </div>
            <label class="slip mt-4" :class="{ 'slip--set': slipPreview }">
              <input type="file" accept="image/*" hidden @change="onSlip" data-field="slip" />
              <img v-if="slipPreview" :src="slipPreview" :alt="$t('สลิป')" class="max-h-48 rounded-xl" />
              <template v-else>
                <span class="material-symbols-rounded text-[32px]">upload</span>
                <span class="font-bold">{{ $t('แนบสลิปการโอน') }}</span>
              </template>
            </label>
            <button class="btn mt-4" :disabled="!slipFile || uploading" @click="uploadSlip" data-testid="van-slip-send">{{ uploading ? $t('กำลังส่ง…') : $t('ส่งสลิป') }}</button>
            <button v-if="useBeam" class="mt-3 text-[13px] font-bold text-gray-500 underline" @click="manualPay = false">{{ $t('กลับไปจ่ายผ่าน QR อัตโนมัติ') }}</button>
          </template>
        </section>

        <!-- รถและคนขับ -->
        <section v-if="h.assigned" class="bg-emerald-50 rounded-3xl border border-emerald-100 p-5 text-emerald-900" data-testid="van-driver">
          <h2 class="font-black text-lg">{{ $t('รถและคนขับ') }}</h2>
          <VanHirePhotos v-if="h.vehicle_photos?.length" :photos="h.vehicle_photos" :alt="h.vehicle_plate" testid="van-assigned-photos" class="mt-3" />
          <div class="mt-3 flex items-center gap-3">
            <img v-if="h.driver_photo" :src="h.driver_photo" :alt="h.driver_name" data-testid="van-driver-photo"
              class="w-14 h-14 rounded-full object-cover border-2 border-white shrink-0" />
            <div class="min-w-0">
              <p class="font-black">{{ $t('ทะเบียน {plate}', { plate: h.vehicle_plate }) }}<template v-if="h.vehicle_desc"> · {{ h.vehicle_desc }}</template></p>
              <p>{{ $t('คนขับ {name}', { name: h.driver_name }) }} · <a :href="`tel:${h.driver_phone}`" class="underline font-bold">{{ h.driver_phone }}</a></p>
            </div>
          </div>
        </section>
        <p v-else-if="h.status === 'confirmed'" class="notice">
          <span class="material-symbols-rounded">verified</span>
          <span>{{ $t('ชำระเรียบร้อย ทีมงานจะแจ้งทะเบียนรถและเบอร์คนขับก่อนวันใช้รถ') }}</span>
        </p>

        <!-- ยอด -->
        <section class="bg-white rounded-3xl border border-gray-100 p-5 text-sm">
          <h2 class="text-lg font-black text-gray-900">{{ $t('รายละเอียดยอด') }}</h2>
          <div class="row mt-3"><span>{{ $t('{label} × {days} วัน', { label: h.vehicle_label, days: h.days }) }}</span><span>฿{{ money(h.price_per_day * h.days) }}<template v-if="h.total_amount_max && h.price_per_day_max">–{{ money(h.price_per_day_max * h.days) }}</template></span></div>
          <div v-if="h.overnight_nights" class="row" data-testid="van-overnight"><span>{{ $t('ค่าค้างคืนคนขับ {nights} คืน × ฿{fee}', { nights: h.overnight_nights, fee: money(h.overnight_fee) }) }}</span><span>฿{{ money(overnightTotal) }}</span></div>
          <div v-if="adjusted" class="row"><span>{{ $t('ปรับราคาโดยทีมงาน') }}</span><span>฿{{ money(adjusted) }}</span></div>
          <div class="row total"><span>{{ $t('รวม') }}</span><span>฿{{ money(h.total_amount) }}<template v-if="h.total_amount_max">–{{ money(h.total_amount_max) }}</template></span></div>
          <p v-if="h.total_amount_max" class="mt-2 text-xs text-gray-500">{{ $t('ช่วงราคา ทีมงานจะยืนยันราคาสุดท้ายก่อนให้ชำระเงิน') }}</p>
          <p v-if="h.overtime_per_hour" class="mt-2 text-xs text-gray-500">{{ $t('เกินเวลา ชั่วโมงละ ฿{amount} จ่ายคนขับหน้างาน', { amount: money(h.overtime_per_hour) }) }}</p>
          <div v-if="h.refund_status" class="mt-3 rounded-xl bg-gray-50 p-3" data-testid="van-refund">
            <p class="font-bold text-gray-900">
              {{ h.refund_status === 'refunded' ? $t('โอนเงินคืนแล้ว ฿{amount}', { amount: money(h.refund_amount) }) : $t('รอโอนเงินคืน ฿{amount}', { amount: money(h.refund_amount) }) }}
            </p>
            <p v-if="h.refund_status === 'pending'" class="text-xs text-gray-500">{{ $t('ทีมงานจะติดต่อขอบัญชีรับเงินคืนทางแชทหรือโทรศัพท์') }}</p>
          </div>
        </section>

        <!-- ยกเลิก -->
        <section v-if="h.can_cancel" class="bg-white rounded-3xl border border-gray-100 p-5">
          <h2 class="text-lg font-black text-gray-900">{{ $t('ยกเลิกการเหมารถ') }}</h2>
          <p class="mt-1 text-sm text-gray-600">
            <template v-if="h.cancellation && h.cancellation.paid_amount > 0">
              {{ $t('ยกเลิกตอนนี้ได้เงินคืน {percent}% (฿{amount})', { percent: h.cancellation.refund_percent, amount: money(h.cancellation.refund_amount) }) }}
            </template>
            <template v-else>{{ $t('ยังไม่ได้ชำระเงิน ยกเลิกได้โดยไม่มีค่าใช้จ่าย') }}</template>
          </p>
          <p class="mt-1 text-xs text-gray-500">{{ $t('คืนเต็มเมื่อยกเลิกก่อน 7 วัน · คืนครึ่งหนึ่งเมื่อก่อน 3 วัน · หลังจากนั้นไม่คืนเงิน') }}</p>
          <button class="btn btn--ghost mt-3" :disabled="cancelling" @click="cancel" data-testid="van-cancel">{{ $t('ยกเลิกใบนี้') }}</button>
        </section>
      </div>
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { useSwal } from '../lib/swal';
import BeamPayPanel from '../components/BeamPayPanel.vue';
import VanHirePhotos from '../components/VanHirePhotos.vue';
import { useBeamCharge } from '../composables/useBeamCharge';
import { vanHireStatusClass as statusClass, vanHireStatusLabel as statusLabel } from '../lib/vanHire';

/** ใบเหมารถตู้หนึ่งใบ — สถานะ จ่ายเงิน (QR+สลิป หรือ Beam) รถ/คนขับ ยกเลิก */
const route = useRoute();
const toast = useToast();
const swal = useSwal();
const loading = ref(true);
const h = ref(null);

// ค่าค้างคืนคนขับ และส่วนต่างที่ทีมงานปรับ (ยอดยืนยันแล้ว − ค่ารถ − ค่าค้างคืน)
const overnightTotal = computed(() => (h.value?.overnight_nights || 0) * Number(h.value?.overnight_fee || 0));
const adjusted = computed(() => {
  if (!h.value || h.value.total_amount_max) return 0;
  return Number(h.value.total_amount) - Number(h.value.price_per_day) * h.value.days - overnightTotal.value;
});
const slipFile = ref(null);
const slipPreview = ref('');
const uploading = ref(false);
const cancelling = ref(false);
const manualPay = ref(false);
const now = ref(Date.now());
const timer = setInterval(() => { now.value = Date.now(); }, 30000);
onBeforeUnmount(() => clearInterval(timer));

const gateway = computed(() => h.value?.payment?.payment_gateway || { provider: 'manual' });
const useBeam = computed(() => gateway.value.provider === 'beam');
const beamCharge = useBeamCharge(async () => {
  toast.success($t('ชำระเงินสำเร็จ ยืนยันการเหมารถแล้ว'));
  await load();
});
const beam = reactive(beamCharge);
const { create: createBeamPayment, stop: stopBeam } = beamCharge;

function createBeamCharge(methodType = 'QR_PROMPT_PAY') {
  if (!h.value?.can_pay) return null;
  return createBeamPayment({ payment_method_type: methodType }, `/van-hires/${h.value.ref}/beam`);
}

const dueText = computed(() => {
  if (!h.value?.payment_due_at) return '';
  const ms = new Date(h.value.payment_due_at).getTime() - now.value;
  if (ms <= 0) return $t('หมดเวลาแล้ว');
  const mins = Math.ceil(ms / 60000);
  return mins < 60 ? $t('{mins} นาที', { mins }) : $t('{floor} ชม. {p} นาที', { floor: Math.floor(mins / 60), p: mins % 60 });
});

const dateRange = computed(() => {
  if (!h.value) return '';
  const fmt = (d) => new Date(`${d}T12:00:00`).toLocaleDateString(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short' });
  return h.value.days > 1 ? `${fmt(h.value.start_date)} – ${fmt(h.value.end_date)}` : fmt(h.value.start_date);
});

function money(n) {
  return Number(n || 0).toLocaleString(DATE_LOCALE, { maximumFractionDigits: 2 });
}

async function load() {
  loading.value = !h.value;
  try {
    const res = await api.get(`/van-hires/${route.params.ref}`);
    h.value = res.data.data;
    document.title = $t('ใบเหมารถ {ref}', { ref: h.value.ref });
    if (!h.value.can_pay) stopBeam();
  } catch {
    h.value = null;
  } finally {
    loading.value = false;
  }
}

function onSlip(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  slipFile.value = file;
  slipPreview.value = URL.createObjectURL(file);
}

async function uploadSlip() {
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('slip_image', slipFile.value);
    const res = await api.post(`/van-hires/${h.value.ref}/slip`, fd);
    toast.success(res.data.message);
    slipFile.value = null;
    slipPreview.value = '';
    await load();
  } catch (err) {
    toast.error(err.response?.data?.message || $t('ส่งสลิปไม่สำเร็จ'));
  } finally {
    uploading.value = false;
  }
}

async function cancel() {
  const { isConfirmed } = await swal.confirm({
    title: $t('ยกเลิกการเหมารถ'),
    text: h.value.cancellation?.refund_amount > 0
      ? $t('ยกเลิกใบนี้ใช่ไหม? ทีมงานจะโอนคืน ฿{amount}', { amount: money(h.value.cancellation.refund_amount) })
      : $t('ยกเลิกใบนี้ใช่ไหม?'),
    icon: 'warning',
    confirmText: $t('ยกเลิกใบนี้'),
    cancelText: $t('ไม่ใช่'),
  });
  if (!isConfirmed) return;
  cancelling.value = true;
  try {
    const res = await api.post(`/van-hires/${h.value.ref}/cancel`);
    toast.success(res.data.message);
    await load();
  } catch (err) {
    toast.error(err.response?.data?.message || $t('ยกเลิกไม่สำเร็จ'));
  } finally {
    cancelling.value = false;
  }
}

watch(() => route.params.ref, (r) => r && load(), { immediate: true });
</script>

<style scoped>
.notice { display: flex; gap: 0.75rem; align-items: flex-start; padding: 1rem 1.25rem; border-radius: 1.5rem; background: #ecfdf5; color: #064e3b; font-weight: 600; font-size: 14px; }
.notice .material-symbols-rounded { color: #059669; }
.notice--bad { background: #fef2f2; color: #7f1d1d; }
.notice--bad .material-symbols-rounded { color: #b91c1c; }
.slip { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.25rem; padding: 1.5rem; border: 2px dashed #e5e7eb; border-radius: 1.25rem; color: #6b7280; cursor: pointer; }
.slip--set { border-color: #059669; }
.btn { display: block; width: 100%; padding: 0.8rem; border-radius: 999px; background: #059669; color: #fff; font-weight: 900; }
.btn:disabled { opacity: 0.45; }
.btn--ghost { background: #f3f4f6; color: #111827; }
.row { display: flex; justify-content: space-between; gap: 0.75rem; padding: 0.2rem 0; color: #4b5563; }
.row.total { margin-top: 0.3rem; padding-top: 0.5rem; border-top: 1px dashed #e5e7eb; font-size: 16px; font-weight: 900; color: #111827; }
</style>
