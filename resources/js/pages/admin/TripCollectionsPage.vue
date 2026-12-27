<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <span class="material-symbols-rounded heading-icon">collections_bookmark</span>
          คอลเลกชันทริปพิเศษ
        </h1>
        <p class="page-subtitle">
          จัดชุดทริปตามเทศกาล เช่น เคาท์ดาวน์ สงกรานต์ ลูกค้าเห็นเป็นแถบบนหน้าแรกของแอป ป้ายบนการ์ดทริป และตัวกรองหน้าทริปทั้งหมด
        </p>
      </div>
      <button class="btn-primary" @click="openForm()">
        <span class="material-symbols-rounded">add_circle</span> สร้างคอลเลกชัน
      </button>
    </div>

    <div class="table-card">
      <div class="loading-state" v-if="loading"><div class="spinner"></div></div>
      <div class="empty-state" v-else-if="loadError">
        <p>{{ loadError }}</p>
        <button class="btn-secondary mt-2" @click="fetchCollections">ลองใหม่</button>
      </div>
      <div class="empty-state" v-else-if="!collections.length">
        <p>ยังไม่มีคอลเลกชัน กด "สร้างคอลเลกชัน" แล้วเลือกทริปที่อยากให้ลูกค้าหาเจอง่าย</p>
      </div>
      <div v-else>
        <div v-for="(c, index) in collections" :key="c.id" class="col-row" :class="{ 'col-dim': c.state === 'off' || c.state === 'ended' }">
          <img v-if="c.image_url" :src="c.image_url" alt="" class="col-thumb" />
          <div v-else class="col-thumb col-thumb--empty"><span class="material-symbols-rounded">image</span></div>

          <div class="col-info">
            <p class="col-name">
              {{ c.name }}
              <span class="status-pill" :class="STATES[c.state].cls">{{ STATES[c.state].label }}</span>
            </p>
            <p class="col-sub" v-if="c.subtitle">{{ c.subtitle }}</p>
            <p class="col-meta">
              {{ periodLabel(c) }} · {{ c.active_trips_count }} ทริปเปิดขาย
              <template v-if="c.trip_ids.length > c.active_trips_count">(อีก {{ c.trip_ids.length - c.active_trips_count }} ทริปไม่ได้เปิดขาย)</template>
            </p>
            <p class="col-warn" v-if="c.state === 'live' && !c.active_trips_count">
              ยังไม่มีทริปเปิดขายในชุด ลูกค้าจึงยังไม่เห็นชุดนี้
            </p>
          </div>

          <div class="action-btns">
            <button class="btn-icon" :disabled="index === 0" @click="move(index, -1)" title="เลื่อนขึ้น"><span class="material-symbols-rounded ic">arrow_upward</span></button>
            <button class="btn-icon" :disabled="index === collections.length - 1" @click="move(index, 1)" title="เลื่อนลง"><span class="material-symbols-rounded ic">arrow_downward</span></button>
            <button class="btn-icon" @click="translating = c" title="คำแปลภาษาอังกฤษ"><span class="material-symbols-rounded ic">translate</span></button>
            <button class="btn-icon btn-edit" @click="openForm(c)" title="แก้ไข"><span class="material-symbols-rounded ic">edit</span></button>
            <button class="btn-icon btn-delete" @click="deleting = c" title="ลบ"><span class="material-symbols-rounded ic">delete</span></button>
          </div>
        </div>
      </div>
    </div>

    <!-- ฟอร์มสร้าง/แก้ไข -->
    <div class="modal-overlay" v-if="showForm">
      <div class="modal-card modal-lg">
        <div class="modal-header">
          <h2>{{ editing ? 'แก้ไขคอลเลกชัน' : 'สร้างคอลเลกชัน' }}</h2>
          <button class="modal-close" @click="showForm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <form @submit.prevent="submit">
          <div class="modal-body form-grid">
            <div class="form-group">
              <label>ชื่อคอลเลกชัน *</label>
              <input v-model.trim="form.name" type="text" maxlength="120" required placeholder="เคาท์ดาวน์ 2027 กลางธรรมชาติ" />
            </div>

            <div class="form-group">
              <label>ป้ายสั้นบนการ์ดทริป</label>
              <input v-model.trim="form.badge_label" type="text" maxlength="40" placeholder="เคาท์ดาวน์" />
              <small class="hint">เว้นว่าง = ใช้ชื่อคอลเลกชัน · สั้น ๆ ไม่เกินราว 12 ตัวอักษร ป้ายจะไม่ถูกตัด</small>
            </div>

            <div class="form-group full-width">
              <label>คำโปรย</label>
              <input v-model.trim="form.subtitle" type="text" maxlength="255" placeholder="ข้ามปีบนดอย ดูแสงแรกของปีด้วยกัน" />
            </div>

            <div class="form-group">
              <label>วันเริ่มแสดง</label>
              <input v-model="form.starts_on" type="date" />
              <small class="hint">เว้นว่าง = แสดงทันที</small>
            </div>

            <div class="form-group">
              <label>วันสุดท้ายที่แสดง</label>
              <input v-model="form.ends_on" type="date" :min="form.starts_on || undefined" />
              <small class="hint">พ้นวันนี้แล้วหายจากแอปเอง · เว้นว่าง = แสดงตลอด</small>
            </div>

            <div class="form-group full-width">
              <label>ภาพปก</label>
              <div class="image-field">
                <img v-if="form.image_url" :src="form.image_url" alt="" class="image-preview" />
                <div class="image-actions">
                  <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" hidden @change="upload" />
                  <button type="button" class="btn-secondary" :disabled="uploading" @click="fileInput.click()">
                    {{ uploading ? 'กำลังอัปโหลด...' : form.image_url ? 'เปลี่ยนภาพ' : 'เลือกภาพ' }}
                  </button>
                  <button v-if="form.image_url" type="button" class="btn-secondary" @click="form.image_url = ''">เอาภาพออก</button>
                  <small class="hint">ภาพแนวนอน 16:9 · ไม่ใส่ = ใช้ภาพของทริปในชุด</small>
                </div>
              </div>
            </div>

            <div class="form-group full-width">
              <label>ทริปในชุดนี้ (เลือกแล้ว {{ form.trip_ids.length }} ทริป)</label>
              <input v-model.trim="tripSearch" type="search" placeholder="ค้นหาชื่อทริป" />
              <div class="trip-picker">
                <p v-if="loadingTrips" class="picker-note">กำลังโหลดทริป...</p>
                <p v-else-if="!shownTrips.length" class="picker-note">ไม่พบทริป</p>
                <label v-for="trip in shownTrips" :key="trip.id" class="picker-row">
                  <input type="checkbox" :value="trip.id" v-model="form.trip_ids" />
                  <span class="picker-title">{{ trip.title }}</span>
                  <span v-if="trip.status !== 'active'" class="picker-off">ไม่ได้เปิดขาย</span>
                </label>
              </div>
              <small class="hint">ทริปหนึ่งอยู่ได้หลายคอลเลกชัน หมวดหมู่เดิมไม่เปลี่ยน</small>
            </div>

            <div class="form-group">
              <label>เปิดใช้งาน</label>
              <div class="toggle-group mt-2">
                <label class="switch">
                  <input type="checkbox" v-model="form.is_active" />
                  <span class="slider round"></span>
                </label>
                <span class="ml-2">{{ form.is_active ? 'เปิด' : 'ปิด' }}</span>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn-secondary" @click="showForm = false">ยกเลิก</button>
            <button type="submit" class="btn-primary" :disabled="submitting || uploading">
              <span class="material-symbols-rounded animate-spin" v-if="submitting">sync</span>
              {{ editing ? 'บันทึกการเปลี่ยนแปลง' : 'สร้างคอลเลกชัน' }}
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
          <AdminContentTranslationPanel type="trip-collection" :id="translating.id" />
        </div>
      </div>
    </div>

    <div class="modal-overlay" v-if="deleting" @click.self="deleting = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h2>ยืนยันการลบ</h2>
          <button class="modal-close" @click="deleting = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <p class="confirm-text">ลบคอลเลกชัน <strong>{{ deleting.name }}</strong> ใช่หรือไม่?</p>
          <p class="hint">ทริปในชุดไม่ถูกลบ มีแค่ป้ายและแถบของชุดนี้ที่หายไปจากแอป</p>
        </div>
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

