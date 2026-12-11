<template>
  <!--
    น้ำดื่มที่แจก (App\Support\TripWaterPlan) — ใช้ทั้งหน้าแก้ทริป (ค่าเริ่มต้น) และ
    ฟอร์มรอบ (แก้ทับเฉพาะรอบ) v-model = { handouts, refill, bring_ml, note } | null
  -->
  <div class="water-editor">
    <label class="water-toggle">
      <input type="checkbox" :checked="!!modelValue" @change="toggle($event.target.checked)" />
      <span>{{ toggleLabel }}</span>
    </label>
    <p v-if="!modelValue" class="water-off-hint">{{ offHint }}</p>

    <template v-if="modelValue">
      <div class="water-preview">
        <span class="water-preview-label">ลูกค้าจะเห็น</span>
        <span class="water-preview-value">{{ summary }}</span>
        <span class="water-preview-notice">{{ notice }}</span>
      </div>

      <div class="water-rows">
        <div v-for="(row, idx) in modelValue.handouts" :key="idx" class="water-row">
          <div class="water-field water-field--when">
            <label>แจกตอนไหน</label>
            <input v-model="row.when" maxlength="80" placeholder="เช่น ตอนขึ้นรถ" :list="`water-when-${uid}`" />
          </div>
          <div class="water-field water-field--num">
            <label>คนละกี่ขวด</label>
            <input v-model.number="row.bottles" type="number" min="1" max="20" inputmode="numeric" />
          </div>
          <div class="water-field water-field--num">
            <label>ขวดละ (ml)</label>
            <input v-model.number="row.ml" type="number" min="100" max="6000" step="50" inputmode="numeric" :list="`water-ml-${uid}`" />
          </div>
          <button type="button" class="water-remove" title="ลบแถวนี้" @click="removeRow(idx)">
            <span class="material-symbols-rounded">delete</span>
          </button>
        </div>
        <datalist :id="`water-when-${uid}`">
          <option v-for="w in whenPresets" :key="w" :value="w" />
        </datalist>
        <datalist :id="`water-ml-${uid}`">
          <option v-for="ml in sizePresets" :key="ml" :value="ml" />
        </datalist>
        <p v-if="!modelValue.handouts.length" class="water-empty">
          ไม่มีแถว = บอกลูกค้าว่า "ทริปนี้ไม่ได้แจกน้ำดื่ม กรุณาเตรียมมาเอง"
        </p>
        <button v-if="modelValue.handouts.length < 10" type="button" class="water-add" @click="addRow">
          <span class="material-symbols-rounded">add</span> เพิ่มช่วงที่แจก
        </button>
      </div>

      <div class="water-extra">
        <div class="water-field">
          <label>เติมน้ำระหว่างทริป</label>
          <select v-model="modelValue.refill">
            <option value="">ไม่ระบุ</option>
            <option value="available">มีจุดให้เติมน้ำ</option>
            <option value="none">ไม่มีจุดเติมน้ำ</option>
          </select>
        </div>
        <div class="water-field">
          <label>แนะนำให้พกเพิ่มเอง (ml)</label>
          <input v-model.number="modelValue.bring_ml" type="number" min="0" max="10000" step="250" placeholder="เช่น 1000" inputmode="numeric" />
        </div>
      </div>

      <div class="water-field mt-3">
        <label>หมายเหตุเรื่องน้ำ (ไม่บังคับ)</label>
        <input v-model="modelValue.note" maxlength="300" placeholder="เช่น ขวดเปล่าเก็บใส่ถุงขยะบนรถ" />
      </div>
    </template>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  modelValue: { type: Object, default: null },
  toggleLabel: { type: String, default: 'ระบุน้ำดื่มที่แจก' },
  offHint: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);

const uid = Math.random().toString(36).slice(2, 8);
const whenPresets = ['ตอนขึ้นรถ', 'ก่อนเริ่มเดิน', 'พร้อมอาหารกลางวัน', 'ถึงที่พัก/แคมป์', 'ทุกเช้า', 'ขากลับ'];
const sizePresets = [330, 500, 600, 750, 1000, 1500];

function toggle(on) {
  emit('update:modelValue', on ? emptyWaterPlan() : null);
}

function addRow() {
  props.modelValue.handouts.push({ when: '', bottles: 1, ml: 600 });
}

function removeRow(idx) {
  props.modelValue.handouts.splice(idx, 1);
}

// ตัวอย่างคำที่ลูกค้าจะเห็น — คำจริงสร้างที่เซิร์ฟเวอร์ (TripWaterPlan::present) ต้องพูดเหมือนกัน
const valid = computed(() => (props.modelValue?.handouts || [])
  .map((row) => ({ bottles: Number(row.bottles) || 0, ml: Number(row.ml) || 0 }))
  .filter((row) => row.bottles > 0 && row.ml > 0));

