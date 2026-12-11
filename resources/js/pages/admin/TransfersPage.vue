<template>
  <div class="admin-page transfers-page">
    <div class="page-header">
      <div>
        <h1 class="page-title"><span class="material-symbols-rounded">airport_shuttle</span> รถรับส่ง (สนามบิน/โรงแรม)</h1>
        <p class="page-subtitle">
          ขายคู่ใบจองทริปที่ยืนยันแล้ว — ลูกค้าจ่ายผ่านยอดเพิ่มเติม ค้างจ่ายเกิน 24 ชม. หรือเหลือไม่ถึง 6 ชม. ก่อนเวลารับ ระบบยกเลิกเอง
          · จัดได้เฉพาะรถที่มีใบอนุญาตขนส่งและประกันครบ หรือรถพาร์ทเนอร์ที่กรอกเลขใบอนุญาต
        </p>
      </div>
      <div class="head-actions">
        <button v-if="tab === 'services'" class="btn-primary" @click="openService()">
          <span class="material-symbols-rounded">add</span> เพิ่มบริการ
        </button>
      </div>
    </div>

    <div class="tab-row">
      <button :class="{ active: tab === 'jobs' }" @click="tab = 'jobs'">
        งานรถรับส่ง <span v-if="summary.unassigned" class="tab-badge">{{ summary.unassigned }}</span>
      </button>
      <button :class="{ active: tab === 'services' }" @click="tab = 'services'">บริการที่ขาย</button>
    </div>

    <!-- ─── งาน ─── -->
    <template v-if="tab === 'jobs'">
      <div class="summary-row">
        <button v-for="tile in tiles" :key="tile.key" class="summary-tile" :class="[`tone-${tile.tone}`, { active: filters.status === tile.key }]"
          @click="filters.status = filters.status === tile.key ? 'upcoming' : tile.key; loadJobs()">
          <span class="summary-label">{{ tile.label }}</span>
          <span class="summary-value">{{ tile.count }} งาน</span>
        </button>
      </div>

      <div class="filters-bar">
        <select v-model="filters.status" @change="loadJobs">
          <option value="upcoming">ยังไม่ถึงวัน</option>
          <option value="unassigned">ยังไม่จัดรถ</option>
          <option value="awaiting_payment">รอลูกค้าจ่าย</option>
          <option value="confirmed">ยืนยันแล้ว</option>
          <option value="completed">วิ่งเสร็จแล้ว</option>
          <option value="cancelled">ยกเลิก</option>
          <option value="all">ทั้งหมด</option>
        </select>
        <input v-model="filters.from" type="date" @change="loadJobs" />
        <input v-model="filters.to" type="date" @change="loadJobs" />
        <div class="search-box">
          <span class="material-symbols-rounded">search</span>
          <input v-model="filters.q" placeholder="เลขงาน / เลขจอง / ชื่อ / เบอร์ / เที่ยวบิน" @input="debouncedLoad" />
        </div>
      </div>

      <div v-if="loadingJobs" class="loading-state"><div class="spinner"></div></div>
      <div v-else-if="!jobs.length" class="empty-state">
        <span class="material-symbols-rounded">airport_shuttle</span>
        <p>ไม่มีงานรถรับส่งในตัวกรองนี้</p>
      </div>

      <div v-else class="job-list">
        <article v-for="j in jobs" :key="j.id" class="job-card" :class="{ unassigned: j.status === 'confirmed' && !j.assigned }">
          <header class="job-head">
            <span class="status-pill" :class="`st-${j.status}`">{{ statusLabel(j) }}</span>
            <span class="job-ref">{{ j.ref }}</span>
            <span class="job-when"><span class="material-symbols-rounded">{{ j.kind === 'airport' ? 'flight' : 'hotel' }}</span>{{ formatDate(j.service_date) }} · {{ j.pickup_time }} น.</span>
            <span class="job-price">฿{{ money(j.price) }}</span>
          </header>

          <div class="job-route">
            <strong>{{ j.service_title }}</strong>
            <span>{{ j.direction === 'to' ? `${j.place_name} → ${j.destination_name}` : `${j.destination_name} → ${j.place_name}` }}</span>
            <a :href="`https://maps.google.com/?q=${j.place_lat},${j.place_lng}`" target="_blank" rel="noopener" class="map-link">
              <span class="material-symbols-rounded">map</span> ที่พักบนแผนที่
            </a>
          </div>

          <div class="job-meta">
            <span v-if="j.flight_number"><span class="material-symbols-rounded">flight</span>{{ j.flight_number }} {{ j.direction === 'from' ? 'ลง' : 'ออก' }} {{ j.flight_time }}</span>
            <span><span class="material-symbols-rounded">group</span>{{ j.passengers }} คน · กระเป๋า {{ j.luggage }} · {{ j.vehicle_label }}</span>
            <span><span class="material-symbols-rounded">call</span>{{ j.contact_name }} {{ j.contact_phone }}</span>
            <router-link :to="{ path: '/admin/bookings', query: { search: j.booking_ref } }">
              <span class="material-symbols-rounded">confirmation_number</span>{{ j.booking_ref }} · {{ j.trip_title }}
            </router-link>
          </div>
          <p v-if="j.note" class="job-note">หมายเหตุลูกค้า: {{ j.note }}</p>

          <div v-if="j.assigned" class="job-assigned">
            <span class="material-symbols-rounded">local_taxi</span>
            {{ j.vehicle_plate }}<template v-if="j.vehicle_desc"> ({{ j.vehicle_desc }})</template> · {{ j.driver_name }} {{ j.driver_phone }}
            <template v-if="j.provider_name"> · {{ j.provider_name }}</template>
            <template v-if="j.provider_license_no"> · ใบอนุญาต {{ j.provider_license_no }}</template>
          </div>
          <p v-if="j.status === 'cancelled'" class="job-note">ยกเลิก: {{ j.cancel_reason }}</p>

          <footer class="job-actions">
            <button v-if="j.status === 'confirmed'" class="btn-primary sm" @click="openAssign(j)">
              <span class="material-symbols-rounded">local_taxi</span> {{ j.assigned ? 'เปลี่ยนรถ' : 'จัดรถ' }}
            </button>
            <button class="btn-secondary sm" @click="copyShare(j)">
              <span class="material-symbols-rounded">content_copy</span> คัดลอกส่งคนขับ
            </button>
            <button class="btn-secondary sm" @click="openNote(j)">
              <span class="material-symbols-rounded">edit_note</span> ต้นทุน/โน้ต<template v-if="j.cost != null"> (฿{{ money(j.cost) }})</template>
            </button>
            <button v-if="j.status === 'confirmed' && j.assigned" class="btn-secondary sm" @click="complete(j)">
              <span class="material-symbols-rounded">task_alt</span> วิ่งเสร็จแล้ว
            </button>
            <button v-if="['awaiting_payment', 'confirmed'].includes(j.status)" class="btn-danger sm" @click="openCancel(j)">
              ยกเลิก
            </button>
          </footer>
        </article>
      </div>
    </template>

    <!-- ─── บริการ ─── -->
    <template v-else>
      <div v-if="loadingServices" class="loading-state"><div class="spinner"></div></div>
      <div v-else-if="!services.length" class="empty-state">
        <span class="material-symbols-rounded">add_road</span>
        <p>ยังไม่มีบริการรถรับส่ง — เพิ่มบริการแล้วผูกกับทริปที่จะขายคู่</p>
      </div>
      <div v-else class="service-list">
        <article v-for="s in services" :key="s.id" class="service-card" :class="{ off: !s.is_active }">
          <div class="service-main">
            <span class="kind-chip" :class="s.kind">{{ s.kind === 'airport' ? `สนามบิน ${s.airport_code || ''}` : 'โรงแรม/สถานที่' }}</span>
            <h3>{{ s.title }}</h3>
            <p class="muted">ปลายทาง: {{ s.destination_name }} · {{ s.directions.map(directionLabel).join(' / ') }}
              · จองล่วงหน้า {{ s.min_hours_ahead }} ชม. · รอฟรี {{ s.free_wait_minutes }} นาที
              <template v-if="s.pickup_zone"> · มีเขตรับ-ส่ง</template></p>
            <p class="muted">
              <span v-for="t in s.vehicle_tiers" :key="t.key" class="tier-chip">{{ t.label }} ≤{{ t.max_passengers }} คน ฿{{ money(t.price) }}</span>
            </p>
            <p class="muted">ขายกับ: {{ s.trips.length ? s.trips.map(t => t.title).join(', ') : '— ยังไม่ผูกทริป (ลูกค้ายังไม่เห็น)' }}</p>
          </div>
          <div class="service-side">
            <span v-if="!s.is_active" class="status-badge status-inactive">ปิดขาย</span>
            <span v-if="s.open_bookings_count" class="muted">{{ s.open_bookings_count }} งานเปิดอยู่</span>
            <button class="btn-secondary sm" @click="openService(s)">แก้ไข</button>
            <button class="btn-danger sm" @click="removeService(s)">ลบ</button>
          </div>
        </article>
      </div>
    </template>

    <!-- ─── ฟอร์มบริการ ─── -->
    <div v-if="serviceForm" class="modal-overlay" @click.self="serviceForm = null">
      <div class="modal-card wide">
        <div class="modal-header">
          <h3>{{ serviceForm.id ? 'แก้ไขบริการรถรับส่ง' : 'เพิ่มบริการรถรับส่ง' }}</h3>
          <button class="modal-close" @click="serviceForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-grid">
            <div class="form-group">
              <label>ประเภท</label>
              <select v-model="serviceForm.kind">
                <option value="place">โรงแรม ↔ สถานที่ท่องเที่ยว / จุดนัด</option>
                <option value="airport">โรงแรม ↔ สนามบิน</option>
              </select>
            </div>
            <div class="form-group">
              <label>ชื่อบริการ (ลูกค้าเห็น)</label>
              <input v-model="serviceForm.title" :placeholder="serviceForm.kind === 'airport' ? 'รถรับส่งสนามบินเชียงใหม่' : 'รถรับส่งโรงแรม → จุดนัดทริป'" />
            </div>
            <div class="form-group">
              <label>{{ serviceForm.kind === 'airport' ? 'ชื่อสนามบิน' : 'ปลายทาง (สถานที่/จุดนัด)' }}</label>
              <input v-model="serviceForm.destination_name" :placeholder="serviceForm.kind === 'airport' ? 'สนามบินเชียงใหม่ (CNX)' : 'ประตูท่าแพ'" />
            </div>
            <div v-if="serviceForm.kind === 'airport'" class="form-group">
              <label>รหัสสนามบิน</label>
              <input v-model="serviceForm.airport_code" maxlength="8" placeholder="CNX" />
            </div>
            <div v-else class="form-group">
              <label>พื้นที่/จังหวัด</label>
              <input v-model="serviceForm.area" placeholder="เชียงใหม่" />
            </div>
            <div class="form-group">
              <label>พิกัดปลายทาง (lat, lng)</label>
              <input v-model="serviceForm.destination_latlng" placeholder="18.7668, 98.9626" />
            </div>
            <div class="form-group">
              <label>ทิศที่ขาย</label>
              <div class="check-row">
                <label><input v-model="serviceForm.directions" type="checkbox" value="to" /> {{ serviceForm.kind === 'airport' ? 'ส่งไปสนามบิน' : 'ไปปลายทาง' }}</label>
                <label><input v-model="serviceForm.directions" type="checkbox" value="from" /> {{ serviceForm.kind === 'airport' ? 'รับจากสนามบิน' : 'กลับจากปลายทาง' }}</label>
              </div>
            </div>
            <div class="form-group">
              <label>จองล่วงหน้าอย่างน้อย (ชม.)</label>
              <input v-model.number="serviceForm.min_hours_ahead" type="number" min="0" />
            </div>
            <div class="form-group">
              <label>{{ serviceForm.kind === 'airport' ? 'รอฟรีหลังเครื่องลง (นาที)' : 'รอฟรี (นาที)' }}</label>
              <input v-model.number="serviceForm.free_wait_minutes" type="number" min="0" />
            </div>
            <div class="form-group">
              <label>เวลาเดินทางโดยประมาณ (นาที)</label>
              <input v-model.number="serviceForm.duration_minutes" type="number" min="5" placeholder="45" />
            </div>
            <div class="form-group">
              <label>ลำดับ</label>
              <input v-model.number="serviceForm.sort_order" type="number" min="0" />
            </div>
            <div class="form-group full-width">
              <label>รายละเอียด (ลูกค้าเห็น)</label>
              <textarea v-model="serviceForm.description" rows="2" placeholder="รวมค่าทางด่วนและค่าน้ำมัน รถส่วนตัวไม่แชร์กับคนอื่น"></textarea>
            </div>
            <div class="form-group full-width">
              <label>{{ serviceForm.kind === 'airport' ? 'จุดนัดในสนามบิน (ตามกติกาของสนามบินนั้น)' : 'คำแนะนำจุดนัด' }}</label>
              <textarea v-model="serviceForm.meeting_instructions" rows="2" placeholder="รอที่ประตู 3 ชั้น 1 คนขับถือป้ายชื่อ · สนามบินนี้ห้ามจอดรอหน้าอาคาร"></textarea>
            </div>

            <div class="form-group full-width">
              <label>ราคาต่อคันตามขนาดรถ</label>
              <div v-for="(t, i) in serviceForm.vehicle_tiers" :key="i" class="tier-row">
                <input v-model="t.label" placeholder="รถตู้ VIP" />
                <input v-model.number="t.max_passengers" type="number" min="1" placeholder="นั่งได้ (คน)" />
                <input v-model.number="t.max_luggage" type="number" min="0" placeholder="กระเป๋าใหญ่ (ใบ)" />
                <input v-model.number="t.price" type="number" min="0" placeholder="ราคา ฿" />
                <button class="btn-icon" @click="serviceForm.vehicle_tiers.splice(i, 1)"><span class="material-symbols-rounded">delete</span></button>
              </div>
              <button class="btn-secondary sm" @click="serviceForm.vehicle_tiers.push({ label: '', max_passengers: null, max_luggage: null, price: null })">
                <span class="material-symbols-rounded">add</span> เพิ่มขนาดรถ
              </button>
            </div>

            <div class="form-group full-width">
              <label>ขายคู่กับทริป</label>
              <input v-model="tripSearch" placeholder="ค้นชื่อทริป..." />
              <div class="trip-pick">
                <label v-for="t in filteredTrips" :key="t.id"><input v-model="serviceForm.trip_ids" type="checkbox" :value="t.id" /> {{ t.title }}</label>
              </div>
            </div>

            <div class="form-group full-width">
              <label>เขตฝั่งที่พักที่รถไปรับ-ส่งได้ (ไม่วาด = ได้ทุกที่)</label>
              <AdminPickupZoneEditor v-model="serviceForm.pickup_zone" :center="destinationCenter" />
            </div>

            <div class="form-group">
              <label class="inline"><input v-model="serviceForm.is_active" type="checkbox" /> เปิดขาย</label>
            </div>
          </div>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="serviceForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="saveService">{{ saving ? 'กำลังบันทึก...' : 'บันทึก' }}</button>
        </div>
      </div>
    </div>

    <!-- ─── จัดรถ ─── -->
    <div v-if="assignForm" class="modal-overlay" @click.self="assignForm = null">
      <div class="modal-card">
        <div class="modal-header">
          <h3>จัดรถ {{ assignForm.job.ref }}</h3>
          <button class="modal-close" @click="assignForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="check-row mb">
            <label><input v-model="assignForm.mode" type="radio" value="fleet" /> รถในทะเบียน</label>
            <label><input v-model="assignForm.mode" type="radio" value="partner" /> รถพาร์ทเนอร์</label>
          </div>
          <div v-if="assignForm.mode === 'fleet'" class="form-grid">
            <div class="form-group full-width">
              <label>รถ</label>
              <select v-model="assignForm.vehicle_id" @change="onVehicle">
                <option :value="null">— เลือกรถ —</option>
                <option v-for="v in options.vehicles" :key="v.id" :value="v.id" :disabled="!!v.problem">
                  {{ v.license_plate || v.name }} · {{ v.name }}{{ v.problem ? ' — ใช้ไม่ได้' : '' }}
                </option>
              </select>
              <small v-if="selectedVehicleProblem" class="warn">{{ selectedVehicleProblem }}</small>
            </div>
            <div class="form-group full-width">
              <label>คนขับ</label>
              <select v-model="assignForm.driver_id">
                <option :value="null">— คนขับประจำรถ —</option>
                <option v-for="d in options.drivers" :key="d.id" :value="d.id" :disabled="!!d.problem">
                  {{ d.name }} {{ d.phone }}{{ d.problem ? ' — ใบขับขี่ไม่ครบ' : '' }}
                </option>
              </select>
            </div>
            <p class="muted full-width">รถที่ใช้ไม่ได้ = ยังไม่กรอกเลขใบอนุญาตประกอบการขนส่ง/ประกัน หรือหมดอายุก่อนวันงาน แก้ได้ที่หน้า "จัดการยานพาหนะ"</p>
          </div>
          <div v-else class="form-grid">
            <div class="form-group"><label>ผู้ประกอบการรถ</label><input v-model="assignForm.provider_name" /></div>
            <div class="form-group"><label>เลขใบอนุญาตประกอบการขนส่ง</label><input v-model="assignForm.provider_license_no" /></div>
            <div class="form-group"><label>ทะเบียนรถ</label><input v-model="assignForm.vehicle_plate" /></div>
            <div class="form-group"><label>สี/รุ่นรถ</label><input v-model="assignForm.vehicle_desc" placeholder="ขาว · Toyota Commuter" /></div>
            <div class="form-group"><label>ชื่อคนขับ</label><input v-model="assignForm.driver_name" /></div>
            <div class="form-group"><label>เบอร์คนขับ</label><input v-model="assignForm.driver_phone" /></div>
          </div>
          <p class="muted">ลูกค้าจะได้รับแจ้งทะเบียนรถและเบอร์คนขับทันที</p>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="assignForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="saveAssign">บันทึกและแจ้งลูกค้า</button>
        </div>
      </div>
    </div>

    <!-- ─── ยกเลิก ─── -->
    <div v-if="cancelForm" class="modal-overlay" @click.self="cancelForm = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h3>ยกเลิก {{ cancelForm.job.ref }}</h3>
          <button class="modal-close" @click="cancelForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label>เหตุผล (ลูกค้าเห็น)</label>
            <input v-model="cancelForm.reason" placeholder="เที่ยวบินยกเลิก / ลูกค้าขอยกเลิก" />
          </div>
          <label v-if="cancelForm.job.status === 'confirmed'" class="inline mt">
            <input v-model="cancelForm.remove_charge" type="checkbox" /> ถอดยอด ฿{{ money(cancelForm.job.price) }} ออกจากใบจอง (แล้วโอนคืนลูกค้าเอง)
          </label>
          <p v-else class="muted">ยังไม่จ่าย — ยอดจะถูกถอดออกจากใบจอง</p>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="cancelForm = null">ไม่ยกเลิก</button>
          <button class="btn-danger" :disabled="saving" @click="saveCancel">ยืนยันยกเลิก</button>
        </div>
      </div>
    </div>

    <!-- ─── ต้นทุน/โน้ต ─── -->
    <div v-if="noteForm" class="modal-overlay" @click.self="noteForm = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h3>ต้นทุนและโน้ตทีมงาน</h3>
          <button class="modal-close" @click="noteForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group"><label>ต้นทุน (จ่ายพาร์ทเนอร์/ค่าน้ำมัน) ฿</label><input v-model.number="noteForm.cost" type="number" min="0" /></div>
          <div class="form-group"><label>โน้ต (ลูกค้าไม่เห็น)</label><textarea v-model="noteForm.admin_note" rows="3"></textarea></div>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="noteForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="saveNote">บันทึก</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import AdminPickupZoneEditor from '../../components/AdminPickupZoneEditor.vue';
