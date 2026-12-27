<template>
  <div class="tl-panel">
    <div class="tl-head">
      <div>
        <h3 class="tl-title"><span class="material-symbols-rounded">menu_book</span> บทเรียน</h3>
        <p class="tl-sub">
          สิ่งที่ทีมรอบก่อนเจอและอยากบอกทีมรอบหน้า — ขึ้นในบรีฟก่อนเดินทางของสตาฟ ไม่เกิน {{ BRIEF_LIMIT }} ข้อ
          (ข้อที่ปักหมุดขึ้นก่อน) ลูกค้าไม่เห็น
        </p>
      </div>
      <button type="button" class="tl-btn ghost" :disabled="loading" @click="load()">
        <span class="material-symbols-rounded" :class="{ 'animate-spin': loading }">refresh</span> รีเฟรช
      </button>
    </div>

    <form class="tl-form" @submit.prevent="add()">
      <select v-model="draft.category" class="tl-select" aria-label="หมวด">
        <option v-for="c in CATEGORIES" :key="c.value" :value="c.value">{{ c.label }}</option>
      </select>
      <div class="tl-field">
        <textarea
          v-model="draft.body"
          class="tl-input"
          rows="2"
          :maxlength="MAX_LENGTH"
          aria-label="บทเรียน"
          placeholder="เช่น ลานจอดเต็มก่อนตี 5 ให้จอดฝั่งวัดแทน"
        ></textarea>
        <p class="tl-hint"><span>อย่าใส่ชื่อหรืออาการของลูกค้า</span><span>{{ draft.body.length }}/{{ MAX_LENGTH }}</span></p>
      </div>
      <button type="submit" class="tl-btn" :disabled="adding || !draft.body.trim()">
        <span class="material-symbols-rounded">add</span> เพิ่ม
      </button>
    </form>

    <div v-if="error" class="tl-error"><span class="material-symbols-rounded">error</span> {{ error }}</div>

    <p v-if="loaded && !lessons.length" class="tl-empty">ยังไม่มีบทเรียนของทริปนี้</p>

    <ul v-if="lessons.length" class="tl-list">
      <li v-for="lesson in lessons" :key="lesson.id" :class="['tl-row', { hidden: lesson.is_hidden }]">
        <form v-if="editing?.id === lesson.id" class="tl-form" @submit.prevent="saveEdit()">
          <select v-model="editing.category" class="tl-select" aria-label="หมวด">
            <option v-for="c in CATEGORIES" :key="c.value" :value="c.value">{{ c.label }}</option>
          </select>
          <div class="tl-field">
            <textarea v-model="editing.body" class="tl-input" rows="2" :maxlength="MAX_LENGTH" aria-label="แก้บทเรียน"></textarea>
            <p class="tl-hint"><span>อย่าใส่ชื่อหรืออาการของลูกค้า</span><span>{{ editing.body.length }}/{{ MAX_LENGTH }}</span></p>
          </div>
          <div class="tl-actions">
            <button type="submit" class="tl-btn" :disabled="busyId === lesson.id || !editing.body.trim()">บันทึก</button>
            <button type="button" class="tl-btn ghost" @click="editing = null">ยกเลิก</button>
          </div>
        </form>

        <template v-else>
          <div class="tl-content">
            <p class="tl-body">{{ lesson.body }}</p>
            <p class="tl-meta">
              <span class="tl-tag">{{ categoryLabel(lesson.category) }}</span>
              <span v-if="lesson.is_pinned" class="tl-tag pin">ปักหมุด</span>
              <span v-if="lesson.is_hidden" class="tl-tag">ซ่อนอยู่</span>
              <span>ยืนยันล่าสุด {{ formatDate(lesson.confirmed_on) }}</span>
              <span v-if="lesson.created_by_name">โดย {{ lesson.created_by_name }}</span>
            </p>
          </div>
          <div class="tl-actions">
            <button
              type="button"
              :class="['tl-icon', { on: lesson.is_pinned }]"
              :disabled="busyId === lesson.id"
              :title="lesson.is_pinned ? 'เลิกปักหมุด' : 'ปักหมุด'"
              :aria-label="lesson.is_pinned ? 'เลิกปักหมุด' : 'ปักหมุด'"
              @click="update(lesson, { is_pinned: !lesson.is_pinned })"
            >
              <span class="material-symbols-rounded">push_pin</span>
            </button>
            <button type="button" class="tl-icon" title="แก้ไข" aria-label="แก้ไข" @click="startEdit(lesson)">
              <span class="material-symbols-rounded">edit</span>
            </button>
            <button
              type="button"
              class="tl-icon"
              :disabled="busyId === lesson.id"
              :title="lesson.is_hidden ? 'แสดงในบรีฟ' : 'ซ่อนจากบรีฟ'"
              :aria-label="lesson.is_hidden ? 'แสดงในบรีฟ' : 'ซ่อนจากบรีฟ'"
              @click="update(lesson, { is_hidden: !lesson.is_hidden })"
            >
              <span class="material-symbols-rounded">{{ lesson.is_hidden ? 'visibility' : 'visibility_off' }}</span>
            </button>
          </div>
        </template>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../lib/axios';
import { apiErrorMessage } from '../lib/apiError';
import { useToast } from '../lib/toast';

// ต้องตรงกับ TripLesson (CATEGORIES, MAX_LENGTH, BRIEF_LIMIT)
const CATEGORIES = [
  { value: 'pickup', label: 'จุดรับ' },
  { value: 'route', label: 'เส้นทาง' },
  { value: 'stay', label: 'ที่พัก' },
  { value: 'food', label: 'อาหาร' },
  { value: 'other', label: 'อื่น ๆ' },
];
const MAX_LENGTH = 200;
const BRIEF_LIMIT = 5;

