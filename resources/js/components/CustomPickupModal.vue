<template>
  <div v-dialog="() => $emit('close')" class="fixed inset-0 z-[1000] flex items-end sm:items-center justify-center">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" @click="$emit('close')"></div>

    <div class="relative w-full sm:max-w-lg bg-white rounded-t-3xl sm:rounded-3xl overflow-hidden animate-in slide-in-from-bottom sm:zoom-in duration-300 max-h-[92vh] flex flex-col">
      <!-- Header -->
      <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
        <div class="flex items-center gap-2">
          <span class="material-symbols-rounded text-accent">add_location_alt</span>
          <h3 class="text-lg font-bold text-gray-900">{{ title }}</h3>
        </div>
        <button @click="$emit('close')" class="w-9 h-9 rounded-full hover:bg-gray-100 flex items-center justify-center text-gray-500">
          <span class="material-symbols-rounded">close</span>
        </button>
      </div>

      <div class="overflow-y-auto px-6 py-4 flex flex-col gap-4">
        <p v-if="hotelTrip" class="text-sm text-gray-500 leading-relaxed">
          {{ $t('ค้นชื่อโรงแรมหรือเลื่อนแผนที่ให้หมุดอยู่ตรงที่พักของคุณ') }}
          <template v-if="zone">{{ serviceArea ? $t('ที่พักในเขตสีเขียวรถรับส่งไปถึง') : $t('ที่พักในเขตสีเขียวรับฟรี') }}</template>
        </p>
        <p v-else class="text-sm text-gray-500 leading-relaxed">
          {{ $t('เลื่อนแผนที่ให้หมุดอยู่ตรงจุดที่สะดวก แล้วจองต่อได้ทันที') }}
          <strong class="text-gray-700">{{ $t('ราคาคิดเท่าจุดรับที่ใกล้หมุดที่สุด') }}</strong> {{ $t('(ไม่ต่ำกว่าราคารอบเดินทาง)') }}
        </p>

        <!-- ค้นหาสถานที่ตามชื่อ (Nominatim / OpenStreetMap) -->
        <div class="relative">
          <div class="relative">
            <span class="material-symbols-rounded absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-[20px]">search</span>
            <input v-model="searchQuery" @input="onSearchInput" @keyup.enter="runSearch" type="text"
              :placeholder="$t('ค้นหาสถานที่ เช่น เซ็นทรัลลาดพร้าว, ปั๊ม ปตท. ทางเข้าเขาใหญ่')"
              class="w-full pl-10 pr-10 py-3 rounded-xl border border-gray-200 focus:border-accent focus:ring-2 focus:ring-accent/20 outline-none text-sm font-medium" />
            <span v-if="searching" class="material-symbols-rounded animate-spin absolute right-3 top-1/2 -translate-y-1/2 text-accent text-[20px]">progress_activity</span>
            <button v-else-if="searchQuery" type="button" @click="clearSearch"
              class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
              <span class="material-symbols-rounded text-[20px]">close</span>
            </button>
          </div>
          <!-- ผลการค้นหา -->
          <ul v-if="searchResults.length"
            class="absolute z-[500] mt-1 w-full max-h-56 overflow-y-auto bg-white rounded-xl border border-gray-200">
            <li v-for="(r, i) in searchResults" :key="i">
              <button type="button" @click="pickResult(r)"
                class="w-full text-left px-4 py-2.5 hover:bg-accent-tint flex items-start gap-2 border-b border-gray-50 last:border-0">
                <span class="material-symbols-rounded text-accent text-[18px] mt-0.5 shrink-0">location_on</span>
                <span class="text-sm text-gray-700 leading-snug">{{ r.label }}</span>
              </button>
            </li>
          </ul>
          <p v-else-if="searchedEmpty" class="mt-1.5 text-xs text-gray-400 font-medium">{{ $t('ไม่พบสถานที่ตามคำค้นหา ลองพิมพ์ใหม่หรือปักหมุดบนแผนที่เอง') }}</p>
        </div>

        <!-- Map — หมุดตรึงกลาง เลื่อนแผนที่เอา (แบบ LINE MAN) -->
        <div class="relative w-full h-64 rounded-2xl border border-gray-200 overflow-hidden bg-gray-50">
          <div ref="mapEl" class="absolute inset-0 z-0"></div>
          <!-- หมุดคงที่กลางจอ ปลายหมุดชี้จุดกึ่งกลาง -->
          <div class="pointer-events-none absolute left-1/2 top-1/2 z-[400] -translate-x-1/2 -translate-y-full">
            <span class="material-symbols-rounded text-accent" style="font-size:42px; font-variation-settings:'FILL' 1">location_on</span>
          </div>
          <!-- ปุ่มหาตำแหน่งฉัน -->
          <button type="button" @click="goToMyLocation" :disabled="locating"
            class="absolute right-3 bottom-3 z-[401] w-11 h-11 rounded-full bg-white flex items-center justify-center text-accent hover:bg-gray-50 disabled:opacity-60 transition-all">
            <span v-if="locating" class="material-symbols-rounded animate-spin">progress_activity</span>
            <span v-else class="material-symbols-rounded">my_location</span>
          </button>
        </div>

        <!-- รับที่โรงแรม: หมุดอยู่ในโซนรับฟรีไหม / ค่ารับนอกโซน -->
        <p v-if="hotelTrip && zoneStatus" class="-mt-2 text-sm font-bold flex items-start gap-1.5"
          :class="zoneStatus.inside ? 'text-emerald-700' : zoneStatus.allowed ? 'text-amber-700' : 'text-red-600'">
          <span class="material-symbols-rounded text-[18px]">{{ zoneStatus.inside ? 'check_circle' : zoneStatus.allowed ? 'info' : 'block' }}</span>
          <span>{{ zoneStatus.inside
            ? (serviceArea ? $t('อยู่ในเขตที่รถรับส่งไปถึง') : $t('อยู่ในเขตรับฟรี'))
            : zoneStatus.allowed
              ? $t('นอกเขตรับฟรี · ค่ารับเพิ่ม ฿{fee} ต่อการจอง', { fee: zoneStatus.fee.toLocaleString() })
              : (serviceArea ? $t('นอกเขตที่รถรับส่งไปถึง — เลือกที่พักในเขตสีเขียว หรือทักทีมงาน') : $t('นอกเขตรับส่งของทริปนี้ — เลือกที่พักในเขตสีเขียว หรือทักทีมงาน')) }}</span>
        </p>

        <!-- พิกัด Lat/Long — แก้ไขเองได้ กด "ไป" เพื่อเลื่อนแผนที่ไปยังพิกัดนั้น -->
        <div>
          <label class="block text-sm font-bold text-gray-700 mb-1.5">{{ $t('พิกัด (ละติจูด, ลองจิจูด)') }}</label>
          <div class="flex items-center gap-2">
            <input v-model="latInput" @keyup.enter="goToLatLng" @focus="latLngFocused = true" @blur="latLngFocused = false"
              type="text" inputmode="decimal" :placeholder="$t('ละติจูด เช่น 13.75630')"
              class="min-w-0 flex-1 px-3 py-2.5 rounded-xl border border-gray-200 focus:border-accent focus:ring-2 focus:ring-accent/20 outline-none text-sm font-medium tabular-nums" />
            <input v-model="lngInput" @keyup.enter="goToLatLng" @focus="latLngFocused = true" @blur="latLngFocused = false"
              type="text" inputmode="decimal" :placeholder="$t('ลองจิจูด เช่น 100.50180')"
              class="min-w-0 flex-1 px-3 py-2.5 rounded-xl border border-gray-200 focus:border-accent focus:ring-2 focus:ring-accent/20 outline-none text-sm font-medium tabular-nums" />
            <button type="button" @click="goToLatLng" :disabled="!canGoLatLng"
              class="shrink-0 px-4 py-2.5 rounded-xl bg-accent text-white text-sm font-bold hover:bg-accent-mid disabled:opacity-40 disabled:cursor-not-allowed transition-all">
              {{ $t('ไป') }}
            </button>
          </div>
          <p v-if="latLngError" class="mt-1.5 text-xs text-red-500 font-medium">{{ latLngError }}</p>
          <p v-else class="mt-1.5 text-xs text-gray-400 font-medium">{{ $t('วางพิกัดจาก Google Maps ได้ (เช่น 13.7563, 100.5018)') }}</p>
        </div>

        <!-- Label -->
        <div>
          <label class="block text-sm font-bold text-gray-700 mb-1.5">{{ hotelTrip ? $t('ชื่อโรงแรม / ที่พัก') : $t('ชื่อจุดรับ / จุดสังเกต') }} <span class="text-red-500">*</span></label>
          <input v-model="label" type="text" maxlength="255"
            :placeholder="hotelTrip ? $t('เช่น โรงแรมทามารินด์ วิลเลจ') : $t('เช่น ปั๊ม ปตท. ทางเข้าเขาใหญ่')"
            class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-accent focus:ring-2 focus:ring-accent/20 outline-none text-sm font-medium" />
        </div>

        <!-- Note -->
        <div>
          <label class="block text-sm font-bold text-gray-700 mb-1.5">{{ $t('รายละเอียดเพิ่มเติม (ถ้ามี)') }}</label>
          <textarea v-model="note" rows="2" maxlength="1000"
            :placeholder="$t('เช่น รอตรงร้านกาแฟหน้าปั๊ม')"
            class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-accent focus:ring-2 focus:ring-accent/20 outline-none text-sm font-medium resize-none"></textarea>
        </div>
      </div>

      <!-- Footer -->
      <div class="px-6 py-4 border-t border-gray-100 shrink-0 flex gap-3">
        <button @click="$emit('close')"
          class="flex-1 py-3 rounded-xl font-bold text-gray-500 hover:bg-gray-50 transition-all">
          {{ $t('ยกเลิก') }}
        </button>
        <button @click="confirm" :disabled="!canConfirm"
          class="flex-1 py-3 rounded-xl font-bold text-white bg-accent hover:bg-accent-mid transition-all disabled:opacity-40 disabled:cursor-not-allowed">
          {{ hotelTrip ? $t('ใช้ที่พักนี้') : $t('ใช้จุดนี้') }}
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { addBaseTiles } from '../lib/mapTiles';
import api from '../lib/axios';
import { isHotelPickup, normalizeZone, pickupZoneCheck } from '../lib/pickupZone';
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';

