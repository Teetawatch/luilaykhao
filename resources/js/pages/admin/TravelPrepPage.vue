<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <span class="material-symbols-rounded">flight_takeoff</span>
          เตรียมบิน
        </h1>
        <p class="page-subtitle">
          ตั๋ว เอกสาร วีซ่า ประกัน และสถานะเที่ยวบินของรอบที่เดินทางด้วยเครื่องบิน ลูกค้าเห็นชุดเดียวกันนี้ในแอป
        </p>
      </div>
      <div class="tp-head-actions">
        <button v-if="panel" class="btn-secondary" type="button" @click="closePanel">
          <span class="material-symbols-rounded">arrow_back</span>
          {{ selectedId ? 'กลับไปที่รอบ' : 'กลับไปที่รายการรอบ' }}
        </button>
        <template v-else>
          <button class="btn-secondary" type="button" @click="panel = 'airlines'">
            <span class="material-symbols-rounded">flight</span>
            โลโก้สายการบิน
          </button>
          <button class="btn-secondary" type="button" @click="panel = 'contacts'">
            <span class="material-symbols-rounded">account_balance</span>
            เบอร์สถานทูต
          </button>
        </template>
      </div>
    </div>

    <AdminEmbassyContacts v-if="panel === 'contacts'" />
    <AdminAirlineLogos v-else-if="panel === 'airlines'" />

    <template v-else>
      <!-- รายการรอบบิน แยกตามทริป -->
      <template v-if="!selectedId">
        <div v-if="loadingRounds" class="loading-state"><div class="spinner"></div></div>
        <div v-else-if="!rounds.length" class="table-card empty-state">
          {{ loadError || 'ยังไม่มีรอบที่เดินทางด้วยเครื่องบินที่กำลังจะออก' }}
          <button v-if="loadError" class="btn-secondary" type="button" @click="loadRounds">ลองใหม่</button>
        </div>
        <template v-else>
          <div v-if="tripCount > 1" class="form-group tp-search">
            <label for="tp-search">ค้นหาทริป</label>
            <input id="tp-search" v-model="search" type="search" placeholder="ชื่อทริปหรือประเทศ" />
          </div>
          <div v-if="!trips.length" class="table-card empty-state">ไม่พบทริปที่ค้นหา</div>

          <section v-for="trip in trips" :key="trip.trip_id" class="table-card tp-trip">
            <header>
              <h2>{{ trip.title }}</h2>
              <p>
                <template v-if="trip.country">{{ trip.country }} · </template>{{ trip.rounds.length }} รอบ · ผู้เดินทาง {{ trip.people }} คน
              </p>
            </header>
            <button v-for="r in visibleRounds(trip)" :key="r.schedule_id" type="button" class="tp-round" @click="open(r.schedule_id)">
              <span class="tp-date">
                <strong>{{ thaiDateRange(r.departure_date, r.return_date) }}</strong>
                <span v-if="r.unsent_files" class="tp-unsent">มีเอกสารยังไม่แจ้งลูกค้า {{ r.unsent_files }} ไฟล์</span>
              </span>
              <span v-if="!r.people" class="tp-none">ยังไม่มีผู้เดินทาง</span>
              <template v-else>
                <span class="tp-count" :class="{ done: r.ticketed === r.people }"><small>ออกตั๋วแล้ว</small>{{ r.ticketed }}/{{ r.people }} คน</span>
                <span class="tp-count" :class="{ done: r.ready === r.people }"><small>เอกสารพร้อม</small>{{ r.ready }}/{{ r.people }} คน</span>
              </template>
              <span class="material-symbols-rounded tp-go" aria-hidden="true">chevron_right</span>
            </button>
            <button v-if="trip.rounds.length > visibleRounds(trip).length" type="button" class="tp-more" @click="expanded.add(trip.trip_id)">
              ดูอีก {{ trip.rounds.length - ROUNDS_SHOWN }} รอบ
            </button>
          </section>
        </template>
      </template>

      <!-- รอบที่เลือก -->
      <template v-else>
        <div class="tp-current">
          <button class="btn-secondary" type="button" @click="router.push({ query: {} })">
            <span class="material-symbols-rounded">arrow_back</span>
            ทุกรอบบิน
          </button>
          <div v-if="current" class="tp-current-name">
            <h2>{{ current.trip_title }}</h2>
            <p v-if="siblings.length < 2">{{ thaiDateRange(current.departure_date, current.return_date) }}</p>
          </div>
          <div v-if="siblings.length > 1" class="form-group">
            <label for="tp-sibling">รอบของทริปนี้</label>
            <select id="tp-sibling" :value="selectedId" @change="open(Number($event.target.value))">
              <option v-for="r in siblings" :key="r.schedule_id" :value="r.schedule_id">
                {{ thaiDateRange(r.departure_date, r.return_date) }} ({{ r.people }} คน)
              </option>
            </select>
          </div>
        </div>

        <div v-if="loadingRound" class="loading-state"><div class="spinner"></div></div>
        <template v-else-if="round">
          <div class="tp-tabs" role="tablist">
            <button v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key"
              :class="{ on: tab === t.key }" @click="tab = t.key">{{ t.label }}</button>
          </div>

          <AdminTravelPeople v-if="tab === 'people'" :round="round" @updated="apply" />
          <AdminTravelFiles v-else-if="tab === 'files'" :round="round" @updated="apply" />
          <AdminFlightStatus v-else-if="tab === 'flight' && round.flight" :round="round" @updated="apply" />
          <AdminTravelInfo v-else :key="round.schedule_id" :round="round" @updated="apply" />
        </template>
      </template>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../lib/axios';
