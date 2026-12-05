<template>
  <div class="policy">
    <div class="flex items-start justify-between gap-3">
      <p class="policy__title">{{ title || $t('เงื่อนไขการยกเลิกและคืนเงิน') }}</p>
      <span v-if="policyLabel" class="policy__tag">{{ policyLabel }}</span>
    </div>

    <ol v-if="schedule?.windows?.length" class="policy__steps">
      <li v-for="w in schedule.windows" :key="w.until + w.percent" class="policy__step"
        :class="{ 'is-current': w.current, 'is-past': w.past, 'is-zero': w.percent === 0 }">
        <span class="policy__pct">{{ w.percent }}%</span>
        <span class="policy__label">{{ w.label }}</span>
        <span v-if="w.current" class="policy__now">{{ $t('ตอนนี้') }}</span>
      </li>
    </ol>
    <ul v-else-if="lines?.length" class="policy__lines">
      <li v-for="line in lines" :key="line">• {{ line }}</li>
    </ul>
    <p v-if="schedule?.check_in_note" class="policy__note">{{ schedule.check_in_note }}</p>

    <template v-if="terms?.length">
      <p class="policy__title mt-4">{{ $t('เงื่อนไขการจอง') }}</p>
      <ul class="policy__lines">
        <li v-for="t in terms" :key="t">• {{ t }}</li>
      </ul>
    </template>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';

defineProps({
  schedule: { type: Object, default: null },
  lines: { type: Array, default: () => [] },
  terms: { type: Array, default: () => [] },
  policyLabel: { type: String, default: '' },
  title: { type: String, default: '' },
});
</script>

<style scoped>
.policy { padding: 1.25rem; border-radius: 1.25rem; border: 1px solid var(--color-sand-dark); background: #fff; }
.policy__title { font-weight: 900; color: var(--color-text-dark); }
.policy__tag { flex-shrink: 0; padding: 0.2rem 0.65rem; border-radius: 999px; background: var(--color-accent-tint); color: var(--color-accent); font-size: 12px; font-weight: 800; }
.policy__steps { margin-top: 0.75rem; display: grid; gap: 0.4rem; }
.policy__step { display: flex; align-items: center; gap: 0.6rem; padding: 0.55rem 0.7rem; border-radius: 0.9rem; background: var(--color-sand); font-size: 14px; color: var(--color-text-mid); }
.policy__step.is-current { background: #ecfdf5; box-shadow: inset 0 0 0 1px #6ee7b7; color: var(--color-text-dark); font-weight: 700; }
.policy__step.is-past { opacity: 0.5; text-decoration: line-through; }
.policy__pct { flex-shrink: 0; min-width: 3.2rem; padding: 0.15rem 0.4rem; border-radius: 0.5rem; background: #fff; text-align: center; font-weight: 900; color: #047857; }
.policy__step.is-zero .policy__pct { color: #b91c1c; }
.policy__label { flex: 1; min-width: 0; }
.policy__now { flex-shrink: 0; padding: 0.1rem 0.5rem; border-radius: 999px; background: #047857; color: #fff; font-size: 11px; font-weight: 800; }
.policy__note { margin-top: 0.5rem; font-size: 12.5px; color: var(--color-text-muted); }
.policy__lines { margin-top: 0.5rem; display: grid; gap: 0.25rem; font-size: 14px; color: var(--color-text-mid); }
</style>
