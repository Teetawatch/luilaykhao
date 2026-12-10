<template>
  <div class="pz-editor">
    <div ref="mapEl" class="pz-map"></div>
    <div class="pz-toolbar">
      <span class="pz-count">
        <span class="material-symbols-rounded">polyline</span>
        {{ points.length < 3 ? `วาดแล้ว ${points.length} จุด (ต้องอย่างน้อย 3 จุด)` : `โซนมี ${points.length} จุด` }}
      </span>
      <button type="button" class="pz-btn" :disabled="!points.length" @click="undo">ย้อนจุดล่าสุด</button>
      <button type="button" class="pz-btn pz-btn--danger" :disabled="!points.length" @click="clearZone">ล้างโซน</button>
    </div>
    <p class="pz-help">คลิกบนแผนที่เพื่อเพิ่มมุมของโซน ลากหมุดเพื่อขยับ — โรงแรมที่อยู่ในโซนนี้รับฟรี</p>
    <p v-if="loadError" class="pz-error">{{ loadError }}</p>
  </div>
</template>

<script setup>
/**
 * วาดโซนรับฟรีของทริปรับที่โรงแรม — คลิกเพิ่มมุม ลากแก้ ย้อน/ล้างได้
 * v-model = รายการ [lat, lng] (รูปเดียวกับ trips.pickup_zone)
 * ไม่ใช้ปลั๊กอิน leaflet-draw เพื่อไม่ต้องโหลดสคริปต์เพิ่มอีกตัว
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { loadLeaflet } from '../lib/leaflet';
import { addBaseTiles } from '../lib/mapTiles';

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  // จุดเริ่มต้นของแผนที่เมื่อยังไม่มีโซน (พิกัดทริป) — ไม่มี = ตัวเมืองเชียงใหม่
  center: { type: Array, default: null },
});
const emit = defineEmits(['update:modelValue']);

const mapEl = ref(null);
const loadError = ref('');
const points = ref(normalize(props.modelValue));

let L = null;
let map = null;
let polygon = null;
let markers = [];

function normalize(raw) {
  return (Array.isArray(raw) ? raw : [])
    .map((p) => [Number(p?.[0] ?? p?.lat), Number(p?.[1] ?? p?.lng)])
    .filter(([lat, lng]) => Number.isFinite(lat) && Number.isFinite(lng));
}

function commit() {
  emit('update:modelValue', points.value.map(([lat, lng]) => [Number(lat.toFixed(6)), Number(lng.toFixed(6))]));
  redraw();
}

function redraw() {
  if (!map) return;
  markers.forEach((m) => m.remove());
  markers = [];
  polygon?.remove();
  polygon = null;

  if (points.value.length >= 2) {
    polygon = L.polygon(points.value, { color: '#15803D', weight: 2, fillOpacity: 0.15 }).addTo(map);
  }
  points.value.forEach((p, index) => {
    const marker = L.marker(p, {
      draggable: true,
      icon: L.divIcon({ className: 'pz-vertex', iconSize: [14, 14] }),
    }).addTo(map);
    marker.on('dragend', () => {
      const { lat, lng } = marker.getLatLng();
      points.value[index] = [lat, lng];
      commit();
    });
    markers.push(marker);
  });
}

function undo() {
  points.value.pop();
  commit();
}

function clearZone() {
  points.value = [];
  commit();
}

onMounted(async () => {
  try {
    L = await loadLeaflet();
  } catch (e) {
    loadError.value = 'โหลดแผนที่ไม่สำเร็จ ลองรีเฟรชหน้า';
    return;
  }
  const start = props.center && Number.isFinite(Number(props.center[0])) ? props.center : [18.7883, 98.9853];
  map = L.map(mapEl.value).setView(start, 13);
  addBaseTiles(L, map);
  map.on('click', (e) => {
    points.value.push([e.latlng.lat, e.latlng.lng]);
    commit();
  });
  redraw();
  if (points.value.length >= 3) map.fitBounds(L.latLngBounds(points.value), { padding: [24, 24] });
});

// ฟอร์มโหลดข้อมูลทริปเสร็จทีหลัง mount — รับโซนเดิมมาวาด
watch(() => props.modelValue, (value) => {
  const next = normalize(value);
  if (JSON.stringify(next) === JSON.stringify(points.value.map(([a, b]) => [Number(a.toFixed(6)), Number(b.toFixed(6))]))) return;
  points.value = next;
  redraw();
  if (map && next.length >= 3) map.fitBounds(L.latLngBounds(next), { padding: [24, 24] });
});

onBeforeUnmount(() => {
  map?.remove();
  map = null;
});
</script>

<style scoped>
.pz-map {
  height: 340px;
  border-radius: 12px;
  overflow: hidden;
  border: 1px solid #e5e7eb;
}
.pz-toolbar {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-top: 10px;
}
.pz-count {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 13px;
  font-weight: 700;
  color: #374151;
  margin-right: auto;
}
.pz-count .material-symbols-rounded {
  font-size: 18px;
  color: #15803d;
}
.pz-btn {
  padding: 6px 12px;
  border-radius: 8px;
  border: 1px solid #d1d5db;
  background: #fff;
  font-size: 13px;
  font-weight: 700;
}
.pz-btn:disabled {
  opacity: 0.4;
}
.pz-btn--danger {
  color: #b91c1c;
}
.pz-help {
  margin-top: 6px;
  font-size: 12px;
  color: #6b7280;
}
.pz-error {
  margin-top: 6px;
  font-size: 12px;
  color: #b91c1c;
}
:deep(.pz-vertex) {
  background: #fff;
  border: 3px solid #15803d;
  border-radius: 50%;
}
</style>
