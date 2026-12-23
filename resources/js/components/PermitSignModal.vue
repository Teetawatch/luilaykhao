<template>
  <Teleport to="body">
    <div v-dialog="close" class="fixed inset-0 bg-black/50 flex items-end sm:items-center justify-center z-50 sm:px-4" @click.self="close">
      <div class="bg-white w-full sm:max-w-2xl rounded-t-[24px] sm:rounded-[24px] overflow-hidden flex flex-col max-h-[94vh]">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-[var(--color-sand-dark)] flex items-start justify-between gap-3 shrink-0">
          <div class="min-w-0 flex items-start gap-2">
            <button v-if="current" @click="current = null"
              class="w-8 h-8 rounded-lg border border-[var(--color-sand-dark)] hover:bg-[var(--color-sand)] inline-flex items-center justify-center shrink-0"
              :aria-label="$t('กลับ')">
              <span class="material-symbols-rounded text-[18px]">arrow_back</span>
            </button>
            <div class="min-w-0">
              <h3 class="text-lg font-bold text-[#1a1c1c]">{{ current ? $t('เซ็นแบบฟอร์ม · {name}', { name: current.passenger.name }) : $t('เซ็นแบบฟอร์มอุทยาน') }}</h3>
              <p class="text-xs text-[var(--color-text-muted)] mt-0.5 truncate">
                {{ booking.schedule?.trip?.title || $t('ทริป') }} · {{ booking.booking_ref }}
              </p>
            </div>
          </div>
          <button @click="close"
            class="w-8 h-8 rounded-lg border border-[var(--color-sand-dark)] hover:bg-[var(--color-sand)] inline-flex items-center justify-center shrink-0"
            :aria-label="$t('ปิด')">
            <span class="material-symbols-rounded text-[18px]">close</span>
          </button>
        </div>

        <div class="p-5 space-y-4 overflow-y-auto">
          <div v-if="loading" class="flex justify-center py-8 sm:py-12">
            <div class="w-8 h-8 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
          </div>

          <p v-else-if="loadError" class="text-sm text-[#DC2626] bg-[#FEF2F2] border border-[#FECACA] rounded-[12px] p-3">{{ loadError }}</p>

          <!-- ─── รายชื่อ ─── -->
          <template v-else-if="!current && summary">
            <div class="rounded-[16px] bg-[#F0FAFA] border border-[#BCDFDF] p-4 text-[13px] text-[#0F3D3E] space-y-1.5">
              <p class="font-bold text-sm">{{ $t('อุทยานให้ผู้เดินทางทุกคนเซ็นแบบฟอร์มก่อนลงทะเบียน') }}</p>
              <p>{{ $t('เราเติมข้อมูลที่ให้ไว้ตอนจองลงแบบฟอร์มแล้ว อ่านให้ครบแล้วเซ็นชื่อ ทีมงานจะนำไปลงทะเบียนให้') }}</p>
              <p v-if="summary.deadline_label" class="font-bold" :class="summary.overdue ? 'text-[#B91C1C]' : ''">
                {{ summary.overdue ? $t('เลยกำหนดแล้ว') : $t('เซ็นภายใน') }} {{ summary.deadline_label }}
              </p>
            </div>

            <p class="text-sm font-bold text-[#1a1c1c]">{{ $t('เซ็นแล้ว {signed_count} จาก {total} คน', { signed_count: summary.signed_count, total: summary.total }) }}</p>

            <div v-for="p in summary.passengers" :key="p.id" class="rounded-[16px] border border-[var(--color-sand-dark)] p-4">
              <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                  <p class="text-sm font-bold text-[#1a1c1c] truncate">{{ p.name }}</p>
                  <p class="text-xs mt-0.5" :class="p.signed ? 'text-[#047857]' : 'text-[#B45309]'">
                    {{ p.signed ? $t('เซ็นแล้ว') : $t('ยังไม่เซ็น') }}
                  </p>
                </div>
                <button @click="openPassenger(p)"
                  class="shrink-0 py-2 px-4 rounded-[12px] font-bold text-sm transition-all"
                  :class="p.signed
                    ? 'bg-white text-[var(--color-accent)] border border-[#BCDFDF] hover:bg-[#F0FAFA]'
                    : 'bg-[var(--color-accent)] text-white hover:bg-[#004D4D]'">
                  {{ p.signed ? $t('ดูแบบฟอร์ม') : $t('อ่านและเซ็น') }}
                </button>
              </div>
              <button v-if="p.sign_url && !p.signed" @click="copyLink(p)"
                class="mt-2 text-xs text-[var(--color-accent)] font-bold inline-flex items-center gap-1 hover:underline">
                <span class="material-symbols-rounded text-[16px]">link</span>
                {{ $t('ก๊อปลิงก์ให้ {name} เซ็นเอง', { name: p.name }) }}
              </button>
            </div>
            <p v-if="summary.viewer_role === 'owner' && summary.total > 1" class="text-xs text-[#889696]">
              {{ $t('ให้เจ้าตัวเป็นคนเซ็นนะครับ — ส่งลิงก์ให้เพื่อนทางไลน์ได้ เปิดได้โดยไม่ต้องสมัครสมาชิก') }}
            </p>
          </template>

          <!-- ─── แบบฟอร์มของคนหนึ่ง ─── -->
          <template v-else-if="current">
            <p class="text-[13px] text-[var(--color-text-muted)]">{{ $t('อ่านข้อความในแบบฟอร์มให้ครบ — ช่องที่ยังว่าง ทีมงานจะกรอกให้หรือสอบถามเพิ่มเติม') }}</p>

            <div v-for="(page, pi) in current.pages" :key="pi" ref="pageEls"
              class="relative w-full border border-[var(--color-sand-dark)] rounded-[8px] overflow-hidden bg-white">
              <img :src="page.url" alt="" class="block w-full h-auto" @load="measure" />
              <div v-for="(f, fi) in current.fields.filter((x) => x.page === pi)" :key="fi"
                class="absolute whitespace-nowrap"
                :class="f.type === 'signature' ? 'pf-sig' : 'pf-text'"
                :style="fieldStyle(f, page, pi)">
                <img v-if="f.type === 'signature' && current.signature_url" :src="current.signature_url" :alt="$t('ลายเซ็น')"
                  class="pf-sig-img" :class="`pf-align-${f.align}`" />
                <template v-else>{{ f.input && askValues[f.input] !== undefined && current.ask?.length ? askValues[f.input] : f.value }}</template>
              </div>
            </div>

            <button @click="openPdf" :disabled="pdfLoading"
              class="text-sm text-[var(--color-accent)] font-bold inline-flex items-center gap-1 hover:underline">
              <span class="material-symbols-rounded text-[18px]">picture_as_pdf</span>
              {{ pdfLoading ? $t('กำลังเตรียม…') : $t('เปิดเป็น PDF') }}
            </button>

            <div v-if="current.signed && !resigning" class="rounded-[16px] bg-[var(--color-accent-tint)] border border-accent/20 p-4 text-sm text-[#065F46] flex items-center justify-between gap-3">
              <span>{{ $t('✓ เซ็นแล้ว') }}</span>
              <button v-if="current.open" @click="startResign" class="text-xs underline text-[var(--color-text-muted)]">{{ $t('เซ็นใหม่') }}</button>
            </div>

            <div v-else-if="current.open" class="space-y-3">
              <!-- ภูมิลำเนา/โทรศัพท์บ้าน/คำถามที่แอดมินตั้ง — อุทยานบังคับ แต่เราไม่เก็บในการจอง จึงถามตอนเซ็น -->
              <div v-if="current.ask?.length" class="space-y-3">
                <p class="text-sm font-bold text-[#1a1c1c]">{{ $t('ข้อมูลที่อุทยานต้องการ') }}</p>
                <p class="text-xs text-[var(--color-text-muted)]">{{ $t('อุทยานบังคับกรอกทุกช่อง — ใช้เฉพาะในแบบฟอร์มฉบับนี้ ไม่เก็บไว้ในการจอง และลบทิ้งหลังจบทริป') }}</p>
                <div v-if="current.address_suggestions?.length" class="flex flex-wrap gap-2">
                  <button v-for="(sug, si) in current.address_suggestions" :key="si" @click="applyExtra(sug.extra)"
                    class="text-xs font-bold text-[var(--color-accent)] border border-[#BCDFDF] rounded-full px-3 py-1 hover:bg-[#F0FAFA]">
                    {{ $t('ใช้ที่อยู่เดียวกับ {name}', { name: sug.name }) }}
                  </button>
                </div>
                <template v-for="item in askInputs" :key="item.key">
                  <div v-if="item.key === 'address'" class="relative">
                    <label class="block text-xs font-bold text-[var(--color-text-muted)] mb-1">{{ $t('แขวง/ตำบล · เขต/อำเภอ · จังหวัด') }}</label>
                    <input v-model="addrQuery" @focus="loadAddresses" type="search" :placeholder="$t('พิมพ์ชื่อตำบล อำเภอ หรือรหัสไปรษณีย์')"
                      class="w-full border border-[#CBD5E1] rounded-[12px] px-3 py-2.5 text-sm" />
                    <ul v-if="addrMatches.length" class="mt-1 border border-[var(--color-sand-dark)] rounded-[12px] max-h-56 overflow-y-auto bg-white">
                      <li v-for="(r, ri) in addrMatches" :key="ri" @click="chooseAddress(r)"
                        class="px-3 py-2 text-sm border-t first:border-t-0 border-[#F1F5F9] cursor-pointer hover:bg-[#F0FAFA]">{{ addressLabel(r) }}</li>
                    </ul>
                    <p v-else-if="addrQuery.trim().length >= 2 && addrRows" class="mt-1 text-xs text-[#889696]">{{ $t('ไม่พบ ลองพิมพ์ชื่อตำบลหรืออำเภอ') }}</p>
                    <p v-if="askValues.province" class="mt-1 text-sm font-bold text-[var(--color-accent)]">✓ {{ addressLabel([askValues.sub_district, askValues.district, askValues.province, '']) }}</p>
                  </div>
                  <div v-else>
                    <label class="block text-xs font-bold text-[var(--color-text-muted)] mb-1">{{ item.label }}</label>
                    <div class="flex items-center gap-3">
                      <input v-model="askValues[item.key]" :readonly="askValues[item.key] === '-' && item.allow_none" :maxlength="item.max_length || 100"
                        :type="item.key === 'home_phone' ? 'tel' : 'text'" :placeholder="item.hint || ''"
                        class="flex-1 border border-[#CBD5E1] rounded-[12px] px-3 py-2.5 text-sm read-only:bg-[#F1F5F9] read-only:text-[#889696]" />
                      <label v-if="item.allow_none" class="flex items-center gap-1.5 text-sm text-[#334155] whitespace-nowrap">
                        <input type="checkbox" :checked="askValues[item.key] === '-'" @change="askValues[item.key] = $event.target.checked ? '-' : ''" class="w-4 h-4" />
                        {{ $t('ไม่มี') }}
                      </label>
                    </div>
                  </div>
                </template>
                <label class="flex items-start gap-2 text-xs text-[var(--color-text-muted)]">
                  <input type="checkbox" v-model="rememberAddress" class="mt-0.5 w-4 h-4 shrink-0" />
                  <span>{{ $t('จำ{some}นี้ไว้ในเบราว์เซอร์นี้ (ไม่ส่งขึ้นเซิร์ฟเวอร์ ใช้กรอกให้ครั้งหน้า)', { some: askInputs.some((x) => x.key === 'address') ? $t('ที่อยู่') : $t('ข้อมูล') }) }}</span>
                </label>
              </div>

              <p class="text-sm font-bold text-[#1a1c1c]">{{ $t('เซ็นชื่อ') }} <span class="font-normal text-[#889696] text-xs">{{ $t('— ลายเซ็นจะไปอยู่ในช่องสีเหลือง') }}</span></p>
              <div class="relative border-[1.5px] border-[#CBD5E1] rounded-[12px] bg-white" style="touch-action:none">
                <canvas ref="padEl" class="block w-full h-[190px] rounded-[12px] cursor-crosshair"
                  @pointerdown="padDown" @pointermove="padMove" @pointerup="padUp" @pointercancel="padUp" @pointerleave="padUp"></canvas>
                <div class="absolute left-[18px] right-[18px] bottom-[44px] border-b border-dashed border-[#CBD5E1] pointer-events-none"></div>
                <div v-if="!drawn" class="absolute inset-x-0 bottom-[18px] text-center text-xs text-[#94A3B8] pointer-events-none">{{ $t('ใช้นิ้วหรือเมาส์วาดลายเซ็นตรงนี้') }}</div>
              </div>
              <div class="flex justify-end">
                <button @click="clearPad" class="text-xs underline text-[var(--color-text-muted)]">{{ $t('ล้างแล้วเซ็นใหม่') }}</button>
              </div>
              <label class="flex items-start gap-2 text-sm text-[#334155]">
                <input type="checkbox" v-model="accepted" class="mt-1 w-4 h-4 shrink-0" />
                <span>{{ $t('ข้าพเจ้า {name} ได้อ่านข้อความในแบบฟอร์มนี้ครบถ้วนแล้ว และยินยอมให้ใช้ลายเซ็นนี้ลงในแบบฟอร์มฉบับนี้', { name: current.passenger.name }) }}</span>
              </label>
              <p v-if="signError" class="text-sm text-[#DC2626] bg-[#FEF2F2] border border-[#FECACA] rounded-[12px] p-3">{{ signError }}</p>
              <button @click="submit" :disabled="!drawn || !accepted || signing || !askComplete"
                class="w-full bg-[var(--color-accent)] text-white py-3 rounded-[12px] font-bold text-sm hover:bg-[#004D4D] disabled:opacity-50 transition-all">
                {{ signing ? $t('กำลังบันทึก…') : $t('ยืนยันลายเซ็น') }}
              </button>
              <p class="text-[11px] text-[#889696]">{{ $t('เราเก็บลายเซ็นไว้เฉพาะเพื่อยื่นแบบฟอร์มนี้กับอุทยาน และลบทิ้งหลังจบทริป') }}</p>
            </div>
          </template>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { apiErrorMessage } from '../lib/apiError';
