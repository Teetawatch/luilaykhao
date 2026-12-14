<template>
  <!-- ขอถอนเงินเอง (Creator Partner เฟส 2) — ใช้ทั้งหน้าพาร์ทเนอร์และหน้าครีเอเตอร์ ตัวเลขมาจาก PartnerWithdrawalService -->
  <section class="rounded-[20px] border border-[#E8EEEF] bg-white p-5">
    <div class="flex items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="text-[13px] font-bold text-[#889696]">{{ $t('ถอนได้ตอนนี้') }}</p>
        <p class="mt-1 text-[30px] font-bold leading-none text-[#1a1c1c]">{{ money(state.available) }}</p>
      </div>
      <span class="material-symbols-rounded text-[28px]" :class="state.can_request ? 'text-[var(--color-accent)]' : 'text-[#B9C4C4]'">payments</span>
    </div>

    <template v-if="!state.pending">
      <div class="mt-4 h-2 overflow-hidden rounded-full bg-[#EDF1F1]">
        <div class="h-full rounded-full bg-[var(--color-accent)] transition-all" :style="{ width: `${progress}%` }"></div>
      </div>
      <p class="mt-2 text-[12px] font-bold" :class="state.can_request ? 'text-[var(--color-accent)]' : 'text-[#889696]'">{{ hint }}</p>
    </template>

    <!-- คำขอที่รออยู่ -->
    <div v-if="state.pending" class="mt-4 rounded-2xl bg-[#F0FDF4] p-4">
      <p class="flex items-center gap-1.5 text-[14px] font-bold text-green-800">
        <span class="material-symbols-rounded text-[18px]">schedule</span>
        {{ $t('ขอถอน {amount} แล้ว รอทีมงานโอน', { amount: money(state.pending.amount) }) }}
      </p>
      <p class="mt-1 text-[12px] text-green-700">{{ $t('ส่งคำขอเมื่อ {date} · ทีมงานจะแจ้งเมื่อโอนแล้ว', { date: dateTime(state.pending.requested_at) }) }}</p>
      <button class="mt-3 text-[13px] font-bold text-[#505E5E] underline disabled:opacity-50" :disabled="busy" @click="cancel">{{ $t('ยกเลิกคำขอ') }}</button>
    </div>

    <!-- ครั้งก่อนทีมงานโอนไม่ได้ -->
    <p v-else-if="state.last?.status === 'rejected'" class="mt-3 flex gap-2 rounded-2xl bg-amber-50 p-3 text-[12px] text-amber-800">
      <span class="material-symbols-rounded text-[18px]">info</span>
      <span>{{ $t('คำขอครั้งก่อนยังโอนไม่ได้: {reason}', { reason: state.last.reject_reason }) }}</span>
    </p>

    <template v-if="!state.pending">
      <div v-if="confirming" class="mt-4 space-y-3 border-t border-[#F1F4F4] pt-4">
        <p class="text-[13px] text-[#505E5E]">
          {{ $t('โอนเข้า') }} <b class="text-[#1a1c1c]">{{ account ? `${account.bank} ${account.number_masked} · ${account.name}` : '-' }}</b>
        </p>
        <input v-model.trim="note" maxlength="300" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" :placeholder="$t('ข้อความถึงทีมงาน (ไม่บังคับ)')" />
        <div class="flex gap-2">
          <button class="flex-1 rounded-full bg-[var(--color-accent)] py-2.5 text-[14px] font-bold text-white disabled:opacity-50" :disabled="busy" @click="submit">
            {{ busy ? $t('กำลังส่ง...') : $t('ยืนยันขอถอน {amount}', { amount: money(state.available) }) }}
          </button>
          <button class="rounded-full border border-[#E8EEEF] px-5 text-[14px] font-bold text-[#505E5E]" @click="confirming = false">{{ $t('ยกเลิก') }}</button>
        </div>
      </div>
      <button
        v-else-if="state.block_code === 'no_account' || state.block_code === 'no_documents'"
        class="mt-4 w-full rounded-full border border-[var(--color-accent)] py-2.5 text-[14px] font-bold text-[var(--color-accent)]"
        @click="$emit('edit-account')"
      >{{ state.block_code === 'no_documents' ? $t('ส่งเอกสารรับเงิน') : $t('ใส่บัญชีรับเงิน') }}</button>
      <button
        v-else
        class="mt-4 w-full rounded-full bg-[var(--color-accent)] py-2.5 text-[14px] font-bold text-white disabled:bg-[#DDE3E3] disabled:text-[#889696]"
        :disabled="!state.can_request"
        @click="confirming = true"
      >{{ $t('ขอถอนเงิน') }}</button>
    </template>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import { $t as t, DATE_LOCALE } from '@/i18n';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';

const props = defineProps({
  // withdrawal จาก GET /partner หรือ GET /me/creator
  state: { type: Object, required: true },
  // บัญชีรับเงินแบบปิดเลข {bank, number_masked, name}
  account: { type: Object, default: null },
});
const emit = defineEmits(['updated', 'edit-account']);

const toast = useToast();
const confirming = ref(false);
const busy = ref(false);
const note = ref('');

function money(n) {
  const value = Number(n || 0);
  const whole = Number.isInteger(value);
  return `฿${value.toLocaleString(DATE_LOCALE, { maximumFractionDigits: whole ? 0 : 2, minimumFractionDigits: whole ? 0 : 2 })}`;
}

function dateTime(iso) {
  const d = iso ? new Date(iso) : null;
  return d && !Number.isNaN(d.getTime())
    ? d.toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
    : '';
}

const progress = computed(() => {
  const min = Number(props.state.minimum || 0);
  return min > 0 ? Math.min(100, (Number(props.state.available || 0) / min) * 100) : 100;
});

// ข้อความใต้แถบ — แปลจาก block_code ฝั่งเว็บ (ข้อความไทยจากเซิร์ฟเวอร์ไม่แปล)
const hint = computed(() => {
  const s = props.state;
  switch (s.block_code) {
    case null:
    case undefined:
      return t('ถึงยอดขั้นต่ำแล้ว กดขอถอนได้เลย');
    case 'no_account':
      return t('ใส่บัญชีรับเงินก่อนขอถอน');
    case 'no_documents':
      return t('ส่งรูปบัตรประชาชนและหน้าสมุดบัญชีก่อนขอถอน');
    case 'nothing':
      return t('ยังไม่มียอดที่ถอนได้ — รายได้จะถอนได้หลังผ่านช่วงตรวจสอบหรือหลังเดินทาง');
    default:
      return t('ถอนได้เมื่อยอดถึง {min} (อีก {amount})', {
        min: money(s.minimum),
        amount: money(Math.max(0, Number(s.minimum) - Number(s.available))),
      });
  }
});

async function submit() {
  busy.value = true;
  try {
    const res = await api.post('/partner/withdrawals', { note: note.value || null });
    emit('updated', res.data.data);
    confirming.value = false;
    note.value = '';
    toast.success(t('ส่งคำขอถอนเงินแล้ว ทีมงานจะโอนเข้าบัญชีของคุณและแจ้งให้ทราบ'));
  } catch (e) {
    toast.error(e.response?.data?.message || t('ส่งคำขอไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}

async function cancel() {
  if (!window.confirm(t('ยกเลิกคำขอถอนเงินนี้?'))) return;
  busy.value = true;
  try {
    const res = await api.post('/partner/withdrawals/cancel');
    emit('updated', res.data.data);
  } catch (e) {
    toast.error(e.response?.data?.message || t('ยกเลิกไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}
</script>
