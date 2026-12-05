<template>
  <button
    type="button"
    class="save-btn press"
    :class="[`save-btn--${variant}`, { 'save-btn--on': saved }]"
    :aria-pressed="saved"
    :aria-label="saved ? $t('นำออกจากที่บันทึกไว้') : $t('บันทึกที่พักนี้')"
    :title="saved ? $t('นำออกจากที่บันทึกไว้') : $t('บันทึกที่พักนี้')"
    @click.prevent.stop="store.toggle(stay)"
  >
    <span class="material-symbols-rounded" :class="{ filled: saved }">favorite</span>
    <span v-if="label" class="save-btn__label">{{ saved ? $t('บันทึกแล้ว') : $t('บันทึก') }}</span>
  </button>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed } from 'vue';
import { useSavedStaysStore } from '../../stores/savedStays';

const props = defineProps({
  stay: { type: Object, required: true },
  // overlay = วงกลมขาวบนรูป · plain = ปุ่มในเนื้อหา
  variant: { type: String, default: 'overlay' },
  label: { type: Boolean, default: false },
});

const store = useSavedStaysStore();
const saved = computed(() => store.isSaved(props.stay.slug));
</script>

<style scoped>
.save-btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.35rem; font-weight: 800; transition: transform .15s ease, color .15s ease; }
.save-btn .material-symbols-rounded { font-size: 22px; }
.save-btn .filled { font-variation-settings: 'FILL' 1; }
.save-btn--overlay { width: 2.5rem; height: 2.5rem; border-radius: 999px; background: rgba(255,255,255,.95); color: var(--color-text-dark); }
.save-btn--overlay.save-btn--on { color: #e11d48; }
.save-btn--plain { padding: 0.55rem 1rem; border-radius: 999px; border: 1px solid var(--color-sand-dark); background: #fff; color: var(--color-text-dark); font-size: 14px; }
.save-btn--plain.save-btn--on { color: #e11d48; border-color: #fecdd3; background: #fff1f2; }
.save-btn:active { transform: scale(.92); }
</style>