const STATES = {
  live: { label: 'แสดงอยู่', cls: 'state-live' },
  scheduled: { label: 'รอวันเริ่ม', cls: 'state-wait' },
  ended: { label: 'จบแล้ว', cls: 'state-off' },
  off: { label: 'ปิดใช้งาน', cls: 'state-off' },
};

const collections = ref([]);
const trips = ref([]);
const loading = ref(true);
const loadError = ref('');
const loadingTrips = ref(false);
const submitting = ref(false);
const uploading = ref(false);
const showForm = ref(false);
const editing = ref(null);
const deleting = ref(null);
const translating = ref(null);
const fileInput = ref(null);
const tripSearch = ref('');
// ทริปที่อยู่ในชุดตอนเปิดฟอร์ม — ขึ้นก่อนเสมอ แต่ไม่กระโดดตอนกำลังติ๊ก
const pinnedIds = ref(new Set());

const blankForm = () => ({
  name: '', badge_label: '', subtitle: '', image_url: '',
  starts_on: '', ends_on: '', is_active: true, trip_ids: [],
});
const form = reactive(blankForm());

const shownTrips = computed(() => {
  const q = tripSearch.value.toLowerCase();
  const list = q ? trips.value.filter((t) => t.title.toLowerCase().includes(q)) : trips.value;
  return [...list].sort((a, b) => pinnedIds.value.has(b.id) - pinnedIds.value.has(a.id));
});

