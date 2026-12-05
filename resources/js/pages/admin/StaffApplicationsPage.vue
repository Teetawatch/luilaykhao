<template>
  <div class="sa-page">
    <div class="sa-head">
      <div>
        <h2><i class="fas fa-id-card-clip"></i> ใบสมัครสตาฟฟรีแลนซ์</h2>
        <p class="sub">ผู้สมัครส่งจากเว็บ/แอป → พิจารณา → อนุมัติแล้วบัญชีได้สิทธิ์สตาฟ ใส่ชื่อเข้ารอบได้ที่หน้าสตาฟประจำรอบ</p>
      </div>
      <div class="head-tools">
        <select v-model="position" class="input" @change="setStatus(status)">
          <option value="">ทุกตำแหน่ง</option>
          <option v-for="(label, key) in positionLabels" :key="key" :value="key">{{ label }}</option>
        </select>
        <input v-model="q" class="input search" placeholder="ค้นหาชื่อ / ชื่อเล่น / เบอร์ / จังหวัด" @input="onSearch" />
      </div>
    </div>

    <div class="tabs">
      <button v-for="t in tabs" :key="t.key ?? 'all'" class="tab" :class="{ active: status === t.key }" @click="setStatus(t.key)">
        {{ t.label }}
        <span v-if="t.key && counts[t.key]" class="count" :class="{ alert: t.key === 'pending' }">{{ counts[t.key] }}</span>
      </button>
    </div>

    <div v-if="loading" class="empty-hint">กำลังโหลด...</div>
    <div v-else-if="!items.length" class="empty-hint">ไม่มีใบสมัคร</div>

    <div v-else class="list">
      <button v-for="a in items" :key="a.id" class="row" :class="{ selected: detail?.id === a.id }" @click="open(a)">
        <div class="row-main">
          <span class="name">{{ a.full_name }}<template v-if="a.nickname"> ({{ a.nickname }})</template></span>
          <span class="badge" :class="a.status">{{ statusLabel(a.status) }}</span>
        </div>
        <div class="row-title">{{ a.positions_label }} · ประสบการณ์ {{ a.experience_years }} ปี</div>
        <div class="row-sub">{{ a.phone }}<template v-if="a.province"> · {{ a.province }}</template> · {{ a.regions_label }}</div>
        <div class="row-amount">
          <span>{{ formatDateTime(a.submitted_at) }}</span>
        </div>
      </button>
    </div>

    <div v-if="lastPage > 1" class="pager">
      <button class="ghost-btn sm" :disabled="page <= 1" @click="go(page - 1)">ก่อนหน้า</button>
      <span>หน้า {{ page }} / {{ lastPage }}</span>
      <button class="ghost-btn sm" :disabled="page >= lastPage" @click="go(page + 1)">ถัดไป</button>
    </div>

    <div v-if="detail" class="overlay" @click.self="detail = null">
      <div class="drawer">
        <div class="drawer-head">
          <div>
            <h3>{{ detail.full_name }}<template v-if="detail.nickname"> ({{ detail.nickname }})</template></h3>
            <span class="badge" :class="detail.status">{{ statusLabel(detail.status) }}</span>
          </div>
          <button class="ghost-btn sm" @click="detail = null"><i class="fas fa-times"></i></button>
        </div>

        <section v-if="detail.photo_url || detail.id_card_image_url">
          <h4>รูปถ่าย <small>(ลิงก์หมดอายุใน 30 นาที)</small></h4>
          <div class="photos">
            <a v-if="detail.photo_url" :href="detail.photo_url" target="_blank" rel="noopener" class="photo">
              <img :src="detail.photo_url" alt="รูปถ่ายผู้สมัคร" />
              <span>รูปถ่ายหน้าตรง</span>
            </a>
            <a v-if="detail.id_card_image_url" :href="detail.id_card_image_url" target="_blank" rel="noopener" class="photo">
              <img :src="detail.id_card_image_url" alt="บัตรประชาชน" />
              <span>บัตรประชาชน</span>
            </a>
          </div>
        </section>

        <section>
          <h4>ข้อมูลผู้สมัคร</h4>
          <div class="kv">
            <div><span>เบอร์โทร</span><b><a :href="`tel:${detail.phone}`">{{ detail.phone }}</a></b></div>
            <div><span>LINE ID</span><b>{{ detail.line_id || '-' }}</b></div>
            <div><span>วันเกิด</span><b>{{ formatDate(detail.birth_date) }}<template v-if="detail.age != null"> ({{ detail.age }} ปี)</template></b></div>
            <div><span>จังหวัด</span><b>{{ detail.province || '-' }}</b></div>
            <div><span>เลขบัตรประชาชน</span><b>{{ detail.id_card_number || '- (ลบแล้ว)' }}</b></div>
            <div><span>ผู้ติดต่อฉุกเฉิน</span><b>{{ detail.emergency_contact_name }} · {{ detail.emergency_contact_phone }}</b></div>
          </div>
        </section>

        <section>
          <h4>งานที่อยากทำ</h4>
          <div class="kv">
            <div><span>ตำแหน่ง</span><b>{{ detail.positions_label }}</b></div>
            <div><span>วันที่สะดวก</span><b>{{ detail.availability_label }}</b></div>
            <div><span>ภาค</span><b>{{ detail.regions_label }}</b></div>
            <div><span>ทักษะพิเศษ</span><b>{{ detail.skills_label || '-' }}</b></div>
          </div>
          <div><span class="label">ประสบการณ์ {{ detail.experience_years }} ปี</span></div>
          <p class="message">{{ detail.experience }}</p>
        </section>

        <section v-if="detail.customer">
          <h4>ประวัติกับเรา</h4>
          <div class="kv">
            <div><span>บัญชี</span><b>{{ detail.user?.name }} · {{ detail.user?.email }}</b></div>
            <div><span>เป็นสมาชิกตั้งแต่</span><b>{{ formatDate(detail.customer.member_since) }}</b></div>
            <div><span>เคยร่วมทริปกับเรา</span><b>{{ detail.customer.trips_count }} ครั้ง</b></div>
            <div><span>สิทธิ์สตาฟ</span><b>{{ detail.customer.is_staff ? 'มีแล้ว' : 'ยังไม่มี' }}</b></div>
          </div>
          <div v-if="detail.previous?.length" class="previous">
            <span class="label">ใบสมัครก่อนหน้า</span>
            <div v-for="p in detail.previous" :key="p.id" class="prev-row">
              <span class="badge" :class="p.status">{{ statusLabel(p.status) }}</span>
              {{ formatDate(p.submitted_at) }}<template v-if="p.review_message"> — {{ p.review_message }}</template>
            </div>
          </div>
        </section>

        <section v-if="detail.review_message">
          <h4>ข้อความถึงผู้สมัคร<template v-if="detail.reviewed_by"> · {{ detail.reviewed_by }}</template></h4>
          <p class="message">{{ detail.review_message }}</p>
        </section>

        <section v-if="isOpen(detail)">
          <h4>พิจารณา</h4>
          <div class="field-row">
            <div class="field">
              <label>ค่าแรงต่อวัน (บาท) — ไม่บังคับ</label>
              <input v-model="dayRate" type="number" min="0" class="input" placeholder="เช่น 1200" />
            </div>
          </div>
          <div class="field">
            <label>ข้อความถึงผู้สมัครตอนอนุมัติ — ไม่บังคับ</label>
            <textarea v-model="approveMessage" class="input" rows="2" placeholder="เช่น เจองานแรกทริปดอยหลวงปลายเดือนนี้ครับ"></textarea>
          </div>
          <div class="actions">
            <button class="primary-btn sm" :disabled="busy" @click="approve"><i class="fas fa-check"></i> อนุมัติเป็นสตาฟ</button>
            <button v-if="detail.status === 'pending'" class="ghost-btn sm" :disabled="busy" @click="requestInfo"><i class="fas fa-pen"></i> ขอข้อมูลเพิ่ม</button>
            <button class="ghost-btn sm danger" :disabled="busy" @click="reject"><i class="fas fa-xmark"></i> ไม่ผ่าน</button>
          </div>
          <p class="hint">ไม่ผ่าน = ลบรูปบัตร รูปถ่าย และเลขบัตรทันที ผู้สมัครสมัครใหม่ได้หลัง 30 วัน</p>
        </section>

        <section v-if="detail.status === 'approved'">
          <router-link to="/admin/staff-assignments" class="primary-btn sm"><i class="fas fa-user-check"></i> ไปหน้าสตาฟประจำรอบ</router-link>
        </section>

        <section>
          <h4>บันทึกภายในทีมงาน (ผู้สมัครไม่เห็น)</h4>
          <textarea v-model="noteDraft" class="input" rows="3" placeholder="เช่น โทรคุยแล้ว 5 ธ.ค. น้ำเสียงดี เคยเป็นสตาฟของบริษัทอื่น"></textarea>
          <div class="actions">
            <button class="ghost-btn sm" :disabled="busy" @click="saveNote">บันทึก</button>
          </div>
        </section>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';

