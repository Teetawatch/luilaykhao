<template>
  <!-- เตรียมรถและทีม — รถ (เลือก/รถเช่าคันใหม่จากรถต้นแบบ) + คนขับ + สตาฟ บันทึกครั้งเดียว
       ดู AdminScheduleCrewController: เปลี่ยนรถผ่านตัวกันผังที่นั่ง แจ้งคนขับ/ลูกค้า/สตาฟตามทางเดิม -->
  <div v-if="schedule" class="modal-overlay" @click.self="close">
    <div class="modal-card crew-modal">
      <div class="modal-header">
        <div>
          <h2>
            <span class="material-symbols-rounded crew-title-icon">assignment_ind</span>
            เตรียมรถและทีม
          </h2>
          <p class="crew-subtitle">
            {{ crew?.schedule.trip_title || schedule.trip?.title }} — {{ dateLabel(crew?.schedule.departure_date || schedule.departure_date) }}
            <template v-if="crew"> · จองแล้ว {{ crew.schedule.booked_seats }}/{{ crew.schedule.total_seats }} ที่</template>
          </p>
        </div>
        <button class="modal-close" :disabled="saving" @click="close"><span class="material-symbols-rounded">close</span></button>
      </div>

      <div class="modal-body">
        <p v-if="loading" class="crew-muted">กำลังโหลด…</p>
        <template v-else-if="crew">
          <!-- ① รถ -->
          <section class="crew-section">
            <h3><span class="crew-step">1</span> รถ</h3>
            <div class="crew-tabs">
              <button type="button" class="crew-tab" :class="{ active: form.vehicle_mode === 'existing' }" @click="form.vehicle_mode = 'existing'">
                <span class="material-symbols-rounded">airport_shuttle</span> ใช้รถที่มีอยู่
              </button>
              <button type="button" class="crew-tab" :class="{ active: form.vehicle_mode === 'new' }" @click="startNewVehicle">
                <span class="material-symbols-rounded">add_circle</span> รถเช่า / คันใหม่
              </button>
            </div>

            <div v-if="form.vehicle_mode === 'existing'" class="form-group">
              <VehicleSelect v-model="form.vehicle_id" :vehicles="vehicleList" empty-label="ไม่ใช้รถ (ยังไม่ระบุ)" />
              <p v-if="chosenVehicle" class="crew-hint">
                {{ vehicleTypeLabel(chosenVehicle.type) }} {{ chosenVehicle.capacity }} ที่
                <template v-if="chosenVehicle.license_plate"> · {{ chosenVehicle.license_plate }}</template>
                <template v-if="chosenVehicle.color"> · สี{{ chosenVehicle.color }}</template>
                <span v-if="capacityShort" class="crew-warn-inline"> · รถจุ {{ chosenVehicle.capacity }} ที่ แต่รอบเปิดขาย {{ crew.schedule.total_seats }} ที่</span>
              </p>
            </div>

            <div v-else class="form-grid crew-grid">
              <div class="form-group full-width">
                <label>รถต้นแบบ <small class="crew-muted">— ใช้ชนิดรถ จำนวนที่นั่ง และผังที่นั่งของคันนี้</small></label>
                <VehicleSelect v-model="form.template_vehicle_id" :vehicles="vehicleList" empty-label="เลือกรถต้นแบบ" />
              </div>
              <div class="form-group">
                <label>ป้ายทะเบียน *</label>
                <input v-model.trim="form.license_plate" type="text" maxlength="20" placeholder="เช่น 1กข 4835" />
                <small v-if="plateClash" class="crew-warn-inline">
                  ทะเบียนนี้มีแล้ว ({{ plateClash.name }}) —
                  <button type="button" class="crew-link" @click="useClash">ใช้คันนี้แทน</button>
                </small>
              </div>
              <div class="form-group">
                <label>สี</label>
                <input v-model.trim="form.color" type="text" maxlength="50" list="crew-colors" placeholder="เช่น ขาว" />
                <datalist id="crew-colors">
                  <option v-for="c in colors" :key="c" :value="c" />
                </datalist>
              </div>
              <div class="form-group">
                <label>รุ่น</label>
                <input v-model.trim="form.model" type="text" maxlength="100" :placeholder="templateVehicle?.model || 'เช่น Toyota Commuter'" />
              </div>
              <div class="form-group">
                <label>ชื่อเรียก</label>
                <input v-model.trim="form.vehicle_name" type="text" maxlength="255" :placeholder="autoName" />
              </div>
            </div>
          </section>

          <!-- ② คนขับ -->
          <section class="crew-section" :class="{ 'crew-disabled': !hasVehicle }">
            <h3><span class="crew-step">2</span> คนขับ</h3>
            <p v-if="!hasVehicle" class="crew-muted">เลือกรถก่อน คนขับผูกอยู่กับรถ</p>
            <template v-else>
              <div class="crew-tabs">
                <button type="button" class="crew-tab" :class="{ active: form.driver_mode === 'keep' }" @click="form.driver_mode = 'keep'">
                  {{ form.vehicle_mode === 'new' ? 'ยังไม่ระบุ' : 'คนขับเดิมของรถ' }}
                </button>
                <button type="button" class="crew-tab" :class="{ active: form.driver_mode === 'existing' }" @click="form.driver_mode = 'existing'">
                  เลือกจากทะเบียน
                </button>
                <button type="button" class="crew-tab" :class="{ active: form.driver_mode === 'new' }" @click="form.driver_mode = 'new'">
                  คนขับใหม่
                </button>
              </div>

              <p v-if="form.driver_mode === 'keep' && form.vehicle_mode === 'existing'" class="crew-hint">
                <template v-if="chosenVehicle?.driver_name">{{ chosenVehicle.driver_name }}<template v-if="chosenVehicle.driver_phone"> · {{ chosenVehicle.driver_phone }}</template></template>
                <template v-else>รถคันนี้ยังไม่มีคนขับ</template>
              </p>

              <div v-if="form.driver_mode === 'existing'" class="form-group">
                <select v-model="form.driver_id">
                  <option :value="null" disabled>— เลือกคนขับ —</option>
                  <option v-for="d in drivers" :key="d.id" :value="d.id">{{ d.name }}{{ d.phone ? ` · ${d.phone}` : '' }}</option>
                </select>
              </div>

              <div v-if="form.driver_mode === 'new'" class="form-grid crew-grid">
                <div class="form-group">
                  <label>ชื่อคนขับ *</label>
                  <input v-model.trim="form.driver_name" type="text" maxlength="100" placeholder="เช่น สมศักดิ์" />
                </div>
                <div class="form-group">
                  <label>เบอร์โทร</label>
                  <input v-model.trim="form.driver_phone" type="tel" maxlength="20" placeholder="08x-xxx-xxxx" />
                </div>
                <p class="crew-hint full-width">เพิ่มเข้าทะเบียนคนขับให้ด้วย ครั้งหน้าเลือกจากรายชื่อได้เลย (เบอร์ซ้ำกับคนที่มีอยู่ = ใช้คนเดิม)</p>
              </div>

              <p v-if="driverWarning" class="crew-warn">
                <span class="material-symbols-rounded">info</span>
                {{ driverWarning }}
              </p>
            </template>
          </section>

          <!-- ③ สตาฟ -->
          <section class="crew-section">
            <h3><span class="crew-step">3</span> สตาฟ <small class="crew-muted">({{ form.staff_ids.length }} คน)</small></h3>

            <button v-if="crew.previous?.staff?.length" type="button" class="crew-prev" @click="usePreviousTeam">
              <span class="material-symbols-rounded">history</span>
              <span>
                ใช้ทีมเดียวกับรอบ {{ dateLabel(crew.previous.departure_date) }}
                <small>{{ crew.previous.staff.map(staffLabel).join(', ') }}</small>
              </span>
            </button>

            <div class="crew-chips">
              <span v-for="s in selectedStaff" :key="s.id" class="crew-chip">
                {{ staffLabel(s) }}
                <button type="button" @click="removeStaff(s.id)" :title="`เอา ${s.name} ออก`">
                  <span class="material-symbols-rounded">close</span>
                </button>
              </span>
              <span v-if="!selectedStaff.length" class="crew-muted">ยังไม่มีสตาฟ</span>
            </div>

            <div class="crew-search">
              <span class="material-symbols-rounded">person_search</span>
              <input v-model="staffQuery" type="text" placeholder="พิมพ์ชื่อ ชื่อเล่น หรือเบอร์ เพื่อเพิ่มสตาฟ" />
            </div>
            <ul v-if="staffQuery.trim()" class="crew-results">
              <li v-for="s in staffMatches" :key="s.id">
                <button type="button" @click="addStaff(s)">
                  <span class="material-symbols-rounded">person_add</span>
                  {{ staffLabel(s) }} <small v-if="s.phone">{{ s.phone }}</small>
                </button>
              </li>
              <li v-if="!staffMatches.length" class="crew-muted">ไม่พบสตาฟที่ตรงกับ “{{ staffQuery }}”</li>
            </ul>
          </section>

          <p class="crew-muted crew-footnote">
            บันทึกแล้วคนขับ สตาฟที่เพิ่มเข้ามา และลูกค้าในรอบจะได้แจ้งเตือนตามปกติ
          </p>

          <div class="modal-footer">
            <button type="button" class="btn-secondary" :disabled="saving" @click="close">ยกเลิก</button>
            <button type="button" class="btn-primary" :disabled="!canSave || saving" @click="save">
              {{ saving ? 'กำลังบันทึก…' : 'บันทึก' }}
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import VehicleSelect from './VehicleSelect.vue';
import { vehicleTypeLabel } from '../lib/vehicleDisplay';
import { apiErrorMessage } from '../lib/apiError';

