<template>
  <div class="rme">
    <p class="rme-intro">
      วาดผังที่พักจากมุมสูง แล้ววางห้องให้ตรงกับของจริง ลูกค้าจะแตะเลือกห้องบนผังได้เหมือนเลือกที่นั่งในรถ
      · แบบห้องที่มีห้องบนผัง จำนวนห้องจะนับจากผังให้เอง · ลากห้องเพื่อย้าย ลากมุมขวาล่างเพื่อขยาย
    </p>

    <p v-if="!roomTypes.length" class="rme-empty">เพิ่มแบบห้องในแท็บ "ห้อง" ก่อน แล้วค่อยมาวางห้องบนผัง</p>

    <template v-else>
      <!-- แถบเครื่องมือ -->
      <div class="rme-tools">
        <div class="rme-tool">
          <select v-model.number="addTypeId" aria-label="แบบห้องที่จะเพิ่ม">
            <option v-for="t in roomTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
          <input v-model.number="addCount" type="number" min="1" max="30" class="rme-num" aria-label="จำนวนห้อง" />
          <input v-model="addPrefix" maxlength="20" class="rme-prefix" placeholder="ชื่อขึ้นต้น เช่น A" aria-label="ชื่อขึ้นต้น" />
          <button type="button" class="btn-secondary" @click="addRooms">
            <span class="material-symbols-rounded">add_box</span> เพิ่มห้อง
          </button>
        </div>
        <div class="rme-tool">
          <select v-model="addMarkKind" aria-label="ชนิดจุดสังเกต">
            <option v-for="k in landmarkKinds" :key="k.key" :value="k.key">{{ k.label }}</option>
          </select>
          <button type="button" class="btn-secondary" @click="addLandmark">
            <span class="material-symbols-rounded">add_location_alt</span> เพิ่มจุดสังเกต
          </button>
        </div>
        <div class="rme-tool">
          <select v-model.number="aspect" aria-label="สัดส่วนผัง">
            <option :value="1.6">แนวนอน 16:10</option>
            <option :value="1.333">แนวนอน 4:3</option>
            <option :value="2">แนวนอนยาว 2:1</option>
            <option :value="1">จัตุรัส</option>
            <option :value="0.75">แนวตั้ง 3:4</option>
          </select>
          <label class="btn-secondary rme-upload">
            <span class="material-symbols-rounded">image</span> {{ image ? 'เปลี่ยนรูปพื้นหลัง' : 'ใส่รูปพื้นหลัง' }}
            <input type="file" accept="image/*" hidden @change="uploadBg" />
          </label>
          <button v-if="image" type="button" class="btn-secondary" @click="image = null; dirty = true">ลบรูปพื้นหลัง</button>
        </div>
      </div>
      <p v-if="uploading" class="rme-hint">กำลังอัปโหลดรูป…</p>
      <p class="rme-hint">รูปพื้นหลังใส่ได้ทั้งภาพโดรน แผนผังที่วาดมือ หรือภาพแผนที่ดาวเทียม — ไม่ใส่ก็ได้ ระบบวาดพื้นหญ้าให้</p>

      <div class="rme-body">
        <!-- ผัง -->
        <div class="rme-stage">
          <div ref="board" class="rme-board" :style="{ aspectRatio: String(aspect) }" @pointerdown.self="selected = null">
            <img v-if="image" :src="image" alt="" class="rme-bg" draggable="false" />
            <div class="rme-grid" aria-hidden="true"></div>

            <div
              v-for="(l, i) in landmarks"
              :key="'l' + i"
              class="rme-mark"
              :class="{ on: selected?.kind === 'mark' && selected.index === i }"
              :style="{ left: pct(l.x), top: pct(l.y) }"
              @pointerdown.stop="startDrag($event, 'mark', i, 'move')"
            >
              <span class="material-symbols-rounded">{{ kindIcon(l.kind) }}</span>{{ l.label || kindLabel(l.kind) }}
            </div>

            <div
              v-for="(r, i) in rooms"
              :key="r.key"
              class="rme-room"
              :class="{ on: selected?.kind === 'room' && selected.index === i, round: r.shape === 'round', off: !r.is_active }"
              :style="roomStyle(r)"
              @pointerdown.stop="startDrag($event, 'room', i, 'move')"
            >
              <span class="rme-room-name" :style="{ transform: r.rotation ? `rotate(${-r.rotation}deg)` : null }">{{ r.name }}</span>
              <span class="rme-resize" @pointerdown.stop="startDrag($event, 'room', i, 'resize')" aria-hidden="true"></span>
            </div>
          </div>

          <!-- สรุปต่อแบบห้อง -->
          <div class="rme-types">
            <span v-for="t in roomTypes" :key="t.id" class="rme-type" :class="{ warn: !countOf(t.id) }">
              <span class="rme-swatch" :style="{ background: colorOf(t.id).fill, borderColor: colorOf(t.id).line }"></span>
              {{ t.name }} · {{ countOf(t.id) ? `${countOf(t.id)} ห้องบนผัง` : 'ยังไม่มีบนผัง (ลูกค้าเลือกแค่แบบห้อง)' }}
            </span>
          </div>
        </div>

        <!-- แก้ไขสิ่งที่เลือก -->
        <aside class="rme-inspector">
          <template v-if="selectedRoom">
            <h4>ห้อง {{ selectedRoom.name || '(ไม่มีชื่อ)' }}</h4>
            <label>ชื่อห้อง<input v-model="selectedRoom.name" maxlength="60" @input="dirty = true" /></label>
            <label>แบบห้อง
              <select v-model.number="selectedRoom.room_type_id" @change="dirty = true">
                <option v-for="t in roomTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
              </select>
            </label>
            <div class="rme-row">
              <label>รูปทรง
                <select v-model="selectedRoom.shape" @change="dirty = true">
                  <option value="rect">สี่เหลี่ยม</option>
                  <option value="round">วงกลม (เต็นท์/กระโจม)</option>
                </select>
              </label>
              <label>หมุน {{ selectedRoom.rotation }}°
                <input v-model.number="selectedRoom.rotation" type="range" min="-180" max="180" step="5" @input="dirty = true" />
              </label>
            </div>
            <div class="rme-row">
              <label>กว้าง<input v-model.number="selectedRoom.w" type="number" min="20" max="1000" step="10" @input="clampRoom(selectedRoom); dirty = true" /></label>
              <label>สูง<input v-model.number="selectedRoom.h" type="number" min="20" max="1000" step="10" @input="clampRoom(selectedRoom); dirty = true" /></label>
            </div>
            <label>บอกลูกค้า (ไม่บังคับ)<input v-model="selectedRoom.note" maxlength="200" placeholder="เช่น ติดลำธาร / ใกล้ห้องน้ำรวม" @input="dirty = true" /></label>
            <label class="rme-check"><input v-model="selectedRoom.is_active" type="checkbox" @change="dirty = true" /> เปิดขายห้องนี้</label>
            <div class="rme-actions">
              <button type="button" class="btn-secondary" @click="duplicate">ทำสำเนา</button>
              <button type="button" class="btn-icon btn-danger" title="ลบห้อง" @click="removeSelected"><span class="material-symbols-rounded">delete</span></button>
            </div>
          </template>
          <template v-else-if="selectedMark">
            <h4>จุดสังเกต</h4>
            <label>ชนิด
              <select v-model="selectedMark.kind" @change="dirty = true">
                <option v-for="k in landmarkKinds" :key="k.key" :value="k.key">{{ k.label }}</option>
              </select>
            </label>
            <label>ชื่อที่แสดง<input v-model="selectedMark.label" maxlength="60" :placeholder="kindLabel(selectedMark.kind)" @input="dirty = true" /></label>
            <div class="rme-actions">
              <button type="button" class="btn-icon btn-danger" title="ลบจุดสังเกต" @click="removeSelected"><span class="material-symbols-rounded">delete</span></button>
            </div>
          </template>
          <p v-else class="rme-hint">แตะห้องหรือจุดสังเกตบนผังเพื่อแก้ไข · ลูกศรบนคีย์บอร์ดขยับทีละนิด</p>
        </aside>
      </div>

      <div class="rme-footer">
        <span class="rme-hint">{{ rooms.length }} ห้อง · {{ landmarks.length }} จุดสังเกต<template v-if="dirty"> · ยังไม่ได้บันทึก</template></span>
        <button v-if="rooms.length || landmarks.length" type="button" class="btn-secondary" @click="clearAll">ล้างผัง</button>
        <button type="button" class="btn-primary" :disabled="saving" @click="save">{{ saving ? 'กำลังบันทึก…' : 'บันทึกผังห้อง' }}</button>
      </div>
    </template>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import api from '../lib/axios';
