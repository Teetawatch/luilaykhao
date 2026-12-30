<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title"><span class="material-symbols-rounded heading-icon">map</span> ติดตามรถแบบเรียลไทม์</h1>
        <p class="page-subtitle">
          <span class="ws-status" :class="wsConnected ? 'connected' : 'disconnected'">
            <span class="material-symbols-rounded" style="font-size: 10px;">circle</span>
            {{ wsConnected ? 'เชื่อมต่อแล้ว (Real-time)' : 'ไม่ได้เชื่อมต่อ' }}
          </span>
          <span class="scope-note">
            <span class="material-symbols-rounded">event_available</span>
            เฉพาะรถของรอบที่กำลังเดินทาง · {{ vehicles.length }} คัน
          </span>
        </p>
      </div>
      <div class="header-actions">
        <label class="toggle-trail">
          <input type="checkbox" v-model="showTrail" @change="toggleTrail" />
          <span style="display:flex;align-items:center;gap:4px;">
            <span class="material-symbols-rounded" style="font-size:16px;">route</span> แสดงเส้นทาง
          </span>
        </label>
        <button class="btn-secondary" @click="centerAll">
          <span class="material-symbols-rounded">zoom_out_map</span> แสดงทั้งหมด
        </button>
        <button class="btn-primary" @click="refreshLocations" :disabled="loading">
          <span class="material-symbols-rounded" :class="{ 'animate-spin': loading }">sync</span> รีเฟรช
        </button>
      </div>
    </div>

    <div v-if="loadError" class="track-banner">
      <span class="material-symbols-rounded">cloud_off</span> {{ loadError }}
    </div>

    <!-- รถที่ออกไปแล้วแต่ลูกค้ามองไม่เห็น — มือถือสตาฟคือ GPS ของรถ จึงต้องโทรตามสตาฟ -->
    <div v-if="attentionRows.length" class="share-alert">
      <div class="share-alert-head">
        <span class="material-symbols-rounded">location_off</span>
        ลูกค้ายังไม่เห็นตำแหน่งรถ {{ attentionRows.length }} คัน — โทรให้สตาฟเปิดแชร์ตำแหน่งในแอป
      </div>
      <div v-for="r in attentionRows" :key="r.schedule_id" class="share-alert-row">
        <div class="share-alert-info">
          <div class="share-alert-title">
            {{ r.trip_title || 'ทริป' }} · {{ r.license_plate || r.vehicle_name }}<template v-if="r.departs_time"> · ออก {{ r.departs_time }} น.</template>
          </div>
          <div class="share-alert-reason">{{ attentionText(r) }}</div>
        </div>
        <div class="share-alert-staff">
          <template v-if="r.staff.length">
            <component
              :is="u.phone ? 'a' : 'span'"
              v-for="u in r.staff"
              :key="u.id"
              :href="u.phone ? telHref(u.phone) : undefined"
              class="staff-call"
              :class="{ 'no-phone': !u.phone }"
            >
              <span class="material-symbols-rounded">{{ u.phone ? 'call' : 'person' }}</span>
              {{ u.name }}<span v-if="u.phone" class="staff-phone">{{ u.phone }}</span>
            </component>
          </template>
          <span v-else class="share-alert-none">ยังไม่มีสตาฟประจำรอบ — มอบหมายที่หน้าสตาฟ</span>
        </div>
      </div>
    </div>

    <div class="tracking-container">
      <!-- Sidebar -->
      <div class="tracking-sidebar">
        <div class="sidebar-search">
          <span class="material-symbols-rounded">search</span>
          <input v-model="searchQuery" placeholder="ค้นหารถ..." />
        </div>

        <div class="sidebar-filters">
          <div class="filter-group">
            <button v-for="t in ['all', ...VEHICLE_TYPES]" :key="t" 
              class="filter-pill" :class="{ active: filterType === t }"
              @click="filterType = t">
              {{ t === 'all' ? 'ทั้งหมด' : vehicleTypeLabel(t) }}
            </button>
          </div>
          <div class="filter-group">
            <button v-for="s in statusFilters" :key="s.key"
              class="filter-pill sm" :class="{ active: filterStatus === s.key }"
              @click="filterStatus = s.key">
              {{ s.label }}
            </button>
          </div>
        </div>

        <div class="vehicle-list">
          <div
            v-for="v in filteredVehicles"
            :key="v.vehicle_id"
            class="vehicle-list-item"
            :class="{ active: selectedVehicleId === v.vehicle_id }"
            @click="selectVehicle(v)"
          >
            <div class="vehicle-status-dot" :class="trackingState(v)"></div>
            <div class="vehicle-list-icon">
              <span class="material-symbols-rounded">{{ getVehicleIcon(v.type) }}</span>
            </div>
            <div class="vehicle-list-info">
              <div class="vehicle-list-name">{{ v.vehicle_name }}</div>
              <div class="vehicle-list-plate">{{ v.license_plate || 'ไม่มีทะเบียน' }}</div>
              <div v-if="v.trip_title" class="vehicle-list-trip">
                <span class="material-symbols-rounded">route</span>{{ v.trip_title }}
              </div>
              <div class="vehicle-list-meta">
                <span class="state-chip" :class="trackingState(v)">{{ stateLabel(v) }}</span>
                <span v-if="isOnline(v) && v.speed != null" class="meta-speed">
                  <span class="material-symbols-rounded">speed</span>{{ Math.round(v.speed) }} km/h
                </span>
                <span>{{ timeAgo(v.recorded_at) }}</span>
              </div>
            </div>
            <span class="material-symbols-rounded vehicle-list-arrow">chevron_right</span>
          </div>
          <div v-if="!filteredVehicles.length" class="vehicle-list-empty">
            <span class="material-symbols-rounded empty-icon">{{ vehicles.length ? 'filter_alt_off' : 'event_busy' }}</span>
            <p>{{ emptyMessage }}</p>
            <button v-if="vehicles.length" class="empty-reset" @click="resetFilters">ล้างตัวกรอง</button>
          </div>
        </div>

        <div class="sidebar-stats">
          <div class="stat-item online">
            <span class="stat-count">{{ onlineCount }}</span>
            <span class="stat-label">ออนไลน์</span>
          </div>
          <div class="stat-item offline">
            <span class="stat-count">{{ offlineCount }}</span>
            <span class="stat-label">ขาดสัญญาณ</span>
          </div>
          <div class="stat-item nosignal">
            <span class="stat-count">{{ noSignalCount }}</span>
            <span class="stat-label">ยังไม่ส่ง</span>
          </div>
        </div>
      </div>

      <!-- Map -->
      <div class="tracking-map-wrapper">
        <div ref="mapContainer" class="tracking-map"></div>

        <!-- Selected vehicle overlay -->
        <div v-if="selectedVehicle" class="map-info-overlay">
          <button class="map-info-close" @click="selectedVehicleId = null">
            <span class="material-symbols-rounded">close</span>
          </button>
          <div class="map-info-header">
            <span class="material-symbols-rounded icon-lg highlight">
              {{ getVehicleIcon(selectedVehicle.type) }}
            </span>
            <div>
              <div class="map-info-name">{{ selectedVehicle.vehicle_name }}</div>
              <div class="map-info-plate">{{ selectedVehicle.license_plate }}</div>
              <div v-if="selectedVehicle.trip_title" class="map-info-trip">
                <span class="material-symbols-rounded">route</span> {{ selectedVehicle.trip_title }}
              </div>
              <div v-if="roundLabel(selectedVehicle)" class="map-info-round">
                <span class="material-symbols-rounded">event</span> รอบ {{ roundLabel(selectedVehicle) }}
              </div>
            </div>
            <span class="state-chip lg" :class="trackingState(selectedVehicle)">{{ stateLabel(selectedVehicle) }}</span>
          </div>

          <div v-if="trackingState(selectedVehicle) === 'no_signal'" class="map-info-warn">
            <span class="material-symbols-rounded">gps_off</span>
            รอบนี้ยังไม่ได้รับพิกัดจากรถเลย — สตาฟยังไม่ได้เปิดแชร์ตำแหน่งในแอป
          </div>

          <!-- คนขับไม่ได้ใช้แอป มือถือสตาฟที่นั่งไปกับรถคือ GPS ของรถ -->
          <div v-if="sharingFor(selectedVehicle)" class="map-info-staff">
            <div class="map-info-staff-label">
              สตาฟรอบนี้
              <span v-if="sharingFor(selectedVehicle).sharer" class="map-info-sharer">
                · แชร์ตำแหน่งโดย {{ sharingFor(selectedVehicle).sharer.name }}
              </span>
            </div>
            <!-- สตาฟปิดเองพร้อมเหตุผล — ที่เงียบคือตั้งใจ ไม่ต้องโทรตาม -->
            <div v-if="sharingFor(selectedVehicle).stopped" class="map-info-stopped">
              <span class="material-symbols-rounded">location_disabled</span>
              <span>{{ stoppedText(sharingFor(selectedVehicle).stopped) }}</span>
            </div>
            <div v-if="sharingFor(selectedVehicle).staff.length" class="map-info-staff-list">
              <component
                :is="u.phone ? 'a' : 'span'"
                v-for="u in sharingFor(selectedVehicle).staff"
                :key="u.id"
                :href="u.phone ? telHref(u.phone) : undefined"
                class="staff-call"
                :class="{ 'no-phone': !u.phone }"
              >
                <span class="material-symbols-rounded">{{ u.phone ? 'call' : 'person' }}</span>
                {{ u.name }}<span v-if="u.phone" class="staff-phone">{{ u.phone }}</span>
              </component>
            </div>
            <div v-else class="share-alert-none">ยังไม่มีสตาฟประจำรอบ</div>
          </div>

          <div class="map-info-details">
            <div class="map-info-row" v-if="selectedVehicle.latitude != null">
              <span class="material-symbols-rounded text-icon">location_on</span>
              <span>{{ Number(selectedVehicle.latitude).toFixed(5) }}, {{ Number(selectedVehicle.longitude).toFixed(5) }}</span>
            </div>
            <div class="map-info-row" v-if="selectedVehicle.speed != null">
              <span class="material-symbols-rounded text-icon">speed</span>
              <span>{{ Math.round(selectedVehicle.speed) }} km/h</span>
            </div>
            <div class="map-info-row" v-if="selectedVehicle.heading != null">
              <span class="material-symbols-rounded text-icon">explore</span>
              <span>{{ Math.round(selectedVehicle.heading) }}°</span>
            </div>
            <div class="map-info-row">
              <span class="material-symbols-rounded text-icon">schedule</span>
              <span>{{ timeAgo(selectedVehicle.recorded_at) }}</span>
            </div>
            <div class="map-info-row" v-if="selectedVehicle.driver_name">
              <span class="material-symbols-rounded text-icon">person</span>
              <span>{{ selectedVehicle.driver_name }}</span>
            </div>
            <div class="map-info-row" v-if="trailPoints[selectedVehicle.vehicle_id]?.length">
              <span class="material-symbols-rounded text-icon">route</span>
              <span>{{ trailPoints[selectedVehicle.vehicle_id].length }} จุดในเส้นทาง</span>
            </div>
          </div>
          <!-- ETA Section -->
          <div v-if="etaData[selectedVehicle.vehicle_id]" class="map-info-eta">
            <div class="eta-header">
              <span class="material-symbols-rounded" style="font-size:14px;">route</span> ETA ถึงปลายทาง
              <span v-if="etaData[selectedVehicle.vehicle_id].source === 'haversine'"
                style="margin-left:auto;font-size:10px;font-weight:500;color:#92400e;background:#fef3c7;padding:2px 6px;border-radius:4px;border:1px solid #fde68a;">
                ประมาณการ
              </span>
            </div>
            <div class="eta-row">
              <span class="eta-badge distance"><span class="material-symbols-rounded" style="font-size:12px;">add_road</span> {{ etaData[selectedVehicle.vehicle_id].distance?.text }}</span>
              <span class="eta-badge duration"><span class="material-symbols-rounded" style="font-size:12px;">schedule</span> {{ etaData[selectedVehicle.vehicle_id].duration?.text }}</span>
            </div>
            <div v-if="etaData[selectedVehicle.vehicle_id].duration_in_traffic" class="eta-row">
              <span class="eta-badge traffic"><span class="material-symbols-rounded" style="font-size:12px;">directions_car</span> สภาพจราจร: {{ etaData[selectedVehicle.vehicle_id].duration_in_traffic?.text }}</span>
            </div>
          </div>
          <p v-if="etaError" class="map-info-error">
            <span class="material-symbols-rounded">error</span> {{ etaError }}
          </p>

          <div class="map-info-actions">
            <a :href="`tel:${selectedVehicle.driver_phone}`" class="btn-eta btn-sm" v-if="selectedVehicle.driver_phone" style="text-decoration:none;">
              <span class="material-symbols-rounded">call</span> โทรหาคนขับ
            </a>
            <button
              class="btn-eta btn-sm"
              :disabled="etaLoading || !selectedVehicle.dest_lat || selectedVehicle.latitude == null"
              :title="!selectedVehicle.dest_lat ? 'ทริปนี้ยังไม่ได้ปักพิกัดปลายทาง' : 'คำนวณเวลาถึงปลายทางของทริป'"
              @click="refreshETA(selectedVehicle)"
            >
              <span class="material-symbols-rounded animate-spin" v-if="etaLoading">progress_activity</span>
              <span class="material-symbols-rounded" v-else>directions</span>
              {{ etaData[selectedVehicle.vehicle_id] ? 'อัปเดต ETA' : 'คำนวณ ETA' }}
            </button>
            <button class="btn-danger btn-sm btn-clear-trail"
              v-if="trailPoints[selectedVehicle.vehicle_id]?.length"
              title="ล้างเส้นทาง"
              @click="clearTrail(selectedVehicle.vehicle_id)">
              <span class="material-symbols-rounded">delete</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- ค่าใช้จ่าย Google Maps — ETA ร่วมของรถเป็นตัวเดียวที่เรียก Routes API เป็นประจำ -->
    <section v-if="mapsUsage" class="maps-usage">
      <div class="maps-usage-head">
        <div>
          <h2 class="maps-usage-title">
            <span class="material-symbols-rounded">payments</span>
            Google Maps เดือนนี้ ({{ mapsUsage.month }})
          </h2>
          <p class="maps-usage-sub">
            <template v-if="mapsUsage.configured">
              ETA ร่วมคิดทุก {{ Math.round(mapsUsage.settings.refresh_seconds / 60) }} นาทีต่อรถ
              ({{ mapsUsage.settings.traffic_aware ? 'คิดสภาพจราจร' : 'ไม่คิดจราจร' }}) ·
              แผนที่ในแอป (Maps SDK) ไม่มีค่าใช้จ่าย · ราคาตรวจเมื่อ {{ mapsUsage.pricing_checked_at }}
            </template>
            <template v-else>ยังไม่ได้ตั้ง GOOGLE_MAPS_API_KEY — ETA ใช้ค่าประมาณจากเส้นตรง ไม่มีค่าใช้จ่าย</template>
          </p>
        </div>
        <div class="maps-usage-cost" :class="{ paid: mapsUsage.estimated_usd > 0 }">
          <span class="cost-label">ประมาณค่าใช้จ่าย</span>
          <span class="cost-value">${{ mapsUsage.estimated_usd.toFixed(2) }}</span>
        </div>
      </div>

      <div class="maps-usage-grid">
        <div v-for="sku in mapsUsage.skus" :key="sku.sku" class="sku-card">
          <div class="sku-label">{{ sku.label }}</div>
          <div class="sku-numbers">
            <strong>{{ sku.units.toLocaleString() }}</strong>
            <span>/ ฟรี {{ sku.free_cap.toLocaleString() }}</span>
          </div>
          <div class="sku-bar">
            <div
              class="sku-bar-fill"
              :class="usageTone(sku)"
              :style="{ width: Math.min(100, sku.percent_of_free || 0) + '%' }"
            ></div>
          </div>
          <div class="sku-meta">
            วันนี้ {{ sku.today.toLocaleString() }}/{{ sku.daily_cap.toLocaleString() }} ·
            ตอบจากแคช {{ sku.cache_hits.toLocaleString() }}
            <span v-if="sku.blocked" class="sku-blocked">· ถูกกันเพราะชนเพดาน {{ sku.blocked.toLocaleString() }}</span>
            <span
              v-if="sku.no_routes"
              title="Google ตอบว่าขับรถไปไม่ถึง เช่น หมุดอยู่บนเกาะ — แอปลากเส้นตรงแทน"
            >· ไม่มีเส้นทาง {{ sku.no_routes.toLocaleString() }}</span>
            <span
              v-if="sku.errors"
              class="sku-blocked"
              title="ต่อ Google ไม่ติด หมดเวลา หรือ Google ตอบ error — รัน php artisan maps:check เพื่อดูสาเหตุ"
            >· ระบบผิดพลาด {{ sku.errors.toLocaleString() }}</span>
          </div>
        </div>
      </div>

      <div v-if="mapsUsage.eta_sessions.length" class="eta-sessions">
        <div class="eta-sessions-title">ETA ร่วมของรอบวันนี้</div>
        <div v-for="s in mapsUsage.eta_sessions" :key="s.schedule_id" class="eta-session-row">
          <span class="material-symbols-rounded" :class="s.active ? 'on' : 'off'">
            {{ s.active ? 'sync' : 'pause_circle' }}
          </span>
          <span class="eta-session-name">{{ s.trip_title || 'ทริป' }} · {{ s.vehicle }}</span>
          <span class="eta-session-state">
            <template v-if="s.active">
              {{ s.source === 'google' ? 'Google' : 'ประมาณจากเส้นตรง' }} · {{ s.stops }} จุดรับ ·
              คิดล่าสุด {{ timeLabel(s.computed_at) }}
            </template>
            <template v-else>{{ etaReasonLabel(s.reason) }}</template>
          </span>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { addBaseTiles } from '../../lib/mapTiles';
