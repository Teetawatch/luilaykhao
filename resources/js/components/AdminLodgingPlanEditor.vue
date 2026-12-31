<template>
  <!--
    ที่พักรายคืน (App\Support\TripLodgingPlan) — ใช้ทั้งหน้าแก้ทริป (ค่าเริ่มต้น) และ
    ฟอร์มรอบ (แก้ทับเฉพาะรอบ) v-model = { nights: [...], note } | null
    ลำดับแถวคือเลขคืน แถวว่างตรงกลางจึงถูกเก็บไว้ ไม่ตัดทิ้ง
  -->
  <div class="lodging-editor">
    <label class="lodging-toggle">
      <input type="checkbox" :checked="!!modelValue" @change="toggle($event.target.checked)" />
      <span>{{ toggleLabel }}</span>
    </label>
    <p v-if="!modelValue" class="lodging-off-hint">{{ offHint }}</p>

    <template v-if="modelValue">
      <p v-if="warning" class="lodging-warning" role="status">
        <span class="material-symbols-rounded">warning</span>
        <span>{{ warning }}</span>
      </p>

      <div class="lodging-nights">
        <div v-for="(night, idx) in modelValue.nights" :key="idx" class="lodging-night">
          <div class="lodging-night-head">
            <strong>คืนที่ {{ idx + 1 }}</strong>
            <span v-if="nightProblem(night)" class="lodging-badge">{{ nightProblem(night) }}</span>
            <span class="lodging-spacer"></span>
            <button v-if="idx > 0" type="button" class="lodging-same" @click="copyPrevious(idx)">
              <span class="material-symbols-rounded">content_copy</span> ที่เดียวกับคืนก่อน
            </button>
            <button type="button" class="lodging-remove" :title="`ลบคืนที่ ${idx + 1}`" :aria-label="`ลบคืนที่ ${idx + 1}`" @click="removeNight(idx)">
              <span class="material-symbols-rounded">delete</span>
            </button>
          </div>

          <div class="lodging-body">
            <div class="lodging-photo">
              <img v-if="night.image" :src="night.image" alt="" />
              <label class="lodging-photo-btn" :class="{ 'is-busy': uploadingIdx === idx }">
                <span class="material-symbols-rounded">{{ night.image ? 'sync' : 'add_a_photo' }}</span>
                {{ uploadingIdx === idx ? 'กำลังอัปโหลด…' : (night.image ? 'เปลี่ยนรูป' : 'ใส่รูปที่พัก') }}
                <input type="file" accept="image/*" :disabled="uploadingIdx !== null" @change="uploadPhoto($event, idx)" />
              </label>
              <button v-if="night.image" type="button" class="lodging-photo-clear" @click="night.image = ''">เอารูปออก</button>
            </div>

            <div class="lodging-fields">
              <div class="lodging-field">
                <label>ประเภทที่พัก</label>
                <select v-model="night.kind">
                  <option value="">ยังไม่ระบุ</option>
                  <option v-for="kind in LODGING_KINDS" :key="kind.value" :value="kind.value">{{ kind.label }}</option>
                </select>
              </div>
              <div class="lodging-field lodging-field--wide">
                <label>ชื่อที่พัก</label>
                <input v-model="night.name" maxlength="150" placeholder="เช่น โรงแรมริมโขง วิว" />
              </div>
              <div class="lodging-field">
                <label>ระดับ / ลักษณะห้อง</label>
                <input v-model="night.standard" maxlength="80" placeholder="เช่น 3 ดาว, เต็นท์ 2 คน/หลัง" />
              </div>
              <div class="lodging-field">
                <label>เมือง / พื้นที่</label>
                <input v-model="night.area" maxlength="150" placeholder="เช่น เวียงจันทน์" />
              </div>
              <div class="lodging-field">
                <label>ลิงก์ Google Maps (ไม่บังคับ)</label>
                <input v-model="night.map_url" type="url" maxlength="500" placeholder="https://maps.app.goo.gl/…" />
              </div>
              <div class="lodging-field lodging-field--wide">
                <label>หมายเหตุของคืนนี้ (ไม่บังคับ)</label>
                <input v-model="night.note" maxlength="200" placeholder="เช่น ห้องน้ำรวม ไม่มีเครื่องปรับอากาศ" />
              </div>
              <label class="lodging-similar">
                <input v-model="night.similar" type="checkbox" />
                <span>ต่อท้ายชื่อว่า "หรือเทียบเท่า" (อาจเปลี่ยนเป็นที่พักระดับเดียวกัน)</span>
              </label>
            </div>
          </div>
        </div>

        <button v-if="modelValue.nights.length < MAX_NIGHTS" type="button" class="lodging-add" @click="addNight">
          <span class="material-symbols-rounded">add</span> เพิ่มคืนที่ {{ modelValue.nights.length + 1 }}
        </button>
      </div>

      <div class="lodging-field mt-3">
        <label>หมายเหตุเรื่องที่พักทั้งทริป (ไม่บังคับ)</label>
        <input v-model="modelValue.note" maxlength="300" placeholder="เช่น พักห้องละ 2 ท่าน พักเดี่ยวเพิ่ม 800 บาท" />
      </div>

      <p class="lodging-law">
        พ.ร.บ.ธุรกิจนำเที่ยวฯ มาตรา 26 ให้บอกลักษณะและประเภทของที่พักในรายการนำเที่ยว อย่างน้อยควรเลือกประเภทให้ครบทุกคืน
        ถ้าเปลี่ยนที่พักหลังมีลูกค้าจองแล้ว กรุณาแจ้งลูกค้าด้วย
      </p>
    </template>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import api from '../lib/axios';
