<template>
  <!--
    สิ่งที่ต้องทำต่อหลังจอง ใช้ร่วมกันในหน้าการจองของฉันและหน้ารายละเอียดการจอง
    - ยอดเพิ่มเติม (extra_due): ค่าทำ Border Pass ที่ทีมงานเพิ่มทีหลัง, ค่าเช่าที่สั่งเพิ่ม ฯลฯ
    - เช่าอุปกรณ์เพิ่ม: เปิดเมื่อ rental_ordering.open (null = ทริปไม่มีของให้เช่า)
    - รถรับส่งสนามบิน/โรงแรม: transfer_ordering.open หรือมีเที่ยวที่จองไว้แล้ว
  -->
  <div v-if="extraDue > 0 || canRent || canTransfer" class="space-y-2.5">
    <div v-if="extraDue > 0" class="rounded-[16px] bg-[#FFFBEB] border border-[#FDE68A] p-4" data-testid="extra-due">
      <p class="font-bold text-sm text-[#78350F] flex items-center gap-1.5">
        <span class="material-symbols-rounded text-[18px]">receipt_long</span>
        {{ $t('ยอดเพิ่มเติมที่ต้องชำระ ฿{amount}', { amount: money(extraDue) }) }}
        <template v-if="borderPassTotal > 0"> {{ $t('(รวมค่าทำ Border Pass)') }}</template>
      </p>
      <router-link :to="`/extra-payment/${booking.booking_ref}`"
        class="mt-3 w-full sm:w-auto bg-[#D97706] text-white py-2.5 px-5 rounded-[12px] font-bold text-sm hover:bg-[#B45309] inline-flex items-center justify-center gap-1.5">
        <span class="material-symbols-rounded text-[18px]">payments</span>
        {{ $t('ชำระยอดเพิ่มเติม') }}
      </router-link>
    </div>

    <router-link v-if="canRent" :to="`/booking-rentals/${booking.booking_ref}`" data-testid="rent-more"
      class="flex items-center gap-3 rounded-[16px] bg-[#F0F9FF] border border-[#BAE6FD] p-4 hover:border-[#38BDF8] transition-colors">
      <span class="material-symbols-rounded text-[22px] text-[#0369A1]">hiking</span>
      <span class="flex-1 min-w-0">
        <span class="block font-bold text-sm text-[#0C4A6E]">{{ $t('เช่าอุปกรณ์เพิ่ม') }}</span>
        <span v-if="lastDay" class="block text-[12px] text-[#0369A1]">{{ $t('สั่งเพิ่มได้ถึง {date}', { date: lastDay }) }}</span>
      </span>
      <span class="material-symbols-rounded text-[20px] text-[#0369A1]">chevron_right</span>
    </router-link>

    <!-- รถรับส่งสนามบิน/โรงแรม — เฉพาะหน้ารายละเอียด (หน้ารายการไม่มี transfer_ordering) -->
    <router-link v-if="canTransfer" :to="`/booking-transfers/${booking.booking_ref}`" data-testid="book-transfer"
      class="flex items-center gap-3 rounded-[16px] bg-[#F0FDF4] border border-[#BBF7D0] p-4 hover:border-[#4ADE80] transition-colors">
      <span class="material-symbols-rounded text-[22px] text-[#15803D]">{{ transfer.has_airport ? 'flight_land' : 'airport_shuttle' }}</span>
      <span class="flex-1 min-w-0">
        <span class="block font-bold text-sm text-[#14532D]">{{ transfer.has_airport ? $t('รถรับส่งสนามบิน/โรงแรม') : $t('รถรับส่งโรงแรม') }}</span>
        <span class="block text-[12px] text-[#15803D]">
          <template v-if="transfer.active_count">{{ $t('จองไว้ {count} เที่ยว', { count: transfer.active_count }) }}</template>
          <template v-else-if="transfer.from_price">{{ $t('เริ่ม ฿{amount} ต่อคัน', { amount: money(transfer.from_price) }) }}</template>
        </span>
      </span>
      <span class="material-symbols-rounded text-[20px] text-[#15803D]">chevron_right</span>
    </router-link>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed } from 'vue';

const props = defineProps({
  booking: { type: Object, required: true },
});

const extraDue = computed(() => Number(props.booking.extra_due?.amount || 0));
const borderPassTotal = computed(() => Number(props.booking.border_pass_total || 0));
const transfer = computed(() => props.booking.transfer_ordering || {});
const canTransfer = computed(() => props.booking.status === 'confirmed'
  && (!!transfer.value.open || Number(transfer.value.active_count || 0) > 0));
const canRent = computed(() => props.booking.status === 'confirmed' && !!props.booking.rental_ordering?.open);
const lastDay = computed(() => {
  const d = props.booking.rental_ordering?.last_day;
  if (!d) return '';
  // วันที่ล้วน (Y-m-d) — ตีความเป็นเที่ยงวันกันเลื่อนข้ามวันตามโซนเวลาเครื่อง
  return new Date(`${d}T12:00:00`).toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'long', year: 'numeric' });
});

function money(n) {
  return Number(n || 0).toLocaleString();
}
</script>
