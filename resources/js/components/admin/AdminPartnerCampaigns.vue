<template>
  <div class="pc">
    <div class="head">
      <p class="hint">
        ช่วงเวลาที่อยากดันยอด — คูณค่าคลิก และ/หรือ ให้โบนัสต่อใบจอง เฉพาะบางทริป/บางคนได้ ·
        งบแคมเปญนับเฉพาะเงินที่เพิ่มจากปกติ หมดงบแล้วกลับไปจ่ายอัตราปกติเอง
        <template v-if="!canEdit"> · สร้าง/แก้ได้เฉพาะแอดมินหรือฝ่ายการเงิน</template>
      </p>
      <button v-if="canEdit && !form" class="primary-btn sm" @click="startCreate"><i class="fas fa-plus"></i> สร้างแคมเปญ</button>
    </div>

    <!-- ฟอร์ม -->
    <form v-if="form" class="form" @submit.prevent="save">
      <h3>{{ form.id ? 'แก้แคมเปญ' : 'แคมเปญใหม่' }}</h3>
      <div class="grid">
        <div class="field wide"><label>ชื่อแคมเปญ (พาร์ทเนอร์เห็น)</label><input v-model="form.name" class="input" maxlength="120" required /></div>
        <div class="field"><label>เริ่ม</label><input v-model="form.starts_on" class="input" type="date" required /></div>
        <div class="field"><label>ถึง</label><input v-model="form.ends_on" class="input" type="date" required /></div>
        <div class="field"><label>คูณค่าคลิก (1 = ไม่คูณ)</label><input v-model.number="form.click_multiplier" class="input" type="number" min="1" max="10" step="0.5" /></div>
        <div class="field"><label>โบนัสต่อใบจอง (บาท, 0 = ไม่มี)</label><input v-model.number="form.booking_bonus" class="input" type="number" min="0" step="10" /></div>
        <div class="field"><label>งบแคมเปญ (บาท, เว้นว่าง = ไม่จำกัด)</label><input v-model="form.budget" class="input" type="number" min="0" step="100" /></div>
        <div class="field">
          <label>ใช้กับ</label>
          <select v-model="form.partner_kind" class="input">
            <option :value="null">ทุกประเภท</option>
            <option value="partner">พาร์ทเนอร์เท่านั้น</option>
            <option value="creator">ครีเอเตอร์เท่านั้น</option>
          </select>
        </div>
        <div class="field wide"><label>ข้อความถึงพาร์ทเนอร์ (ไม่บังคับ)</label><input v-model="form.note" class="input" maxlength="500" placeholder="เช่น แชร์ทริปหน้าฝนช่วงนี้ได้โบนัสเพิ่ม" /></div>
      </div>

      <div class="pickers">
        <div class="picker">
          <label>เฉพาะทริป <small>(ไม่เลือก = ทุกทริป)</small></label>
          <input v-model="tripQuery" class="input" placeholder="ค้นหาทริป" />
          <div class="options">
            <label v-for="t in filteredTrips" :key="t.id" class="opt">
              <input v-model="form.trip_ids" type="checkbox" :value="t.id" /> {{ t.title }}
            </label>
          </div>
          <small class="muted">เลือกแล้ว {{ form.trip_ids.length }} ทริป</small>
        </div>
        <div class="picker">
          <label>เฉพาะคน <small>(ไม่เลือก = ทุกคน)</small></label>
          <input v-model="partnerQuery" class="input" placeholder="ค้นหาโค้ด / ชื่อ" />
          <div class="options">
            <label v-for="p in filteredPartners" :key="p.id" class="opt">
              <input v-model="form.partner_ids" type="checkbox" :value="p.id" />
              <span class="code">{{ p.code }}</span> {{ p.display_name }}
            </label>
          </div>
          <small class="muted">เลือกแล้ว {{ form.partner_ids.length }} คน</small>
        </div>
      </div>

      <div class="actions">
        <button type="submit" class="primary-btn sm" :disabled="busy"><i class="fas fa-save"></i> บันทึก</button>
        <button type="button" class="ghost-btn sm" @click="form = null">ยกเลิก</button>
      </div>
    </form>

    <div v-if="loading && !campaigns.length" class="empty-hint">กำลังโหลด...</div>
    <div v-else-if="!campaigns.length" class="empty-hint">ยังไม่มีแคมเปญ</div>
    <div v-else class="list">
      <div v-for="c in campaigns" :key="c.id" class="row">
        <div class="row-main">
          <b>{{ c.name }}</b>
          <span class="badge" :class="c.state">{{ stateLabel[c.state] || c.state }}</span>
          <span class="muted">{{ formatDate(c.starts_on) }} – {{ formatDate(c.ends_on) }}</span>
        </div>
        <div class="chips">
          <span v-if="c.click_multiplier > 1" class="chip">ค่าคลิก ×{{ c.click_multiplier }}</span>
          <span v-if="c.booking_bonus > 0" class="chip">โบนัส ฿{{ money(c.booking_bonus) }}/ใบจอง</span>
          <span class="chip muted-chip">{{ c.trips ? c.trips.map((t) => t.title).join(', ') : 'ทุกทริป' }}</span>
          <span class="chip muted-chip">
            {{ c.partners?.length ? c.partners.map((p) => p.code).join(', ') : kindLabel[c.partner_kind] || 'ทุกคน' }}
          </span>
        </div>
        <p v-if="c.note" class="row-sub">“{{ c.note }}”</p>
        <div class="stats">
          <span>คลิกที่ได้เพิ่ม <b>{{ c.stats.boosted_clicks }}</b> (฿{{ money(c.stats.click_extra) }})</span>
          <span>ใบจองในแคมเปญ <b>{{ c.stats.bookings }}</b></span>
          <span>โบนัสที่ให้แล้ว <b>{{ c.stats.bonuses }}</b> (฿{{ money(c.stats.bonus_total) }})</span>
        </div>
        <div class="budget">
          <span>ใช้ไป ฿{{ money(c.spent) }}{{ c.budget !== null ? ` / ฿${money(c.budget)}` : ' (ไม่จำกัดงบ)' }}</span>
          <div v-if="c.budget" class="meter"><span :style="{ width: Math.min(100, (c.spent / c.budget) * 100) + '%' }" :class="{ full: c.state === 'budget_out' }"></span></div>
        </div>
        <div v-if="canEdit" class="actions">
          <button class="ghost-btn sm" :disabled="busy" @click="startEdit(c)"><i class="fas fa-pen"></i> แก้</button>
          <button v-if="c.status === 'active'" class="ghost-btn sm" :disabled="busy" @click="setStatus(c, 'paused')"><i class="fas fa-pause"></i> หยุด</button>
          <button v-else class="ghost-btn sm" :disabled="busy" @click="setStatus(c, 'active')"><i class="fas fa-play"></i> เปิดอีกครั้ง</button>
          <button v-if="!c.spent && !c.stats.bookings" class="ghost-btn sm danger" :disabled="busy" @click="remove(c)"><i class="fas fa-trash"></i> ลบ</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';