const toast = useToast();
const swal = useSwal();

const tabs = [
  { key: null, label: 'ทั้งหมด' },
  { key: 'pending', label: 'รอพิจารณา' },
  { key: 'needs_info', label: 'ขอข้อมูลเพิ่ม' },
  { key: 'approved', label: 'อนุมัติแล้ว' },
  { key: 'rejected', label: 'ไม่ผ่าน' },
  { key: 'withdrawn', label: 'ถอนเอง' },
];

const positionLabels = {
  leader: 'หัวหน้าทริป',
  assistant: 'ผู้ช่วยสตาฟ',
  photographer: 'ช่างภาพ',
  driver: 'คนขับรถ',
};

const items = ref([]);
const counts = ref({});
const loading = ref(false);
const busy = ref(false);
const status = ref('pending');
const position = ref('');
const q = ref('');
const page = ref(1);
const lastPage = ref(1);
const detail = ref(null);
const noteDraft = ref('');
const dayRate = ref('');
const approveMessage = ref('');
let searchTimer = null;

function statusLabel(s) {
  return {
    pending: 'รอพิจารณา',
    needs_info: 'ขอข้อมูลเพิ่ม',
    approved: 'อนุมัติแล้ว',
    rejected: 'ไม่ผ่าน',
    withdrawn: 'ถอนเอง',
  }[s] || s;
}

