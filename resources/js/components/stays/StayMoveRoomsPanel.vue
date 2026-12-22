<template>
  <div class="mv">
    <p class="mv__head">
      <span class="material-symbols-rounded">swap_horiz</span>
      ย้ายแขกไปห้องอื่น <span class="mv__hint">เลือก {{ units }} ห้อง · ห้องลายเทามีแขกอื่นหรือปิดอยู่</span>
    </p>
    <p v-if="loading" class="mv__hint">กำลังโหลดห้อง…</p>
    <template v-else>
      <div class="mv__rooms">
        <button
          v-for="r in options"
          :key="r.id"
          type="button"
          class="mv__room"
          :class="{ 'is-on': chosen.includes(r.id), 'is-taken': r.status !== 'free', 'is-current': r.current }"
          :disabled="r.status !== 'free' || busy"
          @click="toggle(r.id)"
        >
          {{ r.name }}<small v-if="r.current"> (ตอนนี้)</small><small v-else-if="r.status === 'booked'"> มีแขก</small><small v-else-if="r.status === 'closed'"> ปิด</small>
        </button>
      </div>
      <div class="mv__actions">
        <button type="button" class="mv__btn mv__btn--ghost" :disabled="busy" @click="emit('close')">ยกเลิก</button>
        <button type="button" class="mv__btn" :disabled="busy || chosen.length !== units || !changed" @click="submit">
          {{ busy ? 'กำลังย้าย…' : 'ย้ายห้อง' }}
        </button>
      </div>
      <p v-if="error" class="mv__error">{{ error }}</p>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiErrorMessage } from '../../lib/apiError';

/**
 * ย้ายแขกไปห้องอื่นของแบบเดียวกันบนผัง — ใช้ทั้งหลังบ้านและหน้าเจ้าของที่พัก
 * load()      คืน [{ id, name, status: free|booked|closed, current }]
 * move(ids)   เรียก endpoint move-rooms แล้วคืนผล (โยน error ที่มี response.data.message)
 */
const props = defineProps({
  units: { type: Number, required: true },
  load: { type: Function, required: true },
  move: { type: Function, required: true },
});
const emit = defineEmits(['close', 'moved']);

const loading = ref(true);
const busy = ref(false);
const error = ref('');
const options = ref([]);
const chosen = ref([]);

const current = computed(() => options.value.filter(r => r.current).map(r => r.id).sort().join());
const changed = computed(() => [...chosen.value].sort().join() !== current.value);

onMounted(async () => {
  try {
    options.value = await props.load();
    chosen.value = options.value.filter(r => r.current).map(r => r.id);
  } catch (err) {
    error.value = apiErrorMessage(err, 'โหลดห้องไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
});

function toggle(id) {
  if (chosen.value.includes(id)) {
    chosen.value = chosen.value.filter(x => x !== id);
  } else if (props.units === 1) {
    chosen.value = [id];
  } else if (chosen.value.length < props.units) {
    chosen.value = [...chosen.value, id];
  }
}

async function submit() {
  busy.value = true;
  error.value = '';
  try {
    const result = await props.move(chosen.value);
    emit('moved', result);
  } catch (err) {
    error.value = apiErrorMessage(err, 'ย้ายห้องไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.mv { margin-top: 10px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fafaf9; }
.mv__head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-weight: 700; font-size: 14px; color: #1f2937; }
.mv__head .material-symbols-rounded { font-size: 18px; }
.mv__hint { font-weight: 400; font-size: 12.5px; color: #6b7280; }
.mv__rooms { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
.mv__room { padding: 6px 12px; border-radius: 999px; border: 1.5px solid #d1d5db; background: #fff; font-size: 13.5px; font-weight: 600; color: #1f2937; cursor: pointer; }
.mv__room small { font-weight: 400; color: #6b7280; }
.mv__room.is-current { border-style: dashed; }
.mv__room.is-on { border-color: var(--color-accent, #2f6f5e); background: var(--color-accent, #2f6f5e); color: #fff; }
.mv__room.is-on small { color: rgba(255, 255, 255, 0.85); }
.mv__room.is-taken { background: repeating-linear-gradient(135deg, #f1f0ee 0 5px, #e6e4e0 5px 10px); color: #9ca3af; cursor: not-allowed; }
.mv__actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; }
.mv__btn { padding: 7px 16px; border-radius: 10px; border: 0; background: var(--color-accent, #2f6f5e); color: #fff; font-weight: 700; font-size: 13.5px; cursor: pointer; }
.mv__btn:disabled { opacity: 0.5; cursor: not-allowed; }
.mv__btn--ghost { background: #fff; color: #374151; border: 1px solid #d1d5db; }
.mv__error { margin-top: 8px; font-size: 13px; font-weight: 600; color: #dc2626; }
</style>
