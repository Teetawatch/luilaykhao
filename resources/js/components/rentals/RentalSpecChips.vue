<template>
  <!-- ป้ายสเปกหลักของอุปกรณ์เช่า (นอนได้กี่คน / น้ำหนัก / ขนาด) — ไม่มีสเปก = ไม่วาดอะไร -->
  <ul v-if="rows.length" class="flex flex-wrap gap-1" :aria-label="$t('สเปกอุปกรณ์')">
    <li v-for="row in rows" :key="row.type"
      class="inline-flex items-center gap-1 max-w-full rounded-md bg-sky-50 border border-sky-100 px-1.5 py-0.5 text-[11px] font-bold text-sky-800 leading-tight">
      <span class="material-symbols-rounded shrink-0" style="font-size:13px;" aria-hidden="true">{{ row.icon }}</span>
      <span class="truncate">{{ label(row) }}</span>
    </li>
  </ul>
</template>

<script setup>
import { computed } from 'vue';
import { $t } from '@/i18n';
import { rentalHighlights } from '@/lib/rentalSpecs';

const props = defineProps({
  item: { type: Object, required: true },
  // การ์ดเล็ก (หน้าจอง 2 คอลัมน์) โชว์แค่ขนาดสั้น ๆ ไม่พอ — ตัดขนาดออก ดูเต็มในหน้ารายละเอียด
  limit: { type: Number, default: 3 },
});

const rows = computed(() => rentalHighlights(props.item).slice(0, props.limit));

function label(row) {
  if (row.type === 'sleeps') return $t('นอนได้ {n} คน', { n: row.n });
  return row.value;
}
</script>