import { uploadMedia } from '../lib/mediaUpload';
import { useToast } from '../lib/toast';
import { useSwal } from '../lib/swal';
import { apiErrorMessage } from '../lib/apiError';

/**
 * ตัวแก้ผังห้องจากมุมสูง (หลังบ้าน) — บันทึกทั้งผังทีเดียวที่ PUT /admin/stays/{id}/room-map
 * ตำแหน่งทุกอย่างเป็นหน่วย 0–1000 ของความกว้าง/สูงของผัง (ตรงกับ StayRoom::GRID)
 */
const props = defineProps({
  stayId: { type: Number, required: true },
  roomTypes: { type: Array, required: true },
  initial: { type: Object, default: null },
});
const emit = defineEmits(['saved']);

const toast = useToast();
const swal = useSwal();
const GRID = 1000;
const SNAP = 10;
const PALETTE = [
  { fill: '#dcefe6', line: '#5e9e83' },
  { fill: '#f6e7cf', line: '#c08a3e' },
  { fill: '#e3e4f6', line: '#6d71b8' },
  { fill: '#f5dfe3', line: '#b86476' },
  { fill: '#d9ecf5', line: '#4f8fb0' },
  { fill: '#e8eed3', line: '#8a9a45' },
];

const board = ref(null);
const aspect = ref(1.6);
const image = ref(null);
const landmarks = ref([]);
const rooms = ref([]);
const selected = ref(null);
const dirty = ref(false);
const saving = ref(false);
const uploading = ref(false);
const addTypeId = ref(props.roomTypes[0]?.id ?? null);
const addCount = ref(1);
const addPrefix = ref('');
const addMarkKind = ref('entrance');
const landmarkKinds = ref([]);
let keySeq = 0;

