<template>
  <div class="srm">
    <!-- จอแคบ: ผังกว้างกว่าจอได้ เลื่อนซ้าย-ขวาดู ห้องจะได้ไม่เล็กจนแตะไม่ได้ -->
    <div class="srm__scroll no-scrollbar">
      <div class="srm__board" :style="{ aspectRatio: String(aspect), minWidth: minWidth }" role="group" :aria-label="$t('ผังห้องพักจากมุมสูง')">
        <img v-if="map.image" :src="map.image" alt="" class="srm__bg" loading="lazy" />
        <div v-else class="srm__ground" aria-hidden="true"></div>

        <span
          v-for="(l, i) in map.landmarks"
          :key="'l' + i"
          class="srm__mark"
          :style="{ left: pct(l.x), top: pct(l.y) }"
        >
          <span class="material-symbols-rounded icon-16">{{ l.icon }}</span>
          <span class="srm__mark-label">{{ l.label }}</span>
        </span>

        <button
          v-for="room in map.rooms"
          :key="room.id"
          type="button"
          class="srm__room"
          :class="roomClass(room)"
          :style="roomStyle(room)"
          :disabled="!interactive || statusOf(room) !== 'free'"
          :aria-pressed="isSelected(room)"
          :aria-label="roomLabel(room)"
          :title="roomLabel(room)"
          @click="emit('toggle', room)"
        >
          <span class="srm__room-inner" :style="{ transform: room.rotation ? `rotate(${-room.rotation}deg)` : null }">
            <span v-if="isSelected(room)" class="material-symbols-rounded icon-16 srm__tick">check</span>
            <span v-else-if="statusOf(room) === 'booked'" class="material-symbols-rounded icon-14">person</span>
            <span v-else-if="statusOf(room) === 'closed'" class="material-symbols-rounded icon-14">block</span>
            <span class="srm__name">{{ room.name }}</span>
          </span>
        </button>
      </div>
    </div>

    <!-- คำอธิบายสี: แบบห้อง + สถานะ -->
    <div class="srm__legend">
      <span v-for="t in legendTypes" :key="t.id" class="srm__key">
        <span class="srm__swatch" :style="{ background: colorOf(t.id).fill, borderColor: colorOf(t.id).line }"></span>{{ t.name }}
      </span>
      <template v-if="statuses">
        <span class="srm__key"><span class="srm__swatch srm__swatch--picked"></span>{{ $t('ที่คุณเลือก') }}</span>
        <span class="srm__key"><span class="srm__swatch srm__swatch--taken"></span>{{ $t('ไม่ว่าง') }}</span>
      </template>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed } from 'vue';

/**
 * ผังห้องพักจากมุมสูง — ลูกค้าแตะห้องเพื่อเลือก (แบบเลือกที่นั่งในรถ)
 *
 * map      = room_map จาก GET /stays/{slug} { image, aspect, grid, landmarks, rooms }
 * statuses = { [room id]: 'free' | 'booked' | 'closed' } จาก availability.room_statuses
 *            null = ยังไม่ได้เลือกวัน (แสดงผังเฉย ๆ ทุกห้องแตะได้)
 * types    = [{ id, name }] ชื่อแบบห้องสำหรับคำอธิบายสี
 */
const props = defineProps({
  map: { type: Object, required: true },
  statuses: { type: Object, default: null },
  selected: { type: Array, default: () => [] },
  types: { type: Array, default: () => [] },
  interactive: { type: Boolean, default: true },
});
const emit = defineEmits(['toggle']);

// สีของแบบห้องเรียงตามลำดับที่แบบห้องโผล่บนผัง — โทนอ่อนอ่านง่าย ตัดกับสีเลือก (accent)
const PALETTE = [
  { fill: '#dcefe6', line: '#5e9e83' },
  { fill: '#f6e7cf', line: '#c08a3e' },
  { fill: '#e3e4f6', line: '#6d71b8' },
  { fill: '#f5dfe3', line: '#b86476' },
  { fill: '#d9ecf5', line: '#4f8fb0' },
  { fill: '#e8eed3', line: '#8a9a45' },
];

const grid = computed(() => Number(props.map.grid) || 1000);
const aspect = computed(() => Number(props.map.aspect) || 1.5);
// ผังแนวนอนบนมือถือ: กว้างอย่างน้อย 560px แล้วเลื่อนดู
const minWidth = computed(() => (aspect.value >= 1.2 ? '560px' : null));