const props = defineProps({
  schedule: { type: Object, default: null },
  // รายการรถจากหน้ารอบเดินทาง (โหลดไว้แล้ว ไม่ต้องยิงซ้ำ)
  vehicles: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'saved']);
const toast = useToast();

const colors = ['ขาว', 'ดำ', 'เทา', 'เงิน', 'น้ำเงิน', 'แดง'];

const loading = ref(false);
const saving = ref(false);
const crew = ref(null);
const drivers = ref([]);
const staffUsers = ref([]);
const staffQuery = ref('');
const initialStaffIds = ref([]);
// รถที่เพิ่งสร้าง/รถของรอบที่หลุดจากรายการ ต้องยังเลือกได้
const extraVehicles = ref([]);

const blank = () => ({
  vehicle_mode: 'existing',
  vehicle_id: null,
  template_vehicle_id: null,
  license_plate: '',
  color: '',
  model: '',
  vehicle_name: '',
  driver_mode: 'keep',
  driver_id: null,
  driver_name: '',
  driver_phone: '',
  staff_ids: [],
});
const form = reactive(blank());

const vehicleList = computed(() => {
  const ids = new Set(props.vehicles.map((v) => v.id));
  return [...props.vehicles, ...extraVehicles.value.filter((v) => !ids.has(v.id))];
});
const findVehicle = (id) => vehicleList.value.find((v) => v.id === id) || null;