import api from '../../lib/axios';
import { vehicleTypeIcon, vehicleTypeLabel, VEHICLE_TYPES } from '../../lib/vehicleDisplay';
import { useEchoReady } from '../../lib/echo';
import { apiErrorMessage } from '../../lib/apiError';
import { whenVisible } from '../../lib/visibility';

const whenEcho = useEchoReady(); // โหลด Reverb เฉพาะหน้านี้ (lib/echo.js)

// ─── State ───────────────────────────────────────────────
const mapContainer = ref(null);
const vehicles = ref([]);
const loading = ref(false);
const searchQuery = ref('');
const selectedVehicleId = ref(null);
const wsConnected = ref(false);
const showTrail = ref(true);
const filterType = ref('all'); // all, van, boat
const filterStatus = ref('all'); // all, moving, stopped, offline, no_signal
const loadError = ref('');
// เวลาปัจจุบันแบบ reactive — ไม่งั้น "x นาทีที่แล้ว" กับสถานะออนไลน์จะค้างจนกว่าพิกัดใหม่จะเข้า
const nowTs = ref(Date.now());
let pollInterval = null;
let clockInterval = null;

// สถานะการแชร์ + สตาฟของแต่ละรอบ — มีเบอร์โทรทีมงาน จึงมาจาก /admin เท่านั้น
// (ตำแหน่งรถมาจาก /admin/tracking/current) ถามห่างกว่าพิกัดมาก
// เพราะสถานะนี้เปลี่ยนเป็นนาที ไม่ใช่เป็นวินาที
const sharingRows = ref([]);
let sharingInterval = null;

