<template>
  <div class="tp-card">
    <h3>ผู้เดินทาง {{ round.people.length }} คน</h3>
    <p class="tp-hint">
      แตะสถานะวีซ่า ประกัน หรือบัตรขาเข้าเพื่อแก้แทนลูกค้า พาสปอร์ตคิดจากข้อมูลที่กรอกไว้
      <template v-if="round.is_flight">ติ๊ก "ออกตั๋วแล้ว" เมื่อตั๋วออกจริง: ลูกค้าจะแก้ชื่อเองและส่งต่อที่นั่งไม่ได้ และหมดสิทธิ์คืนเงินเต็มจำนวน</template>
    </p>

    <div v-if="!round.people.length" class="empty-state">ยังไม่มีผู้เดินทางที่ยืนยันแล้วในรอบนี้</div>
    <div v-else class="tp-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>ผู้เดินทาง</th>
            <th v-for="i in columns" :key="i.item">{{ i.label }}</th>
            <th v-if="round.is_flight">ตั๋วเครื่องบิน</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in round.people" :key="p.id">
            <td>
              <strong>{{ p.name }}</strong>
              <div class="tp-sub">{{ p.name_en || 'ยังไม่มีชื่ออังกฤษ' }}</div>
              <div class="tp-sub">{{ p.booking_ref }}<template v-if="p.phone"> · {{ p.phone }}</template></div>
              <div v-if="p.passport_no" class="tp-sub">
                {{ p.passport_no }} · หมดอายุ {{ thaiDate(p.passport_expires_at) }}
              </div>
            </td>
            <td v-for="c in columns" :key="c.item">
              <template v-if="itemOf(p, c.item)">
                <button v-if="TEAM_ITEMS.includes(c.item)" type="button" class="tp-status" :title="itemOf(p, c.item).hint || ''"
                  @click="open(p, itemOf(p, c.item))">
                  <span class="tp-chip" :class="STATUS[itemOf(p, c.item).status]?.cls">{{ STATUS[itemOf(p, c.item).status]?.label }}</span>
                </button>
                <span v-else class="tp-chip" :class="STATUS[itemOf(p, c.item).status]?.cls" :title="itemOf(p, c.item).hint || ''">
                  {{ STATUS[itemOf(p, c.item).status]?.label }}
                </span>
              </template>
              <span v-else class="tp-sub">-</span>
            </td>
            <td v-if="round.is_flight" class="tp-ticket">
              <label>
                <input v-model="tickets[p.id].ticketed" type="checkbox" :disabled="!p.ticketed && !p.name_en" />
                ออกตั๋วแล้ว
              </label>
              <template v-if="tickets[p.id].ticketed">
                <input v-model="tickets[p.id].pnr" type="text" maxlength="20" placeholder="PNR" :aria-label="`PNR ของ ${p.name}`" />
                <input v-model="tickets[p.id].ticket_no" type="text" maxlength="30" placeholder="เลขที่ตั๋ว" :aria-label="`เลขที่ตั๋วของ ${p.name}`" />
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="round.is_flight && round.people.length" class="tp-actions">
      <button class="btn-primary" type="button" :disabled="!changed.length || saving" @click="saveTickets">
        {{ saving ? 'กำลังบันทึก' : changed.length ? `บันทึกสถานะตั๋ว ${changed.length} คน` : 'บันทึกสถานะตั๋ว' }}
      </button>
      <button class="tp-link" type="button" @click="tickAll">ติ๊กทุกคนที่มีชื่ออังกฤษ</button>
    </div>

    <div v-if="editing" class="modal-overlay" @click.self="editing = null">
      <div class="modal-card modal-sm" role="dialog" aria-modal="true">
        <div class="modal-header">
          <h3>{{ editing.item.label }} · {{ editing.person.name }}</h3>
          <button class="modal-close" type="button" aria-label="ปิด" @click="editing = null">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label for="tp-status">สถานะ</label>
            <select id="tp-status" v-model="form.status">
              <option value="">ให้ระบบคิดเอง</option>
              <option value="done">เรียบร้อย</option>
              <option value="problem">มีปัญหา</option>
              <option value="none">คนนี้ไม่ต้องใช้</option>
            </select>
          </div>
          <div v-if="form.status" class="form-group tp-note">
            <label for="tp-note">ข้อความถึงลูกค้า{{ form.status === 'problem' ? '' : ' (ไม่บังคับ)' }}</label>
            <textarea id="tp-note" v-model="form.note" rows="3" maxlength="300"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" type="button" @click="editing = null">ยกเลิก</button>
          <button class="btn-primary" type="button" :disabled="saving || (form.status === 'problem' && !form.note.trim())" @click="saveStatus">บันทึก</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import api from '../../../lib/axios';