const chosenVehicle = computed(() => (form.vehicle_mode === 'existing' ? findVehicle(form.vehicle_id) : null));
const templateVehicle = computed(() => findVehicle(form.template_vehicle_id));
const hasVehicle = computed(() => (form.vehicle_mode === 'new' ? !!form.template_vehicle_id : !!form.vehicle_id));

const capacityShort = computed(() => chosenVehicle.value?.capacity
  && crew.value && chosenVehicle.value.capacity < crew.value.schedule.total_seats);

const autoName = computed(() => {
  const label = templateVehicle.value ? vehicleTypeLabel(templateVehicle.value.type) : 'รถตู้';
  return `${label} ${form.license_plate || '(ทะเบียน)'}`;
});

const normalizePlate = (p) => (p || '').replace(/[\s\-.]+/g, '').toLowerCase();
const plateClash = computed(() => {
  const wanted = normalizePlate(form.license_plate);
  if (form.vehicle_mode !== 'new' || !wanted) return null;
  return vehicleList.value.find((v) => normalizePlate(v.license_plate) === wanted) || null;
});

// เปลี่ยนคนขับของรถที่มีอยู่ = เปลี่ยนให้ทุกรอบที่ใช้รถคันนั้น
const driverWarning = computed(() => {
  if (form.vehicle_mode !== 'existing' || form.driver_mode === 'keep' || !chosenVehicle.value) return '';
  const current = crew.value?.vehicle;
  const others = current && current.id === chosenVehicle.value.id
    ? current.other_upcoming_rounds
    : chosenVehicle.value.upcoming_schedules_count;
  return others > 0
    ? `คนขับผูกอยู่กับรถ — รถคันนี้มีอีก ${others} รอบที่ยังไม่ออก รอบเหล่านั้นจะเปลี่ยนคนขับตามไปด้วย`
    : '';
});

const staffById = computed(() => {
  const map = new Map();
  for (const s of [...staffUsers.value, ...(crew.value?.staff || []), ...(crew.value?.previous?.staff || [])]) {
    if (!map.has(s.id)) map.set(s.id, s);
  }
  return map;
});
const selectedStaff = computed(() => form.staff_ids.map((id) => staffById.value.get(id)).filter(Boolean));
const staffLabel = (s) => (s.nickname ? `${s.nickname} (${s.name})` : s.name);
const staffMatches = computed(() => {
  const q = staffQuery.value.trim().toLowerCase();
  if (!q) return [];
  return staffUsers.value
    .filter((s) => !form.staff_ids.includes(s.id))
    .filter((s) => [s.name, s.nickname, s.phone].some((f) => (f || '').toLowerCase().includes(q)))
    .slice(0, 8);
});

