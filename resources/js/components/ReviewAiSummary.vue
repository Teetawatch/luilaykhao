<template>
  <!-- แถวเดียวในการ์ดจอง: "ลูกค้าชม ไกด์ดูแลดี · วิวสวย" กดแล้วเลื่อนไปที่รีวิว -->
  <a
    v-if="compact"
    href="#reviews"
    class="ai-sum-compact"
    @click.prevent="$emit('open')"
  >
    <span class="material-symbols-rounded ai-sum-compact__icon" aria-hidden="true">thumb_up</span>
    <span class="min-w-0 truncate">
      <span class="font-extrabold text-[var(--color-text-dark)]">{{ $t('ลูกค้าชม') }}</span>
      {{ compactPraise }}
    </span>
    <span class="material-symbols-rounded text-[16px] shrink-0" aria-hidden="true">chevron_right</span>
  </a>

  <section v-else class="ai-sum" :aria-label="$t('สรุปรีวิวด้วย AI')">
    <div class="flex items-start gap-3.5 mb-4">
      <span class="ai-sum__icon" aria-hidden="true"><span class="material-symbols-rounded">auto_awesome</span></span>
      <div class="min-w-0">
        <p class="font-extrabold text-[var(--color-text-dark)] text-lg leading-tight mb-0.5">{{ $t('สรุปรีวิวด้วย AI') }}</p>
        <p class="text-sm font-medium text-[var(--color-text-muted)]">
          {{ $t('สรุปจาก {n} รีวิวจริงของผู้ร่วมทริป', { n: summary.review_count }) }}
        </p>
      </div>
    </div>

    <p v-if="summary.headline" class="text-[15px] sm:text-base font-semibold text-[var(--color-text-dark)] leading-relaxed mb-4">
      {{ summary.headline }}
    </p>

    <div class="space-y-3">
      <div v-if="summary.praise?.length" class="ai-sum__row">
        <span class="ai-sum__label ai-sum__label--good">
          <span class="material-symbols-rounded text-[17px]" aria-hidden="true">thumb_up</span>
          {{ $t('ลูกค้าชม') }}
        </span>
        <ul class="ai-sum__chips">
          <li v-for="item in summary.praise" :key="`p-${item.label}`" class="ai-sum__chip ai-sum__chip--good">
            {{ item.label }}
          </li>
        </ul>
      </div>
      <div v-if="summary.critique?.length" class="ai-sum__row">
        <span class="ai-sum__label ai-sum__label--warn">
          <span class="material-symbols-rounded text-[17px]" aria-hidden="true">info</span>
          {{ $t('ลูกค้าติ') }}
        </span>
        <ul class="ai-sum__chips">
          <li v-for="item in summary.critique" :key="`c-${item.label}`" class="ai-sum__chip ai-sum__chip--warn">
            {{ item.label }}
          </li>
        </ul>
      </div>
    </div>

    <p class="mt-4 text-[12px] sm:text-xs font-medium text-[var(--color-text-muted)] leading-relaxed">
      {{ $t('AI สรุปเฉพาะเรื่องที่ลูกค้าพูดถึงตั้งแต่ 2 รีวิวขึ้นไป อาจคลาดเคลื่อนได้ อ่านรีวิวเต็มด้านล่าง') }}
    </p>
  </section>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  /** `summary` จาก GET /reviews/stats?trip_id= */
  summary: { type: Object, required: true },
  compact: { type: Boolean, default: false },
});

defineEmits(['open']);

const compactPraise = computed(() =>
  (props.summary.praise || []).slice(0, 3).map((item) => item.label).join(' · '),
);
</script>

<style scoped>
.ai-sum {
  background: #fff;
  border: 1px solid rgb(243 244 246);
  border-radius: 2rem;
  padding: 1.5rem;
}
@media (min-width: 768px) {
  .ai-sum { padding: 2rem; }
}
.ai-sum__icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 1rem;
  background-color: var(--color-accent-tint);
  color: var(--color-accent);
  flex-shrink: 0;
}
.ai-sum__icon .material-symbols-rounded { font-size: 24px; }
.ai-sum__row {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 0.5rem 0.75rem;
}
.ai-sum__label {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  min-width: 6.5rem;
  padding-top: 0.35rem;
  font-size: 0.875rem;
  font-weight: 800;
}
.ai-sum__label--good { color: var(--color-accent); }
.ai-sum__label--warn { color: #92400E; }
.ai-sum__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  flex: 1 1 14rem;
  min-width: 0;
}
.ai-sum__chip {
  padding: 0.35rem 0.85rem;
  border-radius: 0.75rem;
  font-size: 0.875rem;
  font-weight: 700;
  line-height: 1.35;
}
.ai-sum__chip--good {
  background: var(--color-accent-tint);
  color: var(--color-accent-mid);
}
.ai-sum__chip--warn {
  background: #FEF3C7;
  color: #78350F;
}

.ai-sum-compact {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  margin-bottom: 1rem;
  padding: 0.55rem 0.8rem;
  border-radius: 1rem;
  background: var(--color-accent-tint);
  color: var(--color-text-muted);
  font-size: 13px;
  font-weight: 700;
  transition: background-color 0.2s;
}
.ai-sum-compact:hover { background: color-mix(in srgb, var(--color-accent) 16%, transparent); }
.ai-sum-compact__icon {
  font-size: 17px;
  color: var(--color-accent);
  flex-shrink: 0;
}
</style>
