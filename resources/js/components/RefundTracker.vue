<template>
  <!--
    ติดตามการคืนเงิน (RefundService) — awaiting_account → requested → processing → refunded
    ลูกค้าได้ข้อความ "แจ้งบัญชีรับเงินคืน" (push/อีเมล/SMS/LINE) แต่เดิมกรอกบัญชีได้แค่ในแอป
    และ LIFF เว็บกรอก/แก้ได้ที่นี่จนกว่าทีมงานเริ่มโอน
  -->
  <section class="rounded-[16px] bg-[#F0FAFA] border border-[#BCDFDF] p-4 text-[13px] text-[#0F3D3E]" data-testid="refund-tracker">
    <p class="font-bold text-sm flex items-center gap-1.5">
      <span class="material-symbols-rounded text-[18px]">currency_exchange</span>
      {{ headline }}
      <template v-if="refund.amount > 0"> · ฿{{ money(refund.amount) }}</template>
    </p>
    <p v-if="refund.reason" class="mt-1 text-[12px] text-[#3D5A5B]">{{ refund.reason }}</p>

    <ol class="mt-3 grid grid-cols-4 gap-1.5">
      <li v-for="(s, i) in STEPS" :key="s.key" class="text-center">
        <div class="h-1.5 rounded-full" :class="i <= stepIndex ? 'bg-[#0F766E]' : 'bg-[#CFE3E3]'"></div>
        <p class="mt-1 text-[11px] leading-tight" :class="i === stepIndex ? 'font-bold text-[#0F3D3E]' : 'text-[#5B7677]'">{{ s.label }}</p>
      </li>
    </ol>

    <p v-if="refund.note && refund.state === 'awaiting_account'" class="mt-3 rounded-[12px] bg-[#FFFBEB] border border-[#FDE68A] p-3 text-[#92400E]">
      {{ $t('ทีมงานแจ้ง: {note}', { note: refund.note }) }}
    </p>

    <p v-if="refund.account" class="mt-3">
      {{ $t('โอนเข้า {label}', { label: refund.account.label }) }}<template v-if="refund.state !== 'refunded' && refund.eta_label">{{ refund.eta_label }}</template>
    </p>
    <p v-else-if="refund.state === 'awaiting_account'" class="mt-3">{{ $t('กรอกบัญชีที่จะให้โอนเงินคืน ทีมงานโอนคืนให้หลังได้รับบัญชี') }}</p>

    <a v-if="refund.slip_url" :href="refund.slip_url" target="_blank" rel="noopener"
      class="mt-2 inline-flex items-center gap-1 font-bold text-[#0F766E] underline">
      <span class="material-symbols-rounded text-[16px]">receipt</span>{{ $t('ดูสลิปโอนคืน') }}
    </a>

    <button v-if="refund.can_edit_account && !editing && canEdit" type="button" @click="startEdit" data-testid="refund-account-open"
      class="mt-3 w-full sm:w-auto bg-[#0F766E] text-white py-2.5 px-5 rounded-[12px] font-bold text-sm hover:bg-[#115E59] inline-flex items-center justify-center gap-1.5">
      <span class="material-symbols-rounded text-[18px]">account_balance</span>
      {{ refund.account ? $t('แก้บัญชีรับเงินคืน') : $t('แจ้งบัญชีรับเงินคืน') }}
    </button>

    <form v-if="editing" class="mt-3 space-y-3" @submit.prevent="submit" data-testid="refund-account-form">
      <label class="block">
        <span class="block text-sm font-bold text-[#1a1c1c] mb-1">{{ $t('ธนาคาร / พร้อมเพย์') }}</span>
        <select v-model="form.bank" class="w-full rounded-[12px] border border-[#D5DEDE] px-3 py-2.5 text-sm bg-white">
          <option value="" disabled>{{ $t('เลือก…') }}</option>
          <option v-for="bank in refund.banks" :key="bank" :value="bank">{{ bank }}</option>
        </select>
      </label>
      <label class="block">
        <span class="block text-sm font-bold text-[#1a1c1c] mb-1">{{ form.bank === 'พร้อมเพย์' ? $t('เบอร์มือถือ / เลขบัตรประชาชน') : $t('เลขบัญชี') }}</span>
        <input v-model="form.account_number" inputmode="numeric" autocomplete="off" maxlength="30"
          class="w-full rounded-[12px] border border-[#D5DEDE] px-3 py-2.5 text-sm bg-white" />
      </label>
      <label class="block">
        <span class="block text-sm font-bold text-[#1a1c1c] mb-1">{{ $t('ชื่อบัญชี') }}</span>
        <input v-model="form.account_name" maxlength="120" :placeholder="$t('ชื่อ-นามสกุลตามบัญชี')"
          class="w-full rounded-[12px] border border-[#D5DEDE] px-3 py-2.5 text-sm bg-white" />
      </label>
      <p v-if="error" class="text-sm text-[#DC2626] bg-[#FEF2F2] border border-[#FECACA] rounded-[12px] p-3">{{ error }}</p>
      <div class="flex gap-2">
        <button type="button" @click="editing = false" :disabled="saving"
          class="px-4 py-2.5 rounded-[12px] border border-[#D5DEDE] bg-white text-sm font-bold text-[var(--color-text-muted)]">{{ $t('ยกเลิก') }}</button>
        <button type="submit" :disabled="saving"
          class="flex-1 py-2.5 rounded-[12px] bg-[#0F766E] text-white text-sm font-bold disabled:opacity-50 inline-flex items-center justify-center gap-2">
          <span v-if="saving" class="w-4 h-4 border-2 border-white/40 border-t-white rounded-full animate-spin"></span>
          {{ $t('บันทึกบัญชี') }}
        </button>
      </div>
    </form>
  </section>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, reactive, ref } from 'vue';