import { apiErrorMessage } from '../../../lib/apiError';
import { useToast } from '../../../lib/toast';
import { STATUS, TEAM_ITEMS, thaiDate } from './travelPrep';

const props = defineProps({ round: { type: Object, required: true } });
const emit = defineEmits(['updated']);
const toast = useToast();

const saving = ref(false);
const editing = ref(null);
const form = reactive({ status: '', note: '' });
const tickets = ref({});

// พิมพ์ PNR ค้างไว้แล้วแก้สถานะวีซ่าของอีกคน ของที่พิมพ์ต้องไม่หาย
watch(() => props.round, (round, old) => {
  const keep = old?.schedule_id === round.schedule_id ? tickets.value : {};
  const before = Object.fromEntries((old?.people || []).map((p) => [p.id, p]));
  tickets.value = Object.fromEntries(round.people.map((p) => [p.id,
    keep[p.id] && before[p.id] && isSame(before[p.id], p)
      ? keep[p.id]
      : { ticketed: p.ticketed, pnr: p.pnr || '', ticket_no: p.ticket_no || '' }]));
}, { immediate: true });

function isSame(a, b) {
  return a.ticketed === b.ticketed && a.pnr === b.pnr && a.ticket_no === b.ticket_no;
}

function isChanged(p, t) {
  return t.ticketed !== p.ticketed || (t.ticketed && (t.pnr.trim() !== (p.pnr || '') || t.ticket_no.trim() !== (p.ticket_no || '')));
}

const itemOf = (person, item) => person.items.find((i) => i.item === item);

const columns = computed(() => {
  const seen = new Map();
  props.round.people.forEach((p) => p.items.forEach((i) => {
    if (i.item !== 'ticket' && !seen.has(i.item)) seen.set(i.item, { item: i.item, label: i.label });
  }));
  return [...seen.values()];
});

const changed = computed(() => props.round.people.filter((p) => tickets.value[p.id] && isChanged(p, tickets.value[p.id])));

const tickAll = () => props.round.people.forEach((p) => {
  if (p.name_en) tickets.value[p.id].ticketed = true;
});

const open = (person, item) => {
  editing.value = { person, item };
  form.status = item.by_team ? item.status : '';
  form.note = item.by_team ? item.hint || '' : '';
};

const run = async (work, fallback) => {
  saving.value = true;
  try {
    const { data } = await work();
    toast.success(data.message);
    emit('updated', data.data);
    return true;
  } catch (e) {
    toast.error(apiErrorMessage(e, fallback));
    return false;
  } finally {
    saving.value = false;
  }
};

const saveTickets = () => {
  const removing = changed.value.filter((p) => p.ticketed && !tickets.value[p.id].ticketed);
  if (removing.length && !confirm(`ยกเลิกสถานะออกตั๋วของ ${removing.map((p) => p.name).join(', ')} ?\nPNR และเลขที่ตั๋วจะถูกล้าง`)) return;
  run(() => api.put(`/admin/schedules/${props.round.schedule_id}/ticketing`, {
    rows: changed.value.map((p) => ({ passenger_id: p.id, ...tickets.value[p.id] })),
  }), 'บันทึกสถานะตั๋วไม่สำเร็จ');
};

const saveStatus = async () => {
  const ok = await run(() => api.put(`/admin/schedules/${props.round.schedule_id}/travel-readiness`, {
    passenger_id: editing.value.person.id,
    item: editing.value.item.item,
    status: form.status || null,
    note: form.status ? form.note.trim() || null : null,
  }), 'บันทึกสถานะไม่สำเร็จ');
  if (ok) editing.value = null;
};
</script>

<style scoped>
@import '../../../pages/admin/admin-shared.css';
@import './travel-prep.css';

.tp-status { background: none; border: 0; padding: 4px 0; cursor: pointer; }
.tp-status:hover .tp-chip { text-decoration: underline; }
.tp-note { margin-top: 12px; }
.tp-ticket { min-width: 170px; }
.tp-ticket label { display: flex; align-items: center; gap: 6px; font-size: 13px; white-space: nowrap; }
.tp-ticket input[type='text'] { display: block; width: 100%; margin-top: 6px; padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 13px; }
</style>