function load(map) {
  aspect.value = Number(map?.aspect) || 1.6;
  image.value = map?.image_raw || null;
  landmarks.value = (map?.landmarks || []).map(l => ({ kind: l.kind, label: l.label === kindLabel(l.kind, map) ? '' : l.label, x: l.x, y: l.y }));
  rooms.value = (map?.rooms || []).map(r => ({ ...r, note: r.note || '', key: ++keySeq }));
  landmarkKinds.value = map?.landmark_kinds || landmarkKinds.value;
  selected.value = null;
  dirty.value = false;
}

watch(() => props.initial, (map) => load(map), { immediate: true });
watch(() => props.roomTypes, (types) => {
  if (!types.some(t => t.id === addTypeId.value)) addTypeId.value = types[0]?.id ?? null;
});

const typeOrder = computed(() => props.roomTypes.map(t => t.id));
const colorOf = (typeId) => PALETTE[Math.max(0, typeOrder.value.indexOf(typeId)) % PALETTE.length];
const countOf = (typeId) => rooms.value.filter(r => r.room_type_id === typeId && r.is_active !== false).length;
const pct = (v) => `${(Number(v) / GRID) * 100}%`;
const snap = (v) => Math.round(v / SNAP) * SNAP;
const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));

function kindLabel(kind, map = null) {
  const kinds = map?.landmark_kinds || landmarkKinds.value;
  return kinds.find(k => k.key === kind)?.label || '';
}
const kindIcon = (kind) => landmarkKinds.value.find(k => k.key === kind)?.icon || 'location_on';