import { apiErrorMessage } from '../lib/apiError';

const props = defineProps({
  modelValue: { type: Object, default: null },
  toggleLabel: { type: String, default: 'ระบุที่พักของแต่ละคืน' },
  offHint: { type: String, default: '' },
  // จำนวนคืนตามโปรแกรม (จำนวนวัน − 1) — ใช้เตือนเมื่อกรอกไม่ครบ
  expectedNights: { type: Number, default: 0 },
});
const emit = defineEmits(['update:modelValue']);

const uploadingIdx = ref(null);

function toggle(on) {
  emit('update:modelValue', on ? emptyLodgingPlan(props.expectedNights) : null);
}

function addNight() {
  props.modelValue.nights.push(emptyNight());
}

function removeNight(idx) {
  props.modelValue.nights.splice(idx, 1);
}

function copyPrevious(idx) {
  props.modelValue.nights[idx] = { ...props.modelValue.nights[idx - 1] };
}

function nightProblem(night) {
  if (!night.kind) return 'ยังไม่เลือกประเภท';
  if (!String(night.name || '').trim() && !NAMELESS_KINDS.includes(night.kind)) return 'ยังไม่มีชื่อ';
  return '';
}

const warning = computed(() => {
  const nights = props.modelValue?.nights || [];
  const parts = [];
  if (props.expectedNights > 0 && nights.length !== props.expectedNights) {
    parts.push(`โปรแกรมนี้ค้าง ${props.expectedNights} คืน แต่กรอกไว้ ${nights.length} คืน`);
  }
  const missing = nights.map((night, i) => (nightProblem(night) ? i + 1 : 0)).filter(Boolean);
  if (missing.length) {
    parts.push(`คืนที่ ${missing.join(', ')} ยังไม่ครบ ลูกค้าจะเห็นว่า "ทีมงานจะแจ้งชื่อที่พักก่อนเดินทาง"`);
  }
  return parts.join(' · ');
});

async function uploadPhoto(event, idx) {
  const file = event.target.files?.[0];
  if (!file) return;
  // ถือตัวแถวไว้ ไม่ใช่เลขแถว — ระหว่างอัปโหลดแอดมินอาจลบคืนอื่นไปแล้ว
  const night = props.modelValue.nights[idx];
  uploadingIdx.value = idx;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    night.image = res.data.data.url;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปที่พักไม่สำเร็จ'));
  } finally {
    uploadingIdx.value = null;
    event.target.value = '';
  }
}
</script>

<script>
export const MAX_NIGHTS = 30;

// ต้องตรงกับ TripLodgingPlan::KINDS
export const LODGING_KINDS = [
  { value: 'hotel', label: 'โรงแรม' },
  { value: 'resort', label: 'รีสอร์ต' },
  { value: 'homestay', label: 'โฮมสเตย์' },
  { value: 'guesthouse', label: 'เกสต์เฮาส์' },
  { value: 'cabin', label: 'บ้านพัก' },
  { value: 'hut', label: 'ที่พักบนเขา' },
  { value: 'camp', label: 'กางเต็นท์' },
  { value: 'boat', label: 'นอนบนเรือ' },
  { value: 'vehicle', label: 'นอนบนรถ' },
  { value: 'other', label: 'อื่น ๆ' },
];

/** ประเภทที่ไม่ต้องมีชื่อก็ถือว่าบอกครบแล้ว */
const NAMELESS_KINDS = ['camp', 'boat', 'vehicle'];

function emptyNight() {
  return { kind: '', name: '', standard: '', area: '', similar: false, map_url: '', image: '', note: '' };
}

export function emptyLodgingPlan(nights = 1) {
  const count = Math.min(MAX_NIGHTS, Math.max(1, Number(nights) || 1));
  return { nights: Array.from({ length: count }, emptyNight), note: '' };
}