import './admin-shared.css';

/**
 * รถรับส่งโรงแรม ↔ สถานที่ท่องเที่ยว และ ↔ สนามบิน (TransferBookingService)
 * แท็บงาน = จัดรถ/ยกเลิก/ปิดงาน · แท็บบริการ = ตั้งปลายทาง ราคาต่อคัน เขตรับ-ส่ง และทริปที่ขายคู่
 */
const toast = useToast();
const route = useRoute();
const router = useRouter();

const tab = ref('jobs');
const jobs = ref([]);
const services = ref([]);
const summary = ref({});
const options = ref({ trips: [], vehicles: [], drivers: [] });
const loadingJobs = ref(true);
const loadingServices = ref(true);
const filters = reactive({ status: 'upcoming', from: '', to: '', q: '' });

const serviceForm = ref(null);
const assignForm = ref(null);
const cancelForm = ref(null);
const noteForm = ref(null);
const saving = ref(false);
const formError = ref('');
const tripSearch = ref('');

const tiles = computed(() => [
  { key: 'unassigned', label: 'จ่ายแล้ว ยังไม่จัดรถ', tone: 'amber', count: summary.value.unassigned ?? 0 },
  { key: 'awaiting_payment', label: 'รอลูกค้าจ่าย', tone: 'grey', count: summary.value.awaiting_payment ?? 0 },
  { key: 'confirmed', label: 'ยืนยันแล้ว (ยังไม่ถึงวัน)', tone: 'green', count: summary.value.upcoming ?? 0 },
]);

