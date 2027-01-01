<template>
  <div>
    <div class="tp-card">
      <h3>ที่พัก จุดนัดพบ และประกันของรอบนี้</h3>
      <p class="tp-hint">ลูกค้าเปิดดูได้แม้ไม่มีสัญญาณ ที่อยู่ภาษาท้องถิ่นใช้ยื่นให้คนขับแท็กซี่ดู</p>

      <div v-for="(hotel, i) in info.hotels" :key="i" class="tp-hotel">
        <div class="tp-row">
          <strong class="tp-grow">ที่พักแห่งที่ {{ i + 1 }}</strong>
          <button class="tp-link danger" type="button" @click="info.hotels.splice(i, 1)">ลบ</button>
        </div>
        <div class="form-grid">
          <div class="form-group"><label>ชื่อที่พัก</label><input v-model="hotel.name" type="text" maxlength="200" /></div>
          <div class="form-group"><label>ชื่อภาษาท้องถิ่น</label><input v-model="hotel.name_local" type="text" maxlength="200" placeholder="富士山ホテル" /></div>
          <div class="form-group"><label>ที่อยู่</label><textarea v-model="hotel.address" rows="2" maxlength="500"></textarea></div>
          <div class="form-group"><label>ที่อยู่ภาษาท้องถิ่น</label><textarea v-model="hotel.address_local" rows="2" maxlength="500"></textarea></div>
          <div class="form-group"><label>โทรศัพท์</label><input v-model="hotel.phone" type="tel" maxlength="60" placeholder="+81 ..." /></div>
          <div class="form-group"><label>คืนที่พัก</label><input v-model="hotel.dates" type="text" maxlength="100" placeholder="10–12 มี.ค." /></div>
          <div class="form-group full-width"><label>ลิงก์แผนที่</label><input v-model="hotel.map_url" type="url" maxlength="500" placeholder="https://" /></div>
        </div>
      </div>
      <button class="btn-secondary" type="button" :disabled="info.hotels.length >= 20" @click="info.hotels.push(emptyHotel())">เพิ่มที่พัก</button>

      <template v-if="round.is_international">
        <h3 class="tp-gap">จุดนัดพบเมื่อไปถึง</h3>
        <p class="tp-hint">ขึ้นหน้าแรกของแอปทันทีที่ลูกค้าถึงปลายทาง พร้อมเบอร์ทีมงานของรอบนี้</p>
        <div class="form-grid">
          <div class="form-group full-width"><label>นัดพบที่ไหน</label><input v-model="info.meeting.point" type="text" maxlength="300" placeholder="ประตูทางออก 3 ชั้น 1" /></div>
          <div class="form-group"><label>ลิงก์แผนที่จุดนัดพบ</label><input v-model="info.meeting.map_url" type="url" maxlength="500" placeholder="https://" /></div>
          <div class="form-group"><label>สังเกตทีมงานอย่างไร</label><input v-model="info.meeting.note" type="text" maxlength="500" placeholder="ถือป้ายชื่อบริษัท" /></div>
        </div>
      </template>

      <div class="form-grid tp-gap">
        <div class="form-group"><label>บริษัทประกัน</label><input v-model="info.insurance.company" type="text" maxlength="150" /></div>
        <div class="form-group"><label>เลขกรมธรรม์ของกลุ่ม</label><input v-model="info.insurance.policy_no" type="text" maxlength="100" /></div>
        <div class="form-group"><label>เบอร์ฉุกเฉินของประกัน (โทรจากต่างประเทศ)</label><input v-model="info.insurance.phone" type="tel" maxlength="60" placeholder="+66 ..." /></div>
        <div class="form-group"><label>หมายเหตุ</label><input v-model="info.insurance.note" type="text" maxlength="500" /></div>
      </div>
      <div class="tp-actions">
        <button class="btn-primary" type="button" :disabled="busy" @click="saveInfo">บันทึกข้อมูลของรอบนี้</button>
      </div>
    </div>

    <div class="tp-card">
      <h3>ทริปนี้ต้องเตรียมอะไร</h3>
      <p class="tp-hint">ใช้กับทุกรอบของ "{{ round.trip_title }}" ระบบใช้ข้อมูลนี้บอกลูกค้าว่ายังขาดอะไร</p>
      <div class="form-grid">
        <div v-if="round.is_international" class="form-group">
          <label>วีซ่า</label>
          <select v-model="prep.visa">
            <option value="auto">ตามข้อมูลประเทศ (คนไทย)</option>
            <option value="needed">ต้องมีวีซ่า</option>
            <option value="none">ไม่ต้องใช้</option>
          </select>
        </div>
        <div v-if="round.is_international" class="form-group">
          <label>ลิงก์ยื่นวีซ่า</label>
          <input v-model="prep.visa_url" type="url" maxlength="500" placeholder="https://" />
        </div>
        <div class="form-group">
          <label>ประกันเดินทาง</label>
          <select v-model="prep.insurance">
            <option value="team">ทีมงานทำให้</option>
            <option value="customer">ลูกค้าซื้อเอง</option>
            <option value="none">ไม่ต้องใช้</option>
          </select>
        </div>
        <div v-if="round.is_international" class="form-group">
          <label>บัตรขาเข้าออนไลน์</label>
          <select v-model="prep.arrival_card">
            <option value="auto">ตามข้อมูลประเทศ{{ round.requirements.arrival_card ? ` (${round.requirements.arrival_card.name})` : '' }}</option>
            <option value="needed">ต้องกรอก</option>
            <option value="none">ไม่ต้องกรอก</option>
          </select>
        </div>
        <template v-if="round.is_international && prep.arrival_card !== 'none'">
          <div class="form-group">
            <label>ลิงก์กรอกบัตรขาเข้า</label>
            <input v-model="prep.arrival_card_url" type="url" maxlength="500" :placeholder="round.requirements.arrival_card?.url || 'https://'" />
          </div>
          <div class="form-group">
            <label>เปิดให้กรอกก่อนถึงกี่วัน</label>
            <input v-model.number="prep.arrival_card_days" type="number" min="1" max="30" :placeholder="String(round.requirements.arrival_card?.days || 3)" />
          </div>
        </template>
        <div v-if="round.flight" class="form-group">
          <label>เช็กอินออนไลน์</label>
          <select v-model="prep.online_checkin">
            <option value="customer">ลูกค้าเช็กอินเอง</option>
            <option value="team">ทีมงานเช็กอินให้ทั้งกลุ่ม</option>
            <option value="counter">ไปเช็กอินพร้อมกันที่เคาน์เตอร์</option>
          </select>
        </div>
        <div v-for="row in round.online_checkin" :key="row.direction" class="form-group full-width tp-checkin">
          <strong>{{ row.direction === 'outbound' ? 'ขาไป' : 'ขากลับ' }} {{ row.flight_no || row.airline }}</strong>
          <span class="tp-sub">{{ checkInText(row) }}</span>
          <span v-if="showsCodes(row)" class="tp-chip" :class="row.missing_code ? 'warn' : 'ok'">
            {{ row.missing_code ? `ยังไม่ใส่รหัสจอง ${row.missing_code} จาก ${row.people} คน` : 'ใส่รหัสจองครบแล้ว' }}
          </span>
          <span v-if="showsCodes(row)" class="tp-sub">เช็กอินแล้ว {{ row.done }}/{{ row.people }} คน</span>
        </div>
        <div v-if="round.is_international" class="form-group full-width">
          <label>ของที่ต้องเตรียมเพิ่มสำหรับทริปนี้ (บรรทัดละหนึ่งข้อ)</label>
          <textarea v-model="prep.packing_notes" rows="3" maxlength="1000" placeholder="ถุงมือกันหนาว"></textarea>
          <span class="tp-sub">{{ packingText }}</span>
        </div>
        <div class="form-group full-width">
          <label>ข้อควรรู้อื่น ๆ ถึงลูกค้า</label>
          <textarea v-model="prep.notes" rows="3" maxlength="1000"></textarea>
        </div>
      </div>
      <div class="tp-actions">
        <button class="btn-primary" type="button" :disabled="busy" @click="savePrep">บันทึกข้อกำหนด</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../../../lib/axios';