// วันที่ล้วน "YYYY-MM-DD" — ตรึงเที่ยงวันไว้ ไม่ให้เลื่อนวันตามโซนเวลาเครื่อง
const formatDate = (d) => new Date(`${d}T12:00:00`).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });

const periodLabel = (c) => {
  if (c.starts_on && c.ends_on) return `${formatDate(c.starts_on)} – ${formatDate(c.ends_on)}`;
  if (c.starts_on) return `ตั้งแต่ ${formatDate(c.starts_on)}`;
  if (c.ends_on) return `ถึง ${formatDate(c.ends_on)}`;
  return 'แสดงตลอด';
};

const fetchCollections = async () => {
  loading.value = true;
  loadError.value = '';
  try {
    const res = await api.get('/admin/trip-collections');
    collections.value = res.data.data || [];
  } catch (e) {
    loadError.value = apiErrorMessage(e, 'โหลดคอลเลกชันไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
};

const fetchTrips = async () => {
  if (trips.value.length) return;
  loadingTrips.value = true;
  try {
    const res = await api.get('/admin/trip-collections/trips');
    trips.value = res.data.data || [];
  } catch (e) {
    alert(apiErrorMessage(e, 'โหลดรายชื่อทริปไม่สำเร็จ'));
  } finally {
    loadingTrips.value = false;
  }
};

const openForm = (c = null) => {
  editing.value = c;
  tripSearch.value = '';
  Object.assign(form, blankForm());
  if (c) {
    Object.assign(form, {
      name: c.name,
      badge_label: c.badge_label || '',
      subtitle: c.subtitle || '',
      image_url: c.image_url || '',
      starts_on: c.starts_on || '',
      ends_on: c.ends_on || '',
      is_active: !!c.is_active,
      trip_ids: [...c.trip_ids],
    });
  }
  pinnedIds.value = new Set(form.trip_ids);
  showForm.value = true;
  fetchTrips();
};

const upload = async (event) => {
  const file = event.target.files[0];
  event.target.value = '';
  if (!file) return;
  uploading.value = true;
  try {
    const data = new FormData();
    data.append('file', file);
    const res = await api.post('/admin/upload-image', data, { headers: { 'Content-Type': 'multipart/form-data' } });
    form.image_url = res.data.data?.url ?? res.data.url;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดภาพไม่สำเร็จ'));
  } finally {
    uploading.value = false;
  }
};

const submit = async () => {
  submitting.value = true;
  try {
    const payload = {
      ...form,
      badge_label: form.badge_label || null,
      subtitle: form.subtitle || null,
      image_url: form.image_url || null,
      starts_on: form.starts_on || null,
      ends_on: form.ends_on || null,
    };
    if (editing.value) await api.put(`/admin/trip-collections/${editing.value.id}`, payload);
    else await api.post('/admin/trip-collections', payload);
    showForm.value = false;
    await fetchCollections();
  } catch (e) {
    const errors = e.response?.data?.errors;
    alert(errors ? Object.values(errors).flat().join('\n') : apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    submitting.value = false;
  }
};

const move = async (index, direction) => {
  const list = [...collections.value];
  const target = index + direction;
  [list[index], list[target]] = [list[target], list[index]];
  collections.value = list;
  try {
    await api.post('/admin/trip-collections/reorder', { ids: list.map((c) => c.id) });
  } catch (e) {
    alert(apiErrorMessage(e, 'จัดเรียงไม่สำเร็จ'));
    await fetchCollections();
  }
};

const doDelete = async () => {
  submitting.value = true;
  try {
    await api.delete(`/admin/trip-collections/${deleting.value.id}`);
    deleting.value = null;
    await fetchCollections();
  } catch (e) {
    alert(apiErrorMessage(e, 'ลบไม่สำเร็จ'));
  } finally {
    submitting.value = false;
  }
};

onMounted(fetchCollections);
</script>

<style scoped>
@import url('./admin-shared.css');

.heading-icon { color: var(--color-accent); font-size: 28px; }
.ic { font-size: 16px; }
.hint { display: block; margin-top: 4px; font-size: 12px; color: #6b7280; }

.col-row { display: flex; align-items: center; gap: 16px; padding: 14px 20px; border-bottom: 1px solid #f0f0f0; }
.col-row:last-child { border-bottom: none; }
.col-dim .col-thumb, .col-dim .col-info { opacity: 0.55; }
.col-thumb { width: 112px; height: 63px; flex-shrink: 0; object-fit: cover; border-radius: 8px; background: #f3f4f6; }
.col-thumb--empty { display: flex; align-items: center; justify-content: center; color: #9ca3af; }
.col-info { flex: 1; min-width: 0; }
.col-name { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-weight: 700; font-size: 15px; color: #111827; }
.col-sub { font-size: 13px; color: #4b5563; }
.col-meta { font-size: 13px; color: #6b7280; }
.col-warn { font-size: 13px; color: #b45309; }

.status-pill { flex-shrink: 0; padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; }
.state-live { background: #dbf4e5; color: #047857; }
.state-wait { background: #fef3c7; color: #92400e; }
.state-off { background: #f3f4f6; color: #4b5563; }

.switch { position: relative; display: inline-block; width: 40px; height: 22px; }
.switch input { opacity: 0; width: 0; height: 0; }
.slider { position: absolute; inset: 0; cursor: pointer; background: #ccc; transition: background 0.2s; }
.slider::before { content: ''; position: absolute; left: 3px; bottom: 3px; width: 16px; height: 16px; background: #fff; transition: transform 0.2s; }
input:checked + .slider { background: var(--color-accent); }
input:checked + .slider::before { transform: translateX(18px); }
.slider.round { border-radius: 34px; }
.slider.round::before { border-radius: 50%; }

.image-field { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; }
.image-preview { width: 208px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 8px; }
.image-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }

.trip-picker { margin-top: 8px; max-height: 260px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 8px; padding: 4px; }
.picker-row { display: flex; align-items: center; gap: 10px; padding: 9px 8px; border-radius: 6px; cursor: pointer; }
.picker-row:hover { background: #f9fafb; }
.picker-row input { width: 18px; height: 18px; flex-shrink: 0; }
.picker-title { flex: 1; min-width: 0; font-size: 14px; font-weight: 500; }
.picker-off { flex-shrink: 0; font-size: 12px; color: #b45309; }
.picker-note { padding: 14px; text-align: center; font-size: 13px; color: #6b7280; }

@media (max-width: 640px) {
  .col-row { flex-wrap: wrap; padding: 14px; }
  .col-thumb { width: 88px; height: 50px; }
  .action-btns { width: 100%; }
}
</style>
