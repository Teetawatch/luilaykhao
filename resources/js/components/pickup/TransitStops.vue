<template>
  <!-- รถไฟฟ้าใกล้จุดรับ: [โลโก้ BTS | E4] อโศก [ทางออก 3] เดิน 2 นาที — สี/ชื่อสายมาจากหลังบ้าน (App\Support\TransitLines) -->
  <ul v-if="rows.length" class="transit-stops" :class="{ 'is-dense': dense }">
    <li v-for="(st, i) in rows" :key="i" class="transit-stop" :aria-label="ariaLabel(st)">
      <!-- BTS/MRT: โลโก้จริงบนพื้นขาว ขอบ + รหัสสถานีเป็นสีประจำสาย; ARL/SRT ยังเป็นป้ายตัวอักษร -->
      <span v-if="logoOf(st)" class="transit-logo-badge" :style="{ borderColor: st.color }">
        <img :src="logoOf(st)" :alt="st.system" class="transit-logo" :class="`is-${st.system.toLowerCase()}`" width="20" height="20">
        <b v-if="st.code" class="transit-logo-code" :style="{ background: st.color, color: st.text_color }">{{ st.code }}</b>
      </span>
      <span v-else class="transit-rail" :style="{ background: st.color, color: st.text_color }">
        <span class="material-symbols-rounded transit-rail-icon" aria-hidden="true">train</span>
        <span class="transit-rail-system">{{ st.system }}</span>
        <b v-if="st.code" class="transit-rail-code">{{ st.code }}</b>
      </span>
      <span class="transit-station">{{ st.station }}</span>
      <span v-if="st.exit" class="transit-exit">
        <span class="material-symbols-rounded" aria-hidden="true">north_east</span>{{ $t('ทางออก {exit}', { exit: st.exit }) }}
      </span>
      <span v-if="!dense && st.line_name" class="transit-line">{{ st.line_name }}</span>
      <span v-if="st.walk_minutes" class="transit-walk">
        <span class="material-symbols-rounded" aria-hidden="true">directions_walk</span>{{ $t('เดิน {minutes} นาที', { minutes: st.walk_minutes }) }}
      </span>
    </li>
  </ul>
</template>

<script setup>
import { computed } from 'vue';
import { $t } from '@/i18n';

const props = defineProps({
  stops: { type: Array, default: () => [] },
  // ในการ์ดรายการจุดรับ — ไม่มีชื่อสาย ตัวเล็กลง
  dense: { type: Boolean, default: false },
});

const rows = computed(() => (Array.isArray(props.stops) ? props.stops : [])
  .filter((st) => st && String(st.station || '').trim()));

// โลโก้จริงของระบบ (public/images/transit) — ระบบอื่นไม่มีโลโก้ ใช้ป้ายตัวอักษรแทน
const LOGOS = { BTS: '/images/transit/bts.svg', MRT: '/images/transit/mrt.svg' };
const logoOf = (st) => LOGOS[st.system] || null;

const ariaLabel = (st) => [
  `${st.system} ${st.line_name || ''} ${st.station}`.trim(),
  st.exit ? $t('ทางออก {exit}', { exit: st.exit }) : null,
  st.walk_minutes ? $t('เดิน {minutes} นาที', { minutes: st.walk_minutes }) : null,
].filter(Boolean).join(', ');
</script>

<style scoped>
.transit-stops { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.transit-stops.is-dense { gap: 5px; }
.transit-stop { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 14px; line-height: 1.3; }
.is-dense .transit-stop { font-size: 12.5px; gap: 5px; }
.transit-rail { display: inline-flex; align-items: center; gap: 3px; height: 22px; padding: 0 3px 0 5px; border-radius: 6px; font-weight: 900; font-size: 12px; letter-spacing: 0.3px; }
.is-dense .transit-rail { height: 19px; font-size: 11px; border-radius: 5px; }
.transit-rail-icon { font-size: 14px !important; }
.is-dense .transit-rail-icon { font-size: 12px !important; }
.transit-rail-system { padding-right: 2px; }
.transit-logo-badge { display: inline-flex; align-items: center; gap: 4px; height: 22px; padding: 0 2px 0 4px; border: 1.5px solid; border-radius: 6px; background: #fff; box-sizing: border-box; }
.is-dense .transit-logo-badge { height: 19px; gap: 3px; border-radius: 5px; padding-left: 3px; }
.transit-logo-badge:not(:has(.transit-logo-code)) { padding-right: 4px; }
.transit-logo { display: block; width: auto; object-fit: contain; }
.transit-logo.is-bts { height: 16px; }
.transit-logo.is-mrt { height: 14px; }
.is-dense .transit-logo.is-bts { height: 14px; }
.is-dense .transit-logo.is-mrt { height: 12px; }
.transit-logo-code { display: inline-flex; align-items: center; height: calc(100% - 4px); padding: 0 4px; border-radius: 4px; font-size: 12px; font-weight: 800; letter-spacing: 0.2px; }
.is-dense .transit-logo-code { font-size: 11px; border-radius: 3px; }
.transit-rail-code { display: inline-flex; align-items: center; height: calc(100% - 5px); padding: 0 4px; border-radius: 4px; background: #fff; color: #1f2329; font-size: 0.92em; font-weight: 800; }
.transit-station { font-weight: 800; color: #1f2937; }
.transit-exit { display: inline-flex; align-items: center; gap: 2px; height: 22px; padding: 0 7px 0 5px; border-radius: 6px; background: #ffd100; color: #1f2329; font-weight: 800; font-size: 12px; }
.is-dense .transit-exit { height: 19px; font-size: 11px; border-radius: 5px; }
.transit-exit .material-symbols-rounded { font-size: 13px !important; }
.transit-line { color: #6b7280; font-size: 12px; font-weight: 600; }
.transit-walk { display: inline-flex; align-items: center; gap: 2px; color: #6b7280; font-size: 12px; font-weight: 600; }
.is-dense .transit-walk { font-size: 11px; }
.transit-walk .material-symbols-rounded { font-size: 14px !important; }
</style>