const filteredTrips = computed(() => {
  const q = tripSearch.value.trim().toLowerCase();
  const picked = new Set(serviceForm.value?.trip_ids || []);
  return options.value.trips
    .filter((t) => !q || t.title.toLowerCase().includes(q) || picked.has(t.id))
    .slice(0, 80);
});

const destinationCenter = computed(() => {
  const [lat, lng] = parseLatLng(serviceForm.value?.destination_latlng);
  return lat != null ? [lat, lng] : null;
});

const selectedVehicleProblem = computed(() => {
  const v = options.value.vehicles.find((x) => x.id === assignForm.value?.vehicle_id);
  return v?.problem || '';
});

function money(n) {
  return Number(n || 0).toLocaleString();
}

function formatDate(d) {
  return d ? new Date(`${d}T12:00:00`).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' }) : '';
}

function directionLabel(d) {
  return d === 'to' ? 'ขาไป' : 'ขากลับ';
}

function statusLabel(j) {
  if (j.status === 'confirmed') return j.assigned ? 'จัดรถแล้ว' : 'ยังไม่จัดรถ';
  return { awaiting_payment: 'รอจ่าย', completed: 'วิ่งเสร็จ', cancelled: 'ยกเลิก' }[j.status] || j.status;
}

function parseLatLng(text) {
  const parts = String(text || '').split(',').map((p) => Number(p.trim()));
  return parts.length === 2 && parts.every((n) => Number.isFinite(n)) && String(text).trim() ? parts : [null, null];
}