import { apiErrorMessage } from '../../lib/apiError';
import { useToast } from '../../lib/toast';
import { groupByTrip, thaiDateRange } from '../../components/admin/travel/travelPrep';
import AdminAirlineLogos from '../../components/admin/travel/AdminAirlineLogos.vue';
import AdminEmbassyContacts from '../../components/admin/travel/AdminEmbassyContacts.vue';
import AdminFlightStatus from '../../components/admin/travel/AdminFlightStatus.vue';
import AdminTravelFiles from '../../components/admin/travel/AdminTravelFiles.vue';
import AdminTravelInfo from '../../components/admin/travel/AdminTravelInfo.vue';
import AdminTravelPeople from '../../components/admin/travel/AdminTravelPeople.vue';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const rounds = ref([]);
const round = ref(null);
const search = ref('');
const expanded = reactive(new Set()); // ทริปที่กดดูครบทุกรอบ
const loadingRounds = ref(true);
const loadingRound = ref(false);
const loadError = ref('');
const panel = ref(''); // '' = รอบเดินทาง | contacts | airlines
const tab = ref('people');

// ที่อยู่หน้าเว็บเป็นตัวบอกว่าเปิดรอบไหน ปุ่มย้อนกลับของเบราว์เซอร์จึงพากลับมาที่รายการได้
const selectedId = computed(() => Number(route.query.round) || null);
const open = (id) => router.push({ query: { round: id } });

const ROUNDS_SHOWN = 5;
const tripCount = computed(() => groupByTrip(rounds.value).length);
const trips = computed(() => groupByTrip(rounds.value, search.value));
const visibleRounds = (trip) => (expanded.has(trip.trip_id) ? trip.rounds : trip.rounds.slice(0, ROUNDS_SHOWN));

const current = computed(() => rounds.value.find((r) => r.schedule_id === selectedId.value) || round.value);
const siblings = computed(() => rounds.value.filter((r) => r.trip_id === current.value?.trip_id));

const tabs = computed(() => [
  { key: 'people', label: 'ผู้เดินทาง' },
  { key: 'files', label: `เอกสาร${round.value?.unsent_files ? ` (ยังไม่แจ้ง ${round.value.unsent_files})` : ''}` },
  ...(round.value?.flight ? [{ key: 'flight', label: 'แจ้งเที่ยวบิน' }] : []),
  { key: 'info', label: 'ที่พัก ประกัน ข้อกำหนด' },
]);

const apply = (data) => {
  round.value = data;
  const row = rounds.value.find((r) => r.schedule_id === data.schedule_id);
  if (row) {
    row.people = data.people.length;
    row.ready = data.people.filter((p) => p.ready).length;
    row.ticketed = data.people.filter((p) => p.ticketed).length;
    row.unsent_files = data.unsent_files;
  }
};

