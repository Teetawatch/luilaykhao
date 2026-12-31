<template>
  <div>
    <div class="tp-card">
      <h3>ที่พักและประกันของรอบนี้</h3>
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

      <div class="form-grid tp-gap">
        <div class="form-group"><label>บริษัทประกัน</label><input v-model="info.insurance.company" type="text" maxlength="150" /></div>
        <div class="form-group"><label>เลขกรมธรรม์ของกลุ่ม</label><input v-model="info.insurance.policy_no" type="text" maxlength="100" /></div>
        <div class="form-group"><label>เบอร์ฉุกเฉินของประกัน (โทรจากต่างประเทศ)</label><input v-model="info.insurance.phone" type="tel" maxlength="60" placeholder="+66 ..." /></div>
        <div class="form-group"><label>หมายเหตุ</label><input v-model="info.insurance.note" type="text" maxlength="500" /></div>
      </div>
      <div class="tp-actions">
        <button class="btn-primary" type="button" :disabled="busy" @click="saveInfo">บันทึกที่พักและประกัน</button>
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
import { reactive, ref } from 'vue';
import api from '../../../lib/axios';
import { apiErrorMessage } from '../../../lib/apiError';
import { useToast } from '../../../lib/toast';

const props = defineProps({ round: { type: Object, required: true } });
const emit = defineEmits(['updated']);
const toast = useToast();
const busy = ref(false);

const emptyHotel = () => ({ name: '', name_local: '', address: '', address_local: '', phone: '', map_url: '', dates: '' });

const info = reactive({
  hotels: (props.round.travel_info?.hotels || []).map((h) => ({ ...emptyHotel(), ...h })),
  insurance: { company: '', policy_no: '', phone: '', note: '', ...(props.round.travel_info?.insurance || {}) },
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
});
const savePrep = () => put('trip-prep', blankToNull(prep));
</script>

<style scoped>
@import '../../../pages/admin/admin-shared.css';
@import './travel-prep.css';

.tp-hotel { border-bottom: 1px solid #f3f4f6; padding-bottom: 16px; margin-bottom: 12px; }
.tp-gap { margin-top: 20px; }
</style>