import { openPendingTab } from '../lib/openTab';

/**
 * เซ็นแบบฟอร์มอุทยาน — สิทธิ์ว่าใครเซ็นให้ใครได้ และกำหนดเซ็น มาจาก
 * GET /bookings/{ref}/permit-form หน้านี้แค่วาดตามนั้น ดู PermitSignatureService
 * แบบฟอร์มวาดจากภาพหน้าเปล่า + ข้อความในตำแหน่งเดียวกับ PDF (ขนาดเป็น pt ของกระดาษ)
 */
const props = defineProps({
  booking: { type: Object, required: true },
});
const emit = defineEmits(['close', 'changed']);

const toast = useToast();
const PT_PER_MM = 72 / 25.4;

const loading = ref(true);
const loadError = ref('');
const summary = ref(null);
const current = ref(null);
const pageEls = ref([]);
const pageWidths = ref([]);

const padEl = ref(null);
const drawn = ref(false);
const accepted = ref(false);
const signing = ref(false);
const signError = ref('');
const resigning = ref(false);
const pdfLoading = ref(false);

const base = computed(() => `/bookings/${props.booking.booking_ref}/permit-form`);

function close() { emit('close'); }

async function loadSummary() {
  loading.value = true;
  loadError.value = '';
  try {
    const res = await api.get(base.value);
    summary.value = res.data.data;
    if (!summary.value) loadError.value = $t('ทริปนี้ไม่ต้องเซ็นแบบฟอร์ม');
  } catch (e) {
    loadError.value = apiErrorMessage(e, $t('โหลดข้อมูลไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
}

async function openPassenger(p) {
  loading.value = true;
  loadError.value = '';
  try {
    const res = await api.get(`${base.value}/passengers/${p.id}`);
    current.value = res.data.data;
    initAsk();
    accepted.value = false;
    drawn.value = false;
    signError.value = '';
    resigning.value = false;
  } catch (e) {
    loadError.value = apiErrorMessage(e, $t('เปิดแบบฟอร์มไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
  await nextTick();
  measure();
  setupPad();
}

// ─── ข้อมูลที่ถามตอนเซ็น (ดู PermitFormFields::askSpec) ──────────────
const ADDRESS_KEYS = ['sub_district', 'district', 'province'];
const REMEMBER_KEY = 'llk_permit_address';
const askValues = ref({});
const rememberAddress = ref(false);
const addrQuery = ref('');
const addrRows = ref(null);

// แขวง/ตำบล·เขต/อำเภอ·จังหวัด รวมเป็นช่องค้นหาช่องเดียว วางตรงตำแหน่งของตำบล
const askInputs = computed(() => {
  const out = [];
  for (const item of current.value?.ask || []) {
    if (ADDRESS_KEYS.includes(item.key)) {
      if (!out.some((x) => x.key === 'address')) out.push({ key: 'address' });
    } else {
      out.push(item);
    }
  }
  return out;
});
const askComplete = computed(() => (current.value?.ask || []).every((item) => String(askValues.value[item.key] || '').trim() !== ''));

function initAsk() {
  const values = {};
  for (const item of current.value?.ask || []) values[item.key] = current.value?.extra?.[item.key] || '';
  askValues.value = values;
  addrQuery.value = '';
  let saved = null;
  try { saved = JSON.parse(localStorage.getItem(REMEMBER_KEY) || 'null'); } catch { saved = null; }
  rememberAddress.value = Boolean(saved);
  if (saved && Object.values(values).every((v) => !v)) applyExtra(saved);
}

function applyExtra(extra) {
  for (const item of current.value?.ask || []) {
    if (extra?.[item.key]) askValues.value[item.key] = extra[item.key];
  }
}

async function loadAddresses() {
  if (addrRows.value) return;
  try {
    const res = await api.get('/thai-address');
    addrRows.value = res.data.rows;
  } catch {
    toast.error($t('โหลดรายชื่อตำบลไม่สำเร็จ ลองใหม่อีกครั้ง'));
  }
}

function addressLabel(r) {
  const bkk = r[2] === 'กรุงเทพมหานคร';
  return `${bkk ? 'แขวง' : 'ต.'}${r[0]} ${bkk ? 'เขต' : 'อ.'}${r[1]} ${bkk ? '' : 'จ.'}${r[2]}${r[3] ? ` ${r[3]}` : ''}`;
}

const addrMatches = computed(() => {
  const q = addrQuery.value.trim().replace(/^(ต\.|อ\.|จ\.|ตำบล|อำเภอ|จังหวัด|แขวง|เขต)\s*/, '');
  if (!addrRows.value || q.length < 2) return [];
  const first = [];
  const rest = [];
  for (const r of addrRows.value) {
    if (first.length >= 15) break;
    if (r[0].startsWith(q)) first.push(r);
    else if (rest.length < 15 && (r[0].includes(q) || r[1].includes(q) || r[2].includes(q) || String(r[3]) === q)) rest.push(r);
  }
  return [...first, ...rest].slice(0, 15);
});

function chooseAddress(r) {
  askValues.value.sub_district = r[0];
  askValues.value.district = r[1];
  askValues.value.province = r[2];
  addrQuery.value = '';
}

function measure() {
  pageWidths.value = (pageEls.value || []).map((el) => el?.clientWidth || 0);
}

function fieldStyle(f, page, pi) {
  const pxPerPt = (pageWidths.value[pi] || 600) / (page.width_mm * PT_PER_MM);
  return {
    left: `${f.x * 100}%`,
    top: `${f.y * 100}%`,
    width: `${f.w * 100}%`,
    height: `${f.h * 100}%`,
    fontSize: `${f.size * pxPerPt}px`,
    textAlign: f.align,
  };
}

async function copyLink(p) {
  try {
    await navigator.clipboard.writeText(p.sign_url);
    toast.success($t('ก๊อปลิงก์ของ {name} แล้ว ส่งให้ทางไลน์ได้เลย', { name: p.name }));
  } catch {
    window.prompt($t('ก๊อปลิงก์นี้ส่งให้เพื่อน'), p.sign_url);
  }
}

async function openPdf() {
  // เปิดแท็บไว้ก่อนตอนยังอยู่ในจังหวะคลิก ไม่งั้นเบราว์เซอร์บล็อกป๊อปอัป
  const tab = openPendingTab();
  pdfLoading.value = true;
  try {
    const res = await api.get(`${base.value}/passengers/${current.value.passenger.id}/pdf`, { responseType: 'blob' });
    const url = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }));
    if (tab) tab.location.href = url;
    else window.location.href = url;
  } catch {
    tab?.close();
    toast.error($t('เปิด PDF ไม่สำเร็จ'));
  } finally {
    pdfLoading.value = false;
  }
}

// ─── แผ่นเซ็น — พื้นหลังโปร่งใส เซิร์ฟเวอร์ตัดขอบให้เอง ─────────────
let ctx = null;
let drawing = false;
let last = null;

function setupPad() {
  const canvas = padEl.value;
  if (!canvas) return;
  const ratio = Math.max(window.devicePixelRatio || 1, 1);
  const rect = canvas.getBoundingClientRect();
  canvas.width = Math.round(rect.width * ratio);
  canvas.height = Math.round(rect.height * ratio);
  ctx = canvas.getContext('2d');
  ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';
  ctx.strokeStyle = '#1a3fa8'; // น้ำเงินปากกา — สีเดียวกับ PermitSignatureService::INK_RGB
  ctx.fillStyle = '#1a3fa8';
  ctx.lineWidth = 2.4;
  drawn.value = false;
}
function point(e) {
  const rect = padEl.value.getBoundingClientRect();
  return { x: e.clientX - rect.left, y: e.clientY - rect.top };
}
function padDown(e) {
  if (!ctx) return;
  e.preventDefault();
  padEl.value.setPointerCapture?.(e.pointerId);
  drawing = true;
  last = point(e);
  ctx.beginPath();
  ctx.arc(last.x, last.y, ctx.lineWidth / 2, 0, Math.PI * 2);
  ctx.fill();
}
function padMove(e) {
  if (!drawing) return;
  e.preventDefault();
  const p = point(e);
  ctx.beginPath();
  ctx.moveTo(last.x, last.y);
  ctx.lineTo(p.x, p.y);
  ctx.stroke();
  last = p;
  drawn.value = true;
}
function padUp() { drawing = false; }
function clearPad() {
  if (!ctx) return;
  ctx.clearRect(0, 0, padEl.value.width, padEl.value.height);
  drawn.value = false;
}

async function startResign() {
  resigning.value = true;
  await nextTick();
  setupPad();
}

async function submit() {
  if (!drawn.value || !accepted.value || signing.value) return;
  signing.value = true;
  signError.value = '';
  try {
    const res = await api.post(`${base.value}/passengers/${current.value.passenger.id}/sign`, {
      signature: padEl.value.toDataURL('image/png'),
      extra: askValues.value,
      accept: true,
      channel: 'web',
    });
    if (current.value.ask?.length) {
      try {
        if (rememberAddress.value) localStorage.setItem(REMEMBER_KEY, JSON.stringify(askValues.value));
        else localStorage.removeItem(REMEMBER_KEY);
      } catch {
        // โหมดส่วนตัว/บล็อกที่เก็บข้อมูล — แค่ไม่จำ
      }
    }
    summary.value = res.data.data;
    toast.success(res.data.message || $t('เซ็นแล้ว'));
    current.value = null;
    emit('changed');
  } catch (e) {
    signError.value = apiErrorMessage(e, $t('บันทึกลายเซ็นไม่สำเร็จ ลองใหม่อีกครั้ง'));
  } finally {
    signing.value = false;
  }
}

onMounted(() => {
  // ฟอนต์เดียวกับใน PDF ให้ข้อความบนจอวางตรงกับของจริง
  if (!document.getElementById('pf-sarabun')) {
    const link = document.createElement('link');
    link.id = 'pf-sarabun';
    link.rel = 'stylesheet';
    link.href = 'https://fonts.googleapis.com/css2?family=Sarabun:wght@400&display=swap';
    document.head.appendChild(link);
  }
  window.addEventListener('resize', measure);
  loadSummary();
});
onBeforeUnmount(() => window.removeEventListener('resize', measure));
</script>

<style scoped>
.pf-text { font-family: 'Sarabun', sans-serif; color: #000; line-height: 1.15; overflow: visible; }
.pf-sig { border: 1.5px dashed #f59e0b; background: rgba(254, 243, 199, 0.55); border-radius: 4px; display: flex; align-items: flex-end; }
.pf-sig-img { max-width: 100%; max-height: 100%; }
.pf-align-left { margin-right: auto; }
.pf-align-center { margin: 0 auto; }
.pf-align-right { margin-left: auto; }
</style>