const selectedRoom = computed(() => (selected.value?.kind === 'room' ? rooms.value[selected.value.index] : null));
const selectedMark = computed(() => (selected.value?.kind === 'mark' ? landmarks.value[selected.value.index] : null));

function roomStyle(r) {
  const c = colorOf(r.room_type_id);
  return {
    left: pct(r.x), top: pct(r.y), width: pct(r.w), height: pct(r.h),
    transform: r.rotation ? `rotate(${r.rotation}deg)` : null,
    background: c.fill,
    borderColor: c.line,
  };
}

function clampRoom(r) {
  r.w = clamp(Number(r.w) || 20, 20, GRID);
  r.h = clamp(Number(r.h) || 20, 20, GRID);
  r.x = clamp(r.x, 0, GRID - r.w);
  r.y = clamp(r.y, 0, GRID - r.h);
}

// ── เพิ่ม/ลบ ───────────────────────────────────────────────────────

/** หาที่ว่างบนผังทีละช่องจากซ้ายบน — ห้องใหม่จะได้ไม่ทับห้องเดิม */
function freeSpot(w, h) {
  const overlaps = (x, y) => rooms.value.some(r => x < r.x + r.w + 10 && x + w + 10 > r.x && y < r.y + r.h + 10 && y + h + 10 > r.y);
  for (let y = 40; y <= GRID - h - 20; y += 40) {
    for (let x = 40; x <= GRID - w - 20; x += 40) {
      if (!overlaps(x, y)) return { x, y };
    }
  }
  return { x: 40, y: 40 };
}

function nextName(prefix) {
  const names = new Set(rooms.value.map(r => r.name.trim().toLowerCase()));
  for (let n = 1; n < 500; n++) {
    const name = prefix ? `${prefix}${n}` : `ห้อง ${n}`;
    if (!names.has(name.toLowerCase())) return name;
  }
  return `${prefix || 'ห้อง'} ${Date.now() % 1000}`;
}

function addRooms() {
  if (!addTypeId.value) return;
  const count = clamp(Number(addCount.value) || 1, 1, 30);
  const w = aspect.value >= 1 ? 110 : 160;
  const h = aspect.value >= 1 ? 150 : 110;
  for (let i = 0; i < count; i++) {
    const spot = freeSpot(w, h);
    rooms.value.push({
      id: null, key: ++keySeq, room_type_id: addTypeId.value, name: nextName(addPrefix.value.trim()),
      x: spot.x, y: spot.y, w, h, rotation: 0, shape: 'rect', note: '', is_active: true,
    });
  }
  selected.value = { kind: 'room', index: rooms.value.length - 1 };
  dirty.value = true;
}

function addLandmark() {
  landmarks.value.push({ kind: addMarkKind.value, label: '', x: 500, y: 500 });
  selected.value = { kind: 'mark', index: landmarks.value.length - 1 };
  dirty.value = true;
}

function duplicate() {
  const r = selectedRoom.value;
  if (!r) return;
  const copy = { ...r, id: null, key: ++keySeq, name: nextName(r.name.replace(/\d+$/, '')), x: clamp(r.x + 40, 0, GRID - r.w), y: clamp(r.y + 40, 0, GRID - r.h) };
  rooms.value.push(copy);
  selected.value = { kind: 'room', index: rooms.value.length - 1 };
  dirty.value = true;
}

function removeSelected() {
  if (!selected.value) return;
  (selected.value.kind === 'room' ? rooms.value : landmarks.value).splice(selected.value.index, 1);
  selected.value = null;
  dirty.value = true;
}

async function clearAll() {
  const ok = await swal.confirm({ title: 'ล้างผังทั้งหมด?', text: 'ห้องและจุดสังเกตบนผังจะหายหมด (ยังไม่บันทึกจนกว่าจะกดบันทึก) ห้องที่มีแขกจองอยู่ลบไม่ได้', icon: 'warning', confirmText: 'ล้างผัง' });
  if (!ok.isConfirmed) return;
  rooms.value = [];
  landmarks.value = [];
  selected.value = null;
  dirty.value = true;
}

