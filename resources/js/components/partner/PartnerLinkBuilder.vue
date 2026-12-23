<template>
  <!-- ตัวสร้างลิงก์ (Creator Partner เฟส 2): เลือกทริป + ช่องทาง → ลิงก์สั้น /go/ + QR -->
  <div>
    <!-- ผลลัพธ์ล่าสุด -->
    <div v-if="result" class="mb-4 rounded-2xl border-2 border-[#CFE3D8] bg-[#F4F7F5] p-4">
      <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
          <p class="text-xs font-bold text-[var(--color-accent-mid)]">ลิงก์พร้อมโพสต์แล้ว</p>
          <p class="truncate text-sm font-bold text-[#1a1c1c]">{{ result.label || result.trip_title || 'ลิงก์ติดตาม' }}</p>
        </div>
        <button class="shrink-0 text-[#889696] hover:text-[#1a1c1c]" title="ปิด" @click="result = null">
          <span class="material-symbols-rounded text-[20px]">close</span>
        </button>
      </div>
      <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-center">
        <img v-if="qr" :src="qr" alt="QR ของลิงก์" class="h-32 w-32 shrink-0 self-center rounded-xl bg-white p-1.5" />
        <div class="min-w-0 flex-1 space-y-2">
          <div class="flex items-center gap-2 rounded-xl bg-white px-3 py-2">
            <span class="min-w-0 flex-1 truncate text-sm font-bold text-[#1a1c1c]">{{ shareUrl }}</span>
            <button class="shrink-0 rounded-full bg-[var(--color-accent)] px-3 py-1 text-xs font-bold text-white" @click="copy">{{ copied ? 'คัดลอกแล้ว' : 'คัดลอก' }}</button>
          </div>
          <div class="flex flex-wrap gap-1.5">
            <button class="rounded-full border border-[var(--color-sand-dark)] bg-white px-3 py-1 text-xs font-bold text-[#06C755]" @click="shareTo('line')">LINE</button>
            <button class="rounded-full border border-[var(--color-sand-dark)] bg-white px-3 py-1 text-xs font-bold text-[#1877F2]" @click="shareTo('facebook')">Facebook</button>
            <button v-if="qr" class="rounded-full border border-[var(--color-sand-dark)] bg-white px-3 py-1 text-xs font-bold text-[#1a1c1c]" @click="downloadQr">บันทึก QR</button>
          </div>
          <p class="text-[11px] text-[#889696]">ลิงก์สั้นนี้เปิดหน้าทริปในเว็บ (มีแอปก็เปิดในแอป) และนับผลแยกให้ลิงก์นี้</p>
        </div>
      </div>
    </div>

    <!-- 1. ไปหน้าไหน -->
    <p class="mb-1.5 text-xs font-bold text-[var(--color-text-muted)]">1. ลิงก์ไปหน้าไหน</p>
    <div class="mb-2 flex gap-1.5">
      <button
        v-for="d in destinations"
        :key="d.key"
        class="rounded-full border px-3.5 py-1.5 text-xs font-bold"
        :class="destination === d.key ? 'border-[var(--color-accent)] bg-[var(--color-accent-tint)] text-[var(--color-accent)]' : 'border-[var(--color-sand-dark)] text-[var(--color-text-muted)]'"
        @click="destination = d.key"
      >{{ d.label }}</button>
    </div>

    <div v-if="destination === 'trip'" class="mb-4">
      <div v-if="trip" class="flex items-center gap-3 rounded-xl border-2 border-[var(--color-accent)] p-2">
        <img v-if="trip.image" :src="trip.image" alt="" class="h-11 w-11 shrink-0 rounded-lg object-cover" />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-bold text-[#1a1c1c]">{{ trip.title }}</p>
          <p class="truncate text-[11px] text-[#889696]">{{ trip.place }}</p>
        </div>
        <button class="shrink-0 px-2 text-xs font-bold text-[var(--color-accent)]" @click="trip = null">เปลี่ยน</button>
      </div>
      <template v-else>
        <input v-model="query" type="search" placeholder="ค้นหาทริป หรือจังหวัด" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" @input="search" />
        <div class="mt-2 max-h-60 overflow-y-auto rounded-xl border border-[#F1F4F4]">
          <p v-if="searching && !trips.length" class="p-3 text-center text-xs text-[#889696]">กำลังค้นหา...</p>
          <p v-else-if="!trips.length" class="p-3 text-center text-xs text-[#889696]">ไม่พบทริปที่เปิดขาย</p>
          <button
            v-for="t in trips"
            :key="t.id"
            class="flex w-full items-center gap-3 border-b border-[#F1F4F4] p-2 text-left last:border-0 hover:bg-[#F4F7F5]"
            @click="trip = t"
          >
            <img v-if="t.image" :src="t.image" alt="" class="h-9 w-9 shrink-0 rounded-lg object-cover" />
            <span v-else class="h-9 w-9 shrink-0 rounded-lg bg-[#F1F4F4]"></span>
            <span class="min-w-0">
              <span class="block truncate text-sm font-bold text-[#1a1c1c]">{{ t.title }}</span>
              <span class="block truncate text-[11px] text-[#889696]">{{ t.place }}</span>
            </span>
          </button>
        </div>
      </template>
    </div>
    <input
      v-else-if="destination === 'url'"
      v-model="url"
      type="text"
      placeholder="วางลิงก์หน้าเว็บเรา เช่น https://.../stays"
      class="mb-4 w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]"
    />
    <div v-else class="mb-4"></div>

    <!-- 2. โพสต์ที่ไหน -->
    <p class="mb-1.5 text-xs font-bold text-[var(--color-text-muted)]">2. จะโพสต์ที่ไหน</p>
    <div class="mb-3 flex flex-wrap gap-1.5">
      <button
        v-for="c in channels"
        :key="c.key"
        class="rounded-full border px-3 py-1.5 text-xs font-bold"
        :class="channel === c.key ? 'border-[var(--color-accent)] bg-[var(--color-accent-tint)] text-[var(--color-accent)]' : 'border-[var(--color-sand-dark)] text-[var(--color-text-muted)]'"
        @click="channel = channel === c.key ? null : c.key"
      >{{ c.label }}</button>
    </div>
    <input v-model="label" maxlength="80" placeholder="ตั้งชื่อให้จำง่าย (ไม่บังคับ) เช่น กลุ่มเดินป่าสายชิล" class="mb-3 w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" />

    <button
      class="w-full rounded-xl bg-[#1a1c1c] py-3 text-sm font-bold text-white disabled:opacity-40"
      :disabled="creating || (destination === 'trip' && !trip)"
      @click="create"
    >{{ creating ? 'กำลังสร้าง...' : 'สร้างลิงก์' }}</button>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import QRCode from 'qrcode';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { apiErrorMessage } from '../../lib/apiError';

const emit = defineEmits(['created']);
const toast = useToast();

const destinations = [
  { key: 'trip', label: 'หน้าทริป' },
  { key: 'home', label: 'หน้าแรก' },
  { key: 'url', label: 'หน้าอื่นในเว็บ' },
];
const destination = ref('trip');
const query = ref('');
const trips = ref([]);
const trip = ref(null);
const url = ref('');
const searching = ref(false);
const channels = ref([]);
const channel = ref(null);
const label = ref('');
const creating = ref(false);
const result = ref(null);
const qr = ref('');
const copied = ref(false);

const shareUrl = computed(() => result.value?.short_url || result.value?.url || '');

let timer = null;
function search() {
  clearTimeout(timer);
  timer = setTimeout(loadOptions, 300);
}

async function loadOptions() {
  searching.value = true;
  try {
    const res = await api.get('/partner/link-options', { params: query.value.trim() ? { q: query.value.trim() } : {} });
    trips.value = res.data.data.trips;
    if (!channels.value.length) channels.value = res.data.data.channels;
  } catch {
    trips.value = [];
  } finally {
    searching.value = false;
  }
}

async function create() {
  creating.value = true;
  try {
    const body = { channel: channel.value, label: label.value.trim() || null };
    if (destination.value === 'trip') body.trip_id = trip.value.id;
    if (destination.value === 'url') body.url = url.value.trim() || null;
    const res = await api.post('/partner/links', body);
    result.value = res.data.data;
    copied.value = false;
    qr.value = await QRCode.toDataURL(shareUrl.value, { width: 320, margin: 1, color: { dark: '#1a1c1c', light: '#ffffff' } }).catch(() => '');
    label.value = '';
    emit('created', result.value);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'สร้างลิงก์ไม่สำเร็จ'));
  } finally {
    creating.value = false;
  }
}

// จดว่าพาร์ทเนอร์ตั้งใจแชร์ลิงก์นี้ (ไม่รอผล)
function logShare(platform) {
  api.post('/partner/share', { platform, link_id: result.value?.id }).catch(() => {});
}

async function copy() {
  try {
    await navigator.clipboard.writeText(shareUrl.value);
    copied.value = true;
    logShare('copy');
    setTimeout(() => { copied.value = false; }, 2000);
  } catch {
    toast.error('คัดลอกไม่สำเร็จ');
  }
}

function shareTo(platform) {
  const encoded = encodeURIComponent(shareUrl.value);
  const target = platform === 'line'
    ? `https://social-plugins.line.me/lineit/share?url=${encoded}`
    : `https://www.facebook.com/sharer/sharer.php?u=${encoded}`;
  window.open(target, '_blank', 'noopener,width=600,height=640');
  logShare(platform);
}

function downloadQr() {
  const a = document.createElement('a');
  a.href = qr.value;
  a.download = `qr-${result.value?.id || 'link'}.png`;
  a.click();
  logShare('qr');
}

onMounted(loadOptions);
</script>
