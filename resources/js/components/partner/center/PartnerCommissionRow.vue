<template>
  <div class="flex items-center gap-3 border-b border-[#EEF2F0] py-3 last:border-0">
    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" :class="iconBg">
      <span class="material-symbols-rounded text-[20px]">{{ icon }}</span>
    </span>
    <div class="min-w-0 flex-1">
      <p class="truncate text-[14px] font-bold text-[var(--color-primary)]">{{ title }}</p>
      <p class="truncate text-[12px] text-[#6B7C73]">
        <template v-if="row.type === 'campaign_bonus'">โบนัสแคมเปญ · {{ row.booking_ref }}</template>
        <template v-else-if="row.type === 'bonus'">
          โบนัสโพสต์ที่ทีมงานคัดเลือก<template v-if="row.trip_post_id"> · <router-link :to="`/feed/${row.trip_post_id}`" class="font-bold text-[var(--color-accent)]">ดูโพสต์</router-link></template>
        </template>
        <template v-else-if="['click', 'favorite', 'booking_start'].includes(row.type)">{{ activityLabel }} {{ row.seats }} ครั้ง · {{ thaiDate(row.departure_date) }}</template>
        <template v-else>เดินทาง {{ thaiDate(row.departure_date) }} · {{ row.seats }} ที่นั่ง · {{ row.booking_ref }}<template v-if="row.trip_post_id"> · จองจากโพสต์</template></template>
      </p>
      <p v-if="row.void_reason" class="truncate text-[12px] text-[#8A9A92]">{{ row.void_reason }}</p>
    </div>
    <div class="shrink-0 text-right">
      <p class="text-[15px] font-black" :class="row.amount < 0 ? 'text-red-600' : 'text-[var(--color-primary)]'">{{ baht(row.amount) }}</p>
      <span class="inline-block rounded-full px-2 py-0.5 text-[11px] font-bold" :class="status.cls">{{ status.label }}</span>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { baht, commissionStatus, thaiDate } from '../../../lib/partnerFormat';

const props = defineProps({ row: { type: Object, required: true } });

const status = computed(() => commissionStatus(props.row));

const activityLabel = computed(() => ({ click: 'คลิกคุณภาพ', favorite: 'กดหัวใจ', booking_start: 'เริ่มจอง' }[props.row.type] || ''));

const title = computed(() => {
  if (['click', 'favorite', 'booking_start'].includes(props.row.type)) return `ค่า${activityLabel.value}`;
  return props.row.trip_title || 'ทริป';
});

const icon = computed(() => ({
  clawback: 'undo',
  bonus: 'star',
  campaign_bonus: 'campaign',
  click: 'ads_click',
  favorite: 'favorite',
  booking_start: 'shopping_cart',
}[props.row.type] || 'confirmation_number'));

const iconBg = computed(() => (props.row.amount < 0 ? 'bg-red-50 text-red-600' : 'bg-[var(--color-accent-tint)] text-[var(--color-accent)]'));
</script>
