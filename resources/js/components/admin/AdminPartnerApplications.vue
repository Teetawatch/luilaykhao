<template>
  <div class="pa">
    <div class="tabs">
      <button v-for="t in filters" :key="t.key" class="tab" :class="{ active: filter === t.key }" @click="setFilter(t.key)">
        {{ t.label }}<span v-if="counts[t.key]" class="count">{{ counts[t.key] }}</span>
      </button>
    </div>

    <div v-if="loading" class="empty-hint">กำลังโหลด...</div>
    <div v-else-if="!rows.length" class="empty-hint">
      ยังไม่มีใบสมัคร — แชร์ลิงก์ <b>/partner</b> ให้คนที่อยากช่วยขาย สมัครเองได้ทั้งเว็บและแอป
    </div>
    <div v-else class="list">
      <button v-for="a in rows" :key="a.id" class="row" :class="{ selected: detail?.id === a.id }" @click="open(a)">
        <div class="row-main">
          <b>{{ a.display_name }}</b>
          <span class="badge" :class="a.status">{{ statusLabel[a.status] || a.status }}</span>
          <span v-if="a.desired_code" class="badge rate">{{ a.desired_code }}</span>
        </div>
        <div class="row-sub">{{ a.channel_summary }}<span v-if="!a.has_documents && ['pending', 'needs_info'].includes(a.status)" class="doc-warn"> · ยังไม่มีบัตร/หน้าสมุดบัญชี</span></div>
        <div class="row-sub">{{ a.user?.name }} · {{ a.phone }} · เดินทางกับเรา {{ a.user?.trips || 0 }} ใบ · ส่ง {{ date(a.updated_at) }}</div>
      </button>
    </div>

    <div v-if="detail" class="overlay" @click.self="detail = null">
      <div class="drawer">
        <div class="drawer-head">
          <div>
            <h3>{{ detail.display_name }}</h3>
            <span class="badge" :class="detail.status">{{ statusLabel[detail.status] }}</span>
          </div>
          <button class="ghost-btn sm" @click="detail = null"><i class="fas fa-times"></i></button>
        </div>

        <div class="kv">
          <div><span>บัญชีผู้ใช้</span><b>{{ detail.user?.name }} · {{ detail.user?.email }}</b></div>
          <div><span>เบอร์</span><b>{{ detail.phone }}</b></div>
          <div><span>เดินทางกับเรา</span><b>{{ detail.user?.trips || 0 }} ใบจอง · สมัครสมาชิก {{ date(detail.user?.joined_at) }}</b></div>
          <div><span>โค้ดที่อยากได้</span><b>{{ detail.desired_code || '—' }}</b></div>
        </div>

        <h4>ช่องทางที่จะแชร์</h4>
        <ul class="channels">
          <li v-for="(c, i) in detail.channels" :key="i">
            <b>{{ c.label }}</b>
            <a v-if="isUrl(c.url)" :href="c.url" target="_blank" rel="noopener noreferrer">{{ c.url }}</a>
            <span v-else-if="c.url">{{ c.url }}</span>
            <span v-if="c.followers" class="muted">· ผู้ติดตาม {{ Number(c.followers).toLocaleString() }}</span>
          </li>
        </ul>

        <h4>จะขายยังไง</h4>
        <p class="message">{{ detail.plan }}</p>
        <template v-if="detail.experience">
          <h4>ประสบการณ์</h4>
          <p class="message">{{ detail.experience }}</p>
        </template>
        <p v-if="detail.payout_account" class="hint"><i class="fas fa-building-columns"></i> บัญชีรับเงิน: {{ detail.payout_account.bank }} {{ detail.payout_account.number }} {{ detail.payout_account.name }}</p>
        <AdminPartnerDocuments
          v-if="detail.documents"
          :images="detail.documents"
          :terms-version="detail.terms_version"
          :terms-at="detail.terms_accepted_at"
        />
        <p v-if="detail.review_message" class="hint">ข้อความล่าสุดถึงผู้สมัคร ({{ detail.reviewed_by || 'ทีมงาน' }}): {{ detail.review_message }}</p>

        <!-- ตัดสิน -->
        <div v-if="['pending', 'needs_info'].includes(detail.status)" class="pay-box">
          <b>อนุมัติ — ตั้งอัตราค่าคอมมิชชัน</b>
          <div class="field-row">
            <div class="field">
              <label>แบบ</label>
              <select v-model="approveForm.commission_type" class="input">
                <option value="percent">% ของค่าทริป</option>
                <option value="per_seat">บาทต่อที่นั่ง</option>
              </select>
            </div>
            <div class="field">
              <label>{{ approveForm.commission_type === 'percent' ? 'อัตรา (%)' : 'บาทต่อที่นั่ง' }}</label>
              <input v-model.number="approveForm.commission_rate" type="number" min="0" step="0.5" class="input" />
            </div>
            <div class="field">
              <label>โค้ด (เว้นว่าง = ตามที่ขอ/สุ่ม)</label>
              <input v-model="approveForm.code" maxlength="20" class="input code-input" :placeholder="detail.desired_code || 'สุ่มให้'" />
            </div>
          </div>
          <input v-model="approveForm.message" class="input" maxlength="1000" placeholder="ข้อความถึงผู้สมัคร (ไม่บังคับ)" />
          <div class="actions">
            <button class="primary-btn sm" :disabled="busy || !(approveForm.commission_rate > 0)" @click="approve"><i class="fas fa-check"></i> อนุมัติและเปิดบัญชี</button>
            <button v-if="detail.status === 'pending'" class="ghost-btn sm" :disabled="busy" @click="requestInfo"><i class="fas fa-circle-question"></i> ขอข้อมูลเพิ่ม</button>
            <button class="ghost-btn sm danger" :disabled="busy" @click="reject"><i class="fas fa-times"></i> ไม่ผ่าน</button>
          </div>
        </div>
        <p v-else-if="detail.status === 'approved'" class="hint pos"><i class="fas fa-check-circle"></i> เปิดบัญชีพาร์ทเนอร์แล้ว — ดูในแท็บ "ทั้งหมด"</p>

        <h4>บันทึกภายใน (ผู้สมัครไม่เห็น)</h4>
        <textarea v-model="note" class="input" rows="2" maxlength="1000"></textarea>
        <button class="ghost-btn sm" :disabled="busy" @click="saveNote"><i class="fas fa-save"></i> บันทึก</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';