import { apiErrorMessage } from '../../../lib/apiError';
import { useToast } from '../../../lib/toast';
import { thaiDate } from './travelPrep';

const props = defineProps({ round: { type: Object, required: true } });
const emit = defineEmits(['updated']);
const toast = useToast();
const busy = ref(false);

const emptyHotel = () => ({ name: '', name_local: '', address: '', address_local: '', phone: '', map_url: '', dates: '' });

const info = reactive({
  hotels: (props.round.travel_info?.hotels || []).map((h) => ({ ...emptyHotel(), ...h })),
  insurance: { company: '', policy_no: '', phone: '', note: '', ...(props.round.travel_info?.insurance || {}) },
  meeting: { point: '', map_url: '', note: '', ...(props.round.travel_info?.arrival_meeting || {}) },
});

const saved = props.round.travel_prep || {};
const prep = reactive({
  visa: saved.visa || 'auto',
  visa_url: saved.visa_url || '',
  insurance: props.round.requirements.insurance,
  arrival_card: saved.arrival_card || 'auto',
  arrival_card_url: saved.arrival_card_url || '',
  arrival_card_days: saved.arrival_card_days || '',
  notes: saved.notes || '',
  online_checkin: saved.online_checkin || 'customer',
  packing_notes: saved.packing_notes || '',
});

