<template>
  <!-- ตัวเลือกของทริปในรอบนี้: ใครเลือกอะไร + ราคา/จำนวน/ปิดข้อเฉพาะรอบ — ดู TripOptionService -->
  <div v-if="schedule" class="modal-overlay" @click.self="close">
    <div class="modal-card so-modal">
      <div class="modal-header">
        <div>
          <h2><span class="material-symbols-rounded so-title-icon">rule</span> ตัวเลือกของรอบนี้</h2>
          <p class="so-subtitle">{{ schedule.trip?.title }} — {{ schedule.departure_date?.slice(0, 10) }}</p>
        </div>
        <button class="modal-close" :disabled="saving" aria-label="ปิด" @click="close"><span class="material-symbols-rounded">close</span></button>
      </div>

      <div class="modal-body">
        <p v-if="loading" class="so-muted">กำลังโหลด…</p>
        <template v-else-if="data">
          <p v-if="!data.groups.length && !data.summary.length" class="so-muted">
            ทริปนี้ยังไม่มีตัวเลือก ตั้งได้ที่หน้าแก้ไขทริป แท็บ "ตัวเลือก"
          </p>

          <section v-if="data.summary.length">
            <h3 class="so-h3">ใครเลือกอะไร</h3>
            <div v-for="group in data.summary" :key="group.group_id" class="so-sum">
              <strong>{{ group.name }}</strong>
              <details v-for="choice in group.choices" :key="choice.name" class="so-row">
                <summary>
                  <span>{{ choice.name }}</span>
                  <span class="so-count">{{ choice.count }}<template v-if="choice.capacity"> / {{ choice.capacity }}</template> คน</span>
                </summary>
                <ul v-if="choice.passengers.length">
                  <li v-for="p in choice.passengers" :key="p.passenger_id" :class="{ off: p.not_going }">
                    {{ p.name }}<template v-if="p.nickname"> ({{ p.nickname }})</template>
                    <small>{{ p.booking_ref }}<template v-if="p.status === 'pending'"> · รอชำระ</template><template v-if="p.not_going"> · ไม่ไป</template></small>
                  </li>
                </ul>
                <p v-else class="so-muted">ยังไม่มีคนเลือก</p>
              </details>
              <details v-if="group.unanswered.length" class="so-row warn">
                <summary><span>ยังไม่ระบุ</span><span class="so-count">{{ group.unanswered.length }} คน</span></summary>
                <ul>
                  <li v-for="p in group.unanswered" :key="p.passenger_id">
                    {{ p.name }}<template v-if="p.nickname"> ({{ p.nickname }})</template> <small>{{ p.booking_ref }}</small>
                  </li>
                </ul>
              </details>
            </div>
          </section>

          <section v-if="data.groups.length">
            <h3 class="so-h3">ราคาและจำนวนเฉพาะรอบนี้</h3>
            <p class="so-muted">เว้นว่าง = ใช้ค่าของทริป ราคาใหม่ใช้กับการจองครั้งต่อไป ใบเก่าราคาเดิม</p>
            <div v-for="group in data.groups" :key="group.id" class="so-edit">
              <strong>{{ group.name }}</strong>
              <div v-for="choice in group.choices" :key="choice.id" :class="['so-choice', { off: !choice.is_available }]">
                <span class="so-name">{{ choice.name }} <small>จองแล้ว {{ choice.used }} คน</small></span>
                <label><span>บวกเพิ่ม (฿/คน)</span>
                  <input v-model="choice.price" type="number" min="0" inputmode="decimal" :placeholder="String(choice.trip_price)" />
                </label>
                <label><span>รับได้ (คน)</span>
                  <input v-model="choice.capacity" type="number" min="1" inputmode="numeric" :placeholder="choice.trip_capacity ? String(choice.trip_capacity) : 'ไม่จำกัด'" />
                </label>
                <label class="so-open"><input v-model="choice.is_available" type="checkbox" /> เปิดให้เลือก</label>
              </div>
            </div>
          </section>

          <div class="modal-footer">
            <button type="button" class="btn-secondary" :disabled="saving" @click="close">ปิด</button>
            <button v-if="data.groups.length" type="button" class="btn-primary" :disabled="saving" @click="save">
              {{ saving ? 'กำลังบันทึก…' : 'บันทึกเฉพาะรอบนี้' }}
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import api from '../lib/axios';
import { apiErrorMessage } from '../lib/apiError';
import { useToast } from '../lib/toast';