/** ค่าจาก API → ค่าในฟอร์ม (null = ยังไม่ระบุ / ใช้ของทริป) */
export function cloneLodgingPlan(plan) {
  if (!plan || !Array.isArray(plan.nights) || !plan.nights.length) return null;
  return {
    nights: plan.nights.map((night) => {
      const row = emptyNight();
      Object.keys(row).forEach((key) => { row[key] = night?.[key] ?? row[key]; });
      row.similar = !!night?.similar;
      return row;
    }),
    note: plan.note || '',
  };
}

/** ค่าในฟอร์ม → payload (คืนที่ยังว่างส่งไปด้วย ไม่งั้นเลขคืนเลื่อน) */
export function buildLodgingPlanPayload(plan) {
  if (!plan) return null;
  const text = (value) => String(value || '').trim();
  return {
    nights: (plan.nights || []).map((night) => ({
      kind: night.kind || null,
      name: text(night.name),
      standard: text(night.standard),
      area: text(night.area),
      similar: !!night.similar,
      map_url: text(night.map_url) || null,
      image: night.image || null,
      note: text(night.note),
    })),
    note: text(plan.note),
  };
}
</script>

<style scoped>
.lodging-toggle { display: inline-flex; align-items: center; gap: 10px; font-weight: 800; color: #1f2937; cursor: pointer; user-select: none; }
.lodging-toggle input { width: 18px; height: 18px; accent-color: var(--color-primary); }
.lodging-off-hint { margin-top: 8px; font-size: 13px; color: #6b7280; }
.lodging-warning { display: flex; gap: 8px; align-items: flex-start; margin: 14px 0 0; padding: 10px 12px; border-radius: 12px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 13px; font-weight: 700; }
.lodging-warning .material-symbols-rounded { font-size: 18px; }
.lodging-nights { display: flex; flex-direction: column; gap: 12px; margin-top: 14px; }
.lodging-night { padding: 14px; border: 1px solid #e5e7eb; border-radius: 14px; background: #f9fafb; }
.lodging-night-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 12px; color: #111827; }
.lodging-badge { padding: 2px 8px; border-radius: 8px; background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 700; }
.lodging-spacer { flex: 1; }
.lodging-same { display: inline-flex; align-items: center; gap: 4px; padding: 7px 10px; border-radius: 10px; border: 1px solid #e5e7eb; background: #fff; color: #374151; font-size: 12px; font-weight: 800; cursor: pointer; }
.lodging-same .material-symbols-rounded { font-size: 16px; }
.lodging-remove { width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; border: 1px solid #fecaca; background: #fff; color: #dc2626; cursor: pointer; }
.lodging-remove .material-symbols-rounded { font-size: 18px; }
.lodging-body { display: grid; grid-template-columns: 148px minmax(0, 1fr); gap: 14px; }
.lodging-photo { display: flex; flex-direction: column; gap: 6px; }
.lodging-photo img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 10px; background: #e5e7eb; }
.lodging-photo-btn { display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 40px; padding: 8px; border-radius: 10px; border: 1px dashed #9ca3af; background: #fff; color: #374151; font-size: 12px; font-weight: 800; cursor: pointer; text-align: center; }
.lodging-photo-btn.is-busy { opacity: .6; cursor: progress; }
.lodging-photo-btn .material-symbols-rounded { font-size: 18px; }
.lodging-photo-btn input { position: absolute; width: 1px; height: 1px; opacity: 0; }
.lodging-photo-btn:focus-within { outline: 2px solid var(--color-accent); outline-offset: 2px; }
.lodging-photo-clear { border: 0; background: none; color: #dc2626; font-size: 12px; font-weight: 700; cursor: pointer; }
.lodging-fields { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
.lodging-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.lodging-field--wide { grid-column: span 2; }
.lodging-field label { font-size: 12px; font-weight: 800; color: #6b7280; }
.lodging-field input, .lodging-field select { width: 100%; padding: 8px 10px; border-radius: 10px; border: 1px solid #e5e7eb; background: #fff; font-size: 14px; }
.lodging-field input:focus, .lodging-field select:focus { outline: none; border-color: var(--color-accent); }
.lodging-similar { grid-column: 1 / -1; display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #374151; cursor: pointer; }
.lodging-similar input { width: 16px; height: 16px; accent-color: var(--color-primary); flex-shrink: 0; }
.lodging-add { align-self: flex-start; display: inline-flex; align-items: center; gap: 4px; padding: 8px 12px; border-radius: 10px; border: 1px dashed #93c5fd; background: #eff6ff; color: #1d4ed8; font-size: 13px; font-weight: 800; cursor: pointer; }
.lodging-add .material-symbols-rounded { font-size: 18px; }
.lodging-law { margin-top: 12px; font-size: 12px; line-height: 1.6; color: #6b7280; }
@media (max-width: 760px) {
  .lodging-body { grid-template-columns: minmax(0, 1fr); }
  .lodging-fields { grid-template-columns: minmax(0, 1fr); }
  .lodging-field--wide { grid-column: auto; }
  .lodging-photo img { max-width: 220px; }
}
</style>
