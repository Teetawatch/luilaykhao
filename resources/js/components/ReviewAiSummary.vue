<template>
  <!-- ในการ์ดจอง: "ลูกค้าชม …" ย่อหน้าคำชมตัดเหลือ 2 บรรทัด กดแล้วเลื่อนไปที่รีวิว -->
  <a
    v-if="compact"
    href="#reviews"
    class="ai-sum-compact"
    @click.prevent="$emit('open')"
  >
    <span class="material-symbols-rounded ai-sum-compact__icon" aria-hidden="true">thumb_up</span>
    <span class="min-w-0 line-clamp-2">
      <span class="font-extrabold text-[var(--color-text-dark)]">{{ $t('ลูกค้าชม') }}</span>
      {{ summary.text }}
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

    <p class="ai-sum__label">
      <span class="material-symbols-rounded text-[17px]" aria-hidden="true">thumb_up</span>
      {{ $t('ลูกค้าชม') }}
    </p>
    <p class="text-[15px] sm:text-base font-medium text-[var(--color-text-dark)] leading-relaxed">
      {{ summary.text }}
    </p>

    <p class="mt-4 text-[12px] sm:text-xs font-medium text-[var(--color-text-muted)] leading-relaxed">
      {{ $t('AI สรุปเฉพาะเรื่องที่ลูกค้าพูดถึงตั้งแต่ 2 รีวิวขึ้นไป อาจคลาดเคลื่อนได้ อ่านรีวิวเต็มด้านล่าง') }}
    </p>
  </section>
</template>

<script setup>
defineProps({
  /** `summary` จาก GET /reviews/stats?trip_id= — `text` = ย่อหน้าคำชม (ไม่มีคำติ) */
  summary: { type: Object, required: true },
  compact: { type: Boolean, default: false },
});

defineEmits(['open']);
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
.ai-sum__label {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  margin-bottom: 0.4rem;
  font-size: 0.875rem;
  font-weight: 800;
  color: var(--color-accent);
}

.ai-sum-compact {
  display: flex;
  align-items: flex-start;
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
  margin-top: 1px;
  font-size: 17px;
  color: var(--color-accent);
  flex-shrink: 0;
}
</style>
