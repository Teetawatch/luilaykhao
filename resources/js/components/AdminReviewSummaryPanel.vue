<template>
  <div class="rs-panel">
    <div class="rs-head">
      <div>
        <h3 class="rs-title"><span class="material-symbols-rounded">auto_awesome</span> สรุปรีวิวด้วย AI</h3>
        <p class="rs-sub">
          ขึ้นหน้าทริป (เว็บ + แอป) แบบ "ลูกค้าชม / ลูกค้าติ" — ระบบสรุปใหม่เองวันละไม่เกินครั้งเมื่อมีรีวิวเปลี่ยน
          ใช้เฉพาะรีวิวที่อนุมัติแล้ว และขึ้นเฉพาะเรื่องที่ลูกค้าพูดถึงตั้งแต่ 2 รีวิว
        </p>
      </div>
      <div class="rs-actions">
        <button type="button" class="rs-btn ghost" :disabled="loading" @click="load()">
          <span class="material-symbols-rounded" :class="{ 'animate-spin': loading }">refresh</span> รีเฟรช
        </button>
        <button
          v-if="data?.enabled && data.eligible_reviews >= data.min_reviews"
          type="button"
          class="rs-btn"
          :disabled="working"
          @click="regenerate()"
        >
          <span class="material-symbols-rounded" :class="{ 'animate-spin': working }">{{ working ? 'progress_activity' : 'auto_awesome' }}</span>
          {{ data.summary ? 'สรุปใหม่ตอนนี้' : 'สรุปตอนนี้' }}
        </button>
      </div>
    </div>

    <div v-if="error" class="rs-msg error"><span class="material-symbols-rounded">error</span> {{ error }}</div>
    <div v-if="notice" class="rs-msg"><span class="material-symbols-rounded">check_circle</span> {{ notice }}</div>

    <template v-if="data">
      <div v-if="!data.enabled" class="rs-msg warn">
        <span class="material-symbols-rounded">key_off</span>
        ปิดอยู่ (REVIEW_SUMMARY_ENABLED) หรือยังไม่ได้ตั้งค่า ANTHROPIC_API_KEY บนเซิร์ฟเวอร์
      </div>

      <p v-if="!data.summary" class="rs-empty">
        <template v-if="data.eligible_reviews < data.min_reviews">
          มีรีวิวที่มีข้อความ {{ data.eligible_reviews }} รีวิว — ต้องมีอย่างน้อย {{ data.min_reviews }} รีวิวถึงจะสรุปได้
        </template>
        <template v-else>ยังไม่ได้สรุป — ระบบจะสรุปให้ในรอบชั่วโมงถัดไป หรือกด "สรุปตอนนี้"</template>
      </p>

      <div v-else class="rs-card">
        <div class="rs-meta">
          <span :class="['rs-pill', data.summary.is_hidden ? 'off' : 'on']">
            {{ data.summary.is_hidden ? 'ซ่อนจากหน้าทริป' : 'แสดงบนหน้าทริป' }}
          </span>
          <span>สรุปจาก {{ data.summary.review_count }} รีวิว · {{ formatDate(data.summary.generated_at) }}</span>
          <label class="rs-toggle">
            <input type="checkbox" :checked="data.summary.is_hidden" :disabled="working" @change="setHidden($event.target.checked)" />
            ซ่อนจากลูกค้า
          </label>
        </div>

        <p v-if="data.summary.view?.headline" class="rs-headline">{{ data.summary.view.headline }}</p>
        <p v-if="!data.summary.view" class="rs-empty">AI ไม่พบเรื่องที่ลูกค้าพูดถึงซ้ำกันพอ — หน้าทริปจึงไม่แสดงการ์ดนี้</p>

        <div class="rs-cols">
          <div>
            <p class="rs-label good">ลูกค้าชม</p>
            <ul class="rs-list">
              <li v-for="t in rawThemes('praise')" :key="`p-${t.th}`" :class="{ dim: t.mentions < 2 }">
                <span>{{ t.th }}</span>
                <small>{{ t.en }} · {{ t.mentions }} รีวิว</small>
              </li>
              <li v-if="!rawThemes('praise').length" class="dim">—</li>
            </ul>
          </div>
          <div>
            <p class="rs-label warn">ลูกค้าติ</p>
            <ul class="rs-list">
              <li v-for="t in rawThemes('critique')" :key="`c-${t.th}`" :class="{ dim: t.mentions < 2 }">
                <span>{{ t.th }}</span>
                <small>{{ t.en }} · {{ t.mentions }} รีวิว</small>
              </li>
              <li v-if="!rawThemes('critique').length" class="dim">—</li>
            </ul>
          </div>
        </div>
        <p class="rs-foot">หัวข้อสีจาง = มีคนพูดถึงรีวิวเดียว ไม่ขึ้นหน้าทริป</p>
      </div>
    </template>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../lib/axios';