let timer = null;
function debouncedLoad() {
  clearTimeout(timer);
  timer = setTimeout(loadJobs, 350);
}

async function loadJobs() {
  loadingJobs.value = true;
  try {
    const today = new Date().toISOString().slice(0, 10);
    const status = filters.status === 'upcoming' ? 'all' : filters.status;
    const from = filters.from || (filters.status === 'upcoming' ? today : '');
    const res = await api.get('/admin/transfers', { params: { status, from, to: filters.to, q: filters.q } });
    jobs.value = res.data.data.items.filter((j) => filters.status !== 'upcoming' || j.status !== 'cancelled');
    summary.value = res.data.data.summary;
  } catch (e) {
    toast.error(e?.response?.data?.message || 'โหลดงานไม่สำเร็จ');
  } finally {
    loadingJobs.value = false;
  }
}

async function loadServices() {
  loadingServices.value = true;
  try {
    const res = await api.get('/admin/transfer-services');
    services.value = res.data.data;
  } catch (e) {
    toast.error(e?.response?.data?.message || 'โหลดบริการไม่สำเร็จ');
  } finally {
    loadingServices.value = false;
  }
}

async function loadOptions(date) {
  try {
    const res = await api.get('/admin/transfers/options', { params: { date } });
    options.value = res.data.data;
  } catch {
    // ฟอร์มยังใช้ได้ แค่ไม่มีตัวเลือก
  }
}