function isOpen(a) {
  return a && ['pending', 'needs_info'].includes(a.status);
}

function formatDate(d) {
  if (!d) return '-';
  const date = new Date(d);
  if (Number.isNaN(date.getTime())) return d;
  return date.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
}

function formatDateTime(d) {
  if (!d) return '';
  const date = new Date(d);
  if (Number.isNaN(date.getTime())) return d;
  return date.toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

async function load() {
  loading.value = true;
  try {
    const params = { page: page.value };
    if (status.value) params.status = status.value;
    if (position.value) params.position = position.value;
    if (q.value.trim()) params.q = q.value.trim();
    const res = await api.get('/admin/staff-applications', { params });
    items.value = res.data.data || [];
    counts.value = res.data.meta?.counts || {};
    lastPage.value = res.data.meta?.last_page || 1;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายการไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

function setStatus(key) {
  status.value = key;
  page.value = 1;
  load();
}

function onSearch() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    page.value = 1;
    load();
  }, 300);
}

function go(p) {
  page.value = p;
  load();
}

async function open(a) {
  try {
    const res = await api.get(`/admin/staff-applications/${a.id}`);
    detail.value = res.data.data;
    noteDraft.value = detail.value.admin_note || '';
    dayRate.value = detail.value.customer?.staff_day_rate ?? '';
    approveMessage.value = '';
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายละเอียดไม่สำเร็จ');
  }
}

async function act(request) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await request();
    toast.success(res.data?.message || 'บันทึกแล้ว');
    detail.value = res.data?.data || detail.value;
    noteDraft.value = detail.value?.admin_note || '';
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function approve() {
  const res = await swal.confirm({
    title: `อนุมัติ ${detail.value.full_name} เป็นสตาฟ?`,
    text: 'บัญชีนี้จะได้สิทธิ์สตาฟทันที ผู้สมัครได้รับแจ้งเตือนและอีเมล',
    confirmText: 'อนุมัติ',
  });
  if (!res.isConfirmed) return;
  const payload = { message: approveMessage.value || null };
  if (dayRate.value !== '' && dayRate.value !== null) payload.staff_day_rate = Number(dayRate.value);
  return act(() => api.post(`/admin/staff-applications/${detail.value.id}/approve`, payload));
}

async function requestInfo() {
  const res = await swal.confirm({
    input: 'textarea',
    title: 'ขอข้อมูลเพิ่มจากผู้สมัคร',
    text: 'ผู้สมัครจะเห็นข้อความนี้ แก้ใบสมัครแล้วส่งกลับมาได้',
    inputPlaceholder: 'เช่น ขอรูปถ่ายหน้าตรงที่เห็นหน้าชัดกว่านี้',
    confirmText: 'ส่ง',
  });
  if (!res.isConfirmed || !String(res.value || '').trim()) return;
  return act(() => api.post(`/admin/staff-applications/${detail.value.id}/request-info`, { message: res.value }));
}

async function reject() {
  const res = await swal.confirm({
    input: 'textarea',
    title: 'ใบสมัครนี้ไม่ผ่าน?',
    text: 'ผู้สมัครจะเห็นเหตุผล รูปบัตรและเลขบัตรถูกลบทันที',
    inputPlaceholder: 'เช่น ตอนนี้ทีมภาคเหนือเต็มแล้ว',
    confirmText: 'ไม่ผ่าน',
    icon: 'warning',
  });
  if (!res.isConfirmed || !String(res.value || '').trim()) return;
  return act(() => api.post(`/admin/staff-applications/${detail.value.id}/reject`, { reason: res.value }));
}

function saveNote() {
  return act(() => api.put(`/admin/staff-applications/${detail.value.id}/note`, { admin_note: noteDraft.value || null }));
}

onMounted(load);
</script>