const addStaff = (s) => {
  if (!form.staff_ids.includes(s.id)) form.staff_ids.push(s.id);
  staffQuery.value = '';
};
const removeStaff = (id) => {
  form.staff_ids = form.staff_ids.filter((x) => x !== id);
};
const usePreviousTeam = () => {
  form.staff_ids = crew.value.previous.staff.map((s) => s.id);
};

const startNewVehicle = () => {
  form.vehicle_mode = 'new';
  // ต้นแบบที่เดาได้ดีที่สุด: รถของรอบนี้ → รถของรอบก่อน
  if (!form.template_vehicle_id) {
    form.template_vehicle_id = crew.value?.vehicle?.id || crew.value?.previous?.vehicle?.id || null;
  }
  if (form.driver_mode === 'keep') form.driver_mode = 'existing';
};
const useClash = () => {
  form.vehicle_mode = 'existing';
  form.vehicle_id = plateClash.value.id;
  form.driver_mode = 'keep';
};

const staffChanged = computed(() => {
  const a = [...form.staff_ids].sort((x, y) => x - y).join(',');
  const b = [...initialStaffIds.value].sort((x, y) => x - y).join(',');
  return a !== b;
});

const canSave = computed(() => {
  if (form.vehicle_mode === 'new') {
    if (!form.template_vehicle_id || !form.license_plate || plateClash.value) return false;
  }
  if (hasVehicle.value) {
    if (form.driver_mode === 'existing' && !form.driver_id) return false;
    if (form.driver_mode === 'new' && !form.driver_name) return false;
  }
  return true;
});

const dateLabel = (iso) => (iso
  ? new Date(`${String(iso).slice(0, 10)}T00:00:00+07:00`).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit', timeZone: 'Asia/Bangkok' })
  : '');

const load = async (id) => {
  loading.value = true;
  crew.value = null;
  Object.assign(form, blank());
  staffQuery.value = '';
  try {
    const [crewRes, driversRes, staffRes] = await Promise.all([
      api.get(`/admin/schedules/${id}/crew`),
      api.get('/admin/drivers', { params: { active_only: 1, per_page: 500 } }),
      api.get('/admin/staff/users', { params: { per_page: 500 } }),
    ]);
    crew.value = crewRes.data.data;
    drivers.value = driversRes.data.data || [];
    staffUsers.value = staffRes.data.data || [];

    const current = crew.value.vehicle;
    if (current && !props.vehicles.some((v) => v.id === current.id)) extraVehicles.value.push(current);
    form.vehicle_id = current?.id || null;
    form.staff_ids = crew.value.staff.map((s) => s.id);
    initialStaffIds.value = [...form.staff_ids];
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดข้อมูลไม่สำเร็จ'));
    emit('close');
  } finally {
    loading.value = false;
  }
};

watch(() => props.schedule?.id, (id) => {
  if (id) load(id);
}, { immediate: true });

const close = () => {
  if (!saving.value) emit('close');
};