const props = defineProps({
  // จุดเริ่มต้นของแผนที่ (ใช้จุดรับแรกของรอบ หากมี) มิฉะนั้น center ที่กรุงเทพฯ
  centerLat: { type: Number, default: 13.7563 },
  centerLng: { type: Number, default: 100.5018 },
  initial: { type: Object, default: null }, // { label, lat, lng, note }
  title: { type: String, default: () => $t('ปักหมุดจุดรับของคุณ') },
  // ทริปรับที่โรงแรม — วาดโซนรับฟรี บอกในโซน/นอกโซน/ค่ารับเพิ่ม และห้ามยืนยันหมุดที่รับไม่ได้
  trip: { type: Object, default: null },
  // ใช้กับรถรับส่งสนามบิน/โรงแรม — เขตคือ "รถไปถึง" ไม่ใช่ "รับฟรี" (รถรับส่งคิดเงินเสมอ)
  serviceArea: { type: Boolean, default: false },
});

const hotelTrip = computed(() => isHotelPickup(props.trip));
const zone = computed(() => (hotelTrip.value ? normalizeZone(props.trip?.pickup_zone) : null));
const zoneStatus = computed(() => (hotelTrip.value && coords.value
  ? pickupZoneCheck(props.trip, coords.value.lat, coords.value.lng)
  : null));