// เก็บ trail points สำหรับแต่ละรถ
const trailPoints = ref({});   // { vehicleId: [[lat, lng], ...] }
const MAX_TRAIL_POINTS = 200;

let map = null;
let markers = {};
let trailPolylines = {};   // { vehicleId: L.Polyline }
let L = null;

// ─── Computed ────────────────────────────────────────────
const sharingBySchedule = computed(() => {
  const map = {};
  sharingRows.value.forEach(r => { map[r.schedule_id] = r; });
  return map;
});
const attentionRows = computed(() => sharingRows.value.filter(r => r.needs_attention));

function sharingFor(v) {
  return v?.schedule_id ? sharingBySchedule.value[v.schedule_id] || null : null;
}

function telHref(phone) {
  return 'tel:' + String(phone).replace(/[^\d+]/g, '');
}

function attentionText(r) {
  return r.state === 'missing'
    ? 'รถออกแล้ว แต่ยังไม่ได้เปิดแชร์ตำแหน่ง'
    : `ตำแหน่งหยุดส่งมา ${r.minutes_since} นาทีแล้ว`;
}

function stoppedText(stop) {
  const at = new Date(stop.at).toLocaleTimeString('th-TH', {
    hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok',
  });
  const by = stop.by?.name ? ` โดย ${stop.by.name}` : '';
  return `ปิดแชร์ตำแหน่งแล้ว — ${stop.reason_label}${by} · ${at} น.`;
}

// ─── ค่าใช้จ่าย Google Maps ──────────────────────────────
const mapsUsage = ref(null);
let mapsUsageInterval = null;