function openService(s = null) {
  formError.value = '';
  tripSearch.value = '';
  serviceForm.value = s
    ? {
      ...s,
      destination_latlng: s.destination_lat != null ? `${s.destination_lat}, ${s.destination_lng}` : '',
      vehicle_tiers: s.vehicle_tiers.map((t) => ({ ...t })),
      trip_ids: [...s.trip_ids],
      directions: [...s.directions],
      pickup_zone: s.pickup_zone || [],
    }
    : {
      kind: 'airport', title: '', description: '', area: '', destination_name: '', destination_latlng: '',
      airport_code: '', meeting_instructions: '', directions: ['to', 'from'], pickup_zone: [],
      vehicle_tiers: [
        { label: 'รถเก๋ง', max_passengers: 3, max_luggage: 2, price: null },
        { label: 'รถตู้', max_passengers: 9, max_luggage: 8, price: null },
      ],
      free_wait_minutes: 60, min_hours_ahead: 24, duration_minutes: null, is_active: true, sort_order: 0, trip_ids: [],
    };
  if (!options.value.trips.length) loadOptions();
}

async function saveService() {
  const f = serviceForm.value;
  const [lat, lng] = parseLatLng(f.destination_latlng);
  saving.value = true;
  formError.value = '';
  try {
    const payload = {
      ...f,
      destination_lat: lat,
      destination_lng: lng,
      vehicle_tiers: f.vehicle_tiers.filter((t) => t.label && t.max_passengers && t.price !== null && t.price !== ''),
      pickup_zone: f.pickup_zone?.length >= 3 ? f.pickup_zone : null,
    };
    if (f.id) await api.put(`/admin/transfer-services/${f.id}`, payload);
    else await api.post('/admin/transfer-services', payload);
    serviceForm.value = null;
    toast.success('บันทึกบริการแล้ว');
    loadServices();
  } catch (e) {
    formError.value = e?.response?.data?.message || 'บันทึกไม่สำเร็จ';
  } finally {
    saving.value = false;
  }
}