import AdminPartnerDocuments from './AdminPartnerDocuments.vue';
import { apiErrorMessage } from '../../lib/apiError';

// ใบสมัครพาร์ทเนอร์ช่วยขาย — ดู App\Services\PartnerApplicationService
// อนุมัติ = เปิดแถว partners ด้วยอัตราที่ตั้งตรงนี้ (เหมือนปุ่ม "เปิดบัญชีพาร์ทเนอร์")

const emit = defineEmits(['changed']);
const toast = useToast();
const swal = useSwal();

const filters = [
  { key: 'pending', label: 'รอพิจารณา' },
  { key: 'needs_info', label: 'ขอข้อมูลเพิ่ม' },
  { key: 'approved', label: 'ผ่านแล้ว' },
  { key: 'rejected', label: 'ไม่ผ่าน' },
  { key: 'all', label: 'ทั้งหมด' },
];
const statusLabel = { pending: 'รอพิจารณา', needs_info: 'ขอข้อมูลเพิ่ม', approved: 'ผ่านแล้ว', rejected: 'ไม่ผ่าน', withdrawn: 'ถอนแล้ว' };

const filter = ref('pending');
const rows = ref([]);
const counts = ref({});
const loading = ref(false);
const busy = ref(false);
const detail = ref(null);
const note = ref('');
const approveForm = ref(blankApprove());

function blankApprove() {
  return { commission_type: 'percent', commission_rate: 5, code: '', message: '' };
}

const date = (iso) => {
  if (!iso) return '—';
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
};
const isUrl = (v) => /^https?:\/\//i.test(String(v || ''));