const emit = defineEmits(['close', 'confirm']);

const mapEl = ref(null);
// จุดที่เลือก = จุดกึ่งกลางแผนที่เสมอ (หมุดตรึงกลาง เลื่อนแผนที่เอา)
const coords = ref(props.initial?.lat != null ? { lat: props.initial.lat, lng: props.initial.lng } : null);
const label = ref(props.initial?.label || '');
const note = ref(props.initial?.note || '');
const locating = ref(false);

// ค้นหาสถานที่ตามชื่อ
const searchQuery = ref('');
const searchResults = ref([]);
const searching = ref(false);
const searchedEmpty = ref(false);
let searchTimer = null;
let searchSeq = 0;

// ช่องกรอกพิกัดเอง (แยกจาก coords เพื่อให้พิมพ์/วางได้อิสระ)
const latInput = ref(props.initial?.lat != null ? Number(props.initial.lat).toFixed(6) : '');
const lngInput = ref(props.initial?.lng != null ? Number(props.initial.lng).toFixed(6) : '');
const latLngError = ref('');
const latLngFocused = ref(false);

let map = null;
let L = null;

const canConfirm = computed(() => coords.value && label.value.trim().length > 0
  && (!zoneStatus.value || zoneStatus.value.allowed));

// รองรับการวาง "lat, lng" รวมในช่องละติจูด (คัดลอกจาก Google Maps)
const parsedLatLng = computed(() => {
  let latRaw = String(latInput.value).trim();
  let lngRaw = String(lngInput.value).trim();
  if (latRaw.includes(',')) {
    const parts = latRaw.split(',');
    latRaw = parts[0].trim();
    if (!lngRaw) lngRaw = (parts[1] || '').trim();
  }
  const lat = Number(latRaw);
  const lng = Number(lngRaw);
  const valid = latRaw !== '' && lngRaw !== '' && Number.isFinite(lat) && Number.isFinite(lng)
    && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;
  return { lat, lng, valid };
});

