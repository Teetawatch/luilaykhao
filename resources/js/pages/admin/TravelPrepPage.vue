<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <span class="material-symbols-rounded">flight_takeoff</span>
          เตรียมบิน
        </h1>
        <p class="page-subtitle">
          ตั๋ว เอกสาร วีซ่า ประกัน และสถานะเที่ยวบินของรอบที่บินหรือไปต่างประเทศ ลูกค้าเห็นชุดเดียวกันนี้ในแอป
        </p>
      </div>
      <div class="tp-head-actions">
        <button v-if="panel" class="btn-secondary" type="button" @click="closePanel">
          <span class="material-symbols-rounded">arrow_back</span>
          กลับไปที่รอบ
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
      <div v-if="loadingRounds" class="loading-state"><div class="spinner"></div></div>
      <div v-else-if="!rounds.length" class="table-card empty-state">
        {{ loadError || 'ยังไม่มีรอบที่บินหรือไปต่างประเทศที่กำลังจะออก' }}
        <button v-if="loadError" class="btn-secondary" type="button" @click="loadRounds">ลองใหม่</button>
      </div>

      <template v-else>
        <div class="form-group tp-round">
          <label for="tp-round">รอบเดินทาง</label>
          <select id="tp-round" :value="selectedId" @change="select(Number($event.target.value))">
            <option v-for="r in rounds" :key="r.schedule_id" :value="r.schedule_id">
              {{ thaiDate(r.departure_date) }} · {{ r.trip_title }} · พร้อม {{ r.ready }}/{{ r.people }} คน{{ r.is_flight ? ` · ออกตั๋ว ${r.ticketed}/${r.people}` : '' }}
            </option>
          </select>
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
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../lib/axios';
import { apiErrorMessage } from '../../lib/apiError';
import { useToast } from '../../lib/toast';
import { thaiDate } from '../../components/admin/travel/travelPrep';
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
const selectedId = ref(null);
const loadingRounds = ref(true);
const loadingRound = ref(false);
const loadError = ref('');
const panel = ref(''); // '' = รอบเดินทาง | contacts | airlines
const tab = ref('people');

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
  }
};

const select = async (id) => {
  selectedId.value = id;
  loadingRound.value = true;
  router.replace({ query: { ...route.query, round: id } });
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
  if (changedLogos && selectedId.value) select(selectedId.value);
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
  const wanted = Number(route.query.round);
  const first = rounds.value.find((r) => r.schedule_id === wanted) || rounds.value[0];
  if (first) select(first.schedule_id);
};

onMounted(loadRounds);
</script>

<style scoped>
@import './admin-shared.css';

.tp-head-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.tp-round { margin-bottom: 16px; max-width: 760px; }
.tp-tabs { display: flex; gap: 4px; border-bottom: 1px solid #e5e7eb; margin-bottom: 16px; overflow-x: auto; }
.tp-tabs button {
  padding: 10px 14px; border: 0; border-bottom: 2px solid transparent; background: none;
  font-size: 14px; font-weight: 600; color: #6b7280; white-space: nowrap; cursor: pointer;
}
.tp-tabs button.on { color: var(--color-accent); border-bottom-color: var(--color-accent); }
</style>
