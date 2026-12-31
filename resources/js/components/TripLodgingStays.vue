<template>
  <!--
    ที่พักรายคืน — คำทั้งหมดมาจากเซิร์ฟเวอร์ (App\Support\TripLodgingPlan) ที่นี่แค่วาด
    ใช้ร่วมกัน: หน้าทริป หน้าใบจอง และแผงข้อมูลในห้องแชท (compact)
  -->
  <div class="stays" :class="{ 'stays--compact': compact }">
    <ol class="stays-list">
      <li v-for="stay in lodging.stays" :key="stay.from" class="stay">
        <div class="stay-media" :class="{ 'stay-media--icon': !hasPhoto(stay) }">
          <img v-if="hasPhoto(stay)" :src="stay.image" :alt="stay.title" loading="lazy" @error="broken.add(stay.image)" />
          <span v-else class="material-symbols-rounded" aria-hidden="true">{{ kindIcon(stay.kind) }}</span>
        </div>
        <div class="stay-body">
          <p class="stay-night">
            {{ stay.label }}<span v-if="stay.date_label" class="stay-date"> · {{ stay.date_label }}</span>
          </p>
          <p class="stay-title">{{ stay.title }}</p>
          <p v-if="stay.detail" class="stay-detail">{{ stay.detail }}</p>
          <p v-if="stay.pending_label" class="stay-pending">
            <span class="material-symbols-rounded" aria-hidden="true">schedule</span>{{ stay.pending_label }}
          </p>
          <p v-if="stay.note" class="stay-note">{{ stay.note }}</p>
          <a v-if="stay.map_url" :href="stay.map_url" target="_blank" rel="noopener noreferrer" class="stay-map">
            <span class="material-symbols-rounded" aria-hidden="true">location_on</span>{{ $t('เปิดแผนที่') }}
          </a>
        </div>
      </li>
    </ol>
    <p v-if="lodging.note" class="stays-note">
      <span class="material-symbols-rounded" aria-hidden="true">info</span>
      <span>{{ lodging.note }}</span>
    </p>
  </div>
</template>

<script setup>
import { reactive } from 'vue';

defineProps({
  lodging: { type: Object, required: true },
  compact: { type: Boolean, default: false },
});

// รูปที่โหลดไม่ขึ้นเปลี่ยนเป็นไอคอน ไม่ทิ้งช่องรูปแตกไว้
const broken = reactive(new Set());
const hasPhoto = (stay) => !!stay.image && !broken.has(stay.image);

const KIND_ICONS = {
  hotel: 'hotel',
  resort: 'holiday_village',
  homestay: 'cottage',
  guesthouse: 'bed',
  cabin: 'cabin',
  hut: 'gite',
  camp: 'camping',
  boat: 'directions_boat',
  vehicle: 'airport_shuttle',
};
const kindIcon = (kind) => KIND_ICONS[kind] || 'bed';
</script>

<style scoped>
.stays-list { list-style: none; margin: 0; padding: 0; }
.stay { display: flex; gap: 24px; padding: 24px 28px; }
.stay + .stay { border-top: 1px solid #f3f4f6; }
.stay-media { flex: none; width: 240px; aspect-ratio: 4 / 3; border-radius: 16px; overflow: hidden; background: var(--color-sand); }
.stay-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
.stay-media--icon { display: flex; align-items: center; justify-content: center; width: 64px; height: 64px; aspect-ratio: auto; background: var(--color-accent-tint); color: var(--color-accent); }
.stay-media--icon .material-symbols-rounded { font-size: 30px; }
.stay-body { min-width: 0; flex: 1; align-self: center; }
.stay-night { font-size: 14px; font-weight: 800; color: var(--color-accent); }
.stay-date { font-weight: 600; color: var(--color-text-muted); }
.stay-title { margin-top: 2px; font-size: 1.25rem; font-weight: 900; line-height: 1.4; color: var(--color-text-dark); overflow-wrap: anywhere; }
.stay-detail { margin-top: 4px; font-size: 15px; font-weight: 600; line-height: 1.6; color: var(--color-text-mid); overflow-wrap: anywhere; }
.stay-pending { display: flex; align-items: flex-start; gap: 6px; margin-top: 6px; font-size: 14px; font-weight: 600; line-height: 1.5; color: #92400e; }
.stay-pending .material-symbols-rounded { font-size: 18px; line-height: 21px; }
.stay-note { margin-top: 6px; font-size: 14px; line-height: 1.6; color: var(--color-text-muted); overflow-wrap: anywhere; }
.stay-map { display: inline-flex; align-items: center; gap: 4px; margin-top: 10px; font-size: 14px; font-weight: 800; color: var(--color-accent); }
.stay-map:hover { text-decoration: underline; }
.stay-map .material-symbols-rounded { font-size: 18px; }
.stays-note { display: flex; align-items: flex-start; gap: 10px; padding: 16px 28px; border-top: 1px solid #f3f4f6; font-size: 14px; font-weight: 500; line-height: 1.6; color: var(--color-text-mid); }
.stays-note .material-symbols-rounded { font-size: 18px; line-height: 22px; color: var(--color-text-muted); }

.stays--compact .stay { gap: 14px; padding: 14px 0; }
.stays--compact .stay:first-child { padding-top: 0; }
.stays--compact .stay-media { width: 96px; border-radius: 12px; }
.stays--compact .stay-media--icon { width: 48px; height: 48px; }
.stays--compact .stay-media--icon .material-symbols-rounded { font-size: 24px; }
.stays--compact .stay-body { align-self: flex-start; }
.stays--compact .stay-night { font-size: 13px; }
.stays--compact .stay-title { font-size: 1rem; }
.stays--compact .stay-detail, .stays--compact .stay-pending, .stays--compact .stay-note, .stays--compact .stay-map { font-size: 13px; margin-top: 4px; }
.stays--compact .stays-note { padding: 14px 0 0; }

@media (max-width: 640px) {
  .stay { padding: 18px 16px; gap: 14px; }
  .stay-media { width: 112px; border-radius: 12px; }
  .stay-media--icon { width: 48px; height: 48px; }
  .stay-media--icon .material-symbols-rounded { font-size: 24px; }
  .stay-body { align-self: flex-start; }
  .stay-title { font-size: 1.1rem; }
  .stays-note { padding: 14px 16px; }
}
</style>