async function uploadBg(event) {
  const file = event.target.files?.[0];
  if (!file) return;
  uploading.value = true;
  try {
    image.value = await uploadMedia(file);
    // ใช้สัดส่วนของรูปเป็นสัดส่วนผัง ห้องจะได้วางตรงกับภาพ
    const img = new Image();
    img.onload = () => {
      if (img.naturalWidth && img.naturalHeight) aspect.value = Math.round(clamp(img.naturalWidth / img.naturalHeight, 0.5, 3) * 1000) / 1000;
    };
    img.src = image.value;
    dirty.value = true;
  } catch (err) {
    toast.error(apiErrorMessage(err, 'อัปโหลดไม่สำเร็จ'));
  } finally {
    uploading.value = false;
    event.target.value = '';
  }
}

// ── ลาก/ขยาย ──────────────────────────────────────────────────────
let drag = null;

function startDrag(event, kind, index, mode) {
  selected.value = { kind, index };
  const rect = board.value.getBoundingClientRect();
  const item = kind === 'room' ? rooms.value[index] : landmarks.value[index];
  drag = { kind, index, mode, rect, startX: event.clientX, startY: event.clientY, orig: { ...item } };
  event.target.setPointerCapture?.(event.pointerId);
  window.addEventListener('pointermove', onMove);
  window.addEventListener('pointerup', endDrag, { once: true });
}

function onMove(event) {
  if (!drag) return;
  const dx = ((event.clientX - drag.startX) / drag.rect.width) * GRID;
  const dy = ((event.clientY - drag.startY) / drag.rect.height) * GRID;
  if (drag.kind === 'mark') {
    const l = landmarks.value[drag.index];
    l.x = clamp(snap(drag.orig.x + dx), 0, GRID);
    l.y = clamp(snap(drag.orig.y + dy), 0, GRID);
  } else if (drag.mode === 'resize') {
    const r = rooms.value[drag.index];
    r.w = clamp(snap(drag.orig.w + dx), 20, GRID - r.x);
    r.h = clamp(snap(drag.orig.h + dy), 20, GRID - r.y);
  } else {
    const r = rooms.value[drag.index];
    r.x = clamp(snap(drag.orig.x + dx), 0, GRID - r.w);
    r.y = clamp(snap(drag.orig.y + dy), 0, GRID - r.h);
  }
  dirty.value = true;
}

function endDrag() {
  drag = null;
  window.removeEventListener('pointermove', onMove);
}

function onKey(event) {
  if (!selected.value || ['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName)) return;
  const step = event.shiftKey ? 50 : SNAP;
  const move = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[event.key];
  if (!move) return;
  event.preventDefault();
  if (selectedRoom.value) {
    const r = selectedRoom.value;
    r.x = clamp(r.x + move[0], 0, GRID - r.w);
    r.y = clamp(r.y + move[1], 0, GRID - r.h);
  } else if (selectedMark.value) {
    selectedMark.value.x = clamp(selectedMark.value.x + move[0], 0, GRID);
    selectedMark.value.y = clamp(selectedMark.value.y + move[1], 0, GRID);
  }
  dirty.value = true;
}

onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey);
  endDrag();
});

