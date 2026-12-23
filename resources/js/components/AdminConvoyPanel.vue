<template>
  <!-- ขบวนรถ: ทริปเดียวกันวันเดียวกันหลายคัน (รอบละคัน) — ดู ConvoyService -->
  <div v-if="card?.is_convoy" class="convoy-card">
    <div class="convoy-head">
      <span class="material-symbols-rounded">airport_shuttle</span>
      <strong>ขบวนวันนี้ · {{ card.van_count }} คัน · {{ card.passenger_count }} คน</strong>
      <button type="button" class="convoy-btn ghost" :disabled="busy" @click="copyShareText">
        <span class="material-symbols-rounded">{{ copied ? 'check' : 'content_copy' }}</span>
        {{ copied ? 'คัดลอกแล้ว' : 'คัดลอกส่ง LINE สตาฟ' }}
      </button>
    </div>

    <ul v-if="card.warnings.length" class="convoy-warnings">
      <li v-for="warning in card.warnings" :key="warning">
        <span class="material-symbols-rounded">warning</span>{{ warning }}
      </li>
    </ul>

    <p class="convoy-lead">
      <span class="material-symbols-rounded">star</span>
      <template v-if="card.lead">
        หัวหน้าทริป: <strong>{{ card.lead.nickname || card.lead.name }}</strong>
        <span v-if="card.lead.position">(คัน {{ card.lead.position }})</span>
        <a v-if="card.lead.phone" :href="`tel:${card.lead.phone}`" class="convoy-phone">{{ card.lead.phone }}</a>
        <button v-if="card.can_set_lead" type="button" class="convoy-link" :disabled="busy" @click="setLead(null)">ล้าง</button>
      </template>
      <template v-else>ยังไม่ได้ตั้งหัวหน้าทริป — กด ☆ ข้างชื่อสตาฟคันไหนก็ได้</template>
    </p>

    <ol class="convoy-vans">
      <li
        v-for="(van, index) in card.vans"
        :key="van.schedule_id"
        class="convoy-van"
        :class="{ current: van.is_current }"
      >
        <div class="van-order">
          <span class="van-no">{{ van.position }}</span>
          <span v-if="van.role" class="van-role">{{ van.role === 'lead' ? 'คันนำ' : 'ปิดท้าย' }}</span>
        </div>

        <div class="van-body">
          <div class="van-line">
            <strong>{{ vehicleText(van) }}</strong>
            <span class="van-meta">
              {{ van.passengers }}/{{ van.seats }} คน
              <template v-if="van.checked_in"> · ขึ้นรถ {{ van.checked_in }}</template>
              <template v-if="van.departs_at"> · ออก {{ van.departs_at }} น.</template>
            </span>
          </div>
          <div class="van-people">
            <span v-for="staff in van.staff" :key="staff.id" class="van-person">
              <button
                v-if="card.can_set_lead"
                type="button"
                class="lead-toggle"
                :class="{ on: staff.is_lead }"
                :title="staff.is_lead ? 'หัวหน้าทริป' : 'ตั้งเป็นหัวหน้าทริป'"
                :disabled="busy || staff.is_lead"
                @click="setLead(staff.id)"
              >{{ staff.is_lead ? '★' : '☆' }}</button>
              <span v-else-if="staff.is_lead" class="lead-toggle on">★</span>
              สตาฟ {{ staff.nickname || staff.name }}
              <a v-if="staff.phone" :href="`tel:${staff.phone}`" class="convoy-phone">{{ staff.phone }}</a>
            </span>
            <span v-if="!van.staff.length" class="van-missing">ยังไม่มีสตาฟ</span>
            <span v-if="van.driver" class="van-person">
              คนขับ {{ van.driver.name || '-' }}
              <a v-if="van.driver.phone" :href="`tel:${van.driver.phone}`" class="convoy-phone">{{ van.driver.phone }}</a>
            </span>
          </div>
          <div v-if="van.first_pickup" class="van-meta">
            รับจุดแรก {{ van.first_pickup.name }}<template v-if="van.first_pickup.time"> {{ van.first_pickup.time }} น.</template>
          </div>
        </div>

        <div class="van-actions">
          <template v-if="card.can_edit">
            <button type="button" class="convoy-icon" :disabled="busy || index === 0" title="เลื่อนขึ้น" @click="move(index, -1)">
              <span class="material-symbols-rounded">arrow_upward</span>
            </button>
            <button type="button" class="convoy-icon" :disabled="busy || index === card.vans.length - 1" title="เลื่อนลง" @click="move(index, 1)">
              <span class="material-symbols-rounded">arrow_downward</span>
            </button>
          </template>
          <button v-if="!van.is_current" type="button" class="convoy-link" @click="$emit('select', van.schedule_id)">เปิดคันนี้</button>
          <span v-else class="van-here">คันที่เปิดอยู่</span>
        </div>
      </li>
    </ol>

    <div class="convoy-stops">
      <div class="stops-head">
        <span class="material-symbols-rounded">flag</span>
        <strong>จุดรวมขบวน</strong>
        <button v-if="card.can_edit && !form" type="button" class="convoy-btn ghost" @click="openForm()">
          <span class="material-symbols-rounded">add</span> เพิ่มจุด
        </button>
      </div>

      <ul v-if="card.stops.length" class="stop-list">
        <li v-for="stop in card.stops" :key="stop.id">
          <span class="stop-time">{{ stop.time || '--:--' }}</span>
          <span class="stop-title">
            {{ stop.title }}
            <small v-if="stop.stop_date && stop.stop_date !== card.departure_date">({{ stop.stop_date }})</small>
            <small v-if="stop.note">· {{ stop.note }}</small>
          </span>
          <a v-if="stop.map_url" :href="stop.map_url" target="_blank" rel="noopener" class="convoy-link">แผนที่</a>
          <template v-if="card.can_edit">
            <button type="button" class="convoy-link" :disabled="busy" @click="openForm(stop)">แก้</button>
            <button type="button" class="convoy-link danger" :disabled="busy" @click="removeStop(stop)">ลบ</button>
          </template>
        </li>
      </ul>
      <p v-else-if="!form" class="stops-empty">ยังไม่มีจุดรวม — เช่น ปั๊มกลางทาง จุดพักเช้า ร้านข้าวกลางวัน</p>

      <form v-if="form" class="stop-form" @submit.prevent="saveStop">
        <input v-model="form.title" maxlength="150" placeholder="ชื่อจุด เช่น ปั๊ม ปตท. สระบุรี" required />
        <input v-model="form.time" type="time" />
        <input v-model="form.stop_date" type="date" :min="card.departure_date" />
        <input v-model="form.map_url" type="url" maxlength="500" placeholder="ลิงก์ Google Maps (ถ้ามี)" />
        <input v-model="form.note" maxlength="255" placeholder="หมายเหตุ (ถ้ามี)" />
        <div class="stop-form-actions">
          <button type="button" class="convoy-btn ghost" :disabled="busy" @click="form = null">ยกเลิก</button>
          <button type="submit" class="convoy-btn" :disabled="busy">{{ form.id ? 'บันทึก' : 'เพิ่มจุด' }}</button>
        </div>
      </form>
    </div>

    <!-- ห้องสตาฟของขบวน (ทุกคันคุยกันที่นี่) + ประกาศถึงลูกค้าทุกคัน — ออฟฟิศเข้าได้ -->
    <div class="convoy-stops">
      <div class="stops-head">
        <span class="material-symbols-rounded">forum</span>
        <strong>ห้องสตาฟของขบวน</strong>
        <button type="button" class="convoy-btn ghost" @click="toggleRoom">
          {{ room.open ? 'ซ่อน' : 'เปิดดู' }}
        </button>
      </div>

      <template v-if="room.open">
        <ul class="room-list">
          <li v-if="!room.messages.length" class="stops-empty">ยังไม่มีข้อความ</li>
          <li
            v-for="msg in room.messages"
            :key="msg.id"
            class="room-msg"
            :class="{ system: msg.kind === 'system', urgent: msg.urgent, broadcast: msg.kind === 'broadcast' }"
          >
            <span class="room-time">{{ clock(msg.created_at) }}</span>
            <span v-if="msg.kind !== 'system'" class="room-who">{{ who(msg) }}</span>
            <span class="room-body">
              <template v-if="msg.kind === 'status'">{{ msg.status_emoji }} {{ msg.status_label }}</template>
              <template v-else-if="msg.kind === 'voice'">
                <audio :src="msg.audio_url" controls preload="none" />
              </template>
              <template v-else-if="msg.kind === 'broadcast'">ประกาศถึงลูกค้า: {{ msg.body }}</template>
              <template v-else>{{ msg.body }}</template>
            </span>
          </li>
        </ul>
        <form class="room-form" @submit.prevent="sendRoom">
          <input v-model="room.text" maxlength="1000" placeholder="พิมพ์ถึงสตาฟทุกคัน (ขึ้นป้าย ออฟฟิศ)" />
          <button type="submit" class="convoy-btn" :disabled="busy || !room.text.trim()">ส่ง</button>
        </form>

        <form v-if="card.can_edit" class="stop-form" @submit.prevent="sendBroadcast">
          <input v-model="broadcast.title" maxlength="120" placeholder="ประกาศถึงลูกค้าทุกคัน — หัวข้อ" />
          <input v-model="broadcast.body" maxlength="2000" placeholder="ข้อความ (ลูกค้าทุกคันได้แจ้งเตือนคนละครั้ง)" />
          <div class="stop-form-actions">
            <button type="submit" class="convoy-btn" :disabled="busy || !broadcast.title.trim() || !broadcast.body.trim()">
              ประกาศทุกคัน
            </button>
          </div>
        </form>
      </template>
    </div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import api from '../lib/axios';