<style scoped>
.sa-page { display: flex; flex-direction: column; gap: 16px; }
.sa-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.sa-head h2 { margin: 0; font-size: 20px; font-weight: 800; color: #1f2937; }
.sa-head h2 i { color: #2D7A4F; margin-right: 6px; }
.sub { margin: 4px 0 0; font-size: 13px; color: #6b7280; max-width: 560px; }
.head-tools { display: flex; gap: 8px; flex-wrap: wrap; }
.head-tools select { width: auto; }
.search { max-width: 300px; }

.input { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 9px 12px; font-size: 14px; outline: none; font-family: inherit; background: #fff; box-sizing: border-box; }
.input:focus { border-color: #2D7A4F; }
textarea.input { resize: vertical; }
.hint { margin: 0; font-size: 12.5px; color: #6b7280; }
.label { font-size: 12px; font-weight: 700; color: #6b7280; }

.primary-btn { border: none; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 10px 16px; font-size: 14px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; align-self: flex-start; }
.primary-btn:disabled { background: #cbd5e1; cursor: not-allowed; }
.ghost-btn { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 10px; padding: 10px 14px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
.ghost-btn.danger:hover { color: #dc2626; border-color: #fecaca; background: #fef2f2; }
.primary-btn.sm, .ghost-btn.sm { padding: 7px 12px; font-size: 13px; }

.tabs { display: flex; gap: 8px; flex-wrap: wrap; }
.tab { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 999px; padding: 7px 14px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
.tab.active { background: #ecfdf5; border-color: #2D7A4F; color: #2D7A4F; }
.count { background: #f3f4f6; border-radius: 999px; padding: 0 7px; font-size: 12px; }
.count.alert { background: #fee2e2; color: #b91c1c; }

.empty-hint { padding: 32px 16px; color: #9ca3af; font-size: 13px; text-align: center; background: #fff; border-radius: 14px; border: 1px solid #e5e7eb; }

.list { display: flex; flex-direction: column; gap: 8px; }
.row { text-align: left; font-family: inherit; background: #fff; border: 1px solid #e9edf0; border-radius: 12px; padding: 12px 14px; cursor: pointer; display: grid; grid-template-columns: 1fr auto; gap: 3px 16px; }
.row:hover, .row.selected { border-color: #2D7A4F; }
.row-main { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.name { font-weight: 800; color: #111827; }
.row-title { grid-column: 1; font-size: 14px; font-weight: 700; color: #1f2937; }
.row-sub { grid-column: 1; font-size: 12.5px; color: #6b7280; }
.row-amount { grid-column: 2; grid-row: 1 / span 3; display: flex; flex-direction: column; align-items: flex-end; font-size: 12px; color: #6b7280; }

.badge { font-size: 11.5px; font-weight: 800; border-radius: 999px; padding: 2px 9px; background: #f3f4f6; color: #4b5563; }
.badge.pending { background: #fff7ed; color: #c2410c; }
.badge.needs_info { background: #fef3c7; color: #92400e; }
.badge.approved { background: #ecfdf5; color: #2D7A4F; }
.badge.rejected { background: #fef2f2; color: #b91c1c; }

.pager { display: flex; gap: 12px; align-items: center; justify-content: center; font-size: 13px; color: #6b7280; }

.overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.35); z-index: 60; display: flex; justify-content: flex-end; }
.drawer { width: min(620px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 20px; display: flex; flex-direction: column; gap: 18px; box-sizing: border-box; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; }
.drawer-head h3 { margin: 0 0 4px; font-size: 18px; font-weight: 800; }
section { display: flex; flex-direction: column; gap: 10px; }
section h4 { margin: 0; font-size: 14px; font-weight: 800; color: #374151; }
section h4 small { font-weight: 600; color: #9ca3af; }
.kv { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.kv div { display: flex; flex-direction: column; gap: 2px; font-size: 13px; min-width: 0; overflow-wrap: anywhere; }
.kv span { color: #6b7280; font-size: 12px; font-weight: 700; }
.kv a { color: #2563eb; }
.message { margin: 0; background: #f9fafb; border-radius: 10px; padding: 10px 12px; font-size: 13.5px; color: #374151; white-space: pre-line; }
.field-row { display: flex; gap: 12px; flex-wrap: wrap; }
.field { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 180px; }
.field label { font-size: 12px; font-weight: 700; color: #6b7280; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.photos { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.photo { display: flex; flex-direction: column; gap: 4px; text-decoration: none; color: #6b7280; font-size: 12px; font-weight: 700; }
.photo img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 10px; border: 1px solid #e5e7eb; background: #f9fafb; }
.previous { display: flex; flex-direction: column; gap: 6px; font-size: 13px; color: #374151; }
.prev-row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }

@media (max-width: 480px) {
  .kv, .photos { grid-template-columns: 1fr; }
  .search { max-width: none; }
  .head-tools { width: 100%; }
}
</style>