async function loadMapsUsage() {
  try {
    const res = await api.get('/admin/tracking/maps-usage');
    mapsUsage.value = res.data.data || null;
  } catch {
    // สถิติอย่างเดียว — ไม่มีก็ยังใช้หน้านี้ได้
  }
}

function usageTone(sku) {
  const p = sku.percent_of_free || 0;
  if (p >= 100) return 'over';
  if (p >= 80) return 'warn';
  return 'ok';
}

const ETA_REASONS = {
  not_started: 'ยังไม่เริ่ม (รอพิกัดรถ)',
  all_picked_up: 'รับครบทุกจุดแล้ว — หยุดคิด',
  trip_ended: 'ทริปจบแล้ว — หยุดคิด',
  sharing_stopped: 'สตาฟปิดแชร์ตำแหน่ง — หยุดคิด',
  outside_window: 'นอกช่วงเวลาเดินทาง',
  no_signal: 'พิกัดรถเงียบ — พักไว้',
  not_applicable: 'รอบบิน ไม่มีรถรับ',
};
function etaReasonLabel(reason) {
  return ETA_REASONS[reason] || reason || '—';
}

function timeLabel(iso) {
  if (!iso) return '—';
  return new Date(iso).toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok' }) + ' น.';
}

async function loadSharing() {
  try {
    const res = await api.get('/admin/tracking/sharing');
    sharingRows.value = res.data.data || [];
  } catch {
    // ไม่มีข้อมูลสตาฟก็ยังดูแผนที่ได้ — รอบหน้าค่อยลองใหม่
  }
}

const filteredVehicles = computed(() => {
  let list = vehicles.value;
  
  // Search
  if (searchQuery.value) {
    const q = searchQuery.value.toLowerCase();
    list = list.filter(v =>
      v.vehicle_name?.toLowerCase().includes(q) ||
      v.license_plate?.toLowerCase().includes(q)
    );
  }

  // Type Filter
  if (filterType.value !== 'all') {
    list = list.filter(v => v.type === filterType.value);
  }

  // Status Filter
  if (filterStatus.value !== 'all') {
    list = list.filter(v => trackingState(v) === filterStatus.value);
  }

  return list;
});

const selectedVehicle = computed(() =>
  vehicles.value.find(v => v.vehicle_id === selectedVehicleId.value) ?? null
);

const statusFilters = [
  { key: 'all', label: 'ทุกสถานะ' },
  { key: 'moving', label: 'กำลังวิ่ง' },
  { key: 'stopped', label: 'จอด' },
  { key: 'offline', label: 'ขาดสัญญาณ' },
  { key: 'no_signal', label: 'ยังไม่ส่ง' },
];

const emptyMessage = computed(() => {
  if (loading.value) return 'กำลังโหลด...';
  // แยกให้ชัดว่า "วันนี้ไม่มีรอบเดินทาง" กับ "ตัวกรองซ่อนรถไว้" คนละเรื่องกัน
  if (!vehicles.value.length) return 'ตอนนี้ไม่มีรอบเดินทางที่กำลังวิ่งอยู่';
  return 'ไม่มีรถตรงกับตัวกรองที่เลือก';
});

function resetFilters() {
  searchQuery.value = '';
  filterType.value = 'all';
  filterStatus.value = 'all';
}

const onlineCount = computed(() => vehicles.value.filter(isOnline).length);
const offlineCount = computed(() => vehicles.value.filter(v => trackingState(v) === 'offline').length);
const noSignalCount = computed(() => vehicles.value.filter(v => trackingState(v) === 'no_signal').length);

// ─── Helpers ─────────────────────────────────────────────
const ONLINE_WINDOW_MS = 5 * 60 * 1000;

function isOnline(v) {
  if (!v.recorded_at) return false;
  return nowTs.value - new Date(v.recorded_at).getTime() < ONLINE_WINDOW_MS;
}

// รถที่มีรอบวันนี้แต่ยังไม่เคยส่งพิกัดเลย ต่างจากรถที่ขาดสัญญาณระหว่างทาง —
// อันแรกแปลว่าคนขับยังไม่เปิดแอป ซึ่งเป็นสิ่งที่แอดมินต้องรีบตาม
function trackingState(v) {
  if (!v.recorded_at) return 'no_signal';
  if (!isOnline(v)) return 'offline';
  return v.speed > 5 ? 'moving' : 'stopped';
}

const STATE_LABELS = {
  moving: 'กำลังวิ่ง',
  stopped: 'จอดอยู่',
  offline: 'ขาดสัญญาณ',
  no_signal: 'ยังไม่ส่งสัญญาณ',
};

function stateLabel(v) {
  return STATE_LABELS[trackingState(v)];
}

function timeAgo(dateStr) {
  if (!dateStr) return 'ยังไม่มีสัญญาณ';
  const diff = nowTs.value - new Date(dateStr).getTime();
  const s = Math.floor(diff / 1000);
  if (s < 60) return `${s} วิ ที่แล้ว`;
  const m = Math.floor(s / 60);
  if (m < 60) return `${m} นาที ที่แล้ว`;
  const h = Math.floor(m / 60);
  if (h < 24) return `${h} ชม. ที่แล้ว`;
  return `${Math.floor(h / 24)} วัน ที่แล้ว`;
}

function formatThaiDate(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString('th-TH', { day: 'numeric', month: 'short' });
}

function roundLabel(v) {
  if (!v.departure_date) return '';
  const start = formatThaiDate(v.departure_date);
  if (v.return_date && v.return_date !== v.departure_date) return `${start} - ${formatThaiDate(v.return_date)}`;
  return start;
}

function getVehicleIcon(type) {
  // รถตู้ใช้ไอคอน directions_bus เพราะหน้ารถดูใกล้เคียงรถตู้จริงมากกว่า airport_shuttle
  if (type === 'van') return 'directions_bus';
  return vehicleTypeIcon(type);
}

// ─── Map Init ────────────────────────────────────────────
function initMap() {
  if (!L || !mapContainer.value || map) return;
  map = L.map(mapContainer.value, { center: [13.7563, 100.5018], zoom: 10 });
  addBaseTiles(L, map, { maxZoom: 19 });
}

function createIcon(vehicle, online) {
  const isSpeeding = vehicle.speed > 90;
  const color  = online ? (isSpeeding ? '#ef4444' : 'var(--color-accent)') : 'var(--color-text-muted)';
  const border = online ? (isSpeeding ? '#fca5a5' : 'var(--color-ocean)') : 'var(--color-sand-dark)';
  const materialIcon = getVehicleIcon(vehicle.type);

  // Pointer rotation — หมุนเฉพาะเข็มชี้ทิศทาง ไอคอนรถจะตั้งตรงเสมอ
  const heading = vehicle.heading ?? 0;
  const hasHeading = vehicle.heading != null;

  // Label: ชื่อรถ + ทะเบียน (ถ้ามี)
  const name  = vehicle.vehicle_name ?? '';
  const plate = vehicle.license_plate ? `<span class="mk-plate">${vehicle.license_plate}</span>` : '';

  const html = `
    <div class="mk-wrap">
      <div class="mk-dot ${isSpeeding ? 'animate-pulse' : ''}" style="background:${color}; border-color:${border}; display:flex; align-items:center; justify-content:center; position:relative;">
        <span class="material-symbols-rounded" style="color:white; font-size:22px; font-family: 'Material Symbols Rounded';">
          ${materialIcon}
        </span>
        ${hasHeading ? `<div class="mk-pointer" style="transform: rotate(${heading}deg)"></div>` : ''}
      </div>
      <div class="mk-label">
        <span class="mk-name">${name}</span>
        ${plate}
      </div>
    </div>`;

  return L.divIcon({
    className: 'vehicle-marker-icon',
    html,
    iconSize:   [80, 70],
    iconAnchor: [40, 50],
    popupAnchor:[0, -50],
  });
}

