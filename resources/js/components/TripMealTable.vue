<template>
  <!-- มื้ออาหารรายวัน — คำและตัวเลขมาจากเซิร์ฟเวอร์ (TripMealPlan) ที่นี่แค่วาด -->
  <div class="meals">
    <div class="meals-head">
      <span class="meals-icon material-symbols-rounded" aria-hidden="true">restaurant</span>
      <div class="min-w-0">
        <p class="meals-summary">{{ meals.summary }}</p>
        <p v-if="meals.self_count > 0" class="meals-hint">{{ $t('มื้อที่ "จ่ายเอง" มีแวะให้ แต่ค่าอาหารไม่รวมในราคาทริป') }}</p>
      </div>
    </div>

    <table class="meals-table" :aria-label="$t('มื้ออาหาร {summary}', { summary: meals.summary })">
      <thead>
        <tr>
          <td></td>
          <th v-for="meal in meals.days[0]?.meals" :key="meal.key" scope="col">{{ meal.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="day in meals.days" :key="day.day">
          <th scope="row">{{ day.label }}</th>
          <td v-for="meal in day.meals" :key="meal.key">
            <span class="meal-status" :class="`meal-status--${meal.status}`">
              <span class="material-symbols-rounded" aria-hidden="true">{{ ICONS[meal.status] || 'remove' }}</span>
              {{ meal.status === 'none' ? $t('ไม่มี') : meal.status_label }}
            </span>
            <span v-if="meal.note" class="meal-note">{{ meal.note }}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';

defineProps({
  meals: { type: Object, required: true },
});

const ICONS = { included: 'check_circle', self: 'payments' };
</script>

<style scoped>
.meals-head { display: flex; gap: 12px; padding: 16px 16px 8px; }
.meals-icon { flex: none; font-size: 20px; line-height: 22px; color: var(--color-accent); }
.meals-summary { font-size: 15px; font-weight: 700; line-height: 22px; color: var(--color-text-dark); }
.meals-hint { font-size: 14px; font-weight: 500; line-height: 22px; color: var(--color-text-muted); }

.meals-table { width: 100%; border-collapse: collapse; table-layout: fixed; text-align: left; }
.meals-table th, .meals-table td { padding: 9px 8px 9px 0; vertical-align: top; }
.meals-table thead :is(th, td) { padding-block: 8px 6px; font-size: 13px; font-weight: 600; line-height: 20px; color: var(--color-text-muted); }
.meals-table tbody tr { border-top: 1px solid var(--color-sand-dark); }
.meals-table tbody th { font-size: 14px; font-weight: 700; line-height: 22px; color: var(--color-text-dark); }
.meals-table :is(th, td):first-child { width: 26%; padding-left: 16px; }

.meal-status { display: flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 500; line-height: 22px; color: var(--color-text-muted); }
.meal-status .material-symbols-rounded { flex: none; font-size: 18px; }
.meal-status--included { font-weight: 700; color: var(--color-accent); }
.meal-status--self { color: var(--color-text-dark); }
.meal-status--self .material-symbols-rounded { color: var(--color-text-muted); }
.meal-note { display: block; font-size: 13px; font-weight: 500; line-height: 20px; color: var(--color-text-muted); overflow-wrap: anywhere; }

/* ช่องแคบ — ตัดไอคอน ให้ "รวมในราคา" อยู่บรรทัดเดียว (สีและคำบอกสถานะอยู่แล้ว) */
@media (max-width: 639.98px) {
  .meal-status .material-symbols-rounded { display: none; }
}
@media (min-width: 640px) {
  .meals-head { padding-inline: 22px; }
  .meals-table :is(th, td):first-child { padding-left: 22px; }
  .meal-note { padding-left: 24px; }
}
</style>
