<template>
  <div class="tp-card">
    <h3>โลโก้สายการบิน</h3>
    <p class="tp-hint">
      อัปโหลดครั้งเดียวต่อสาย ระบบใส่ให้ทุกเที่ยวบินของสายนั้นเองจากเลขเที่ยวบิน เช่น TG676 คือการบินไทย
      ใช้ไฟล์ PNG, JPG หรือ WebP ที่ตัดขอบว่างออกแล้ว โลโก้จะแสดงบนพื้นขาว
    </p>
    <div v-if="loading" class="loading-state"><div class="spinner"></div></div>
    <template v-else>
      <div class="form-group al-search">
        <label for="al-q">ค้นหาสายการบิน</label>
        <input id="al-q" v-model="query" type="search" placeholder="ชื่อหรือรหัส เช่น TG" />
      </div>

      <div v-for="row in shown" :key="row.code" class="tp-row">
        <span class="al-logo"><AirlineLogo v-if="row.logo_url" :url="row.logo_url" /><b v-else>{{ row.code }}</b></span>
        <div class="tp-grow">
          <strong>{{ row.name }}</strong>
          <div class="tp-sub">รหัส {{ row.code }}{{ row.logo_url ? '' : ' · ยังไม่มีโลโก้' }}</div>
        </div>
        <label class="tp-link al-pick" :class="{ off: busy }">
          {{ busy === row.code ? 'กำลังอัปโหลด' : row.logo_url ? 'เปลี่ยนโลโก้' : 'ใส่โลโก้' }}
          <input type="file" :accept="ACCEPT" :disabled="!!busy" @change="pick(row.code, $event)" />
        </label>
        <button v-if="row.logo_url || row.custom" class="tp-link danger" type="button" :disabled="!!busy" @click="remove(row)">
          {{ row.custom ? 'ลบ' : 'เอาออก' }}
        </button>
      </div>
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
.al-add { border-top: 1px solid #e5e7eb; margin-top: 16px; padding-top: 16px; }
</style>
