<template>
  <div class="tp-card">
    <h3>โลโก้และเวลาเช็กอินออนไลน์</h3>
    <p class="tp-hint">
      อัปโหลดครั้งเดียวต่อสาย ระบบใส่ให้ทุกเที่ยวบินของสายนั้นเองจากเลขเที่ยวบิน เช่น TG676 คือการบินไทย
      ใช้ไฟล์ PNG, JPG หรือ WebP ที่ตัดขอบว่างออกแล้ว โลโก้จะแสดงบนพื้นขาว
    </p>
    <p class="tp-hint">
      เวลาเช็กอินใช้แจ้งลูกค้าตอนสายการบินเปิด ก่อนบันทึกให้เปิดเว็บของสายการบินตรวจก่อน วันที่บันทึกจะขึ้นให้ลูกค้าเห็นว่าตรวจเมื่อไหร่
    </p>
    <div v-if="loading" class="loading-state"><div class="spinner"></div></div>
    <template v-else>
      <div class="form-group al-search">
        <label for="al-q">ค้นหาสายการบิน</label>
        <input id="al-q" v-model="query" type="search" placeholder="ชื่อหรือรหัส เช่น TG" />
      </div>

      <template v-for="row in shown" :key="row.code">
      <div class="tp-row">
        <span class="al-logo"><AirlineLogo v-if="row.logo_url" :url="row.logo_url" /><b v-else>{{ row.code }}</b></span>
        <div class="tp-grow">
          <strong>{{ row.name }}</strong>
          <div class="tp-sub">รหัส {{ row.code }}{{ row.logo_url ? '' : ' · ยังไม่มีโลโก้' }}</div>
          <div class="tp-sub">{{ checkInText(row) }}</div>
        </div>
        <button class="tp-link" type="button" :aria-expanded="editing === row.code" @click="edit(row)">
          {{ editing === row.code ? 'ปิด' : 'เวลาเช็กอิน' }}
        </button>
        <label class="tp-link al-pick" :class="{ off: busy }">
          {{ busy === row.code ? 'กำลังอัปโหลด' : row.logo_url ? 'เปลี่ยนโลโก้' : 'ใส่โลโก้' }}
          <input type="file" :accept="ACCEPT" :disabled="!!busy" @change="pick(row.code, $event)" />
        </label>
        <button v-if="row.logo_url || row.custom" class="tp-link danger" type="button" :disabled="!!busy" @click="remove(row)">
          {{ row.custom ? 'ลบ' : 'เอาออก' }}
        </button>
      </div>

      <form v-if="editing === row.code" class="al-checkin" @submit.prevent="saveCheckIn(row)">
        <div class="form-grid">
          <div class="form-group full-width">
            <label :for="`al-mode-${row.code}`">เช็กอินออนไลน์</label>
            <select :id="`al-mode-${row.code}`" v-model="checkin.mode">
              <option value="">ตามข้อมูลของระบบ ({{ describe(row.checkin_default) }})</option>
              <option value="online">ลูกค้าเช็กอินเองได้</option>
              <option value="counter">ไม่มี ต้องเช็กอินที่เคาน์เตอร์</option>
            </select>
          </div>
          <template v-if="checkin.mode === 'online'">
            <div class="form-group full-width">
              <label :for="`al-url-${row.code}`">ลิงก์หน้าเช็กอินของสายการบิน</label>
              <input :id="`al-url-${row.code}`" v-model.trim="checkin.url" type="url" maxlength="500" placeholder="https://" required />
            </div>
            <div class="form-group">
              <label :for="`al-open-${row.code}`">เปิดก่อนเครื่องออก (ชั่วโมง)</label>
              <input :id="`al-open-${row.code}`" v-model.number="checkin.opens_hours" type="number" min="1" max="720" placeholder="24" required />
            </div>
            <div class="form-group">
              <label :for="`al-close-${row.code}`">ปิดก่อนเครื่องออก (นาที)</label>
              <input :id="`al-close-${row.code}`" v-model.number="checkin.closes_minutes" type="number" min="0" max="1440" placeholder="60" required />
            </div>
          </template>
        </div>
        <div class="tp-actions">
          <button class="btn-primary" type="submit" :disabled="!!busy">บันทึกเวลาเช็กอิน</button>
        </div>
      </form>
      </template>
      <p v-if="!shown.length" class="tp-hint">ไม่พบสายการบินนี้ เพิ่มเองได้ด้านล่าง</p>

      <form class="al-add" @submit.prevent="add">
        <h3>เพิ่มสายที่ไม่มีในรายการ</h3>
        <div class="form-grid">
          <div class="form-group">
            <label for="al-code">รหัสสองตัวหน้าเลขเที่ยวบิน</label>
            <input id="al-code" v-model.trim="form.code" type="text" maxlength="2" placeholder="TG" />
          </div>
          <div class="form-group">
            <label for="al-name">ชื่อสายการบิน</label>
            <input id="al-name" v-model.trim="form.name" type="text" maxlength="100" />
          </div>
          <div class="form-group full-width">
            <label for="al-file">โลโก้</label>
            <input id="al-file" ref="fileInput" type="file" :accept="ACCEPT" @change="form.file = $event.target.files[0] || null" />
          </div>
        </div>
        <div class="tp-actions">
          <button class="btn-primary" type="submit" :disabled="!!busy || !CODE.test(form.code) || !form.name || !form.file">เพิ่มสายการบิน</button>
        </div>
      </form>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../../lib/axios';