// ─── Trail ───────────────────────────────────────────────
function addTrailPoint(vehicleId, lat, lng) {
  if (!trailPoints.value[vehicleId]) {
    trailPoints.value[vehicleId] = [];
  }
  const pts = trailPoints.value[vehicleId];
  
  if (pts.length > 0) {
    const lastPt = pts[pts.length - 1];
    if (lastPt[0] === lat && lastPt[1] === lng) {
      return;
    }
  }

  pts.push([lat, lng]);
  if (pts.length > MAX_TRAIL_POINTS) pts.shift();
}

function updateTrailPolyline(vehicleId) {
  if (!map || !L) return;
  const pts = trailPoints.value[vehicleId];
  if (!pts || pts.length < 2) return;

  if (trailPolylines[vehicleId]) {
    if (showTrail.value) {
      trailPolylines[vehicleId].setLatLngs(pts);
    }
  } else if (showTrail.value) {
    trailPolylines[vehicleId] = L.polyline(pts, {
      color: 'var(--color-accent)',
      weight: 4,
      opacity: 0.6,
      dashArray: '8 8',
      lineJoin: 'round',
    }).addTo(map);
  }

  if (!showTrail.value) {
    trailPolylines[vehicleId].remove();
    delete trailPolylines[vehicleId];
  }
}

function toggleTrail() {
  if (!map || !L) return;
  if (showTrail.value) {
    // Re-draw all trails
    Object.keys(trailPoints.value).forEach(id => {
      const pts = trailPoints.value[id];
      if (!pts || pts.length < 2) return;
      if (!trailPolylines[id]) {
        trailPolylines[id] = L.polyline(pts, {
          color: '#3b82f6', weight: 3, opacity: 0.7, dashArray: '6 4',
        }).addTo(map);
      } else {
        trailPolylines[id].addTo(map);
      }
    });
  } else {
    Object.values(trailPolylines).forEach(p => p.remove());
    trailPolylines = {};
  }
}

function clearTrail(vehicleId) {
  trailPoints.value[vehicleId] = [];
  if (trailPolylines[vehicleId]) {
    trailPolylines[vehicleId].remove();
    delete trailPolylines[vehicleId];
  }
}

// ─── Markers ─────────────────────────────────────────────
function upsertMarker(v) {
  if (!map || !L || v.latitude == null) return;   // ยังไม่ส่งพิกัด — ไม่มีอะไรให้ปักบนแผนที่
  const online = isOnline(v);
  const icon = createIcon(v, online);
  const latlng = [v.latitude, v.longitude];

  if (markers[v.vehicle_id]) {
    smoothMove(markers[v.vehicle_id], latlng, 1500);
    markers[v.vehicle_id].setIcon(icon);
  } else {
    markers[v.vehicle_id] = L.marker(latlng, { icon })
      .addTo(map)
      .on('click', () => { selectedVehicleId.value = v.vehicle_id; });
    markers[v.vehicle_id].bindPopup(`<b>${v.vehicle_name}</b><br>${v.license_plate ?? ''}`);
  }
}

function smoothMove(marker, newLatLng, duration) {
  const start = marker.getLatLng();
  const end = L.latLng(newLatLng);
  const t0 = performance.now();
  function step(t) {
    const p = Math.min((t - t0) / duration, 1);
    const e = p < 0.5 ? 2 * p * p : -1 + (4 - 2 * p) * p;
    marker.setLatLng([start.lat + (end.lat - start.lat) * e,
                      start.lng + (end.lng - start.lng) * e]);
    if (p < 1) requestAnimationFrame(step);
  }
  requestAnimationFrame(step);
}

function updateAllMarkers() {
  vehicles.value.forEach(v => upsertMarker(v));
}

// ─── ETA (Distance Matrix) ──────────────────────────────
const etaLoading = ref(false);
const etaError = ref('');
const etaData = ref({});   // { vehicleId: { distance, duration, duration_in_traffic } }

async function calculateETA(vehicle, lat, lng) {
  if (!lat || !lng) return;
  etaLoading.value = true;
  etaError.value = '';
  try {
    const res = await api.get(`/tracking/${vehicle.vehicle_id}/eta`, {
      params: { dest_lat: lat, dest_lng: lng },
    });
    etaData.value[vehicle.vehicle_id] = res.data.data;
  } catch (e) {
    console.error('Failed to calculate ETA:', e);
    etaError.value = apiErrorMessage(e, 'คำนวณ ETA ไม่สำเร็จ');
  } finally {
    etaLoading.value = false;
  }
}

// ปลายทางมาจากทริปของรอบที่รถกำลังวิ่งอยู่แล้ว — แอดมินไม่ต้องพิมพ์ lat,lng เอง
async function refreshETA(vehicle) {
  if (!vehicle?.dest_lat || !vehicle?.dest_lng) return;
  await calculateETA(vehicle, vehicle.dest_lat, vehicle.dest_lng);
}

// ─── Data ─────────────────────────────────────────────────
async function refreshLocations(isAutoRefresh) {
  if (isAutoRefresh !== true) {
    loading.value = true;
    // กดรีเฟรชเอง = อยากเห็นสถานะสตาฟล่าสุดด้วย ไม่ใช่รอรอบหนึ่งนาที
    loadSharing();
  }
  try {
    const res = await api.get('/admin/tracking/current');
    const data = res.data.data ?? [];

    data.forEach(v => {
      if (v.latitude != null) addTrailPoint(v.vehicle_id, v.latitude, v.longitude);
      const existing = vehicles.value.find(x => x.vehicle_id === v.vehicle_id);
      if (existing) Object.assign(existing, v);
      else vehicles.value.push(v);
      upsertMarker(v);
      updateTrailPolyline(v.vehicle_id);
    });

    // รถที่ไม่อยู่ในรอบเดินทางแล้วต้องหายไปจากลิสต์และแผนที่ด้วย ไม่ใช่ค้างจนกว่าจะรีโหลดหน้า
    const liveIds = new Set(data.map(v => v.vehicle_id));
    vehicles.value
      .filter(v => !liveIds.has(v.vehicle_id))
      .forEach(v => forgetVehicle(v.vehicle_id));
    vehicles.value = vehicles.value.filter(v => liveIds.has(v.vehicle_id));
    loadError.value = '';
  } catch (e) {
    console.error('Failed to fetch locations:', e);
    loadError.value = 'โหลดตำแหน่งรถไม่สำเร็จ — กำลังลองใหม่';
  } finally {
    if (isAutoRefresh !== true) loading.value = false;
  }
}