const typeOrder = computed(() => [...new Set((props.map.rooms || []).map(r => r.room_type_id))]);
function colorOf(typeId) {
  const i = typeOrder.value.indexOf(typeId);
  return PALETTE[(i < 0 ? 0 : i) % PALETTE.length];
}
const legendTypes = computed(() => typeOrder.value.map(id => ({
  id,
  name: props.types.find(t => t.id === id)?.name || '',
})).filter(t => t.name));

const pct = (v) => `${(Number(v) / grid.value) * 100}%`;
const statusOf = (room) => (props.statuses ? props.statuses[room.id] || 'free' : 'free');
const isSelected = (room) => props.selected.includes(room.id);

function roomStyle(room) {
  const c = colorOf(room.room_type_id);
  return {
    left: pct(room.x),
    top: pct(room.y),
    width: pct(room.w),
    height: pct(room.h),
    transform: room.rotation ? `rotate(${room.rotation}deg)` : null,
    '--fill': c.fill,
    '--line': c.line,
  };
}

function roomClass(room) {
  const s = statusOf(room);
  return {
    'is-round': room.shape === 'round',
    'is-picked': isSelected(room),
    'is-taken': s === 'booked' || s === 'closed',
    'is-static': !props.interactive,
  };
}

function roomLabel(room) {
  const type = props.types.find(t => t.id === room.room_type_id)?.name;
  const s = statusOf(room);
  const state = isSelected(room) ? $t('เลือกแล้ว') : s === 'booked' ? $t('มีคนจองแล้ว') : s === 'closed' ? $t('ปิดในวันที่เลือก') : props.statuses ? $t('ว่าง') : '';
  return [room.name, type, room.note, state].filter(Boolean).join(' · ');
}
</script>

<style scoped>
.srm__scroll {
  overflow-x: auto;
  border-radius: 18px;
  -webkit-overflow-scrolling: touch;
}
.srm__board {
  position: relative;
  width: 100%;
  overflow: hidden;
  border-radius: 18px;
  border: 1px solid var(--color-sand-dark);
  background: #eef2ea;
}
.srm__bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  opacity: 0.92;
}
/* ไม่มีรูปพื้นหลัง = พื้นหญ้าอ่อน ๆ มีจุดตาราง ให้รู้สึกว่ามองลงมาจากข้างบน */
.srm__ground {
  position: absolute;
  inset: 0;
  background-color: #eef2ea;
  background-image: radial-gradient(rgba(70, 96, 74, 0.13) 1px, transparent 1.2px);
  background-size: 18px 18px;
}
.srm__mark {
  position: absolute;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 3px;
  transform: translate(-50%, -50%);
  padding: 3px 8px 3px 6px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.86);
  color: var(--color-text-mid);
  font-size: 12px;
  line-height: 1.2;
  white-space: nowrap;
  pointer-events: none;
}
.srm__room {
  position: absolute;
  z-index: 2;
  display: grid;
  place-items: center;
  padding: 2px;
  border: 1.5px solid var(--line);
  border-radius: 10px;
  background: var(--fill);
  color: var(--color-text-dark);
  transform-origin: center;
  transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
  cursor: pointer;
}
.srm__room.is-round {
  border-radius: 999px;
}
.srm__room:not(:disabled):hover {
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.9), 0 0 0 5px var(--line);
}
.srm__room:focus-visible {
  outline: 3px solid var(--color-accent);
  outline-offset: 2px;
}
.srm__room.is-picked {
  background: var(--color-accent);
  border-color: var(--color-accent);
  color: #fff;
}
.srm__room.is-taken {
  background: repeating-linear-gradient(135deg, #e7e5e1 0 6px, #dcd9d4 6px 12px);
  border-color: #c9c5bf;
  color: #8b867f;
  cursor: not-allowed;
}
.srm__room.is-static {
  cursor: default;
}
.srm__room:disabled:not(.is-taken) {
  cursor: default;
}
.srm__room-inner {
  display: inline-flex;
  flex-direction: column;
  align-items: center;
  gap: 1px;
  max-width: 100%;
}
.srm__name {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 13px;
  font-weight: 700;
  line-height: 1.15;
}
.srm__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  margin-top: 12px;
  font-size: 13px;
  color: var(--color-text-mid);
}
.srm__key {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.srm__swatch {
  width: 16px;
  height: 12px;
  border-radius: 4px;
  border: 1.5px solid transparent;
}
.srm__swatch--picked {
  background: var(--color-accent);
}
.srm__swatch--taken {
  background: repeating-linear-gradient(135deg, #e7e5e1 0 3px, #dcd9d4 3px 6px);
  border-color: #c9c5bf;
}
</style>
