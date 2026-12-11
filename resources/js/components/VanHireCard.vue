<template>
  <!-- การ์ดแพ็กเกจเหมารถตู้ — หน้าตาชุดเดียวกับการ์ดทริป (PackageCard): ภาพ 3:2, ประเภท • พื้นที่,
       ชื่อ 2 บรรทัด, ป้ายข้อเท็จจริงสั้น ๆ, ราคาเริ่มต้นต่อวันด้านล่าง กดแล้วเข้าหน้ารายละเอียด + ฟอร์มขอเหมา
       ป้ายมีเฉพาะเรื่องที่จริงทุกแพ็กเกจ (ยืนยันก่อนจ่าย, รถ/คนขับมีใบอนุญาต) — ไม่มี "ขายดี" ที่ระบบไม่ได้คำนวณ -->
  <router-link :to="`/van-hire/${pkg.id}`" class="vh-card group" :data-package="pkg.id">
    <div class="vh-media zoom-media">
      <img v-if="image" :src="image" :alt="pkg.title" loading="lazy" class="w-full h-full object-cover"
        @error="(e) => (e.target.style.display = 'none')" />
      <span v-else class="absolute inset-0 flex items-center justify-center text-gray-300">
        <span class="material-symbols-rounded icon-48">airport_shuttle</span>
      </span>
      <span class="vh-hours">
        <span class="material-symbols-rounded icon-16">schedule</span>
        {{ $t('วันละ {hours} ชม.', { hours: pkg.hours_per_day }) }}
      </span>
      <!-- คนขับที่ทีมงานเลือกโชว์ (รูป + ชื่อต้น) -->
      <span v-if="drivers.length" class="vh-drivers" :aria-label="$t('คนขับของเรา')">
        <img v-for="(d, i) in drivers" :key="d.photo + i" :src="d.photo" :alt="d.name" loading="lazy" />
      </span>
    </div>

    <div class="flex flex-1 flex-col p-4 md:p-5">
      <p class="truncate text-[13px] font-medium text-[var(--color-text-muted)]">
        {{ $t('เหมารถตู้พร้อมคนขับ') }}<template v-if="pkg.area"> • {{ pkg.area }}</template>
      </p>
      <h3 class="vh-title mt-1 text-[17px] font-bold leading-snug text-[var(--color-text-dark)]">{{ pkg.title }}</h3>

      <div class="mt-2.5 flex flex-wrap gap-1.5">
        <span class="vh-chip">{{ $t('ยืนยันรถว่างก่อนจ่าย') }}</span>
        <span v-if="maxPassengers" class="vh-chip">{{ $t('นั่งได้ถึง {count} คน', { count: maxPassengers }) }}</span>
        <span class="vh-chip">{{ dayRange }}</span>
      </div>

      <div class="mt-auto pt-4">
        <p class="text-[var(--color-text-dark)]">
          <span v-if="showFrom" class="mr-1 text-[13px] font-medium text-[var(--color-text-muted)]">{{ $t('เริ่มที่') }}</span>
          <span class="text-[22px] font-extrabold tabular-nums">{{ vanPriceText(pkg.from_price, pkg.from_price_max, DATE_LOCALE) }}</span>
          <span class="ml-0.5 text-[13px] font-semibold text-[var(--color-text-muted)]">{{ $t('/วัน') }}</span>
        </p>
      </div>
    </div>
  </router-link>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed } from 'vue';
import { vanPriceText } from '../lib/vanHire';

const props = defineProps({
  pkg: { type: Object, required: true },
});

const image = computed(() => props.pkg.cover_image || props.pkg.vehicle_photos?.[0] || null);
const drivers = computed(() => (props.pkg.drivers || []).filter((d) => d?.photo).slice(0, 3));
const maxPassengers = computed(() => Math.max(0, ...(props.pkg.vehicle_tiers || []).map((t) => Number(t.max_passengers) || 0)));
const dayRange = computed(() => (props.pkg.min_days === props.pkg.max_days
  ? $t('เหมา {count} วัน', { count: props.pkg.min_days })
  : $t('เหมา {min}–{max} วัน', { min: props.pkg.min_days, max: props.pkg.max_days })));

// "เริ่มที่" เมื่อมีรถหลายขนาด หรือราคาเดียว — รถขนาดเดียวที่เป็นช่วงราคา ("฿2,000–2,500") ไม่ต้องมี
const showFrom = computed(() => (props.pkg.vehicle_tiers || []).length > 1 || !props.pkg.from_price_max);
</script>

<style scoped>
.vh-card {
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow: hidden;
  border-radius: 0.875rem;
  border: 1px solid var(--color-sand-dark);
  background-color: #fff;
  transition: border-color 0.25s ease, transform 0.25s ease;
}
.vh-card:hover {
  border-color: color-mix(in srgb, var(--color-accent) 40%, transparent);
  transform: translateY(-3px);
}
.vh-card:hover .vh-title {
  color: var(--color-accent);
}
.vh-media {
  position: relative;
  aspect-ratio: 3 / 2;
  background-color: var(--color-sand-dark);
  overflow: hidden;
}
.vh-title {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  transition: color 0.2s ease;
}
.vh-hours {
  position: absolute;
  left: 0.75rem;
  bottom: 0.75rem;
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.25rem 0.65rem 0.25rem 0.5rem;
  border-radius: 9999px;
  background-color: rgba(255, 255, 255, 0.95);
  color: var(--color-text-dark);
  font-size: 12.5px;
  font-weight: 700;
}
.vh-drivers {
  position: absolute;
  right: 0.75rem;
  bottom: 0.75rem;
  display: flex;
}
.vh-drivers img {
  width: 2rem;
  height: 2rem;
  border-radius: 9999px;
  object-fit: cover;
  border: 2px solid #fff;
  margin-left: -0.5rem;
  background-color: #fff;
}
.vh-chip {
  padding: 0.15rem 0.5rem;
  border-radius: 0.375rem;
  background-color: var(--color-sand);
  color: var(--color-text-mid, #4b5563);
  font-size: 12.5px;
  font-weight: 600;
}
</style>