const save = async () => {
  if (!canSave.value) return;

  const currentId = crew.value.vehicle?.id || null;
  let vehicleMode = form.vehicle_mode;
  if (vehicleMode === 'existing') {
    if (!form.vehicle_id) vehicleMode = currentId ? 'none' : 'keep';
    else if (form.vehicle_id === currentId) vehicleMode = 'keep';
  }
  if (vehicleMode === 'none' && !window.confirm('เอารถออกจากรอบนี้?')) return;

  const body = { vehicle_mode: vehicleMode };
  if (vehicleMode === 'existing') body.vehicle_id = form.vehicle_id;
  if (vehicleMode === 'new') {
    Object.assign(body, {
      template_vehicle_id: form.template_vehicle_id,
      license_plate: form.license_plate,
      color: form.color || null,
      model: form.model || null,
      vehicle_name: form.vehicle_name || null,
    });
  }
  if (vehicleMode !== 'none' && hasVehicle.value) {
    body.driver_mode = form.driver_mode;
    if (form.driver_mode === 'existing') body.driver_id = form.driver_id;
    if (form.driver_mode === 'new') {
      body.driver_name = form.driver_name;
      body.driver_phone = form.driver_phone || null;
    }
  }
  if (staffChanged.value) body.staff_ids = form.staff_ids;

  saving.value = true;
  try {
    const res = await api.put(`/admin/schedules/${props.schedule.id}/crew`, body);
    toast.success(res.data.message || 'บันทึกแล้ว');
    emit('saved', { crew: res.data.data, vehicleCreated: vehicleMode === 'new' });
    emit('close');
  } catch (e) {
    const errors = e?.response?.data?.errors;
    const first = errors ? Object.values(errors)[0]?.[0] : null;
    toast.error(first || apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
};
</script>

<style scoped src="../pages/admin/admin-shared.css"></style>
<style scoped>
.crew-modal { max-width: 640px; }
.crew-title-icon { color: #2d7a4f; margin-right: 8px; vertical-align: -4px; }
.crew-subtitle { margin: 4px 0 0; font-size: 13px; color: #6b7280; }
.crew-muted { color: #6b7280; font-weight: 400; font-size: 13px; }
.crew-section { padding: 14px 0; border-top: 1px solid #f3f4f6; }
.crew-section:first-child { border-top: none; padding-top: 0; }
.crew-section h3 { display: flex; align-items: center; gap: 8px; margin: 0 0 10px; font-size: 15px; color: #111827; }
.crew-step {
  display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px;
  border-radius: 50%; background: #f0f7f3; color: #2d7a4f; font-size: 12px; font-weight: 700;
}
.crew-disabled h3 { color: #9ca3af; }
.crew-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
.crew-tab {
  display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px;
  border: 1px solid #e5e7eb; background: #fff; font-size: 13px; color: #374151; cursor: pointer;
}
.crew-tab .material-symbols-rounded { font-size: 18px; }
.crew-tab.active { border-color: #2d7a4f; background: #f0f7f3; color: #2d7a4f; font-weight: 600; }
.crew-grid { margin-top: 4px; }
.crew-hint { margin: 6px 0 0; font-size: 13px; color: #4b5563; }
.crew-warn-inline { color: #b45309; }
.crew-warn {
  display: flex; gap: 6px; align-items: flex-start; margin: 10px 0 0; padding: 8px 12px;
  border-radius: 10px; background: #fffbeb; color: #92400e; font-size: 13px;
}
.crew-warn .material-symbols-rounded { font-size: 18px; }
.crew-link { background: none; border: none; padding: 0; color: #2d7a4f; cursor: pointer; font-size: inherit; text-decoration: underline; }
.crew-prev {
  display: flex; gap: 8px; align-items: flex-start; width: 100%; text-align: left; margin-bottom: 10px;
  padding: 10px 12px; border: 1px dashed #2d7a4f; border-radius: 10px; background: #f8fbf9; cursor: pointer;
  font-size: 14px; color: #14532d;
}
.crew-prev small { display: block; color: #4b5563; font-size: 12px; margin-top: 2px; }
.crew-prev .material-symbols-rounded { color: #2d7a4f; }
.crew-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; min-height: 28px; align-items: center; }
.crew-chip {
  display: inline-flex; align-items: center; gap: 4px; padding: 4px 6px 4px 12px; border-radius: 999px;
  background: #f0f7f3; color: #14532d; font-size: 13px;
}
.crew-chip button { display: inline-flex; background: none; border: none; cursor: pointer; color: #4b5563; padding: 0; }
.crew-chip .material-symbols-rounded { font-size: 16px; }
.crew-search {
  display: flex; align-items: center; gap: 8px; padding: 0 12px; border: 1px solid #e5e7eb; border-radius: 10px; background: #fff;
}
.crew-search .material-symbols-rounded { color: #9ca3af; font-size: 20px; }
.crew-search input { flex: 1; border: none; outline: none; padding: 9px 0; font-size: 14px; background: transparent; }
.crew-results { list-style: none; margin: 6px 0 0; padding: 4px; border: 1px solid #e5e7eb; border-radius: 10px; max-height: 220px; overflow-y: auto; }
.crew-results li.crew-muted { padding: 8px 10px; }
.crew-results button {
  display: flex; align-items: center; gap: 8px; width: 100%; text-align: left; padding: 8px 10px;
  border: none; background: none; border-radius: 8px; cursor: pointer; font-size: 14px; color: #111827;
}
.crew-results button:hover { background: #f0f7f3; }
.crew-results button small { color: #6b7280; margin-left: auto; }
.crew-results .material-symbols-rounded { color: #2d7a4f; font-size: 18px; }
.crew-footnote { margin: 6px 0 0; }
@media (max-width: 560px) {
  .crew-grid { grid-template-columns: 1fr; }
}
</style>
