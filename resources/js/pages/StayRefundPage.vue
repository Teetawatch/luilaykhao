<template>
  <div class="font-anuphan bg-[var(--color-sand)] min-h-screen pt-6 sm:pt-8 pb-14 sm:pb-24 px-4">
    <div class="max-w-2xl mx-auto">
      <router-link :to="`/stays/bookings/${route.params.ref}`" class="inline-flex items-center gap-1 text-sm font-bold text-[var(--color-text-muted)] hover:text-[var(--color-accent)]">
        <span class="material-symbols-rounded icon-18">arrow_back</span> {{ $t('กลับไปใบจอง') }}
      </router-link>

      <div v-if="loading" class="mt-4 h-72 rounded-3xl shimmer"></div>
      <div v-else-if="!b" class="mt-10 text-center text-[var(--color-text-muted)]">{{ $t('ไม่พบใบจองนี้') }}</div>
      <div v-else-if="!refund" class="card mt-4 text-center">
        <span class="material-symbols-rounded icon-32 text-[var(--color-text-muted)]">receipt_long</span>
        <p class="mt-2 font-extrabold text-[var(--color-text-dark)]">{{ $t('ใบจองนี้ไม่มีรายการคืนเงิน') }}</p>
        <p class="mt-1 text-[14px] text-[var(--color-text-muted)]">{{ $t('รายการคืนเงินจะแสดงที่นี่เมื่อยกเลิกใบจองที่ชำระเงินแล้ว') }}</p>
      </div>

      <template v-else>
        <h1 class="mt-3 text-2xl font-black text-[var(--color-text-dark)]">{{ $t('ติดตามการคืนเงิน') }}</h1>
        <p class="text-[14px] font-semibold text-[var(--color-text-muted)]">{{ b.stay?.name }} · {{ b.ref }}</p>

        <!-- ยอด -->
        <section class="card mt-4 hero" :class="'hero--' + refund.status">
          <p class="hero__label">{{ refund.status_label }}</p>
          <p class="hero__amount">฿{{ money(refund.amount) }}</p>
          <p class="hero__sub">
            <template v-if="refund.status === 'none'">{{ $t('ยอดที่ชำระ ฿{paid}', { paid: money(refund.paid_amount) }) }}</template>
            <template v-else>{{ $t('คืน {percent}% ของยอดที่ชำระ ฿{paid}', { percent: refund.percent, paid: money(refund.paid_amount) }) }}</template>
          </p>
          <p v-if="refund.status === 'pending' && refund.expected_by_label" class="hero__eta">
            <span class="material-symbols-rounded icon-18">schedule</span> {{ $t('คาดว่าเงินเข้าบัญชี{when}', { when: refund.expected_by_label }) }}
          </p>
        </section>

        <!-- ขั้นตอน -->
        <section v-if="refund.steps.length" class="card mt-4">
          <h2 class="text-lg font-black text-[var(--color-text-dark)]">{{ $t('สถานะ') }}</h2>
          <ol class="steps mt-3">
            <li v-for="step in refund.steps" :key="step.key" class="step" :class="{ 'is-done': step.done, 'is-current': step.current }">
              <span class="step__dot">
                <span class="material-symbols-rounded icon-18">{{ step.done ? 'check' : step.current ? 'more_horiz' : '' }}</span>
              </span>
              <div class="min-w-0">
                <p class="step__label">{{ step.label }}</p>
                <p v-if="step.at" class="step__at">{{ dateTime(step.at) }}</p>
                <p v-else-if="step.key === 'transfer' && step.current" class="step__at">{{ $t('ภายใน {days} วันทำการหลังได้รับบัญชี', { days: refund.business_days }) }}</p>
              </div>
            </li>
          </ol>
          <p v-if="refund.refund_note" class="mt-3 rounded-xl bg-[var(--color-sand)] p-3 text-[13px] text-[var(--color-text-mid)]">{{ $t('หมายเหตุจากทีมงาน: {note}', { note: refund.refund_note }) }}</p>
        </section>

        <!-- บัญชีรับเงินคืน -->
        <section v-if="refund.status !== 'none'" class="card mt-4">
          <h2 class="text-lg font-black text-[var(--color-text-dark)]">{{ $t('บัญชีรับเงินคืน') }}</h2>
          <p v-if="refund.account_masked" class="mt-2 font-bold text-[var(--color-text-dark)]">{{ refund.account_masked }}</p>
          <p v-else class="mt-2 text-[14px] font-bold text-amber-700">{{ $t('ยังไม่ได้แจ้งบัญชี — ทีมงานเริ่มโอนคืนได้หลังคุณแจ้งบัญชีแล้ว') }}</p>
          <template v-if="refund.can_edit_account">
            <button v-if="!editing" class="btn btn--ghost mt-3" @click="editing = true">{{ refund.account_set ? $t('แก้บัญชีรับเงินคืน') : $t('แจ้งบัญชีรับเงินคืน') }}</button>
            <div v-else class="mt-3 grid gap-2">
              <input v-model="account.bank" class="input" :placeholder="bankPlaceholder" />
              <input v-model="account.number" class="input" inputmode="numeric" :placeholder="$t('เลขบัญชี / เบอร์พร้อมเพย์')" />
              <input v-model="account.name" class="input" :placeholder="$t('ชื่อบัญชี')" />
              <div class="flex gap-2">
                <button class="btn btn--ghost" @click="editing = false">{{ $t('ยกเลิก') }}</button>
                <button class="btn" :disabled="saving || !account.bank || !account.number || !account.name" @click="saveAccount">{{ $t('บันทึกบัญชี') }}</button>
              </div>
            </div>
          </template>
        </section>

        <!-- เหตุผล + นโยบายที่ใช้คิด -->
        <section class="card mt-4 text-[14px]">
          <h2 class="text-lg font-black text-[var(--color-text-dark)]">{{ $t('รายละเอียดการยกเลิก') }}</h2>
          <div class="row mt-3"><span>{{ $t('ยกเลิกเมื่อ') }}</span><span>{{ dateTime(refund.cancelled_at) }}</span></div>
          <div class="row"><span>{{ $t('ยกเลิกโดย') }}</span><span>{{ cancelledBy }}</span></div>
          <div v-if="refund.cancel_reason" class="row"><span>{{ $t('เหตุผล') }}</span><span class="text-right">{{ refund.cancel_reason }}</span></div>
          <div class="row"><span>{{ $t('ยอดที่ชำระ') }}</span><span>฿{{ money(refund.paid_amount) }}</span></div>
          <div class="row"><span>{{ $t('ยอดคืน') }}</span><span>฿{{ money(refund.amount) }}</span></div>
          <div v-if="refund.retained_amount > 0" class="row"><span>{{ $t('ส่วนที่ไม่คืนตามนโยบาย') }}</span><span>฿{{ money(refund.retained_amount) }}</span></div>
          <div class="mt-3 rounded-xl bg-[var(--color-sand)] p-3">
            <p class="font-bold text-[var(--color-text-dark)]">{{ $t('นโยบายแบบ{label}', { label: b.cancellation_policy?.label }) }}</p>
            <p v-for="line in b.cancellation_policy?.lines || []" :key="line" class="text-[13px] text-[var(--color-text-mid)]">• {{ line }}</p>
          </div>
        </section>

        <section class="card mt-4 flex items-center gap-3">
          <span class="material-symbols-rounded icon-28 text-[var(--color-accent)]">support_agent</span>
          <p class="flex-1 text-[14px] text-[var(--color-text-mid)]">{{ $t('มีคำถามเรื่องเงินคืน? ทักทีมงานได้เลย พร้อมหมายเลขใบจอง {ref}', { ref: b.ref }) }}</p>
          <router-link to="/support" class="shrink-0 rounded-full bg-[var(--color-accent)] px-4 py-2 text-[13px] font-bold text-white press">{{ $t('แชทกับทีมงาน') }}</router-link>
        </section>
      </template>
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../lib/axios';
import { useToast } from '../lib/toast';