const loadRound = async (id) => {
  loadingRound.value = true;
  try {
    const { data } = await api.get(`/admin/schedules/${id}/travel-prep`);
    // กดเปลี่ยนรอบเร็ว ๆ คำตอบของรอบก่อนอาจมาทีหลัง
    if (selectedId.value !== id) return;
    round.value = data.data;
    if (tab.value === 'flight' && !round.value.flight) tab.value = 'people';
  } catch (e) {
    if (selectedId.value !== id) return;
    round.value = null;
    toast.error(apiErrorMessage(e, 'โหลดรอบนี้ไม่สำเร็จ'));
  } finally {
    if (selectedId.value === id) loadingRound.value = false;
  }
};

// โลโก้ที่เพิ่งอัปโหลดต้องขึ้นในแท็บเที่ยวบินทันที จึงโหลดรอบที่เปิดอยู่ใหม่
const closePanel = () => {
  const changedLogos = panel.value === 'airlines';
  panel.value = '';
  if (changedLogos && selectedId.value) loadRound(selectedId.value);
};

const loadRounds = async () => {
  loadingRounds.value = true;
  loadError.value = '';
  try {
    const { data } = await api.get('/admin/travel-prep');
    rounds.value = data.data || [];
  } catch (e) {
    loadError.value = apiErrorMessage(e, 'โหลดรายการรอบไม่สำเร็จ');
  } finally {
    loadingRounds.value = false;
  }
};

watch(selectedId, (id) => {
  round.value = null;
  tab.value = 'people';
  if (id) loadRound(id);
}, { immediate: true });

onMounted(loadRounds);
</script>

<style scoped>
@import './admin-shared.css';

.tp-head-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.tp-search { margin-bottom: 16px; max-width: 360px; }
.tp-trip { margin-bottom: 16px; }
.tp-trip header { padding: 14px 16px; background: #f9fafb; border-bottom: 1px solid #e5e7eb; }
.tp-trip h2, .tp-current h2 { margin: 0; font-size: 17px; font-weight: 700; color: #111827; overflow-wrap: anywhere; }
.tp-trip header p, .tp-current p { margin: 2px 0 0; font-size: 14px; color: #6b7280; }
.tp-round {
  display: grid; grid-template-columns: minmax(0, 1fr) 120px 120px 24px; gap: 4px 16px; align-items: center;
  width: 100%; min-height: 60px; padding: 10px 16px; border: 0; border-top: 1px solid #f3f4f6;
  background: #fff; text-align: left; font-size: 15px; color: #111827; cursor: pointer;
}
.tp-trip header + .tp-round { border-top: 0; }
.tp-round:hover { background: #f9fafb; }
.tp-round:focus-visible, .tp-more:focus-visible { outline: 2px solid var(--color-accent); outline-offset: -2px; }
.tp-date strong { display: block; font-weight: 600; }
.tp-unsent { font-size: 13px; color: #854d0e; }
.tp-count { font-variant-numeric: tabular-nums; font-weight: 600; }
.tp-count small { display: block; font-size: 13px; font-weight: 400; color: #6b7280; }
.tp-count.done { color: #166534; }
.tp-none { grid-column: 2 / 4; font-size: 14px; color: #6b7280; }
.tp-go { color: #9ca3af; }
.tp-more {
  width: 100%; min-height: 44px; border: 0; border-top: 1px solid #f3f4f6; background: #fff;
  font-size: 14px; font-weight: 600; color: var(--color-accent); cursor: pointer;
}
.tp-current { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; margin-bottom: 16px; }
.tp-current-name { flex: 1 1 260px; min-width: 0; }
@media (max-width: 640px) {
  .tp-search { max-width: none; }
  .tp-round { grid-template-columns: 1fr 1fr 24px; }
  .tp-date { grid-column: 1 / 3; }
  .tp-count { grid-row: 2; }
  .tp-none { grid-column: 1 / 3; grid-row: 2; }
  .tp-go { grid-column: 3; grid-row: 1 / 3; }
  .tp-current .form-group { flex: 1 1 100%; }
}
.tp-tabs { display: flex; gap: 4px; border-bottom: 1px solid #e5e7eb; margin-bottom: 16px; overflow-x: auto; }
.tp-tabs button {
  padding: 10px 14px; border: 0; border-bottom: 2px solid transparent; background: none;
  font-size: 14px; font-weight: 600; color: #6b7280; white-space: nowrap; cursor: pointer;
}
.tp-tabs button.on { color: var(--color-accent); border-bottom-color: var(--color-accent); }
</style>