// ── บันทึก ────────────────────────────────────────────────────────
async function save() {
  saving.value = true;
  try {
    const res = await api.put(`/admin/stays/${props.stayId}/room-map`, {
      image: image.value,
      aspect: aspect.value,
      landmarks: landmarks.value.map(l => ({ kind: l.kind, label: l.label || null, x: l.x, y: l.y })),
      rooms: rooms.value.map(r => ({
        id: r.id || null, room_type_id: r.room_type_id, name: r.name.trim(),
        x: r.x, y: r.y, w: r.w, h: r.h, rotation: r.rotation || 0, shape: r.shape || 'rect',
        note: (r.note || '').trim() || null, is_active: r.is_active !== false,
      })),
    });
    toast.success(res.data.message);
    load(res.data.data.room_map);
    emit('saved', res.data.data);
  } catch (err) {
    toast.error(apiErrorMessage(err, 'บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
}

defineExpose({ isDirty: () => dirty.value });
</script>

<style scoped>
.rme { display: grid; gap: 12px; }
.rme-intro { margin: 0; font-size: 13px; color: #4b5563; line-height: 1.6; }
.rme-empty { padding: 16px; border-radius: 12px; background: #fffbeb; color: #92400e; font-size: 14px; }
.rme-tools { display: flex; flex-wrap: wrap; gap: 10px; }
.rme-tool { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 8px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fafafa; }
.rme-tool select, .rme-tool input { padding: 7px 9px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 13.5px; background: #fff; }
.rme-num { width: 64px; }
.rme-prefix { width: 150px; }
.rme-upload { cursor: pointer; }
.rme-hint { margin: 0; font-size: 12.5px; color: #6b7280; }
.rme-body { display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr) 260px; align-items: start; }
@media (max-width: 900px) { .rme-body { grid-template-columns: 1fr; } }
.rme-stage { display: grid; gap: 10px; min-width: 0; }
.rme-board { position: relative; width: 100%; overflow: hidden; border-radius: 14px; border: 1px solid #d1d5db; background: #eef2ea; touch-action: none; user-select: none; }
.rme-bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; pointer-events: none; opacity: 0.85; }
.rme-grid { position: absolute; inset: 0; pointer-events: none; background-image: linear-gradient(rgba(0,0,0,.06) 1px, transparent 1px), linear-gradient(90deg, rgba(0,0,0,.06) 1px, transparent 1px); background-size: 5% 5%; }
.rme-room { position: absolute; display: grid; place-items: center; border: 2px solid; border-radius: 9px; cursor: grab; transform-origin: center; }
.rme-room.round { border-radius: 999px; }
.rme-room.off { opacity: 0.45; border-style: dashed; }
.rme-room.on { outline: 3px solid #111827; outline-offset: 2px; z-index: 3; }
.rme-room:active { cursor: grabbing; }
.rme-room-name { font-size: 12.5px; font-weight: 800; color: #1f2937; white-space: nowrap; pointer-events: none; }
.rme-resize { position: absolute; right: -6px; bottom: -6px; width: 14px; height: 14px; border-radius: 4px; background: #111827; cursor: nwse-resize; opacity: 0; }
.rme-room.on .rme-resize, .rme-room:hover .rme-resize { opacity: 1; }
.rme-mark { position: absolute; z-index: 2; display: inline-flex; align-items: center; gap: 3px; transform: translate(-50%, -50%); padding: 3px 9px 3px 6px; border-radius: 999px; background: rgba(255,255,255,.92); font-size: 12px; font-weight: 600; color: #374151; cursor: grab; white-space: nowrap; }
.rme-mark .material-symbols-rounded { font-size: 16px; }
.rme-mark.on { outline: 2px solid #111827; }
.rme-types { display: flex; flex-wrap: wrap; gap: 6px 14px; }
.rme-type { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: #374151; }
.rme-type.warn { color: #b45309; }
.rme-swatch { width: 16px; height: 12px; border-radius: 4px; border: 1.5px solid; }
.rme-inspector { display: grid; gap: 10px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 14px; background: #fff; }
.rme-inspector h4 { margin: 0; font-size: 15px; }
.rme-inspector label { display: grid; gap: 4px; font-size: 12.5px; font-weight: 700; color: #374151; }
.rme-inspector input:not([type='checkbox']):not([type='range']), .rme-inspector select { padding: 7px 9px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; font-weight: 400; }
.rme-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.rme-check { display: flex !important; align-items: center; gap: 6px; }
.rme-actions { display: flex; justify-content: space-between; gap: 8px; }
.rme-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 10px; }
.rme-footer .rme-hint { margin-right: auto; }
</style>
