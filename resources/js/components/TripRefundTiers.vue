<template>
  <!--
    ขั้นของการคืนเงิน เรียงตามเวลา จุดบนเส้นจางลงตามเงินที่ได้คืน — ทึบ = เต็มจำนวน
    วงเขียว = บางส่วน วงเทา = ไม่คืน (ไม่ใช้สีแดง เพราะเป็นเงื่อนไข ไม่ใช่ข้อผิดพลาด)
    แสดงครบทุกขั้นเสมอ ขั้นที่ไม่คืนเงินคือขั้นที่ลูกค้าต้องเห็นก่อนจ่าย
  -->
  <ol class="tiers">
    <li v-for="(tier, i) in tiers" :key="i" class="tier" :class="level(tier.percent)">
      <span class="tier-dot" aria-hidden="true"></span>
      <div class="tier-text">
        <p class="tier-refund">{{ tier.percent > 0 ? $t('คืนเงิน {percent}%', { percent: tier.percent }) : $t('ไม่คืนเงิน') }}</p>
        <p class="tier-range">{{ tier.range }}</p>
        <p v-if="tier.detail" class="tier-detail">{{ tier.detail }}</p>
      </div>
    </li>
  </ol>
</template>

<script setup>
import { $t } from '@/i18n';

defineProps({
  tiers: { type: Array, required: true },
});

const level = (percent) => (percent >= 100 ? 'tier--full' : percent > 0 ? 'tier--part' : 'tier--none');
</script>

<style scoped>
.tiers { margin: 0; padding: 18px 16px; list-style: none; }
.tier { position: relative; display: flex; gap: 16px; min-width: 0; }
.tier:not(:last-child) { padding-bottom: 18px; }
.tier-dot { position: relative; z-index: 1; flex: none; width: 12px; height: 12px; margin: 6px 0 0 4px; border: 2px solid var(--color-accent); border-radius: 999px; background: #fff; }
.tier--full .tier-dot { background: var(--color-accent); }
.tier--none .tier-dot { border-color: #A3ABA5; }
/* เส้นเชื่อมไปจุดถัดไป */
.tier:not(:last-child)::before { content: ''; position: absolute; top: 22px; bottom: -2px; left: 9px; width: 2px; background: var(--color-sand-dark); }
.tier-text { min-width: 0; }
.tier-refund { font-size: 16px; font-weight: 800; line-height: 24px; font-variant-numeric: tabular-nums; color: var(--color-accent); }
.tier--none .tier-refund { color: var(--color-text-dark); }
.tier-range { font-size: 14px; font-weight: 700; line-height: 22px; color: var(--color-text-dark); }
.tier-detail { font-size: 14px; font-weight: 500; line-height: 22px; color: var(--color-text-muted); }

@media (min-width: 768px) {
  .tiers { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); column-gap: 24px; padding: 20px 22px; }
  .tier { flex-direction: column; gap: 10px; }
  .tier:not(:last-child) { padding-bottom: 0; }
  .tier-dot { margin: 0; }
  .tier:not(:last-child)::before { top: 5px; bottom: auto; left: 18px; right: -18px; width: auto; height: 2px; }
}
</style>