async function removeService(s) {
  if (!confirm(`ลบบริการ "${s.title}"? (มีงานแล้วจะปิดขายแทน)`)) return;
  try {
    const res = await api.delete(`/admin/transfer-services/${s.id}`);
    toast.success(res.data.message);
    loadServices();
  } catch (e) {
    toast.error(e?.response?.data?.message || 'ลบไม่สำเร็จ');
  }
}

async function openAssign(j) {
  formError.value = '';
  await loadOptions(j.service_date);
  assignForm.value = {
    job: j,
    mode: j.provider_name ? 'partner' : 'fleet',
    vehicle_id: j.vehicle_id,
    driver_id: j.driver_id,
    provider_name: j.provider_name || '',
    provider_license_no: j.provider_license_no || '',
    vehicle_plate: j.vehicle_id ? '' : (j.vehicle_plate || ''),
    vehicle_desc: j.vehicle_id ? '' : (j.vehicle_desc || ''),
    driver_name: j.vehicle_id ? '' : (j.driver_name || ''),
    driver_phone: j.vehicle_id ? '' : (j.driver_phone || ''),
  };
}

function onVehicle() {
  const v = options.value.vehicles.find((x) => x.id === assignForm.value.vehicle_id);
  if (v?.driver_id && !assignForm.value.driver_id) assignForm.value.driver_id = v.driver_id;
}

