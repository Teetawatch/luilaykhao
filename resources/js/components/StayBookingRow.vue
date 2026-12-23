<template>
  <!-- ใบจองที่พักในรายการ "การจองของฉัน" (รวมกับทริปแล้ว — เดิมอยู่หน้า /my-stays แยก) -->
  <router-link :to="`/stays/bookings/${booking.ref}`" class="stay-row press" :class="{ 'stay-row--ended': ended }">
    <img v-if="booking.stay?.cover_image" :src="booking.stay.cover_image" :alt="booking.stay.name" class="stay-row__img" loading="lazy" />
    <div v-else class="stay-row__img stay-row__img--empty">
      <span class="material-symbols-rounded icon-32">cottage</span>
    </div>
    <div class="min-w-0 flex-1">
      <div class="flex flex-wrap items-center gap-1.5">
        <span class="kind-tag">
          <span class="material-symbols-rounded icon-14">cottage</span>{{ $t('ที่พัก') }}
        </span>
        <span class="status" :class="'status--' + tone">{{ booking.status_label }}</span>
      </div>
      <p class="mt-1.5 truncate text-base sm:text-lg font-bold text-[#1a1c1c]">{{ booking.stay?.name }}</p>
      <p class="text-[13px] font-semibold text-[var(--color-text-muted)]">{{ $t('{range} · {guests} คน', { range, guests: booking.guests }) }}</p>
      <p v-if="booking.can_pay" class="text-[13px] font-bold text-amber-700">{{ $t('รอชำระ ฿{Number}', { Number: Number(booking.total_amount).toLocaleString(DATE_LOCALE) }) }}</p>
      <p v-else-if="booking.can_review" class="text-[13px] font-bold text-[var(--color-accent)]">{{ $t('รีวิวที่พักนี้') }}</p>
      <p v-else-if="booking.refund_status" class="text-[13px] font-bold text-[#0F3D3E]">
        {{ booking.refund_status === 'refunded' ? $t('โอนเงินคืนแล้ว') : $t('รับเรื่องคืนเงินแล้ว') }}
        <template v-if="Number(booking.refund_amount) > 0">{{ $t('· ฿{Number}', { Number: Number(booking.refund_amount).toLocaleString(DATE_LOCALE) }) }}</template>
      </p>
      <p class="mt-0.5 font-mono text-[12px] text-[#889696]">{{ booking.ref }}</p>
    </div>
    <span class="material-symbols-rounded text-[#889696]">chevron_right</span>
  </router-link>
</template>

<script setup>
import { computed } from 'vue';
import { DATE_LOCALE } from '@/i18n';

const props = defineProps({ booking: { type: Object, required: true } });

const ACTIVE = ['requested', 'awaiting_payment', 'payment_review', 'confirmed'];

const ended = computed(() => !ACTIVE.includes(props.booking.status));

const tone = computed(() => {
  const s = props.booking.status;
  if (['confirmed', 'completed'].includes(s)) return 'good';
  if (['declined', 'expired', 'cancelled'].includes(s)) return 'bad';
  return 'wait';
});

// check_in/check_out เป็น Y-m-d เปล่า ๆ — อ่านเป็นเที่ยงวันกันวันเลื่อนข้ามโซนเวลา
function short(ymd) {
  if (!ymd) return '';
  return new Date(`${ymd}T12:00:00`).toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short', year: '2-digit' });
}

const range = computed(() => `${short(props.booking.check_in)} – ${short(props.booking.check_out)}`);
</script>

<style scoped>
.stay-row { display: flex; align-items: center; gap: 1rem; padding: 1rem; border-radius: 24px; background: #fff; border: 1px solid #E8EEEF; transition: border-color .3s, transform .3s; }
.stay-row:hover { border-color: color-mix(in srgb, var(--color-accent) 25%, transparent); transform: translateY(-2px); }
.stay-row--ended .stay-row__img { filter: grayscale(1); opacity: .75; }
.stay-row__img { width: 96px; height: 96px; border-radius: 16px; object-fit: cover; flex-shrink: 0; }
.stay-row__img--empty { display: flex; align-items: center; justify-content: center; background: #F4F7F6; color: #8FA5A5; }
.kind-tag { display: inline-flex; align-items: center; gap: 0.2rem; padding: 0.15rem 0.55rem; border-radius: 999px; font-size: 12px; font-weight: 800; background: #F4F7F6; color: #505E5E; }
.status { display: inline-flex; padding: 0.15rem 0.6rem; border-radius: 999px; font-size: 12px; font-weight: 800; }
.status--good { background: #dcfce7; color: #166534; }
.status--wait { background: #fef3c7; color: #92400e; }
.status--bad { background: #fee2e2; color: #991b1b; }
</style>