import { apiErrorMessage } from '../lib/apiError';

const props = defineProps({
  scheduleId: { type: [Number, String], default: null },
  // เปลี่ยนค่านี้เพื่อสั่งโหลดใหม่ (เช่นหลังบันทึกสตาฟ คำเตือนจะเปลี่ยน)
  refreshKey: { type: Number, default: 0 },
});
defineEmits(['select']);

const card = ref(null);
const busy = ref(false);
const copied = ref(false);
const form = ref(null);

async function load() {
  if (!props.scheduleId) {
    card.value = null;
    return;
  }
  try {
    const res = await api.get(`/schedules/${props.scheduleId}/convoy`);
    card.value = res.data.data;
  } catch {
    card.value = null;
  }
}

async function run(request) {
  busy.value = true;
  try {
    const res = await request();
    card.value = res.data.data;
    return true;
  } catch (e) {
    alert(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
    return false;
  } finally {
    busy.value = false;
  }
}

function vehicleText(van) {
  if (!van.vehicle) return 'ยังไม่ได้ใส่รถ';
  return [van.vehicle.license_plate || van.vehicle.name, van.vehicle.color, van.vehicle.model].filter(Boolean).join(' · ');
}

function move(index, delta) {
  const ids = card.value.vans.map((van) => van.schedule_id);
  const target = index + delta;
  [ids[index], ids[target]] = [ids[target], ids[index]];
  run(() => api.put(`/schedules/${props.scheduleId}/convoy/order`, { schedule_ids: ids }));
}

function setLead(userId) {
  if (userId === null && !confirm('ล้างหัวหน้าทริปของขบวนนี้?')) return;
  run(() => api.put(`/schedules/${props.scheduleId}/convoy/lead`, { user_id: userId }));
}

function openForm(stop = null) {
  form.value = stop
    ? { id: stop.id, title: stop.title, time: stop.time || '', stop_date: stop.stop_date || '', map_url: stop.map_url || '', note: stop.note || '' }
    : { id: null, title: '', time: '', stop_date: '', map_url: '', note: '' };
}

async function saveStop() {
  const { id, ...fields } = form.value;
  const payload = Object.fromEntries(Object.entries(fields).map(([key, value]) => [key, value === '' ? null : value]));
  const ok = await run(() => (id
    ? api.put(`/schedules/${props.scheduleId}/convoy/stops/${id}`, payload)
    : api.post(`/schedules/${props.scheduleId}/convoy/stops`, payload)));
  if (ok) form.value = null;
}

function removeStop(stop) {
  if (!confirm(`ลบจุดรวม "${stop.title}"?`)) return;
  run(() => api.delete(`/schedules/${props.scheduleId}/convoy/stops/${stop.id}`));
}

async function copyShareText() {
  try {
    await navigator.clipboard.writeText(card.value.share_text);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
  } catch {
    window.prompt('คัดลอกข้อความนี้', card.value.share_text);
  }
}

const room = reactive({ open: false, messages: [], text: '' });
const broadcast = reactive({ title: '', body: '' });
let roomTimer = null;

async function loadRoom() {
  if (!props.scheduleId || !room.open) return;
  try {
    const res = await api.get(`/schedules/${props.scheduleId}/convoy/room`);
    room.messages = res.data.data.messages || [];
  } catch {
    // รอบหน้าลองใหม่
  }
}

function toggleRoom() {
  room.open = !room.open;
  clearInterval(roomTimer);
  roomTimer = null;
  if (room.open) {
    loadRoom();
    // ออฟฟิศดูอยู่หน้าเดียว — ดึงทุก 20 วินาทีพอ ไม่ต้องต่อช่องสด
    roomTimer = setInterval(() => {
      if (!document.hidden) loadRoom();
    }, 20000);
  }
}

async function sendRoom() {
  const body = room.text.trim();
  if (!body) return;
  busy.value = true;
  try {
    await api.post(`/schedules/${props.scheduleId}/convoy/room`, { body });
    room.text = '';
    await loadRoom();
  } catch (e) {
    alert(apiErrorMessage(e, 'ส่งไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}

async function sendBroadcast() {
  if (!confirm(`ประกาศถึงลูกค้าทั้ง ${card.value.van_count} คัน?`)) return;
  busy.value = true;
  try {
    const res = await api.post(`/schedules/${props.scheduleId}/convoy/broadcast`, {
      title: broadcast.title.trim(),
      body: broadcast.body.trim(),
    });
    alert(res.data.message || 'ประกาศแล้ว');
    broadcast.title = '';
    broadcast.body = '';
    await loadRoom();
  } catch (e) {
    alert(apiErrorMessage(e, 'ประกาศไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}

function who(msg) {
  const name = msg.user?.nickname || msg.user?.name || 'ทีมงาน';
  if (msg.is_office) return `ออฟฟิศ · ${name}`;
  return msg.position ? `คัน ${msg.position} · ${name}` : name;
}

// เวลาไทยจาก ISO (UTC) — ไม่พึ่งโซนเวลาของเครื่องแอดมิน
function clock(iso) {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const thai = new Date(date.getTime() + 7 * 3600 * 1000);
  return `${String(thai.getUTCHours()).padStart(2, '0')}:${String(thai.getUTCMinutes()).padStart(2, '0')}`;
}

onBeforeUnmount(() => clearInterval(roomTimer));

watch(() => [props.scheduleId, props.refreshKey], () => {
  form.value = null;
  load();
  loadRoom();
}, { immediate: true });
</script>

<style scoped>
.convoy-card {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 16px;
  padding: 16px 18px;
  margin-bottom: 16px;
}
.convoy-head, .stops-head {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: 14px;
  color: #0f172a;
}
.convoy-head > .material-symbols-rounded, .stops-head > .material-symbols-rounded { color: var(--color-accent); font-size: 20px; }
.convoy-head .convoy-btn, .stops-head .convoy-btn { margin-left: auto; }
.convoy-btn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 6px 12px;
  border-radius: 10px;
  border: 1px solid var(--color-accent);
  background: var(--color-accent);
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}
.convoy-btn.ghost { background: #fff; color: var(--color-accent); }
.convoy-btn .material-symbols-rounded { font-size: 16px; }
.convoy-btn:disabled, .convoy-icon:disabled, .convoy-link:disabled { opacity: 0.5; cursor: default; }
.convoy-warnings {
  list-style: none;
  margin: 12px 0 0;
  padding: 10px 12px;
  background: #fffbeb;
  border: 1px solid #fde68a;
  border-radius: 12px;
  display: grid;
  gap: 4px;
}
.convoy-warnings li { display: flex; align-items: center; gap: 6px; font-size: 13px; color: #92400e; }
.convoy-warnings .material-symbols-rounded { font-size: 16px; }
.convoy-lead {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
  margin: 12px 0 0;
  font-size: 13px;
  color: #334155;
}
.convoy-lead > .material-symbols-rounded { color: #f59e0b; font-size: 18px; }
.convoy-vans { list-style: none; margin: 12px 0 0; padding: 0; display: grid; gap: 8px; }
.convoy-van {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  padding: 10px 12px;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
}
.convoy-van.current { border-color: var(--color-accent); background: #f8fafc; }
.van-order { display: flex; flex-direction: column; align-items: center; gap: 2px; min-width: 44px; }
.van-no {
  width: 28px;
  height: 28px;
  border-radius: 999px;
  background: #0f172a;
  color: #fff;
  display: grid;
  place-items: center;
  font-weight: 800;
  font-size: 13px;
}
.van-role { font-size: 11px; font-weight: 700; color: #64748b; }
.van-body { flex: 1; min-width: 0; display: grid; gap: 4px; }
.van-line { display: flex; gap: 8px; flex-wrap: wrap; align-items: baseline; font-size: 14px; }
.van-meta { font-size: 12px; color: #64748b; }
.van-people { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: 13px; color: #334155; }
.van-person { display: inline-flex; align-items: center; gap: 4px; }
.van-missing { color: #b45309; font-weight: 600; font-size: 13px; }
.van-actions { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; justify-content: flex-end; }
.van-here { font-size: 12px; color: var(--color-accent); font-weight: 700; }
.lead-toggle {
  border: none;
  background: none;
  padding: 0;
  font-size: 16px;
  line-height: 1;
  color: #cbd5e1;
  cursor: pointer;
}
.lead-toggle.on { color: #f59e0b; cursor: default; }
.convoy-icon {
  width: 30px;
  height: 30px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: #fff;
  display: grid;
  place-items: center;
  cursor: pointer;
}
.convoy-icon .material-symbols-rounded { font-size: 16px; }
.convoy-link {
  border: none;
  background: none;
  color: var(--color-accent);
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  padding: 2px 4px;
  text-decoration: none;
}
.convoy-link.danger { color: #dc2626; }
.convoy-phone { color: #0f172a; font-size: 12px; text-decoration: none; border-bottom: 1px dotted #94a3b8; }
.convoy-stops { margin-top: 14px; padding-top: 12px; border-top: 1px dashed #e5e7eb; }
.stop-list { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 6px; }
.stop-list li { display: flex; align-items: center; gap: 8px; font-size: 13px; flex-wrap: wrap; }
.stop-time { font-weight: 800; min-width: 44px; color: #0f172a; }
.stop-title { flex: 1; min-width: 160px; }
.stop-title small { color: #64748b; }
.stops-empty { margin: 8px 0 0; font-size: 13px; color: #64748b; }
.stop-form { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 10px; }
.stop-form input {
  padding: 8px 10px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  font-size: 13px;
}
.stop-form input:first-child, .stop-form input[type='url'], .stop-form-actions { grid-column: 1 / -1; }
.stop-form-actions { display: flex; justify-content: flex-end; gap: 8px; }
.room-list { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 6px; max-height: 320px; overflow-y: auto; }
.room-msg { display: flex; gap: 8px; align-items: baseline; font-size: 13px; flex-wrap: wrap; }
.room-msg.system { color: #1d4ed8; }
.room-msg.urgent { color: #b91c1c; font-weight: 700; }
.room-msg.broadcast { color: #0f172a; font-weight: 600; }
.room-time { font-size: 11px; color: #94a3b8; min-width: 36px; }
.room-who { font-weight: 700; color: #334155; }
.room-body { flex: 1; min-width: 160px; white-space: pre-wrap; }
.room-body audio { height: 32px; max-width: 100%; }
.room-form { display: flex; gap: 8px; margin-top: 10px; }
.room-form input { flex: 1; padding: 8px 10px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 13px; }
@media (max-width: 640px) {
  .convoy-van { flex-wrap: wrap; }
  .van-actions { width: 100%; justify-content: flex-start; }
  .stop-form { grid-template-columns: 1fr; }
}
</style>