async function saveAssign() {
  const f = assignForm.value;
  const payload = f.mode === 'fleet'
    ? { vehicle_id: f.vehicle_id, driver_id: f.driver_id }
    : {
      provider_name: f.provider_name, provider_license_no: f.provider_license_no, vehicle_plate: f.vehicle_plate,
      vehicle_desc: f.vehicle_desc, driver_name: f.driver_name, driver_phone: f.driver_phone,
    };
  saving.value = true;
  formError.value = '';
  try {
    await api.post(`/admin/transfers/${f.job.id}/assign`, payload);
    assignForm.value = null;
    toast.success('จัดรถและแจ้งลูกค้าแล้ว');
    loadJobs();
  } catch (e) {
    formError.value = e?.response?.data?.message || 'บันทึกไม่สำเร็จ';
  } finally {
    saving.value = false;
  }
}

function openCancel(j) {
  formError.value = '';
  cancelForm.value = { job: j, reason: '', remove_charge: false };
}

async function saveCancel() {
  saving.value = true;
  formError.value = '';
  try {
    await api.post(`/admin/transfers/${cancelForm.value.job.id}/cancel`, {
      reason: cancelForm.value.reason,
      remove_charge: cancelForm.value.remove_charge,
    });
    cancelForm.value = null;
    toast.success('ยกเลิกแล้ว');
    loadJobs();
  } catch (e) {
    formError.value = e?.response?.data?.message || 'ยกเลิกไม่สำเร็จ';
  } finally {
    saving.value = false;
  }
}

function openNote(j) {
  noteForm.value = { job: j, cost: j.cost, admin_note: j.admin_note || '' };
}