import { apiErrorMessage } from '../lib/apiError';

const props = defineProps({
  tripId: { type: Number, required: true },
});

const data = ref(null);
const loading = ref(false);
const working = ref(false);
const error = ref('');
const notice = ref('');

const url = () => `/admin/trips/${props.tripId}/review-summary`;

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const res = await api.get(url());
    data.value = res.data.data;
  } catch (e) {
    error.value = apiErrorMessage(e, 'โหลดสรุปรีวิวไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

async function regenerate() {
  working.value = true;
  error.value = '';
  notice.value = '';
  try {
    const res = await api.post(`${url()}/regenerate`);
    data.value = res.data.data;
    notice.value = res.data.message || 'สรุปรีวิวใหม่แล้ว';
  } catch (e) {
    error.value = apiErrorMessage(e, 'สรุปรีวิวไม่สำเร็จ');
  } finally {
    working.value = false;
  }
}

async function setHidden(hidden) {
  working.value = true;
  error.value = '';
  notice.value = '';
  try {
    const res = await api.put(url(), { hidden });
    data.value = res.data.data;
    notice.value = res.data.message || '';
  } catch (e) {
    error.value = apiErrorMessage(e, 'บันทึกไม่สำเร็จ');
  } finally {
    working.value = false;
  }
}

function rawThemes(key) {
  return [...(data.value?.summary?.content?.[key] || [])].sort((a, b) => (b.mentions || 0) - (a.mentions || 0));
}

function formatDate(iso) {
  if (!iso) return '-';
  return new Date(iso).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Bangkok' });
}

onMounted(load);
</script>

<style scoped>
.rs-panel { display: flex; flex-direction: column; gap: 16px; }
.rs-head { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
.rs-title { display: flex; align-items: center; gap: 8px; font-size: 20px; font-weight: 700; color: #111827; margin: 0; }
.rs-title .material-symbols-rounded { color: var(--color-accent); }
.rs-sub { margin: 4px 0 0; font-size: 14px; color: #6b7280; max-width: 680px; line-height: 1.5; }
.rs-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.rs-btn {
  display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 10px;
  border: 1px solid var(--color-accent); background: var(--color-accent); color: #fff;
  font-size: 15px; font-weight: 600; cursor: pointer;
}
.rs-btn .material-symbols-rounded { font-size: 18px; }
.rs-btn.ghost { background: #fff; color: #374151; border-color: #e5e7eb; }
.rs-btn:disabled { opacity: .55; cursor: default; }
.rs-msg { display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-radius: 10px; font-size: 14px; background: #ecfdf5; color: #047857; }
.rs-msg.error { background: #fef2f2; color: #b91c1c; }
.rs-msg.warn { background: #fffbeb; color: #92400e; }
.rs-msg .material-symbols-rounded { font-size: 18px; }
.rs-empty { color: #6b7280; font-size: 14px; padding: 16px 0; margin: 0; }
.rs-card { border: 1px solid #e5e7eb; border-radius: 14px; background: #fff; padding: 16px; display: flex; flex-direction: column; gap: 14px; }
.rs-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; font-size: 14px; color: #6b7280; }
.rs-pill { padding: 3px 10px; border-radius: 999px; font-size: 13px; font-weight: 600; }
.rs-pill.on { background: #ecfdf5; color: #047857; }
.rs-pill.off { background: #f3f4f6; color: #4b5563; }
.rs-toggle { display: inline-flex; align-items: center; gap: 6px; margin-left: auto; color: #374151; cursor: pointer; }
.rs-headline { margin: 0; font-size: 16px; font-weight: 600; color: #111827; line-height: 1.5; }
.rs-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.rs-label { margin: 0 0 6px; font-size: 14px; font-weight: 700; }
.rs-label.good { color: #047857; }
.rs-label.warn { color: #92400e; }
.rs-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.rs-list li { display: flex; flex-direction: column; padding: 8px 10px; border-radius: 10px; background: #f9fafb; font-size: 15px; color: #111827; }
.rs-list li small { font-size: 12px; color: #6b7280; }
.rs-list li.dim { opacity: .5; }
.rs-foot { margin: 0; font-size: 12px; color: #9ca3af; }
@media (max-width: 720px) {
  .rs-cols { grid-template-columns: 1fr; }
  .rs-toggle { margin-left: 0; }
}
</style>