const props = defineProps({
  tripId: { type: Number, required: true },
});

const toast = useToast();
const lessons = ref([]);
const loading = ref(false);
const loaded = ref(false);
const adding = ref(false);
const busyId = ref(null);
const error = ref('');
const editing = ref(null);
const draft = ref({ category: 'pickup', body: '' });

const listUrl = () => `/admin/trips/${props.tripId}/lessons`;

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const res = await api.get(listUrl());
    lessons.value = res.data.data;
    loaded.value = true;
  } catch (e) {
    error.value = apiErrorMessage(e, 'โหลดบทเรียนไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

async function add() {
  adding.value = true;
  try {
    const res = await api.post(listUrl(), { category: draft.value.category, body: draft.value.body.trim() });
    draft.value.body = '';
    toast.success(res.data.message || 'เพิ่มบทเรียนแล้ว');
    await load();
  } catch (e) {
    toast.error(apiErrorMessage(e, 'เพิ่มบทเรียนไม่สำเร็จ'));
  } finally {
    adding.value = false;
  }
}

// โหลดใหม่ทุกครั้ง ให้ลำดับ (ปักหมุดก่อน ที่ซ่อนท้ายสุด) มาจากเซิร์ฟเวอร์ที่เดียว
async function update(lesson, changes) {
  busyId.value = lesson.id;
  try {
    const res = await api.put(`/admin/trip-lessons/${lesson.id}`, changes);
    toast.success(res.data.message || 'บันทึกบทเรียนแล้ว');
    await load();
    return true;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกบทเรียนไม่สำเร็จ'));
    return false;
  } finally {
    busyId.value = null;
  }
}

function startEdit(lesson) {
  editing.value = { id: lesson.id, category: lesson.category, body: lesson.body };
}

async function saveEdit() {
  const { id, category, body } = editing.value;
  if (await update({ id }, { category, body: body.trim() })) editing.value = null;
}

function categoryLabel(value) {
  return CATEGORIES.find((c) => c.value === value)?.label || value;
}

function formatDate(day) {
  if (!day) return '-';
  return new Date(`${day}T12:00:00+07:00`).toLocaleDateString('th-TH', { dateStyle: 'medium', timeZone: 'Asia/Bangkok' });
}

onMounted(load);
</script>

<style scoped>
.tl-panel { display: flex; flex-direction: column; gap: 16px; }
.tl-head { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
.tl-title { display: flex; align-items: center; gap: 8px; font-size: 20px; font-weight: 700; color: #111827; margin: 0; }
.tl-title .material-symbols-rounded { color: var(--color-accent); }
.tl-sub { margin: 4px 0 0; font-size: 14px; color: #6b7280; max-width: 680px; line-height: 1.5; }
.tl-form { display: flex; gap: 10px; align-items: flex-start; width: 100%; }
.tl-field { flex: 1; min-width: 0; }
.tl-select, .tl-input {
  border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; color: #111827;
  font: inherit; font-size: 15px; padding: 9px 12px;
}
.tl-select { flex: 0 0 130px; width: 130px; height: 42px; }
.tl-input { display: block; width: 100%; resize: vertical; line-height: 1.5; }
.tl-select:focus, .tl-input:focus { outline: 2px solid var(--color-accent); outline-offset: -1px; }
.tl-hint { display: flex; justify-content: space-between; gap: 12px; margin: 4px 0 0; font-size: 13px; color: #6b7280; }
.tl-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 42px; padding: 0 14px;
  border-radius: 10px; border: 1px solid var(--color-accent); background: var(--color-accent); color: #fff;
  font-size: 15px; font-weight: 600; cursor: pointer; white-space: nowrap;
}
.tl-btn .material-symbols-rounded { font-size: 18px; }
.tl-btn.ghost { background: #fff; color: #374151; border-color: #e5e7eb; }
.tl-btn:disabled, .tl-icon:disabled { opacity: .55; cursor: default; }
.tl-error { display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-radius: 10px; font-size: 14px; background: #fef2f2; color: #b91c1c; }
.tl-empty { color: #6b7280; font-size: 14px; padding: 8px 0; margin: 0; }
.tl-list { list-style: none; margin: 0; padding: 0; border: 1px solid #e5e7eb; border-radius: 12px; }
.tl-row { display: flex; gap: 12px; align-items: flex-start; padding: 14px 16px; }
.tl-row + .tl-row { border-top: 1px solid #e5e7eb; }
.tl-row.hidden .tl-body { color: #9ca3af; }
.tl-content { flex: 1; min-width: 0; }
.tl-body { margin: 0; font-size: 15px; color: #111827; line-height: 1.5; overflow-wrap: anywhere; white-space: pre-line; }
.tl-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; margin: 6px 0 0; font-size: 13px; color: #6b7280; }
.tl-tag { padding: 1px 8px; border-radius: 6px; background: #f3f4f6; color: #4b5563; font-weight: 600; }
.tl-tag.pin { background: #ecfdf5; color: #047857; }
.tl-actions { display: flex; gap: 6px; }
.tl-icon {
  display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px;
  border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; color: #4b5563; cursor: pointer;
}
.tl-icon .material-symbols-rounded { font-size: 20px; }
.tl-icon.on { color: #047857; border-color: #047857; }
@media (max-width: 720px) {
  .tl-form { flex-direction: column; align-items: stretch; }
  .tl-select { flex: none; width: 100%; }
  .tl-field { width: 100%; }
  .tl-row { flex-direction: column; }
}
</style>
