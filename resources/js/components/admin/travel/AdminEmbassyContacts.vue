<template>
  <div class="tp-card">
    <h3>สถานทูตไทยในแต่ละประเทศ</h3>
    <p class="tp-hint">
      คัดจากเว็บทางการของสถานทูตเท่านั้น ลูกค้าเห็นวันที่บันทึกล่าสุดเป็น "ตรวจเมื่อ" ประเทศที่ยังไม่กรอก
      แอปโชว์สายด่วนกงสุล +66 2 572 8442 แทน
    </p>
    <div v-if="loading" class="loading-state"><div class="spinner"></div></div>
    <div v-for="row in rows" v-else :key="row.code" class="tp-row">
      <div class="tp-grow">
        <strong>{{ row.flag }} {{ row.name }}</strong>
        <div class="tp-sub">
          {{ row.contact ? [row.contact.embassy_name, row.contact.emergency_phone || row.contact.phone].filter(Boolean).join(' · ') : 'ยังไม่ได้กรอก' }}
        </div>
      </div>
      <span v-if="row.contact" class="tp-sub">ตรวจเมื่อ {{ thaiDate(row.contact.checked_on) }}</span>
      <button class="tp-link" type="button" @click="open(row)">{{ row.contact ? 'แก้ไข' : 'กรอก' }}</button>
    </div>

    <div v-if="editing" class="modal-overlay" @click.self="editing = null">
      <div class="modal-card" role="dialog" aria-modal="true">
        <div class="modal-header">
          <h3>{{ editing.flag }} {{ editing.name }}</h3>
          <button class="modal-close" type="button" aria-label="ปิด" @click="editing = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body form-grid">
          <div v-for="f in FIELDS" :key="f.key" class="form-group" :class="{ 'full-width': f.wide }">
            <label :for="`ec-${f.key}`">{{ f.label }}</label>
            <input :id="`ec-${f.key}`" v-model="form[f.key]" :type="f.type || 'text'" :maxlength="f.max" />
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" type="button" @click="editing = null">ยกเลิก</button>
          <button class="btn-primary" type="button" :disabled="saving || !form.embassy_name?.trim()" @click="save">บันทึกว่าตรวจแล้ววันนี้</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../../lib/axios';
import { apiErrorMessage } from '../../../lib/apiError';
import { useToast } from '../../../lib/toast';
import { thaiDate } from './travelPrep';

const FIELDS = [
  { key: 'embassy_name', label: 'ชื่อสถานทูตหรือสถานกงสุล', max: 200, wide: true },
  { key: 'phone', label: 'โทรศัพท์', type: 'tel', max: 60 },
  { key: 'emergency_phone', label: 'เบอร์ฉุกเฉินคนไทย', type: 'tel', max: 60 },
  { key: 'address', label: 'ที่อยู่', max: 500, wide: true },
  { key: 'address_local', label: 'ที่อยู่ภาษาท้องถิ่น', max: 500, wide: true },
  { key: 'map_url', label: 'ลิงก์แผนที่', type: 'url', max: 500 },
  { key: 'website', label: 'เว็บไซต์', type: 'url', max: 300 },
];

const toast = useToast();
const rows = ref([]);
const loading = ref(true);
const saving = ref(false);
const editing = ref(null);
const form = ref({});

const open = (row) => {
  editing.value = row;
  form.value = Object.fromEntries(FIELDS.map((f) => [f.key, row.contact?.[f.key] || '']));
};

const save = async () => {
  saving.value = true;
  try {
    const { data } = await api.put(`/admin/country-contacts/${editing.value.code}`,
      Object.fromEntries(Object.entries(form.value).map(([k, v]) => [k, v.trim() || null])));
    rows.value = data.data;
    editing.value = null;
    toast.success('บันทึกแล้ว');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
};

onMounted(async () => {
  try {
    rows.value = (await api.get('/admin/country-contacts')).data.data;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดรายชื่อประเทศไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
});
</script>

<style scoped>
@import '../../../pages/admin/admin-shared.css';
@import './travel-prep.css';
</style>