const summary = computed(() => {
  const rows = valid.value;
  const bottles = rows.reduce((sum, row) => sum + row.bottles, 0);
  if (!bottles) return 'ไม่มีน้ำดื่มแจก — กรุณาเตรียมมาเอง';
  const sizes = [...new Set(rows.map((row) => row.ml))];
  const total = rows.reduce((sum, row) => sum + row.bottles * row.ml, 0);
  return `แจกน้ำดื่มคนละ ${bottles} ขวด · ${sizes.length === 1 ? `ขวดละ ${sizeLabel(sizes[0])}` : `รวม ${sizeLabel(total)}`}`;
});

const notice = computed(() => (valid.value.length
  ? 'แจกตามจำนวนนี้เท่านั้น ไม่ได้มีให้ไม่จำกัด'
  : 'ทริปนี้ไม่ได้แจกน้ำดื่ม กรุณาเตรียมมาเอง'));

function sizeLabel(ml) {
  if (ml < 1000) return `${ml} ml`;
  return `${Number((ml / 1000).toFixed(2))} ลิตร`;
}
</script>

<script>
export function emptyWaterPlan() {
  return { handouts: [{ when: 'ตอนขึ้นรถ', bottles: 1, ml: 600 }], refill: '', bring_ml: null, note: '' };
}

/** ค่าจาก API → ค่าในฟอร์ม (null = ยังไม่ระบุ / ใช้ของทริป) */
export function cloneWaterPlan(plan) {
  if (!plan || !Array.isArray(plan.handouts)) return null;
  return {
    handouts: plan.handouts.map((row) => ({ when: row?.when || '', bottles: Number(row?.bottles) || 1, ml: Number(row?.ml) || 600 })),
    refill: plan.refill || '',
    bring_ml: plan.bring_ml ?? null,
    note: plan.note || '',
  };
}

/** ค่าในฟอร์ม → payload (แถวที่ไม่มีตัวเลขถูกตัดทิ้ง) */
export function buildWaterPlanPayload(plan) {
  if (!plan) return null;
  const bring = Number(plan.bring_ml);
  return {
    handouts: (plan.handouts || [])
      .map((row) => ({ when: String(row.when || '').trim(), bottles: Math.round(Number(row.bottles)), ml: Math.round(Number(row.ml)) }))
      .filter((row) => row.bottles >= 1 && row.ml >= 100),
    refill: plan.refill || null,
    bring_ml: Number.isFinite(bring) && bring > 0 ? Math.round(bring) : null,
    note: String(plan.note || '').trim(),
  };
}
</script>

<style scoped>
.water-toggle { display: inline-flex; align-items: center; gap: 10px; font-weight: 800; color: #1f2937; cursor: pointer; user-select: none; }
.water-toggle input { width: 18px; height: 18px; accent-color: var(--color-primary); }
.water-off-hint { margin-top: 8px; font-size: 13px; color: #6b7280; }
.water-preview { display: flex; flex-direction: column; gap: 2px; margin: 16px 0 12px; }
.water-preview-label { font-size: 11px; font-weight: 800; color: #9ca3af; letter-spacing: .04em; }
.water-preview-value { font-size: 16px; font-weight: 900; color: #075985; }
.water-preview-notice { font-size: 12px; font-weight: 700; color: #b45309; }
.water-rows { display: flex; flex-direction: column; gap: 8px; }
.water-row { display: grid; grid-template-columns: minmax(0, 1fr) 110px 120px 36px; gap: 8px; align-items: end; padding: 10px; border: 1px solid #e5e7eb; border-radius: 14px; background: #f9fafb; }
.water-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.water-field label { font-size: 12px; font-weight: 800; color: #6b7280; }
.water-field input, .water-field select { width: 100%; padding: 8px 10px; border-radius: 10px; border: 1px solid #e5e7eb; background: #fff; font-size: 14px; }
.water-field input:focus, .water-field select:focus { outline: none; border-color: var(--color-accent); }
.water-remove { width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; border: 1px solid #fecaca; background: #fff; color: #dc2626; cursor: pointer; }
.water-remove .material-symbols-rounded { font-size: 18px; }
.water-add { align-self: flex-start; display: inline-flex; align-items: center; gap: 4px; padding: 8px 12px; border-radius: 10px; border: 1px dashed #93c5fd; background: #eff6ff; color: #1d4ed8; font-size: 13px; font-weight: 800; cursor: pointer; }
.water-add .material-symbols-rounded { font-size: 18px; }
.water-empty { font-size: 13px; font-weight: 700; color: #92400e; }
.water-extra { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 12px; }
@media (max-width: 640px) {
  .water-row { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 36px; }
  .water-field--when { grid-column: 1 / -1; }
  .water-extra { grid-template-columns: minmax(0, 1fr); }
}
</style>
