<template>
  <!-- รายละเอียดอุปกรณ์เช่าหนึ่งชิ้น — ตอบคำถามที่ลูกค้าเคยทักมาถาม (นอนได้กี่คน หนักเท่าไร ชุดมีอะไร)
       มือถือเป็นชีตจากล่าง จอใหญ่เป็นกล่องกลางจอ -->
  <div v-if="item" class="fixed inset-0 z-[70] bg-black/50 flex items-end sm:items-center justify-center sm:p-4" @click.self="$emit('close')">
    <div v-dialog="() => $emit('close')" :aria-label="item.name"
      class="relative w-full sm:max-w-md max-h-[88vh] overflow-y-auto bg-white rounded-t-3xl sm:rounded-3xl"
      data-testid="rental-detail">
      <button type="button" @click="$emit('close')" :aria-label="$t('ปิด')"
        class="absolute top-3 right-3 z-10 w-9 h-9 rounded-full bg-white/90 border border-gray-200 text-gray-600 flex items-center justify-center hover:bg-gray-50">
        <span class="material-symbols-rounded" style="font-size:20px;">close</span>
      </button>

      <div v-if="item.image_url" class="bg-gray-100">
        <img :src="item.image_url" :alt="item.name" class="w-full max-h-64 object-contain" loading="lazy" />
      </div>

      <div class="p-5 space-y-4">
        <div class="pr-10">
          <h3 class="text-lg font-black text-gray-900 leading-snug">{{ item.name }}</h3>
          <p v-if="priceLabel" class="text-sm font-bold text-sky-700 mt-0.5">{{ priceLabel }}</p>
        </div>

        <!-- สเปกหลัก — การ์ดใหญ่อ่านง่าย คำถามยอดฮิตอยู่บนสุด -->
        <dl v-if="highlights.length" class="grid gap-2" :class="highlights.length > 1 ? 'grid-cols-2' : 'grid-cols-1'">
          <div v-for="row in highlights" :key="row.type"
            class="rounded-2xl border border-sky-100 bg-sky-50/60 px-3 py-2.5"
            :class="row.type === 'size' && highlights.length === 3 ? 'col-span-2' : ''">
            <dt class="flex items-center gap-1 text-[11px] font-bold text-sky-700">
              <span class="material-symbols-rounded" style="font-size:15px;" aria-hidden="true">{{ row.icon }}</span>
              {{ titleOf(row) }}
            </dt>
            <dd class="text-sm font-black text-gray-900 mt-0.5 break-words">{{ valueOf(row) }}</dd>
          </div>
        </dl>

        <p v-if="description" class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ description }}</p>

        <div v-if="extraSpecs.length">
          <h4 class="text-xs font-black text-gray-500 mb-1.5">{{ $t('สเปกเพิ่มเติม') }}</h4>
          <dl class="divide-y divide-gray-100 rounded-2xl border border-gray-100">
            <div v-for="(spec, i) in extraSpecs" :key="i" class="flex items-start justify-between gap-3 px-3 py-2 text-sm">
              <dt v-if="spec.label" class="text-gray-500 shrink-0">{{ spec.label }}</dt>
              <dd class="font-bold text-gray-900 text-right break-words" :class="spec.label ? '' : 'text-left w-full'">{{ spec.value }}</dd>
            </div>
          </dl>
        </div>

        <div v-if="parts.length">
          <h4 class="text-xs font-black text-gray-500 mb-1.5">{{ $t('ในชุดมี') }}</h4>
          <ul class="space-y-1">
            <li v-for="(part, i) in parts" :key="i" class="flex items-center justify-between gap-3 text-sm">
              <span class="flex items-center gap-1.5 text-gray-800">
                <span class="material-symbols-rounded text-sky-500" style="font-size:16px;" aria-hidden="true">check</span>
                {{ part.name }}
              </span>
              <span class="font-bold text-gray-500 tabular-nums">×{{ part.quantity }}</span>
            </li>
          </ul>
        </div>

        <slot />
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { $t } from '@/i18n';
import { rentalExtraSpecs, rentalHighlights, rentalParts } from '@/lib/rentalSpecs';

const props = defineProps({
  // null = ปิดอยู่
  item: { type: Object, default: null },
  priceLabel: { type: String, default: '' },
});
defineEmits(['close']);

const highlights = computed(() => (props.item ? rentalHighlights(props.item) : []));
const extraSpecs = computed(() => (props.item ? rentalExtraSpecs(props.item) : []));
const parts = computed(() => (props.item ? rentalParts(props.item) : []));
const description = computed(() => String(props.item?.description || '').trim());

function titleOf(row) {
  if (row.type === 'sleeps') return $t('นอนได้');
  if (row.type === 'weight') return $t('น้ำหนัก');
  return $t('ขนาด');
}

function valueOf(row) {
  return row.type === 'sleeps' ? $t('{n} คน', { n: row.n }) : row.value;
}
</script>
