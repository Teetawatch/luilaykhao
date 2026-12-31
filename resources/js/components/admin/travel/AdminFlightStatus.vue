<template>
  <div>
    <div v-if="!legs.length" class="tp-card empty-state">
      ยังไม่ได้กรอกเที่ยวบินของรอบนี้ เพิ่มที่หน้า "รอบเดินทาง" ก่อน
    </div>

    <div v-for="leg in legs" :key="leg.id" class="tp-card">
      <h3 class="tp-leg">
        <AirlineLogo :url="leg.airline_logo_url" />
        {{ leg.direction === 'return' ? 'ขากลับ' : 'ขาไป' }} · {{ [leg.airline, leg.flight_no].filter(Boolean).join(' ') || 'เที่ยวบิน' }}
        <span v-if="leg.status" class="tp-chip" :class="STATE_CLASS[leg.status.state]">{{ leg.status.label }}</span>
      </h3>
      <p class="tp-hint">
        {{ leg.from || '-' }} → {{ leg.to || '-' }} ·
        ออก {{ clock(leg.effective_depart_at) }} {{ leg.depart_time_label }} ·
        ถึง {{ clock(leg.effective_arrive_at) }} {{ leg.arrive_time_label }}
      </p>

      <div class="form-grid">
        <div class="form-group">
          <label>สถานะ</label>
          <select v-model="forms[leg.id].state">
            <option v-for="s in round.flight.states" :key="s.key" :value="s.key">{{ s.label }}</option>
          </select>
        </div>
        <div class="form-group">
          <label>ประตูขึ้นเครื่อง</label>
          <input v-model="forms[leg.id].gate" type="text" maxlength="20" placeholder="D4" />
        </div>
        <div class="form-group">
          <label>เวลาออกใหม่ ({{ leg.depart_time_label }})</label>
          <input v-model="forms[leg.id].depart_at" type="datetime-local" />
        </div>
        <div class="form-group">
          <label>เวลาถึงใหม่ ({{ leg.arrive_time_label }})</label>
          <input v-model="forms[leg.id].arrive_at" type="datetime-local" />
        </div>
        <div class="form-group">
          <label>อาคาร</label>
          <input v-model="forms[leg.id].terminal" type="text" maxlength="60" :placeholder="leg.terminal || ''" />
        </div>
        <div class="form-group">
          <label>เคาน์เตอร์เช็คอิน</label>
          <input v-model="forms[leg.id].checkin_counter" type="text" maxlength="60" :placeholder="leg.checkin_counter || ''" />
        </div>
        <div class="form-group">
          <label>สายพานกระเป๋า</label>
          <input v-model="forms[leg.id].belt" type="text" maxlength="20" />
        </div>
        <div class="form-group full-width">
          <label>ข้อความถึงลูกค้า (ไม่บังคับ)</label>
          <textarea v-model="forms[leg.id].message" rows="2" maxlength="300"></textarea>
        </div>
      </div>
      <div class="tp-actions">
        <button class="btn-primary" type="button" :disabled="busy" @click="save(leg, true)">บันทึกและแจ้งลูกค้า</button>
        <button class="btn-secondary" type="button" :disabled="busy" @click="save(leg, false)">บันทึกเงียบ ๆ</button>
      </div>
    </div>

    <div v-if="round.flight.updates.length" class="tp-card">
      <h3>ประวัติการแจ้ง</h3>
      <div v-for="u in round.flight.updates" :key="u.id" class="tp-row">
        <div class="tp-grow">
          <strong>{{ u.flight_label }}</strong>
          <div class="tp-sub tp-body">{{ [u.summary, u.message].filter(Boolean).join('\n') }}</div>
        </div>
        <span class="tp-sub">{{ when(u.created_at) }}<template v-if="u.created_by"> · {{ u.created_by }}</template> · {{ u.notified ? 'แจ้งลูกค้าแล้ว' : 'ไม่ได้แจ้ง' }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import api from '../../../lib/axios';
import { apiErrorMessage } from '../../../lib/apiError';
import { useToast } from '../../../lib/toast';
import AirlineLogo from '../../travel/AirlineLogo.vue';
import { wallClock } from './travelPrep';

const STATE_CLASS = { on_time: 'ok', delayed: 'warn', boarding: 'info', departed: 'info', landed: 'ok', cancelled: 'bad' };
const TEXT = ['gate', 'terminal', 'checkin_counter', 'belt'];

const props = defineProps({ round: { type: Object, required: true } });
const emit = defineEmits(['updated']);
const toast = useToast();
const busy = ref(false);
const forms = ref({});

const legs = computed(() => [...(props.round.flight?.legs?.outbound || []), ...(props.round.flight?.legs?.return || [])]);

const fromLeg = (leg) => ({
  state: leg.status?.state || 'on_time',
  depart_at: wallClock(leg.effective_depart_at),
  arrive_at: wallClock(leg.effective_arrive_at),
  message: '', // ข้อความเป็นของการแจ้งครั้งนั้น ไม่ค้างไปครั้งถัดไป
  ...Object.fromEntries(TEXT.map((field) => [field, leg.status?.[field] || ''])),
});

// บันทึกขาหนึ่งแล้ว ที่พิมพ์ค้างไว้ในขาอื่นต้องอยู่
const savedLeg = ref(null);
watch(legs, (rows) => {
  forms.value = Object.fromEntries(rows.map((leg) => [leg.id,
    forms.value[leg.id] && leg.id !== savedLeg.value ? forms.value[leg.id] : fromLeg(leg)]));
  savedLeg.value = null;
}, { immediate: true });

const clock = (value) => (value ? String(value).slice(11, 16) : '-');
const when = (iso) => new Date(iso).toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

const save = async (leg, notify) => {
  const form = forms.value[leg.id];
  const original = fromLeg(leg);
  if (form.state === 'cancelled' && original.state !== 'cancelled' && !confirm(`แจ้งว่าเที่ยวบิน ${leg.flight_no || ''} ถูกยกเลิก ?`)) return;

  // ส่งเฉพาะช่องที่แก้ — ช่องอื่นอาจเพิ่งถูกสตาฟหน้างานเปลี่ยนไปแล้ว
  const body = { leg_id: leg.id, notify };
  Object.keys(original).forEach((field) => {
    if (form[field] !== original[field]) body[field] = form[field] || null;
  });

  busy.value = true;
  try {
    const { data } = await api.post(`/admin/schedules/${props.round.schedule_id}/flight-status`, body);
    savedLeg.value = leg.id;
    toast.success(data.message);
    emit('updated', data.data);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกสถานะเที่ยวบินไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
};
</script>

<style scoped>
@import '../../../pages/admin/admin-shared.css';
@import './travel-prep.css';

.tp-body { white-space: pre-line; }
.tp-leg { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
</style>