import { useAuthStore } from '../../stores/auth';

// แคมเปญพาร์ทเนอร์ (Creator Partner เฟส 3) — ดู App\Services\PartnerCampaignService

const toast = useToast();
const swal = useSwal();
const auth = useAuthStore();

const campaigns = ref([]);
const options = ref({ trips: [], partners: [] });
const loading = ref(false);
const busy = ref(false);
const form = ref(null);
const tripQuery = ref('');
const partnerQuery = ref('');

const canEdit = computed(() => {
  const roles = auth.user?.roles || [];
  return roles.includes('admin') || roles.includes('finance');
});

const stateLabel = { live: 'กำลังใช้', upcoming: 'ยังไม่เริ่ม', ended: 'จบแล้ว', paused: 'หยุดอยู่', budget_out: 'งบหมด' };
const kindLabel = { partner: 'พาร์ทเนอร์ทุกคน', creator: 'ครีเอเตอร์ทุกคน' };

const money = (n) => Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

function formatDate(d) {
  if (!d) return '';
  const date = new Date(`${d}T00:00:00`);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
}

const today = () => new Date(Date.now() + 7 * 3600 * 1000).toISOString().slice(0, 10);

const filteredTrips = computed(() => {
  const q = tripQuery.value.trim().toLowerCase();
  const list = options.value.trips;
  return q ? list.filter((t) => t.title.toLowerCase().includes(q) || form.value?.trip_ids.includes(t.id)) : list;
});

const filteredPartners = computed(() => {
  const q = partnerQuery.value.trim().toLowerCase();
  const list = options.value.partners;
  return q
    ? list.filter((p) => `${p.code} ${p.display_name || ''}`.toLowerCase().includes(q) || form.value?.partner_ids.includes(p.id))
    : list;
});

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/admin/partner-campaigns');
    campaigns.value = res.data.data.campaigns;
    options.value = res.data.data.options;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

function startCreate() {
  form.value = {
    id: null,
    name: '',
    note: '',
    starts_on: today(),
    ends_on: today(),
    partner_kind: null,
    partner_ids: [],
    trip_ids: [],
    click_multiplier: 2,
    booking_bonus: 0,
    budget: '',
  };
}