const CHECKIN_MODES = {
  team: 'ทีมงานเช็กอินให้ ระบบไม่แจ้งลูกค้า',
  counter: 'เช็กอินที่เคาน์เตอร์ ระบบไม่แจ้งลูกค้า',
  unknown: 'ยังไม่รู้เวลาเปิดของสายนี้ ระบบเตือนก่อนบิน 1 วัน ใส่เวลาได้ที่ปุ่ม "สายการบิน" ด้านบน',
};
const showsCodes = (row) => ['online', 'unknown'].includes(row.mode);
const checkInText = (row) => CHECKIN_MODES[row.mode]
  || `แจ้งลูกค้า ${thaiDate(row.opens_local)} ${String(row.opens_local).slice(11, 16)} (${row.time_label})`;

const packingText = computed(() => {
  const guide = props.round.packing_guide;
  if (!guide) return '';
  const plug = guide.plug ? `ปลั๊ก ${guide.plug.types.join('/')} ${guide.plug.volts}V` : '';
  const rules = guide.rules_known ? 'กฎนำเข้าของประเทศนี้' : 'ระบบยังไม่มีกฎนำเข้าของประเทศนี้ ให้เพิ่มเองที่นี่';
  return `รายการจัดกระเป๋าในแอปมีให้แล้ว: ${[plug, 'สภาพอากาศ', rules].filter(Boolean).join(' · ')}`;
});

const blankToNull = (row) => Object.fromEntries(Object.entries(row).map(([k, v]) => [k, v === '' ? null : v]));

const put = async (path, body) => {
  busy.value = true;
  try {
    const { data } = await api.put(`/admin/schedules/${props.round.schedule_id}/${path}`, body);
    toast.success(data.message);
    emit('updated', data.data);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
};

const saveInfo = () => put('travel-info', {
  insurance: blankToNull(info.insurance),
  hotels: info.hotels.map(blankToNull),
  ...(props.round.is_international ? {
    arrival_meeting: Object.values(info.meeting).some(Boolean) ? blankToNull(info.meeting) : null,
  } : {}),
});
const savePrep = () => put('trip-prep', blankToNull(prep));
</script>

<style scoped>
@import '../../../pages/admin/admin-shared.css';
@import './travel-prep.css';

.tp-hotel { border-bottom: 1px solid #f3f4f6; padding-bottom: 16px; margin-bottom: 12px; }
.tp-card .tp-gap { margin-top: 20px; }
.tp-checkin { display: flex; flex-flow: row wrap; gap: 4px 12px; align-items: center; }
</style>