async function load() {
  loading.value = true;
  try {
    const params = filter.value === 'all' ? {} : { status: filter.value };
    const res = await api.get('/admin/partner-applications', { params });
    rows.value = res.data.data.applications || [];
    counts.value = { ...(res.data.data.counts || {}), all: null };
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดใบสมัครไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
}

function setFilter(key) {
  filter.value = key;
  load();
}

async function open(a) {
  try {
    const res = await api.get(`/admin/partner-applications/${a.id}`);
    setDetail(res.data.data);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดรายละเอียดไม่สำเร็จ'));
  }
}

function setDetail(d) {
  if (detail.value?.id !== d.id) approveForm.value = blankApprove();
  detail.value = d;
  note.value = d.admin_note || '';
}

async function act(path, body, done) {
  busy.value = true;
  try {
    const res = await api.post(`/admin/partner-applications/${detail.value.id}/${path}`, body);
    setDetail(res.data.data);
    toast.success(res.data.message || done);
    await load();
    emit('changed');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ทำรายการไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}

async function approve() {
  const f = approveForm.value;
  const rate = f.commission_type === 'percent' ? `${f.commission_rate}%` : `฿${f.commission_rate}/ที่นั่ง`;
  const res = await swal.confirm({ title: 'อนุมัติและเปิดบัญชีพาร์ทเนอร์?', text: `${detail.value.display_name} · คอมมิชชัน ${rate}`, confirmText: 'อนุมัติ' });
  if (!res.isConfirmed) return;
  await act('approve', { ...f, code: f.code || null, message: f.message || null }, 'อนุมัติแล้ว');
}

async function requestInfo() {
  const message = window.prompt('ขอข้อมูลอะไรเพิ่ม? (ผู้สมัครจะเห็นข้อความนี้)');
  if (!message?.trim()) return;
  await act('request-info', { message: message.trim() }, 'ส่งคำขอแล้ว');
}

async function reject() {
  const reason = window.prompt('เหตุผลที่ไม่ผ่าน (ผู้สมัครจะเห็นข้อความนี้)');
  if (!reason?.trim()) return;
  await act('reject', { reason: reason.trim() }, 'แจ้งผลแล้ว');
}

async function saveNote() {
  busy.value = true;
  try {
    const res = await api.put(`/admin/partner-applications/${detail.value.id}/note`, { note: note.value });
    setDetail(res.data.data);
    toast.success('บันทึกแล้ว');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}

onMounted(load);
</script>

<style scoped>
.doc-warn { color: #b45309; font-weight: 700; }
.pa { display: flex; flex-direction: column; gap: 12px; }
.tabs { display: flex; gap: 8px; flex-wrap: wrap; }
.tab { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 999px; padding: 6px 12px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; }
.tab.active { background: #ecfdf5; border-color: #2D7A4F; color: #2D7A4F; }
.count { margin-left: 4px; background: #e5e7eb; color: #374151; border-radius: 999px; padding: 0 6px; font-size: 11px; }
.empty-hint { padding: 32px 16px; color: #9ca3af; font-size: 13px; text-align: center; background: #fff; border-radius: 14px; border: 1px solid #e5e7eb; }
.list { display: flex; flex-direction: column; gap: 8px; }
.row { text-align: left; font-family: inherit; background: #fff; border: 1px solid #e9edf0; border-radius: 12px; padding: 12px 14px; cursor: pointer; display: flex; flex-direction: column; gap: 4px; }
.row:hover, .row.selected { border-color: #2D7A4F; }
.row-main { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.row-sub { font-size: 13px; color: #6b7280; }
.badge { font-size: 11.5px; font-weight: 800; border-radius: 999px; padding: 2px 9px; background: #f3f4f6; color: #4b5563; white-space: nowrap; }
.badge.pending { background: #fff7ed; color: #c2410c; }
.badge.needs_info { background: #fffbeb; color: #a16207; }
.badge.approved { background: #ecfdf5; color: #2D7A4F; }
.badge.rejected, .badge.withdrawn { background: #f3f4f6; color: #9ca3af; }
.badge.rate { background: #f5f3ff; color: #6d28d9; letter-spacing: 1px; }
.overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.35); z-index: 60; display: flex; justify-content: flex-end; }
.drawer { width: min(620px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 20px; display: flex; flex-direction: column; gap: 12px; box-sizing: border-box; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; }
.drawer-head h3 { margin: 0 0 4px; font-size: 18px; font-weight: 800; }
.drawer h4 { margin: 6px 0 0; font-size: 14px; font-weight: 800; color: #374151; }
.kv { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.kv div { display: flex; flex-direction: column; gap: 2px; font-size: 13px; min-width: 0; overflow-wrap: anywhere; }
.kv span { color: #6b7280; font-size: 12px; font-weight: 700; }
.channels { margin: 0; padding-left: 18px; font-size: 13.5px; display: flex; flex-direction: column; gap: 4px; overflow-wrap: anywhere; }
.channels a { color: #2563eb; margin-left: 6px; }
.channels span { margin-left: 6px; }
.muted { color: #9ca3af; }
.message { margin: 0; background: #f9fafb; border-radius: 10px; padding: 10px 12px; font-size: 13.5px; color: #374151; white-space: pre-line; }
.hint { margin: 0; font-size: 12.5px; color: #6b7280; }
.hint.pos { color: #2D7A4F; font-weight: 700; }
.pay-box { display: flex; flex-direction: column; gap: 8px; background: #ecfdf5; border: 1px solid #bbf7d0; border-radius: 12px; padding: 12px; }
.field-row { display: flex; gap: 10px; flex-wrap: wrap; }
.field { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: min(150px, 100%); }
.field label { font-size: 12px; font-weight: 700; color: #6b7280; }
.input { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 9px 12px; font-size: 14px; outline: none; font-family: inherit; background: #fff; box-sizing: border-box; }
.input:focus { border-color: #2D7A4F; }
.code-input { text-transform: uppercase; letter-spacing: 1px; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.primary-btn { border: none; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 7px 12px; font-size: 13px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
.primary-btn:disabled { background: #cbd5e1; cursor: not-allowed; }
.ghost-btn { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 10px; padding: 7px 12px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; font-family: inherit; align-self: flex-start; }
.ghost-btn.danger:hover { color: #dc2626; border-color: #fecaca; background: #fef2f2; }
@media (max-width: 640px) { .kv { grid-template-columns: 1fr; } }
</style>