function startEdit(c) {
  form.value = {
    id: c.id,
    name: c.name,
    note: c.note || '',
    starts_on: c.starts_on,
    ends_on: c.ends_on,
    partner_kind: c.partner_kind,
    partner_ids: [...(c.partner_ids || [])],
    trip_ids: [...(c.trip_ids || [])],
    click_multiplier: c.click_multiplier,
    booking_bonus: c.booking_bonus,
    budget: c.budget ?? '',
  };
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function save() {
  if (busy.value) return;
  busy.value = true;
  const f = form.value;
  const body = {
    name: f.name,
    note: f.note || null,
    starts_on: f.starts_on,
    ends_on: f.ends_on,
    partner_kind: f.partner_kind,
    partner_ids: f.partner_ids,
    trip_ids: f.trip_ids,
    click_multiplier: f.click_multiplier || 1,
    booking_bonus: f.booking_bonus || 0,
    budget: f.budget === '' || f.budget === null ? null : Number(f.budget),
  };
  try {
    const res = f.id ? await api.put(`/admin/partner-campaigns/${f.id}`, body) : await api.post('/admin/partner-campaigns', body);
    toast.success(res.data.message || 'บันทึกแล้ว');
    form.value = null;
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function setStatus(c, status) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await api.post(`/admin/partner-campaigns/${c.id}/status`, { status });
    toast.success(res.data.message || 'บันทึกแล้ว');
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function remove(c) {
  const res = await swal.confirm({ title: `ลบแคมเปญ "${c.name}"?`, text: 'ลบได้เฉพาะแคมเปญที่ยังไม่ได้จ่ายเงิน', confirmText: 'ลบ' });
  if (!res.isConfirmed || busy.value) return;
  busy.value = true;
  try {
    await api.delete(`/admin/partner-campaigns/${c.id}`);
    toast.success('ลบแล้ว');
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'ลบไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

onMounted(load);
</script>

<style scoped>
.pc { display: flex; flex-direction: column; gap: 14px; }
.head { display: flex; gap: 12px; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; }
.hint { font-size: 12px; color: #6b7280; margin: 0; flex: 1; min-width: 240px; }
.form { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; display: flex; flex-direction: column; gap: 10px; }
.form h3 { margin: 0; font-size: 15px; font-weight: 800; color: #1f2937; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; align-items: end; }
.field { display: flex; flex-direction: column; gap: 4px; }
.field.wide { grid-column: 1 / -1; }
.field label, .picker > label { font-size: 12px; color: #4b5563; font-weight: 700; }
.picker small { font-weight: 400; color: #9ca3af; }
.input { border: 1px solid #d1d5db; border-radius: 10px; padding: 8px 10px; font-size: 14px; font-family: inherit; }
.pickers { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; }
.picker { display: flex; flex-direction: column; gap: 6px; }
.options { max-height: 180px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 10px; padding: 6px 8px; display: flex; flex-direction: column; gap: 4px; }
.opt { display: flex; align-items: center; gap: 6px; font-size: 13px; color: #374151; }
.list { display: flex; flex-direction: column; gap: 8px; }
.row { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 10px 14px; display: flex; flex-direction: column; gap: 6px; }
.row-main { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.row-sub { font-size: 12px; color: #6b7280; margin: 0; }
.muted { color: #9ca3af; font-size: 12px; }
.code { font-family: ui-monospace, monospace; font-size: 12px; background: #f3f4f6; border-radius: 6px; padding: 1px 5px; }
.badge { font-size: 11px; font-weight: 700; border-radius: 999px; padding: 2px 8px; background: #f3f4f6; color: #4b5563; }
.badge.live { background: #ecfdf5; color: #2D7A4F; }
.badge.upcoming { background: #eff6ff; color: #1d4ed8; }
.badge.paused, .badge.budget_out { background: #fef3c7; color: #92400e; }
.chips { display: flex; gap: 6px; flex-wrap: wrap; }
.chip { font-size: 12px; background: #ecfdf5; color: #2D7A4F; border-radius: 999px; padding: 2px 8px; font-weight: 700; }
.chip.muted-chip { background: #f3f4f6; color: #4b5563; font-weight: 600; }
.stats { display: flex; gap: 14px; flex-wrap: wrap; font-size: 12px; color: #4b5563; }
.stats b { color: #1f2937; }
.budget { display: flex; flex-direction: column; gap: 4px; font-size: 12px; color: #4b5563; }
.meter { height: 6px; border-radius: 999px; background: #f3f4f6; overflow: hidden; }
.meter span { display: block; height: 100%; background: #2D7A4F; }
.meter span.full { background: #dc2626; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }
.empty-hint { padding: 24px; text-align: center; color: #6b7280; font-size: 13px; background: #fff; border: 1px dashed #e5e7eb; border-radius: 14px; }
.ghost-btn { border: 1px solid #d1d5db; background: #fff; color: #374151; border-radius: 10px; padding: 6px 12px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; }
.ghost-btn.danger { color: #b91c1c; border-color: #fecaca; }
.primary-btn { border: 0; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 800; cursor: pointer; font-family: inherit; }
.primary-btn:disabled, .ghost-btn:disabled { opacity: .5; cursor: default; }
</style>
