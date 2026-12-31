<template>
  <div>
    <div class="tp-card">
      <h3>เพิ่มเอกสาร</h3>
      <p class="tp-hint">
        เลือกได้หลายไฟล์พร้อมกัน ระบบเดาเจ้าของจากชื่อไฟล์ให้ ตรวจอีกครั้งก่อนบันทึก
        ลูกค้าเห็นเฉพาะของตัวเอง ส่วนไฟล์ "ทั้งรอบ" ทุกคนเห็น
      </p>
      <div class="form-grid">
        <div class="form-group">
          <label for="tp-kind">ชนิดเอกสาร</label>
          <select id="tp-kind" v-model="form.kind">
            <option v-for="k in round.kinds" :key="k.key" :value="k.key">{{ k.label }}</option>
          </select>
        </div>
        <div class="form-group">
          <label for="tp-ref">เลขอ้างอิง (ไม่บังคับ)</label>
          <input id="tp-ref" v-model="form.reference" type="text" maxlength="100" placeholder="เลขกรมธรรม์ เลขที่จองโรงแรม" />
        </div>
        <div class="form-group full-width">
          <label for="tp-files">ไฟล์ PDF หรือรูป ไม่เกิน 10 MB ต่อไฟล์</label>
          <input id="tp-files" ref="picker" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.heif" @change="pick" />
        </div>
      </div>

      <div v-for="(row, i) in queue" :key="row.key" class="tp-row">
        <span class="tp-grow">{{ row.file.name }}</span>
        <select v-model="row.owner" :class="{ 'tp-need': row.owner === '' }" :aria-label="`เจ้าของไฟล์ ${row.file.name}`">
          <option value="" disabled>เลือกเจ้าของไฟล์</option>
          <option value="round">ทั้งรอบ</option>
          <option v-for="p in round.people" :key="p.id" :value="p.id">{{ p.name }}{{ p.name_en ? ` · ${p.name_en}` : '' }}</option>
        </select>
        <button class="tp-link danger" type="button" @click="queue.splice(i, 1)">เอาออก</button>
      </div>

      <div v-if="queue.length" class="tp-actions">
        <button class="btn-primary" type="button" :disabled="busy || unassigned > 0" @click="upload">
          {{ busy ? `กำลังอัปโหลด ${progress}%` : `บันทึก ${queue.length} ไฟล์` }}
        </button>
        <span v-if="unassigned" class="tp-sub">ยังไม่ได้เลือกเจ้าของ {{ unassigned }} ไฟล์</span>
      </div>
    </div>

    <div v-if="round.unsent_files" class="tp-card tp-notify">
      <div class="tp-grow">
        <h3>มีเอกสารใหม่ {{ round.unsent_files }} ไฟล์ที่ยังไม่ได้แจ้งลูกค้า</h3>
        <p class="tp-hint">ลูกค้าเปิดดูได้แล้ว กดแจ้งเมื่อใส่ครบ จะได้รับแจ้งเตือนครั้งเดียว</p>
      </div>
      <button class="btn-primary" type="button" :disabled="busy" @click="notify">แจ้งลูกค้า</button>
    </div>

    <div class="tp-card">
      <h3>เอกสารของรอบนี้</h3>
      <div v-if="!groups.length" class="empty-state">ยังไม่มีเอกสาร</div>
      <template v-for="g in groups" :key="g.name">
        <p class="tp-owner">{{ g.name }}</p>
        <div v-for="f in g.files" :key="f.id" class="tp-row">
          <span class="tp-chip info">{{ f.kind_label }}</span>
          <a class="tp-grow" :href="f.url" target="_blank" rel="noopener">{{ f.name || f.title }}</a>
          <span v-if="f.reference" class="tp-sub">{{ f.reference }}</span>
          <button class="tp-link danger" type="button" :disabled="busy" @click="remove(f)">ลบ</button>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../../../lib/axios';
import { apiErrorMessage } from '../../../lib/apiError';
import { useToast } from '../../../lib/toast';
import { matchTraveller } from '../../../lib/travelFileMatch';

const MAX_FILES = 20;
const MAX_BYTES = 10 * 1024 * 1024;

const props = defineProps({ round: { type: Object, required: true } });
const emit = defineEmits(['updated']);
const toast = useToast();

const picker = ref(null);
const queue = ref([]);
const busy = ref(false);
const progress = ref(0);
const form = reactive({ kind: props.round.is_flight ? 'eticket' : props.round.kinds[0]?.key, reference: '' });

const unassigned = computed(() => queue.value.filter((row) => row.owner === '').length);

const groups = computed(() => [
  { name: 'ทั้งรอบ', files: props.round.round_files },
  ...props.round.people.map((p) => ({ name: p.name, files: p.files })),
].filter((g) => g.files.length));

const pick = (event) => {
  const files = [...event.target.files];
  const tooBig = files.filter((f) => f.size > MAX_BYTES);
  if (tooBig.length) toast.error(`ไฟล์ใหญ่เกิน 10 MB: ${tooBig.map((f) => f.name).join(', ')}`);

  files.filter((f) => f.size <= MAX_BYTES).forEach((file) => {
    queue.value.push({ key: `${file.name}-${file.size}-${queue.value.length}`, file, owner: matchTraveller(file.name, props.round.people) ?? '' });
  });
  if (queue.value.length > MAX_FILES) {
    toast.warning(`บันทึกได้ครั้งละ ${MAX_FILES} ไฟล์ ที่เหลือเลือกเพิ่มรอบถัดไป`);
    queue.value.splice(MAX_FILES);
  }
  picker.value.value = '';
};

const run = async (work, fallback) => {
  busy.value = true;
  try {
    const { data } = await work();
    toast.success(data.message);
    emit('updated', data.data);
    return true;
  } catch (e) {
    toast.error(apiErrorMessage(e, fallback));
    return false;
  } finally {
    busy.value = false;
  }
};

const upload = async () => {
  const body = new FormData();
  body.append('kind', form.kind);
  if (form.reference.trim()) body.append('reference', form.reference.trim());
  queue.value.forEach((row, i) => {
    body.append(`files[${i}]`, row.file);
    body.append(`passenger_ids[${i}]`, row.owner === 'round' ? '' : row.owner);
  });
  progress.value = 0;
  const ok = await run(() => api.post(`/admin/schedules/${props.round.schedule_id}/travel-files`, body, {
    timeout: 0,
    onUploadProgress: (e) => { if (e.total) progress.value = Math.round((e.loaded / e.total) * 100); },
  }), 'อัปโหลดไม่สำเร็จ');
  if (ok) {
    queue.value = [];
    form.reference = '';
  }
};

const notify = () => run(() => api.post(`/admin/schedules/${props.round.schedule_id}/travel-files/notify`), 'แจ้งลูกค้าไม่สำเร็จ');

const remove = (file) => {
  if (!confirm(`ลบ "${file.name || file.title}" ? ลูกค้าจะเปิดดูไม่ได้อีก`)) return;
  run(() => api.delete(`/admin/travel-files/${file.id}`), 'ลบเอกสารไม่สำเร็จ');
};
</script>

<style scoped>
@import '../../../pages/admin/admin-shared.css';
@import './travel-prep.css';

.tp-row select { padding: 7px 10px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; max-width: 100%; }
.tp-row select.tp-need { border-color: #dc2626; }
.tp-row a { color: var(--color-accent); }
.tp-owner { margin: 14px 0 0; font-weight: 700; color: #111827; }
.tp-notify { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
.tp-notify .tp-hint { margin: 0; }
</style>