const route = useRoute();
const toast = useToast();
const loading = ref(true);
const b = ref(null);
const editing = ref(false);
const saving = ref(false);
const account = ref({ bank: '', number: '', name: '' });
const bankPlaceholder = $t('ธนาคาร หรือ "พร้อมเพย์"');

const refund = computed(() => b.value?.refund || null);
const cancelledBy = computed(() => ({
  customer: $t('คุณ'),
  staff: $t('ทีมงาน'),
  host: $t('ที่พัก'),
}[refund.value?.cancelled_by] || '—'));

function money(n) {
  return Number(n || 0).toLocaleString(DATE_LOCALE, { maximumFractionDigits: 2 });
}

function dateTime(iso) {
  if (!iso) return '—';
  return new Date(iso).toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok' });
}

async function load() {
  loading.value = true;
  try {
    const res = await api.get(`/stay-bookings/${route.params.ref}`);
    b.value = res.data.data;
    editing.value = refund.value?.status === 'pending' && !refund.value?.account_set;
    document.title = $t('ติดตามการคืนเงิน {ref}', { ref: b.value.ref });
  } catch {
    b.value = null;
  } finally {
    loading.value = false;
  }
}

async function saveAccount() {
  saving.value = true;
  try {
    const res = await api.put(`/stay-bookings/${b.value.ref}/refund-account`, account.value);
    b.value = res.data.data;
    editing.value = false;
    toast.success(res.data.message);
  } catch (err) {
    toast.error(err.response?.data?.message || $t('บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
}

watch(() => route.params.ref, (ref) => ref && load(), { immediate: true });
</script>

<style scoped>
.card { padding: 1.25rem; border-radius: 1.5rem; background: #fff; border: 1px solid var(--color-sand-dark); }
.hero { text-align: center; }
.hero--pending { background: #fffbeb; border-color: #fde68a; }
.hero--refunded { background: #ecfdf5; border-color: #a7f3d0; }
.hero__label { font-size: 14px; font-weight: 800; color: var(--color-text-mid); }
.hero__amount { margin-top: 0.25rem; font-size: 2.25rem; font-weight: 900; color: var(--color-text-dark); }
.hero__sub { font-size: 13px; color: var(--color-text-muted); }
.hero__eta { margin-top: 0.6rem; display: inline-flex; align-items: center; gap: 0.3rem; padding: 0.35rem 0.8rem; border-radius: 999px; background: #fff; font-size: 13px; font-weight: 800; color: #92400e; }
.steps { display: grid; gap: 0; }
.step { position: relative; display: flex; gap: 0.75rem; padding-bottom: 1rem; }
.step:not(:last-child)::before { content: ''; position: absolute; left: 0.95rem; top: 2rem; bottom: 0; width: 2px; background: var(--color-sand-dark); }
.step.is-done:not(:last-child)::before { background: #10b981; }
.step__dot { display: flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; flex-shrink: 0; border-radius: 999px; background: var(--color-sand); color: var(--color-text-muted); }
.step.is-done .step__dot { background: #10b981; color: #fff; }
.step.is-current .step__dot { background: #f59e0b; color: #fff; }
.step__label { font-weight: 800; color: var(--color-text-dark); padding-top: 0.3rem; }
.step:not(.is-done):not(.is-current) .step__label { color: var(--color-text-muted); }
.step__at { font-size: 12.5px; color: var(--color-text-muted); }
.row { display: flex; justify-content: space-between; gap: 0.75rem; padding: 0.25rem 0; color: var(--color-text-mid); }
.btn { display: block; width: 100%; padding: 0.75rem; border-radius: 999px; background: var(--color-accent); color: #fff; font-weight: 900; }
.btn:disabled { opacity: 0.45; }
.btn--ghost { background: var(--color-sand); color: var(--color-text-dark); }
.input { width: 100%; padding: 0.65rem 0.8rem; border-radius: 0.8rem; border: 1px solid var(--color-sand-dark); font-size: 15px; }
</style>