function forgetVehicle(vehicleId) {
  if (markers[vehicleId]) {
    markers[vehicleId].remove();
    delete markers[vehicleId];
  }
  if (trailPolylines[vehicleId]) {
    trailPolylines[vehicleId].remove();
    delete trailPolylines[vehicleId];
  }
  delete trailPoints.value[vehicleId];
  delete etaData.value[vehicleId];
  if (selectedVehicleId.value === vehicleId) selectedVehicleId.value = null;
}

// ─── Real-time WebSocket ──────────────────────────────────
function initEcho() {
  if (!window.Echo) return whenEcho(initEcho);

  window.Echo.channel('vehicle-tracking')
    .listen('.location.updated', (data) => {
      handleLocationUpdate(data);
    })
    .subscribed(() => {
      wsConnected.value = true;
    })
    .error(() => {
      wsConnected.value = false;
    });

  // Check connection state — เก็บ handler ไว้ unbind ตอนออกจากหน้า (เดิมค้างผูกไว้ทุกครั้งที่เปิดหน้า)
  const connection = window.Echo.connector.pusher.connection;
  connectionHandlers = {
    connected: () => { wsConnected.value = true; },
    disconnected: () => { wsConnected.value = false; },
    unavailable: () => { wsConnected.value = false; },
  };
  for (const [event, handler] of Object.entries(connectionHandlers)) connection.bind(event, handler);
}
let connectionHandlers = null;

function handleLocationUpdate(data) {
  // ช่อง broadcast ส่งทุกคันที่ยิง GPS เข้ามา รวมรถที่ไม่มีรอบแล้ว (เช่น แอปคนขับ
  // ค้างเปิดหลังจบทริป) — รับเฉพาะคันที่ /admin/tracking/current ยืนยันว่ายังมีงานอยู่
  const idx = vehicles.value.findIndex(v => v.vehicle_id === data.vehicle_id);
  if (idx === -1) return;

  Object.assign(vehicles.value[idx], data);
  upsertMarker(vehicles.value[idx]);

  addTrailPoint(data.vehicle_id, data.latitude, data.longitude);
  updateTrailPolyline(data.vehicle_id);
}

// ─── UI Actions ───────────────────────────────────────────
async function selectVehicle(v) {
  selectedVehicleId.value = v.vehicle_id;
  etaError.value = '';
  if (map && v.latitude && v.longitude) {
    map.flyTo([v.latitude, v.longitude], 14, { duration: 0.8 });
  }

  // Fetch history for trail if selecting for the first time or if trail is very short
  if (!trailPoints.value[v.vehicle_id] || trailPoints.value[v.vehicle_id].length < 5) {
    fetchHistory(v);
  }

  // Auto-ETA if destination exists
  if (v.dest_lat && v.dest_lng && !etaData.value[v.vehicle_id]) {
    calculateETA(v, v.dest_lat, v.dest_lng);
  }
}

async function fetchHistory(v) {
  try {
    // จำกัดแค่ช่วงเวลาของรอบนี้ ไม่งั้นเส้นทางจะลากย้อนไปถึงทริปรอบก่อนของรถคันเดียวกัน
    const params = { limit: 50 };
    if (v.tracking_since) params.from = v.tracking_since;

    const res = await api.get(`/tracking/history/${v.vehicle_id}`, { params });
    const history = res.data.data || [];
    if (history.length > 0) {
      const pts = history.reverse().map(loc => [Number(loc.latitude), Number(loc.longitude)]);
      trailPoints.value[v.vehicle_id] = pts;
      updateTrailPolyline(v.vehicle_id);
    }
  } catch (e) {
    console.error('Failed to fetch history for trail:', e);
  }
}

function centerAll() {
  if (!map || !L || !vehicles.value.length) return;
  const pts = vehicles.value.filter(v => v.latitude != null && v.longitude != null).map(v => [v.latitude, v.longitude]);
  if (!pts.length) return;
  map.fitBounds(L.latLngBounds(pts), { padding: [60, 60] });
}

// ─── Lifecycle ────────────────────────────────────────────
async function loadLeaflet() {
  if (window.L) { L = window.L; return; }
  await new Promise(resolve => {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
    document.head.appendChild(link);
    const script = document.createElement('script');
    script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
    script.onload = () => { L = window.L; resolve(); };
    document.head.appendChild(script);
  });
}

onMounted(async () => {
  await loadLeaflet();
  initMap();
  await refreshLocations();
  loadSharing();
  sharingInterval = setInterval(whenVisible(loadSharing), 60000);
  loadMapsUsage();
  mapsUsageInterval = setInterval(whenVisible(loadMapsUsage), 120000);
  initEcho();
  
  pollInterval = setInterval(whenVisible(() => {
    refreshLocations(true);
  }), 5000);
  clockInterval = setInterval(() => { nowTs.value = Date.now(); }, 1000);
});

onUnmounted(() => {
  if (pollInterval) clearInterval(pollInterval);
  if (clockInterval) clearInterval(clockInterval);
  if (sharingInterval) clearInterval(sharingInterval);
  if (mapsUsageInterval) clearInterval(mapsUsageInterval);
  if (window.Echo) {
    window.Echo.leave('vehicle-tracking');
    const connection = window.Echo.connector?.pusher?.connection;
    if (connection && connectionHandlers) {
      for (const [event, handler] of Object.entries(connectionHandlers)) connection.unbind(event, handler);
    }
    connectionHandlers = null;
  }
  if (map) { map.remove(); map = null; }
});
</script>

<style scoped>
@import url('./admin-shared.css');