import api from '../lib/axios';
import { money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';

const props = defineProps({
  booking: { type: Object, required: true },
});
const emit = defineEmits(['updated']);

const STEPS = [
  { key: 'awaiting_account', label: $t('แจ้งบัญชีรับเงินคืน') },
  { key: 'requested', label: $t('ทีมงานรับเรื่องแล้ว') },
  { key: 'processing', label: $t('กำลังโอนคืน') },
  { key: 'refunded', label: $t('โอนคืนแล้ว') },
];

const refund = computed(() => props.booking.refund || {});
const stepIndex = computed(() => Math.max(0, STEPS.findIndex((s) => s.key === refund.value.state)));
// สมาชิกที่ถูกเพิ่มเข้าใบจองไม่ใช่คนรับเงินคืน — เจ้าของใบเป็นคนกรอก
const canEdit = computed(() => props.booking.viewer_is_owner !== false);
const headline = computed(() => ({
  awaiting_account: $t('รอแจ้งบัญชีรับเงินคืน'),
  requested: $t('รับเรื่องคืนเงินแล้ว'),
  processing: $t('กำลังโอนเงินคืน'),
  refunded: $t('โอนเงินคืนแล้ว'),
}[refund.value.state] || $t('การคืนเงิน')));

const editing = ref(false);
const saving = ref(false);
const error = ref('');
const form = reactive({ bank: '', account_number: '', account_name: '' });

function startEdit() {
  // เลขบัญชีเดิมส่งมาแบบปิดบัง — ต้องกรอกเลขใหม่ทั้งเลข ส่วนธนาคาร/ชื่อเติมให้
  form.bank = refund.value.account?.bank || '';
  form.account_name = refund.value.account?.name || '';
  form.account_number = '';
  error.value = '';
  editing.value = true;
}

async function submit() {
  if (!form.bank || !form.account_number.trim() || !form.account_name.trim()) {
    error.value = $t('กรอกธนาคาร เลขบัญชี และชื่อบัญชีให้ครบ');
    return;
  }
  saving.value = true;
  error.value = '';
  try {
    const res = await api.post(`/bookings/${props.booking.booking_ref}/refund/account`, {
      bank: form.bank,
      account_number: form.account_number.trim(),
      account_name: form.account_name.trim(),
    });
    editing.value = false;
    emit('updated', res.data.data);
  } catch (e) {
    error.value = apiErrorMessage(e, $t('บันทึกไม่สำเร็จ ลองใหม่อีกครั้ง'));
  } finally {
    saving.value = false;
  }
}
</script>