const canGoLatLng = computed(() => parsedLatLng.value.valid);

function loadLeaflet() {
  if (window.L) { L = window.L; return Promise.resolve(); }
  return new Promise(resolve => {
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

function syncCenter() {
  const c = map.getCenter();
  coords.value = { lat: c.lat, lng: c.lng };
  // สะท้อนพิกัดกึ่งกลางลงช่องกรอก (เว้นตอนที่ผู้ใช้กำลังโฟกัสแก้ไขเอง)
  if (!latLngFocused.value) {
    latInput.value = c.lat.toFixed(6);
    lngInput.value = c.lng.toFixed(6);
    latLngError.value = '';
  }
}

// ── ค้นหาสถานที่ตามชื่อ — ผ่าน geo/search ของเรา (PlaceSearchController: Nominatim + แคช 7 วัน)
// ห้ามยิง Nominatim จากเบราว์เซอร์ตรง: OSM ให้ระบุตัวตนผู้เรียกและจำกัดความถี่ ──
function onSearchInput() {
  searchedEmpty.value = false;
  clearTimeout(searchTimer);
  if (searchQuery.value.trim().length < 3) {
    searchResults.value = [];
    return;
  }
  searchTimer = setTimeout(runSearch, 600);
}

async function runSearch() {
  clearTimeout(searchTimer);
  const q = searchQuery.value.trim();
  if (q.length < 2) return;
  const seq = ++searchSeq;
  searching.value = true;
  searchedEmpty.value = false;
  try {
    // ส่งกลางแผนที่ไปด้วย ให้ชื่อที่อยู่ใกล้ ๆ ขึ้นก่อน (หลังบ้านปัดเป็นทศนิยม 1 ตำแหน่ง แคชร่วมกันได้)
    const center = map ? map.getCenter() : { lat: props.centerLat, lng: props.centerLng };
    const res = await api.get('/geo/search', { params: { q, lat: center.lat, lng: center.lng } });
    if (seq !== searchSeq) return; // ผลลัพธ์เก่า ทิ้งไป
    const rows = res.data?.data?.results;
    searchResults.value = (Array.isArray(rows) ? rows : []).slice(0, 6).map((r) => ({
      label: r.label,
      lat: Number(r.lat),
      lng: Number(r.lng),
    }));
    searchedEmpty.value = searchResults.value.length === 0;
  } catch (e) {
    if (seq === searchSeq) { searchResults.value = []; searchedEmpty.value = true; }
  } finally {
    if (seq === searchSeq) searching.value = false;
  }
}

function pickResult(r) {
  searchResults.value = [];
  searchedEmpty.value = false;
  searchQuery.value = r.label.split(',')[0];
  if (map) {
    map.setView([r.lat, r.lng], 16);
    syncCenter();
  }
  // เติมชื่อจุดรับให้อัตโนมัติหากยังว่าง
  if (!label.value.trim()) label.value = r.label.split(',')[0];
}

function clearSearch() {
  searchQuery.value = '';
  searchResults.value = [];
  searchedEmpty.value = false;
}

// ── ไปยังพิกัดที่กรอกเอง ──
function goToLatLng() {
  const { lat, lng, valid } = parsedLatLng.value;
  if (!valid) {
    latLngError.value = $t('พิกัดไม่ถูกต้อง กรุณากรอกละติจูด (-90 ถึง 90) และลองจิจูด (-180 ถึง 180)');
    return;
  }
  latLngError.value = '';
  latInput.value = lat.toFixed(6);
  lngInput.value = lng.toFixed(6);
  if (map) {
    map.setView([lat, lng], 16);
    syncCenter();
  }
}

onMounted(async () => {
  await loadLeaflet();
  await nextTick();
  const start = coords.value || { lat: props.centerLat, lng: props.centerLng };
  map = L.map(mapEl.value, { zoomControl: true }).setView(
    [start.lat, start.lng],
    coords.value ? 15 : 11,
  );
  addBaseTiles(L, map, { maxZoom: 19 });
  if (zone.value) {
    const area = L.polygon(zone.value, { color: '#15803D', weight: 2, fillOpacity: 0.12, interactive: false }).addTo(map);
    if (!coords.value) map.fitBounds(area.getBounds(), { padding: [16, 16] });
  }
  syncCenter();
  // อัปเดตพิกัดตามจุดกึ่งกลางขณะเลื่อนแผนที่
  map.on('move', syncCenter);
  map.on('moveend', syncCenter);
  // ให้แผนที่คำนวณขนาดใหม่หลัง modal เปิด (กัน tile โหลดครึ่งเดียว)
  setTimeout(() => { if (map) { map.invalidateSize(); syncCenter(); } }, 200);
});

onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  if (map) { map.remove(); map = null; }
});

// เลื่อนแผนที่ไปตำแหน่ง GPS ปัจจุบัน (ปุ่ม my-location แบบ LINE MAN/Grab)
function goToMyLocation() {
  if (locating.value || !map) return;
  if (!('geolocation' in navigator)) {
    alert($t('เบราว์เซอร์นี้ไม่รองรับการระบุตำแหน่ง'));
    return;
  }
  locating.value = true;
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      map.setView([pos.coords.latitude, pos.coords.longitude], 16);
      syncCenter();
      locating.value = false;
    },
    () => {
      locating.value = false;
      alert($t('ไม่สามารถระบุตำแหน่งได้ กรุณาอนุญาตการเข้าถึงตำแหน่งและลองอีกครั้ง'));
    },
    { enableHighAccuracy: true, timeout: 10000 },
  );
}

function confirm() {
  if (!canConfirm.value) return;
  emit('confirm', {
    label: label.value.trim(),
    lat: coords.value.lat,
    lng: coords.value.lng,
    note: note.value.trim() || null,
  });
}
</script>