/* ─── ค่าใช้จ่าย Google Maps ───────────────── */
.maps-usage {
  margin-top: 20px;
  padding: 18px 20px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 16px;
  background: var(--color-white);
}
.maps-usage-head { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
.maps-usage-title { display: flex; align-items: center; gap: 6px; font-size: 16px; font-weight: 700; color: var(--color-text-dark); margin: 0; }
.maps-usage-sub { margin: 4px 0 0; font-size: 12px; color: var(--color-text-muted); }
.maps-usage-cost { text-align: right; }
.maps-usage-cost .cost-label { display: block; font-size: 11px; color: var(--color-text-muted); }
.maps-usage-cost .cost-value { font-size: 22px; font-weight: 800; color: var(--color-accent); }
.maps-usage-cost.paid .cost-value { color: #dc2626; }
.maps-usage-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-top: 14px; }
.sku-card { padding: 12px 14px; border: 1px solid var(--color-sand-dark); border-radius: 12px; }
.sku-label { font-size: 12px; font-weight: 600; color: var(--color-text-mid); }
.sku-numbers { margin-top: 4px; font-size: 13px; color: var(--color-text-muted); }
.sku-numbers strong { font-size: 18px; color: var(--color-text-dark); margin-right: 4px; }
.sku-bar { height: 6px; margin-top: 8px; border-radius: 99px; background: var(--color-sand); overflow: hidden; }
.sku-bar-fill { height: 100%; border-radius: 99px; }
.sku-bar-fill.ok { background: var(--color-accent); }
.sku-bar-fill.warn { background: #f59e0b; }
.sku-bar-fill.over { background: #dc2626; }
.sku-meta { margin-top: 6px; font-size: 11px; color: var(--color-text-muted); }
.sku-blocked { color: #b45309; }
.eta-sessions { margin-top: 14px; border-top: 1px solid var(--color-sand-dark); padding-top: 10px; }
.eta-sessions-title { font-size: 12px; font-weight: 700; color: var(--color-text-mid); margin-bottom: 6px; }
.eta-session-row { display: flex; align-items: center; gap: 8px; font-size: 13px; padding: 4px 0; flex-wrap: wrap; }
.eta-session-row .material-symbols-rounded { font-size: 16px; }
.eta-session-row .on { color: var(--color-accent); }
.eta-session-row .off { color: var(--color-text-muted); }
.eta-session-name { font-weight: 600; color: var(--color-text-dark); }
.eta-session-state { color: var(--color-text-muted); }
@media (max-width: 640px) {
  .maps-usage { padding: 14px; }
  .maps-usage-cost { text-align: left; }
}

/* ─── Header ─────────────────────────────── */
.ws-status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 20px;
}
.ws-status.connected  { background: var(--color-sand); color: var(--color-accent); }
.ws-status.disconnected { background: #fee2e2; color: #dc2626; }

.header-actions { display: flex; gap: 10px; align-items: center; }

.toggle-trail {
  display: flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
  font-size: 13px;
  color: var(--color-text-mid);
  padding: 8px 14px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  background: var(--color-white);
  user-select: none;
  font-weight: 600;
}
.toggle-trail input { accent-color: var(--color-accent); width: 15px; height: 15px; }

/* ─── Layout ─────────────────────────────── */
.tracking-container {
  display: flex;
  height: calc(100vh - 200px);
  min-height: 500px;
  border-radius: 16px;
  overflow: hidden;
  border: 1px solid var(--color-sand-dark);
  background: var(--color-white);
  box-shadow: 0 4px 6px rgba(0,0,0,0.02);
}

/* ─── Sidebar ────────────────────────────── */
.tracking-sidebar {
  width: 320px;
  flex-shrink: 0;
  display: flex;
  flex-direction: column;
  border-right: 1px solid var(--color-sand-dark);
}

.sidebar-search {
  padding: 16px;
  border-bottom: 1px solid var(--color-sand-dark);
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--color-text-muted);
}
.sidebar-search input { border: none; outline: none; flex: 1; font-size: 14px; color: var(--color-text-dark); background: transparent; }

.vehicle-list { flex: 1; overflow-y: auto; }

.vehicle-list-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 16px;
  cursor: pointer;
  border-bottom: 1px solid var(--color-sand-dark);
  transition: background 0.15s;
}
.vehicle-list-item:hover { background: var(--color-sand); }
.vehicle-list-item.active { background: #eff6ff; border-left: 4px solid var(--color-accent); padding-left: 12px; }

.vehicle-status-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.vehicle-status-dot.moving    { background: var(--color-accent); box-shadow: 0 0 6px rgba(45, 122, 79, 0.4); }
.vehicle-status-dot.stopped   { background: #f59e0b; }
.vehicle-status-dot.offline   { background: var(--color-text-muted); }
.vehicle-status-dot.no_signal { background: #ef4444; }

.state-chip {
  padding: 2px 7px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
}
.state-chip.moving    { background: #ecfdf5; color: #047857; }
.state-chip.stopped   { background: #fffbeb; color: #b45309; }
.state-chip.offline   { background: #f1f5f9; color: #64748b; }
.state-chip.no_signal { background: #fef2f2; color: #b91c1c; }
.map-info-stopped {
  display: flex; align-items: center; gap: 6px;
  margin-top: 6px; font-size: 12px; color: #64748b;
}
.map-info-stopped .material-symbols-rounded { font-size: 16px; }
.state-chip.lg { font-size: 11px; padding: 4px 10px; margin-left: auto; align-self: flex-start; }

.vehicle-list-trip {
  display: flex;
  align-items: center;
  gap: 3px;
  margin-top: 3px;
  font-size: 11px;
  font-weight: 700;
  color: var(--color-accent);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.vehicle-list-trip .material-symbols-rounded { font-size: 13px; }

.meta-speed { display: flex; align-items: center; gap: 2px; }
.meta-speed .material-symbols-rounded { font-size: 12px; }

.scope-note {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-left: 8px;
  font-size: 12px;
  font-weight: 600;
  color: var(--color-text-muted);
}
.scope-note .material-symbols-rounded { font-size: 14px; }

.track-banner {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
  padding: 10px 14px;
  border: 1px solid #fecaca;
  border-radius: 10px;
  background: #fef2f2;
  color: #b91c1c;
  font-size: 13px;
  font-weight: 700;
}
.track-banner .material-symbols-rounded { font-size: 18px; }

.share-alert {
  margin-bottom: 12px;
  border: 1px solid #fecaca;
  border-radius: 12px;
  background: #fef2f2;
  overflow: hidden;
}
.share-alert-head {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  color: #b91c1c;
  font-size: 13px;
  font-weight: 800;
}
.share-alert-head .material-symbols-rounded { font-size: 18px; flex-shrink: 0; }
.share-alert-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
  padding: 10px 14px;
  border-top: 1px solid #fecaca;
  background: var(--color-white);
}
.share-alert-info { min-width: 0; flex: 1 1 220px; }
.share-alert-title { font-size: 13px; font-weight: 700; color: var(--color-text-dark); }
.share-alert-reason { margin-top: 2px; font-size: 12px; font-weight: 600; color: #b91c1c; }
.share-alert-staff { display: flex; flex-wrap: wrap; gap: 6px; }
.share-alert-none { font-size: 12px; font-weight: 600; color: var(--color-text-muted); }
.staff-call {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 6px 10px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 999px;
  background: var(--color-white);
  color: var(--color-text-dark);
  font-size: 12px;
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
}
a.staff-call:hover { border-color: var(--color-accent); color: var(--color-accent); }
.staff-call .material-symbols-rounded { font-size: 15px; color: var(--color-accent); }
.staff-call.no-phone .material-symbols-rounded { color: var(--color-text-muted); }
.staff-phone { font-weight: 600; color: var(--color-text-muted); }

.map-info-staff { margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid var(--color-sand-dark); }
.map-info-staff-label { margin-bottom: 6px; font-size: 11px; font-weight: 800; color: var(--color-text-muted); }
.map-info-sharer { font-weight: 600; color: var(--color-accent); }
.map-info-staff-list { display: flex; flex-wrap: wrap; gap: 6px; }

.vehicle-list-info { flex: 1; min-width: 0; }
.vehicle-list-name  { font-size: 14px; font-weight: 700; color: var(--color-text-dark); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.vehicle-list-plate { font-size: 12px; color: var(--color-text-muted); margin-top: 2px;}
.vehicle-list-meta  { display: flex; gap: 8px; font-size: 11px; color: var(--color-text-muted); margin-top: 4px; }
.vehicle-list-arrow { color: var(--color-text-muted); font-size: 16px; }

.vehicle-list-icon {
  width: 36px;
  height: 36px;
  border-radius: 8px;
  background: var(--color-sand);
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--color-ocean);
  flex-shrink: 0;
}
.vehicle-list-item.active .vehicle-list-icon { background: var(--color-white); color: var(--color-accent); }

.vehicle-list-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 200px; padding: 0 20px; color: var(--color-text-muted); text-align: center; }
.vehicle-list-empty .empty-icon { font-size: 32px; margin-bottom: 8px; }
.vehicle-list-empty p { font-size: 13px; font-weight: 600; margin-top: 8px; }
.empty-reset {
  margin-top: 10px;
  padding: 6px 14px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  background: var(--color-white);
  color: var(--color-text-mid);
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}
.empty-reset:hover { background: var(--color-sand); }

.sidebar-stats { display: flex; border-top: 1px solid var(--color-sand-dark); padding: 12px; gap: 8px; background: var(--color-white); }
.stat-item { flex: 1; text-align: center; padding: 10px; border-radius: 10px; background: var(--color-sand); border: 1px solid var(--color-sand-dark); }
.stat-item.online  .stat-count { color: var(--color-accent); }
.stat-item.offline .stat-count { color: var(--color-text-muted); }
.stat-item.nosignal .stat-count { color: #dc2626; }
.sidebar-filters { padding: 12px 16px; border-bottom: 1px solid var(--color-sand-dark); background: #f8fafc; }
.filter-group { display: flex; gap: 6px; margin-bottom: 8px; flex-wrap: wrap; }
.filter-group:last-child { margin-bottom: 0; }
.filter-pill { border: 1px solid var(--color-sand-dark); background: white; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; cursor: pointer; color: var(--color-text-mid); }
.filter-pill.sm { padding: 2px 8px; font-size: 11px; }
.filter-pill.active { background: var(--color-accent); color: white; border-color: var(--color-accent); }

.stat-count { display: block; font-size: 20px; font-weight: 700; }
.stat-label { font-size: 11px; color: var(--color-text-mid); font-weight: 500; margin-top: 4px; display: block; }

/* ─── Map ─────────────────────────────────── */
.tracking-map-wrapper { flex: 1; position: relative; }
.tracking-map { width: 100%; height: 100%; border-top-right-radius: 16px; border-bottom-right-radius: 16px;}

/* ─── Info Overlay ───────────────────────── */
.map-info-overlay {
  position: absolute;
  bottom: 20px;
  left: 20px;
  background: var(--color-white);
  border-radius: 16px;
  padding: 20px;
  box-shadow: 0 4px 24px rgba(0,0,0,.1);
  z-index: 1000;
  min-width: 280px;
  border: 1px solid var(--color-sand-dark);
}
.map-info-close { position: absolute; top: 12px; right: 12px; background: none; border: none; cursor: pointer; color: var(--color-text-muted); transition: color 0.15s; }
.map-info-close:hover { color: var(--color-text-dark); }

.map-info-header { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid var(--color-sand-dark);}
.map-info-trip { display: flex; align-items: center; gap: 3px; margin-top: 3px; font-size: 11px; font-weight: 700; color: var(--color-accent); }
.map-info-trip .material-symbols-rounded { font-size: 12px; }
.map-info-round { display: flex; align-items: center; gap: 3px; margin-top: 2px; font-size: 11px; font-weight: 600; color: var(--color-text-muted); }
.map-info-round .material-symbols-rounded { font-size: 12px; }

.map-info-warn {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 12px;
  padding: 9px 10px;
  border: 1px solid #fecaca;
  border-radius: 8px;
  background: #fef2f2;
  color: #b91c1c;
  font-size: 11px;
  font-weight: 700;
  line-height: 1.4;
}
.map-info-warn .material-symbols-rounded { font-size: 16px; flex-shrink: 0; }

.map-info-error {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 10px 0 0;
  font-size: 11px;
  font-weight: 700;
  color: #b91c1c;
}
.map-info-error .material-symbols-rounded { font-size: 14px; }
.icon-lg { font-size: 28px; color: var(--color-accent); }
.map-info-name  { font-size: 16px; font-weight: 700; color: var(--color-text-dark); }
.map-info-plate { font-size: 12px; color: var(--color-text-muted); margin-top: 2px;}

.map-info-details { display: flex; flex-direction: column; gap: 8px; margin-bottom: 14px; }
.map-info-row { display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--color-text-mid); }
.text-icon { font-size: 16px; color: var(--color-text-muted); }

.map-info-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--color-sand-dark);}
.btn-danger { background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; border-radius: 8px; padding: 8px 12px; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 6px; flex: 1; justify-content: center; font-weight: 600;}
.btn-danger:hover { background: #fecaca; }
.btn-eta { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; border-radius: 8px; padding: 8px 12px; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 6px; flex: 1; justify-content: center; font-weight: 600;}
.btn-eta:hover { background: #dbeafe; }
.btn-eta:disabled { opacity: 0.5; cursor: not-allowed; }

.map-info-eta { margin: 12px 0 0 0; padding: 12px; background: var(--color-sand); border: 1px solid var(--color-sand-dark); border-radius: 10px; }
.eta-header { font-size: 12px; font-weight: 700; color: var(--color-text-dark); margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
.eta-row { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 6px; }
.eta-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 600; padding: 4px 8px; border-radius: 6px; }
.eta-badge.distance { background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
.eta-badge.duration { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
.eta-badge.traffic  { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }

/* ─── Custom Marker ──────────────────────── */
:deep(.vehicle-marker-icon) {
  background: transparent !important;
  border: none !important;
  overflow: visible !important;
}
:deep(.mk-wrap) {
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 80px;
}
:deep(.mk-dot) {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 4px 12px rgba(0,0,0,.15);
  border: 3px solid white;
  flex-shrink: 0;
  position: relative;
}
:deep(.mk-pointer) {
  position: absolute;
  top: -8px;
  left: 50%;
  margin-left: -6px;
  width: 0;
  height: 0;
  border-left: 6px solid transparent;
  border-right: 6px solid transparent;
  border-bottom: 10px solid var(--color-accent);
  filter: drop-shadow(0 2px 2px rgba(0,0,0,0.2));
  transform-origin: 50% 27px; /* หมุนรอบจุดศูนย์กลางของ mk-dot (38px/2 + 8px = 27px) */
  z-index: 2;
}
:deep(.mk-label) {
  background: var(--color-white);
  color: var(--color-text-dark);
  padding: 4px 8px;
  border-radius: 6px;
  margin-top: 4px;
  box-shadow: 0 2px 8px rgba(0,0,0,.1);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  max-width: 80px;
  pointer-events: none;
  border: 1px solid var(--color-sand-dark);
}
:deep(.mk-name) {
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 76px;
  line-height: 1.3;
}
:deep(.mk-plate) {
  font-size: 10px;
  font-weight: 500;
  color: var(--color-text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 76px;
  line-height: 1.2;
}

/* ─── Responsive ─────────────────────────── */
@media (max-width: 768px) {
  .tracking-container { flex-direction: column; height: auto; }
  .tracking-sidebar   { width: 100%; max-height: 280px; border-right: none; border-bottom: 1px solid var(--color-sand-dark); }
  .tracking-map-wrapper { min-height: 400px; }
  .map-info-overlay { left: 10px; right: 10px; bottom: 10px; min-width: 0; }
}
</style>
