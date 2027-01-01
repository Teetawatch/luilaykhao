<template>
  <!-- ตัวเลือกของทริปสำหรับผู้เดินทางหนึ่งคน — เลือกได้กลุ่มละหนึ่งข้อหรือไม่เลือกก็ได้ กดข้อเดิมซ้ำ = ยกเลิก ราคาคือส่วนที่บวกเพิ่มต่อคน -->
  <div class="top-list">
    <fieldset v-for="group in groups" :key="group.id" class="top-group">
      <legend class="top-title">{{ group.name }} <span class="top-optional">{{ $t('(ไม่บังคับ)') }}</span></legend>
      <p v-if="group.description" class="top-desc">{{ group.description }}</p>

      <div class="top-choices">
        <button v-for="choice in group.choices" :key="choice.id" type="button"
          class="top-choice" :class="{ 'is-active': isPicked(choice) }"
          :aria-pressed="isPicked(choice)" :disabled="isFull(choice) && !isPicked(choice)"
          @click="$emit('update:modelValue', toggleChoice(group, modelValue, choice.id))">
          <span class="material-symbols-rounded top-mark">{{ isPicked(choice) ? 'check_circle' : 'radio_button_unchecked' }}</span>
          <span class="top-text">
            <span class="top-name">{{ choice.name }}</span>
            <span v-if="choice.note" class="top-note">{{ choice.note }}</span>
            <span v-if="isFull(choice) && !isPicked(choice)" class="top-left is-full">{{ $t('เต็มแล้ว') }}</span>
            <span v-else-if="left(choice) !== null" class="top-left">{{ $t('เหลือ {n} สิทธิ์', { n: left(choice) }) }}</span>
          </span>
          <span class="top-price">{{ priceLabel(choice) }}</span>
        </button>
      </div>
    </fieldset>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { leftFor, toggleChoice } from '@/lib/tripOptions';

const props = defineProps({
  groups: { type: Array, default: () => [] },
  modelValue: { type: Array, default: () => [] },
  // ที่ทุกคนในใบนี้เลือกไว้ + ลำดับของคนนี้ — เพื่อนในใบเดียวกันใช้โควตาก้อนเดียวกัน
  allIds: { type: Array, default: () => [] },
  index: { type: Number, default: 0 },
});
defineEmits(['update:modelValue']);

const isPicked = (choice) => (props.modelValue || []).includes(choice.id);
const left = (choice) => leftFor(choice, props.allIds, props.index);
const isFull = (choice) => choice.is_sold_out || left(choice) === 0;

const priceLabel = (choice) => (Number(choice.price) > 0
  ? $t('+฿{toLocaleString}', { toLocaleString: Number(choice.price).toLocaleString() })
  : $t('ไม่บวกเพิ่ม'));
</script>

<style scoped>
.top-list { display: flex; flex-direction: column; gap: 1.25rem; }
.top-group { border: 0; margin: 0; padding: 0; min-width: 0; }
.top-title { font-size: 0.8125rem; font-weight: 700; color: #374151; padding: 0; margin-bottom: 0.375rem; }
.top-optional { font-weight: 500; color: #6b7280; }
.top-desc { font-size: 0.75rem; color: #6b7280; line-height: 1.5; margin-bottom: 0.5rem; }
.top-choices { display: grid; gap: 0.5rem; }
.top-choice {
  display: flex; align-items: center; gap: 0.625rem; width: 100%; min-height: 3rem;
  padding: 0.625rem 0.875rem; text-align: left;
  background: #fff; border: 1px solid #e2e5e9; border-radius: 0.75rem;
  transition: border-color .15s, background-color .15s;
}
.top-choice:hover:not(:disabled) { border-color: color-mix(in srgb, var(--color-accent) 45%, transparent); }
.top-choice.is-active { border-color: var(--color-accent); background: var(--color-accent-tint); }
.top-choice:disabled { cursor: not-allowed; background: #f8f9fa; }
.top-choice:disabled .top-name, .top-choice:disabled .top-price { color: #6b7280; }
.top-mark { font-size: 20px; color: #9ca3af; flex-shrink: 0; }
.is-active .top-mark { color: var(--color-accent); }
.top-text { display: flex; flex-direction: column; flex: 1; min-width: 0; }
.top-name { font-size: 0.875rem; font-weight: 700; color: #111827; line-height: 1.4; }
.top-note, .top-left { font-size: 0.75rem; color: #6b7280; line-height: 1.5; }
.top-left { font-weight: 600; }
.top-left.is-full { color: #b91c1c; }
.top-price { flex-shrink: 0; font-size: 0.8125rem; font-weight: 700; color: #374151; font-variant-numeric: tabular-nums; }
.is-active .top-price { color: var(--color-accent-mid); }
</style>