async function saveNote() {
  saving.value = true;
  try {
    await api.put(`/admin/transfers/${noteForm.value.job.id}`, { cost: noteForm.value.cost === '' ? null : noteForm.value.cost, admin_note: noteForm.value.admin_note });
    noteForm.value = null;
    loadJobs();
  } catch (e) {
    toast.error(e?.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    saving.value = false;
  }
}

async function complete(j) {
  try {
    await api.post(`/admin/transfers/${j.id}/complete`);
    loadJobs();
  } catch (e) {
    toast.error(e?.response?.data?.message || 'ปิดงานไม่สำเร็จ');
  }
}

async function copyShare(j) {
  try {
    await navigator.clipboard.writeText(j.share_text);
    toast.success('คัดลอกแล้ว — วางใน LINE ส่งคนขับได้เลย');
  } catch {
    toast.error('คัดลอกไม่สำเร็จ');
  }
}

watch(tab, (t) => {
  if (t === 'services' && loadingServices.value) loadServices();
});

onMounted(async () => {
  loadJobs();
  await loadServices();
  if (route.query.tab === 'services') tab.value = 'services';
  // ลิงก์จากหน้า "บริการรถตู้": ?tab=services&new=1 เปิดฟอร์มเพิ่ม, &edit=<id> เปิดฟอร์มแก้ไข
  if (route.query.new) openService();
  else if (route.query.edit) {
    const hit = services.value.find((x) => String(x.id) === String(route.query.edit));
    if (hit) openService(hit);
  }
  if (route.query.new || route.query.edit) {
    const { new: _n, edit: _e, ...rest } = route.query;
    router.replace({ query: rest });
  }
});
</script>

<style scoped>
.head-actions { display: flex; gap: 8px; }
.tab-row { display: flex; gap: 6px; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; }
.tab-row button { padding: 10px 16px; font-weight: 700; color: #6b7280; border-bottom: 2px solid transparent; display: flex; align-items: center; gap: 6px; }
.tab-row button.active { color: #2d7a4f; border-color: #2d7a4f; }
.tab-badge { background: #f59e0b; color: #fff; border-radius: 999px; font-size: 11px; padding: 1px 7px; }
.summary-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; margin-bottom: 14px; }
.summary-tile { text-align: left; padding: 12px 14px; border-radius: 12px; border: 1px solid #e5e7eb; background: #fff; display: flex; flex-direction: column; gap: 2px; }
.summary-tile.active { border-color: #2d7a4f; box-shadow: 0 0 0 2px rgba(45, 122, 79, 0.15); }
.summary-label { font-size: 12px; color: #6b7280; font-weight: 600; }
.summary-value { font-size: 18px; font-weight: 800; color: #111827; }
.tone-amber .summary-value { color: #b45309; }
.tone-green .summary-value { color: #15803d; }
.filters-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.filters-bar select, .filters-bar input[type='date'] { padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; }
.job-list, .service-list { display: flex; flex-direction: column; gap: 10px; margin-top: 12px; }
.job-card, .service-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 14px 16px; }
.job-card.unassigned { border-left: 4px solid #f59e0b; }
.job-head { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.job-ref { font-weight: 800; font-family: ui-monospace, monospace; font-size: 13px; }
.job-when { display: inline-flex; align-items: center; gap: 4px; font-weight: 700; }
.job-when .material-symbols-rounded { font-size: 18px; color: #2d7a4f; }
.job-price { margin-left: auto; font-weight: 800; }
.job-route { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 4px 12px; align-items: center; font-size: 14px; }
.map-link { display: inline-flex; align-items: center; gap: 2px; color: #2563eb; font-size: 13px; }
.map-link .material-symbols-rounded { font-size: 16px; }
.job-meta { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 4px 16px; font-size: 13px; color: #4b5563; }
.job-meta span, .job-meta a { display: inline-flex; align-items: center; gap: 4px; }
.job-meta .material-symbols-rounded { font-size: 16px; color: #9ca3af; }
.job-note { margin-top: 6px; font-size: 13px; color: #6b7280; }
.job-assigned { margin-top: 8px; display: flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 700; color: #166534; background: #f0fdf4; border-radius: 8px; padding: 6px 10px; }
.job-actions { margin-top: 10px; display: flex; flex-wrap: wrap; gap: 6px; }
.sm { padding: 6px 10px !important; font-size: 13px !important; }
.status-pill { font-size: 12px; font-weight: 800; padding: 3px 10px; border-radius: 999px; background: #f3f4f6; color: #4b5563; }
.st-confirmed { background: #fef3c7; color: #92400e; }
.job-card:not(.unassigned) .st-confirmed { background: #dcfce7; color: #166534; }
.st-completed { background: #e0f2fe; color: #075985; }
.st-cancelled { background: #f3f4f6; color: #9ca3af; }
.service-card { display: flex; gap: 12px; justify-content: space-between; }
.service-card.off { opacity: 0.6; }
.service-card h3 { font-size: 16px; font-weight: 800; margin: 4px 0; }
.service-side { display: flex; flex-direction: column; gap: 6px; align-items: flex-end; }
.kind-chip { font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: #ecfdf5; color: #047857; }
.kind-chip.airport { background: #eff6ff; color: #1d4ed8; }
.tier-chip { display: inline-block; margin: 2px 6px 2px 0; padding: 1px 8px; background: #f3f4f6; border-radius: 6px; }
.muted { font-size: 13px; color: #6b7280; }
.modal-card.wide { max-width: 860px; }
.tier-row { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr auto; gap: 6px; margin-bottom: 6px; }
.trip-pick { max-height: 160px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 8px; padding: 6px 10px; display: flex; flex-direction: column; gap: 4px; }
.trip-pick label, .check-row label, label.inline { font-weight: 500; display: inline-flex; gap: 6px; align-items: center; font-size: 14px; }
.check-row { display: flex; gap: 14px; flex-wrap: wrap; }
.mb { margin-bottom: 12px; }
.mt { margin-top: 10px; }
.warn { color: #b45309; font-size: 12px; }
.form-error { margin-top: 10px; color: #dc2626; font-size: 13px; font-weight: 600; }
.full-width { grid-column: 1 / -1; }
@media (max-width: 640px) {
  .tier-row { grid-template-columns: 1fr 1fr; }
  .service-card { flex-direction: column; }
  .service-side { align-items: flex-start; flex-direction: row; flex-wrap: wrap; }
  .job-price { margin-left: 0; }
}
</style>