import { apiErrorMessage } from '../../../lib/apiError';
import { useToast } from '../../../lib/toast';
import AirlineLogo from '../../travel/AirlineLogo.vue';

const ACCEPT = 'image/png,image/jpeg,image/webp';
const CODE = /^([A-Za-z][A-Za-z0-9]|[0-9][A-Za-z])$/;

const toast = useToast();
const rows = ref([]);
const loading = ref(true);
const busy = ref('');
const query = ref('');
const form = ref({ code: '', name: '', file: null });
const fileInput = ref(null);
const editing = ref('');
const checkin = ref({ mode: '', url: '', opens_hours: '', closes_minutes: '' });

const shown = computed(() => {
  const q = query.value.trim().toLowerCase();
  return q ? rows.value.filter((r) => r.code.toLowerCase() === q || r.name.toLowerCase().includes(q)) : rows.value;
});

const run = async (code, request, fallback) => {
  busy.value = code;
  try {
    const { data } = await request();
    rows.value = data.data;
    toast.success(data.message);
    return true;
  } catch (e) {
    toast.error(apiErrorMessage(e, fallback));
    return false;
  } finally {
    busy.value = '';
  }
};

const upload = (code, file, name = null) => {
  const body = new FormData();
  body.append('logo', file);
  if (name) body.append('name', name);
  return run(code, () => api.post(`/admin/airlines/${code}`, body), 'อัปโหลดโลโก้ไม่สำเร็จ');
};

const hours = (h) => (h % 24 === 0 && h > 48 ? `${h / 24} วัน` : `${h} ชม.`);
const describe = (rule) => {
  if (!rule) return 'ยังไม่รู้';
  if (rule.mode === 'counter') return 'เช็กอินที่เคาน์เตอร์';
  if (!rule.opens_hours) return 'มีลิงก์ แต่ยังไม่รู้เวลาเปิด';
  const text = `เปิดก่อนบิน ${hours(rule.opens_hours)} ปิดก่อน ${rule.closes_minutes} นาที`;
  return rule.domestic_only ? `${text} เฉพาะในประเทศ` : text;
};
const checkInText = (row) => `เช็กอิน: ${describe(row.checkin || row.checkin_default)}${row.checkin ? ' · ทีมงานตั้งเอง' : ''}`;

const edit = (row) => {
  editing.value = editing.value === row.code ? '' : row.code;
  const from = row.checkin || row.checkin_default || {};
  checkin.value = {
    mode: row.checkin?.mode || '', url: from.url || '',
    opens_hours: from.opens_hours || '', closes_minutes: from.closes_minutes ?? '',
  };
};

const saveCheckIn = async (row) => {
  const { mode, url, opens_hours, closes_minutes } = checkin.value;
  const body = mode === 'online' ? { mode, url, opens_hours, closes_minutes } : { mode: mode || null };
  if (await run(row.code, () => api.put(`/admin/airlines/${row.code}/check-in`, body), 'บันทึกเวลาเช็กอินไม่สำเร็จ')) {
    editing.value = '';
  }
};

const pick = async (code, event) => {
  const file = event.target.files[0];
  event.target.value = ''; // เลือกไฟล์เดิมซ้ำหลังพลาดได้
  if (file) await upload(code, file);
};

const add = async () => {
  const { code, name, file } = form.value;
  if (await upload(code.toUpperCase(), file, name)) {
    form.value = { code: '', name: '', file: null };
    fileInput.value.value = '';
  }
};

const remove = (row) => {
  if (!confirm(row.custom ? `ลบ ${row.name} ออกจากรายการ ?` : `เอาโลโก้ของ ${row.name} ออก ?`)) return;
  run(row.code, () => api.delete(`/admin/airlines/${row.code}`), 'เอาโลโก้ออกไม่สำเร็จ');
};

onMounted(async () => {
  try {
    rows.value = (await api.get('/admin/airlines')).data.data;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดรายชื่อสายการบินไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
});
</script>

<style scoped>
@import '../../../pages/admin/admin-shared.css';
@import './travel-prep.css';

.al-search { max-width: 360px; margin-bottom: 8px; }
.al-logo { flex: 0 0 88px; display: flex; align-items: center; }
.al-logo b { padding: 4px 8px; border-radius: 6px; background: #f3f4f6; color: #6b7280; font-size: 13px; }
.al-pick { position: relative; }
.al-pick input { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; }
.al-pick:focus-within { outline: 2px solid var(--color-accent); outline-offset: 2px; border-radius: 4px; }
.al-pick.off { opacity: .5; }
.al-checkin { padding: 4px 0 16px; }
.al-add { border-top: 1px solid #e5e7eb; margin-top: 16px; padding-top: 16px; }
</style>
