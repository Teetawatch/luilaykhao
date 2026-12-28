<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <span class="material-symbols-rounded heading-icon">approval</span>
          สมุดตราอุทยาน
        </h1>
        <p class="page-subtitle">
          รายชื่ออุทยานที่ลูกค้าเก็บตราได้ในแอป ลูกค้าเห็นตราของตัวเองเท่านั้น หน้านี้จึงแสดงแค่จำนวนคนที่เก็บ
        </p>
      </div>
      <button class="btn-primary" @click="openForm()">
        <span class="material-symbols-rounded">add_circle</span> เพิ่มอุทยาน
      </button>
    </div>

    <div class="table-card">
      <div class="park-filters">
        <input v-model.trim="search" type="search" placeholder="ค้นหาชื่อ รหัส หรือจังหวัด" class="park-search" />
        <select v-model="kind" class="park-kind">
          <option value="">ทุกประเภท ({{ parks.length }})</option>
          <option v-for="(label, key) in kinds" :key="key" :value="key">{{ label }} ({{ countOf(key) }})</option>
        </select>
      </div>

      <div class="loading-state" v-if="loading"><div class="spinner"></div></div>
      <div class="empty-state" v-else-if="loadError">
        <p>{{ loadError }}</p>
        <button class="btn-secondary mt-2" @click="fetchParks">ลองใหม่</button>
      </div>
      <div class="empty-state" v-else-if="!shown.length"><p>ไม่พบอุทยานที่ค้นหา</p></div>
      <div v-else>
        <div v-for="park in shown" :key="park.id" class="park-row" :class="{ 'park-off': !park.is_active }">
          <span class="park-code">{{ park.code }}</span>
          <div class="park-info">
            <p class="park-name">
              {{ park.name }}
              <span v-if="!park.is_active" class="off-tag">ปิดอยู่</span>
            </p>
            <p class="park-meta">{{ kinds[park.kind] }} · {{ park.province_labels.join(', ') }}</p>
            <p v-if="park.aliases.length" class="park-meta">ชื่ออื่น: {{ park.aliases.join(', ') }}</p>
          </div>
          <span class="park-count">{{ park.stamps_count.toLocaleString('th-TH') }} คนเก็บแล้ว</span>
          <div class="action-btns">
            <button class="btn-icon" @click="translating = park" title="คำแปลภาษาอังกฤษ"><span class="material-symbols-rounded ic">translate</span></button>
            <button class="btn-icon btn-edit" @click="openForm(park)" title="แก้ไข"><span class="material-symbols-rounded ic">edit</span></button>
            <button class="btn-icon btn-delete" :disabled="park.stamps_count > 0" @click="deleting = park" :title="park.stamps_count ? 'มีคนเก็บตราแล้ว ลบไม่ได้' : 'ลบ'"><span class="material-symbols-rounded ic">delete</span></button>
          </div>
        </div>
      </div>
    </div>

    <div class="modal-overlay" v-if="showForm">
      <div class="modal-card">
        <div class="modal-header">
          <h2>{{ editing ? 'แก้ไขอุทยาน' : 'เพิ่มอุทยาน' }}</h2>
          <button class="modal-close" @click="showForm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <form @submit.prevent="submit">
          <div class="modal-body form-grid">
            <div class="form-group">
              <label>รหัสอุทยาน *</label>
              <input v-model.trim="form.code" type="text" maxlength="12" required placeholder="1001" />
            </div>
            <div class="form-group">
              <label>ประเภท *</label>
              <select v-model="form.kind" required>
                <option v-for="(label, key) in kinds" :key="key" :value="key">{{ label }}</option>
              </select>
              <small class="hint">วนอุทยานนับแยกจากยอดหลักในแอป</small>
            </div>
            <div class="form-group full-width">
              <label>ชื่ออุทยาน *</label>
              <input v-model.trim="form.name" type="text" maxlength="120" required placeholder="เขาใหญ่" />
              <small class="hint">ไม่ต้องใส่คำว่า "อุทยานแห่งชาติ" หรือ "วนอุทยาน" แอปเติมให้</small>
            </div>
            <div class="form-group full-width">
              <label>จังหวัด *</label>
              <div class="chips" v-if="form.provinces.length">
                <button v-for="key in form.provinces" :key="key" type="button" class="chip" @click="removeProvince(key)">
                  {{ provinceLabel(key) }} <span class="material-symbols-rounded chip-x">close</span>
                </button>
              </div>
              <select v-model="provincePick" @change="addProvince">
                <option value="">เลือกเพื่อเพิ่มจังหวัด</option>
                <option v-for="p in provinces" :key="p.key" :value="p.key" :disabled="form.provinces.includes(p.key)">{{ p.label }}</option>
              </select>
              <small class="hint">จังหวัดแรกกำหนดว่าอุทยานอยู่ภาคไหนในสมุด</small>
            </div>
            <div class="form-group full-width">
              <label>ชื่ออื่นที่อาจเขียนบนตรา</label>
              <input v-model="form.aliases" type="text" placeholder="คั่นด้วยจุลภาค" />
              <small class="hint">ช่วยให้ลูกค้าค้นหาเจอและระบบอ่านจากรูปได้แม่นขึ้น</small>
            </div>
            <div class="form-group full-width">
              <label class="check-row"><input type="checkbox" v-model="form.is_active" /> เปิดให้เก็บตรา</label>
              <small class="hint">ปิดแล้วคนที่เก็บตราไว้ก่อนยังเห็นตราของตัวเอง</small>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn-secondary" @click="showForm = false">ยกเลิก</button>
            <button type="submit" class="btn-primary" :disabled="submitting || !form.provinces.length">
              {{ submitting ? 'กำลังบันทึก...' : 'บันทึก' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <div class="modal-overlay" v-if="translating" @click.self="translating = null">
      <div class="modal-card" style="max-width:860px">
        <div class="modal-header">
          <h2>English · {{ translating.name }}</h2>
          <button class="modal-close" @click="translating = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <AdminContentTranslationPanel type="national-park" :id="translating.id" />
        </div>
      </div>
    </div>

    <div class="modal-overlay" v-if="deleting" @click.self="deleting = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h2>ยืนยันการลบ</h2>
          <button class="modal-close" @click="deleting = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body"><p class="confirm-text">ลบ <strong>{{ deleting.name }}</strong> ออกจากสมุดใช่หรือไม่?</p></div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="deleting = null">ยกเลิก</button>
          <button class="btn-danger" @click="doDelete" :disabled="submitting">ยืนยันการลบ</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AdminContentTranslationPanel from '../../components/AdminContentTranslationPanel.vue';
import api from '../../../js/lib/axios';
import { apiErrorMessage } from '../../lib/apiError';

const parks = ref([]);
const kinds = ref({});
const provinces = ref([]);
const loading = ref(true);
const loadError = ref('');
const search = ref('');
const kind = ref('');
const showForm = ref(false);
const editing = ref(null);
const deleting = ref(null);
const translating = ref(null);
const submitting = ref(false);
const provincePick = ref('');

const blankForm = () => ({ code: '', name: '', kind: 'national', provinces: [], aliases: '', is_active: true });
const form = reactive(blankForm());

const countOf = (key) => parks.value.filter((p) => p.kind === key).length;
const provinceLabel = (key) => provinces.value.find((p) => p.key === key)?.label ?? key;

const shown = computed(() => {
  const q = search.value.toLowerCase();
  return parks.value.filter((p) => (!kind.value || p.kind === kind.value)
    && (!q || [p.code, p.name, ...p.aliases, ...p.province_labels].some((t) => t.toLowerCase().includes(q))));
});

const fetchParks = async () => {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = (await api.get('/admin/national-parks')).data;
    parks.value = data.parks;
    kinds.value = data.kinds;
    provinces.value = data.provinces;
  } catch (e) {
    loadError.value = apiErrorMessage(e, 'โหลดรายชื่ออุทยานไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
};

const openForm = (park = null) => {
  editing.value = park;
  provincePick.value = '';
  Object.assign(form, blankForm(), park && {
    code: park.code, name: park.name, kind: park.kind, provinces: [...park.provinces],
    aliases: park.aliases.join(', '), is_active: park.is_active,
  });
  showForm.value = true;
};

const addProvince = () => {
  if (provincePick.value && !form.provinces.includes(provincePick.value)) form.provinces.push(provincePick.value);
  provincePick.value = '';
};
const removeProvince = (key) => { form.provinces = form.provinces.filter((k) => k !== key); };

const submit = async () => {
  submitting.value = true;
  try {
    const payload = { ...form, aliases: [...new Set(form.aliases.split(',').map((t) => t.trim()).filter(Boolean))] };
    if (editing.value) await api.put(`/admin/national-parks/${editing.value.id}`, payload);
    else await api.post('/admin/national-parks', payload);
    showForm.value = false;
    await fetchParks();
  } catch (e) {
    const errors = e.response?.data?.errors;
    alert(errors ? Object.values(errors).flat().join('\n') : apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    submitting.value = false;
  }
};

const doDelete = async () => {
  submitting.value = true;
  try {
    await api.delete(`/admin/national-parks/${deleting.value.id}`);
    deleting.value = null;
    await fetchParks();
  } catch (e) {
    alert(apiErrorMessage(e, 'ลบไม่สำเร็จ'));
  } finally {
    submitting.value = false;
  }
};

onMounted(fetchParks);
</script>

<style scoped>
@import url('./admin-shared.css');

.heading-icon { color: var(--color-accent); font-size: 28px; }
.ic { font-size: 16px; }
.hint { display: block; margin-top: 4px; font-size: 12px; color: #6b7280; }

.park-filters { display: flex; flex-wrap: wrap; gap: 10px; padding: 16px 20px; border-bottom: 1px solid #f0f0f0; }
.park-search { flex: 1 1 220px; min-width: 0; padding: 9px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; }
.park-kind { flex: 0 1 240px; min-width: 0; padding: 9px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; background: #fff; }

.park-row { display: flex; align-items: center; gap: 16px; padding: 12px 20px; border-bottom: 1px solid #f0f0f0; }
.park-row:last-child { border-bottom: none; }
.park-off .park-info, .park-off .park-code { opacity: 0.55; }
.park-code { width: 44px; flex-shrink: 0; font-size: 13px; font-weight: 600; color: #6b7280; }
.park-info { flex: 1; min-width: 0; }
.park-name { font-weight: 700; font-size: 15px; color: #111827; }
.park-meta { font-size: 13px; color: #6b7280; }
.park-count { flex-shrink: 0; font-size: 13px; color: #374151; }
.off-tag { margin-left: 6px; padding: 2px 8px; border-radius: 6px; background: #f3f4f6; color: #4b5563; font-size: 12px; font-weight: 600; }
.btn-icon:disabled { opacity: 0.35; cursor: not-allowed; }

.chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
.chip { display: inline-flex; align-items: center; gap: 4px; padding: 5px 8px 5px 10px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; font-size: 13px; cursor: pointer; }
.chip-x { font-size: 14px; color: #6b7280; }
.check-row { display: flex; align-items: center; gap: 8px; }
.check-row input { width: 18px; height: 18px; }

@media (max-width: 640px) {
  .park-filters { padding: 14px; }
  .park-row { flex-wrap: wrap; gap: 8px 12px; padding: 14px; }
  .park-info { flex: 1 1 calc(100% - 60px); }
  .park-count { flex: 1; }
}
/* ท้ายฟอร์มอยู่นอก .modal-body จึงต้องเว้นขอบเอง */
.modal-footer { margin-top: 0; padding: 16px; }
</style>