const props = defineProps({
  schedule: { type: Object, default: null },
});
const emit = defineEmits(['close', 'saved']);
const toast = useToast();

const data = ref(null);
const loading = ref(false);
const saving = ref(false);

const url = (id) => `/admin/schedules/${id}/options`;
const orNull = (value) => (value === '' || value === null || value === undefined ? null : Number(value));

async function load(id) {
  loading.value = true;
  data.value = null;
  try {
    data.value = (await api.get(url(id))).data.data;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดตัวเลือกไม่สำเร็จ'));
    emit('close');
  } finally {
    loading.value = false;
  }
}

async function save() {
  saving.value = true;
  try {
    const res = await api.put(url(props.schedule.id), {
      choices: data.value.groups.flatMap((group) => group.choices.map((choice) => ({
        choice_id: choice.id,
        price: orNull(choice.price),
        capacity: orNull(choice.capacity),
        is_available: choice.is_available,
      }))),
    });
    data.value = res.data.data;
    toast.success(res.data.message || 'บันทึกตัวเลือกของรอบนี้แล้ว');
    emit('saved');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
}

const close = () => {
  if (!saving.value) emit('close');
};

watch(() => props.schedule?.id, (id) => id && load(id), { immediate: true });
</script>

<style scoped src="../pages/admin/admin-shared.css"></style>
<style scoped>
.so-modal { max-width: 720px; }
.so-title-icon { color: #2d7a4f; margin-right: 8px; vertical-align: -4px; }
.so-subtitle { margin: 4px 0 0; font-size: 13px; color: #6b7280; }
.so-muted { color: #6b7280; font-size: 14px; margin: 0 0 10px; }
.so-h3 { font-size: 16px; font-weight: 700; color: #111827; margin: 0 0 8px; }
section + section { margin-top: 24px; }
.so-sum, .so-edit { border: 1px solid #e5e7eb; border-radius: 12px; margin-bottom: 12px; overflow: hidden; }
.so-sum > strong, .so-edit > strong { display: block; padding: 10px 14px; font-size: 14px; background: #f9fafb; color: #111827; }
.so-row { border-top: 1px solid #e5e7eb; font-size: 14px; }
.so-row summary { display: flex; justify-content: space-between; gap: 12px; padding: 10px 14px; cursor: pointer; color: #111827; }
.so-row.warn summary { color: #92400e; background: #fffbeb; }
.so-count { font-weight: 700; white-space: nowrap; }
.so-row ul { list-style: none; margin: 0; padding: 0 14px 10px; }
.so-row li { padding: 3px 0; color: #374151; }
.so-row li small { color: #6b7280; margin-left: 6px; }
.so-row li.off { text-decoration: line-through; color: #9ca3af; }
.so-row .so-muted { padding: 0 14px; }
.so-choice { display: grid; grid-template-columns: minmax(0, 1fr) 130px 110px auto; gap: 10px; align-items: end; padding: 12px 14px; border-top: 1px solid #e5e7eb; }
.so-choice.off { background: #f9fafb; }
.so-name { font-size: 14px; font-weight: 600; color: #111827; align-self: center; }
.so-name small { display: block; font-weight: 400; color: #6b7280; }
.so-choice label { display: flex; flex-direction: column; gap: 4px; font-size: 12px; color: #6b7280; }
.so-choice input[type='number'] { width: 100%; height: 38px; padding: 0 10px; border: 1px solid #e5e7eb; border-radius: 10px; font: inherit; font-size: 14px; color: #111827; }
.so-choice .so-open { flex-direction: row; align-items: center; height: 38px; font-size: 14px; color: #374151; }
@media (max-width: 640px) {
  .so-choice { grid-template-columns: 1fr 1fr; }
  .so-name, .so-choice .so-open { grid-column: 1 / -1; }
}
</style>
