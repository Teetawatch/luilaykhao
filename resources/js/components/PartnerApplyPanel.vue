<template>
  <div>
    <div v-if="loading" class="flex justify-center py-14 sm:py-24">
      <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
    </div>

    <template v-else-if="state">
      <!-- ชวนสมัคร (หน้า /partner มีหัวของตัวเองแล้ว ส่ง hide-intro) -->
      <div v-if="!hideIntro" class="bg-gradient-to-br from-[var(--color-primary)] to-[var(--color-primary-light)] rounded-[24px] p-7 text-white mb-5 relative overflow-hidden">
        <div class="absolute -right-8 -top-8 w-32 h-32 rounded-full bg-white/10"></div>
        <span class="material-symbols-rounded text-[36px]">handshake</span>
        <p class="mt-2 text-2xl font-black">ชวนคนมาเที่ยว ได้ค่าคอมมิชชันจริง</p>
        <p class="mt-1 text-sm text-white/85">มีเพจ กลุ่ม หรือเพื่อนที่ชอบเที่ยว? แชร์ลิงก์ทริปของเรา ลูกค้าจองและจ่ายกับเราโดยตรง คุณได้ค่าคอมมิชชันเมื่อเขาเดินทางจริง</p>
        <ul class="mt-4 space-y-1.5 text-sm">
          <li v-for="b in state.options.benefits" :key="b" class="flex gap-2"><span class="material-symbols-rounded text-[18px]">check_circle</span><span>{{ b }}</span></li>
        </ul>
      </div>

      <!-- ยังไม่ล็อกอิน -->
      <div v-if="!state.signed_in" class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 text-center">
        <p class="font-bold text-[#1a1c1c]">เข้าสู่ระบบเพื่อสมัคร</p>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">ใช้บัญชีเดียวกับที่จองทริป ฟรี ไม่มีค่าสมัคร</p>
        <button class="mt-4 inline-flex rounded-full bg-[var(--color-accent)] px-6 py-2.5 text-sm font-bold text-white" @click="signIn">เข้าสู่ระบบ / สมัครสมาชิก</button>
      </div>

      <!-- ส่งแล้ว / ผลการสมัคร -->
      <div v-else-if="app && !editing" class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 mb-5">
        <div class="flex items-center gap-2">
          <span class="rounded-full px-3 py-1 text-xs font-bold" :class="statusClass">{{ statusLabel }}</span>
          <span v-if="app.submitted_at" class="text-xs text-[#889696]">ส่งเมื่อ {{ dateTime(app.submitted_at) }}</span>
        </div>
        <p class="mt-3 font-bold text-[#1a1c1c]">{{ app.display_name }}</p>
        <p class="text-sm text-[var(--color-text-muted)]">{{ channelText(app.channels) }}</p>

        <p v-if="app.status === 'pending'" class="mt-3 text-sm text-[var(--color-text-muted)]">ทีมงานกำลังดูใบสมัคร จะแจ้งผลทางแจ้งเตือน (และ LINE ถ้าเข้าสู่ระบบด้วย LINE) ภายใน 2–3 วันทำการ</p>
        <div v-if="app.review_message && app.status !== 'approved'" class="mt-3 rounded-2xl p-3 text-sm" :class="app.status === 'needs_info' ? 'bg-amber-50 text-amber-800' : 'bg-[#F1F4F4] text-[var(--color-text-muted)]'">
          <p class="font-bold">ข้อความจากทีมงาน</p>
          <p class="mt-0.5 whitespace-pre-line">{{ app.review_message }}</p>
        </div>
        <p v-if="state.block_reason === 'wait'" class="mt-3 text-sm text-[var(--color-text-muted)]">{{ state.block_message }}</p>

        <div class="mt-4 flex flex-wrap gap-2">
          <button v-if="app.status === 'needs_info'" class="rounded-full bg-[var(--color-accent)] px-5 py-2.5 text-sm font-bold text-white" @click="startEdit">แก้ใบสมัครแล้วส่งอีกครั้ง</button>
          <button v-if="app.status === 'pending' || app.status === 'needs_info'" :disabled="busy" class="rounded-full border border-[var(--color-sand-dark)] px-5 py-2.5 text-sm font-bold text-[var(--color-text-muted)]" @click="withdraw">ถอนใบสมัคร</button>
          <button v-if="state.can_apply && !['pending', 'needs_info'].includes(app.status)" class="rounded-full bg-[var(--color-accent)] px-5 py-2.5 text-sm font-bold text-white" @click="startEdit">สมัครอีกครั้ง</button>
        </div>
      </div>

      <!-- สมัครไม่ได้ (ครีเอเตอร์ ฯลฯ) -->
      <div v-else-if="!state.can_apply" class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 text-center text-sm text-[var(--color-text-muted)]">
        {{ state.block_message }}
        <div class="mt-3"><router-link to="/contact" class="font-bold text-[var(--color-accent)]">ติดต่อทีมงาน</router-link></div>
      </div>

      <!-- ฟอร์ม -->
      <form v-else class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-5 sm:p-6 mb-5 space-y-4" @submit.prevent="submit">
        <p class="font-bold text-[#1a1c1c]">สมัครพาร์ทเนอร์ช่วยขาย</p>

        <label class="block">
          <span class="text-xs font-bold text-[var(--color-text-muted)]">ชื่อเพจหรือชื่อที่ลูกค้าจะเห็น *</span>
          <input v-model="form.display_name" required maxlength="100" class="mt-1 w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" />
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="text-xs font-bold text-[var(--color-text-muted)]">เบอร์โทร *</span>
            <input v-model="form.phone" required type="tel" maxlength="30" class="mt-1 w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" />
          </label>
          <label class="block">
            <span class="text-xs font-bold text-[var(--color-text-muted)]">โค้ดที่อยากได้ (ไม่บังคับ)</span>
            <input v-model="form.desired_code" maxlength="20" placeholder="เช่น PALUI" class="mt-1 w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm uppercase tracking-wider outline-none focus:border-[var(--color-accent)]" />
          </label>
        </div>

        <div>
          <span class="text-xs font-bold text-[var(--color-text-muted)]">จะเอาลิงก์ไปแชร์ที่ไหน *</span>
          <div v-for="(c, i) in form.channels" :key="i" class="mt-2 grid gap-2 rounded-2xl bg-[#F4F7F5] p-3 sm:grid-cols-[180px_1fr_120px_auto]">
            <select v-model="c.type" class="rounded-xl border-2 border-gray-200 bg-white px-3 py-2 text-sm outline-none focus:border-[var(--color-accent)]">
              <option v-for="t in state.options.channel_types" :key="t.key" :value="t.key">{{ t.label }}</option>
            </select>
            <input v-model="c.url" maxlength="300" placeholder="ลิงก์เพจ / ชื่อบัญชี" class="rounded-xl border-2 border-gray-200 bg-white px-3 py-2 text-sm outline-none focus:border-[var(--color-accent)]" />
            <input v-model.number="c.followers" type="number" min="0" placeholder="ผู้ติดตาม" class="rounded-xl border-2 border-gray-200 bg-white px-3 py-2 text-sm outline-none focus:border-[var(--color-accent)]" />
            <button v-if="form.channels.length > 1" type="button" class="text-[#889696] hover:text-red-500" title="ลบ" @click="form.channels.splice(i, 1)">
              <span class="material-symbols-rounded text-[20px]">close</span>
            </button>
          </div>
          <button v-if="form.channels.length < state.options.max_channels" type="button" class="mt-2 text-sm font-bold text-[var(--color-accent)]" @click="addChannel">+ เพิ่มช่องทาง</button>
        </div>

        <label class="block">
          <span class="text-xs font-bold text-[var(--color-text-muted)]">จะขายให้ใคร ขายยังไง *</span>
          <textarea v-model="form.plan" required minlength="10" maxlength="2000" rows="3" placeholder="เช่น โพสต์รีวิวทริปในเพจเดินป่าทุกสัปดาห์ แชร์ในกลุ่มบริษัท ชวนชมรมวิ่ง" class="mt-1 w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]"></textarea>
        </label>
        <label class="block">
          <span class="text-xs font-bold text-[var(--color-text-muted)]">เคยขายทัวร์หรือเป็นนายหน้ามาก่อนไหม (ไม่บังคับ)</span>
          <textarea v-model="form.experience" maxlength="2000" rows="2" class="mt-1 w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]"></textarea>
        </label>

        <!-- บัญชีรับค่าคอม + เอกสาร (บังคับ — เจ้าของสั่ง 2026-12-14) -->
        <div class="rounded-2xl border border-[var(--color-sand-dark)] p-4 space-y-3">
          <div>
            <p class="text-sm font-bold text-[#1a1c1c]">บัญชีรับค่าคอมมิชชันและเอกสารยืนยันตัวตน *</p>
            <p class="mt-0.5 text-xs text-[var(--color-text-muted)]">โอนเข้าบัญชีชื่อเดียวกับบัตรประชาชนของคุณเท่านั้น · รูปเก็บแบบส่วนตัว ทีมงานใช้ตรวจตัวตนและโอนเงินเท่านั้น</p>
          </div>
          <p v-if="keepsAccount" class="rounded-xl bg-[#F4F7F5] px-3 py-2 text-xs text-[var(--color-text-muted)]">
            บัญชีเดิม: {{ app.payout_account.bank }} {{ app.payout_account.number_masked }} {{ app.payout_account.name }} — เว้นว่างไว้ถ้าไม่เปลี่ยน
          </p>
          <div class="grid gap-2 sm:grid-cols-3">
            <input v-model="form.payout_account.bank" :required="!keepsAccount" maxlength="60" placeholder="ธนาคาร เช่น กสิกรไทย" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" />
            <input v-model="form.payout_account.number" :required="!keepsAccount" maxlength="30" inputmode="numeric" placeholder="เลขบัญชี" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" />
            <input v-model="form.payout_account.name" :required="!keepsAccount" maxlength="100" placeholder="ชื่อบัญชี (ตรงกับบัตร)" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[var(--color-accent)]" />
          </div>
          <PartnerDocumentPicker
            ref="picker"
            v-model="files"
            :has="editingNeedsInfo ? { id_card: app.has_id_card_image, bank_book: app.has_bank_book_image } : {}"
            :need-new-bank-book="editingNeedsInfo && !!form.payout_account.number"
          />
        </div>

        <div class="rounded-2xl bg-[#F1F4F4] p-4">
          <p class="text-sm font-bold text-[#1a1c1c]">กติกาพาร์ทเนอร์</p>
          <ul class="mt-2 space-y-1.5 text-xs text-[var(--color-text-muted)]">
            <li v-for="t in state.options.terms" :key="t" class="flex gap-2"><span class="text-[var(--color-accent)]">•</span>{{ t }}</li>
          </ul>
          <label class="mt-3 flex items-start gap-2 text-sm text-[#1a1c1c]">
            <input v-model="form.accept_terms" type="checkbox" class="mt-1" />
            <span>ฉันอ่านและยอมรับกติกาพาร์ทเนอร์ รวมถึงขั้นต่ำการถอนเงิน ฿{{ money(state.options.minimum_payout) }} อัตราค่าคอมมิชชันทีมงานจะแจ้งตอนอนุมัติ</span>
          </label>
          <p class="mt-1 text-[11px] text-[#889696]">กติกาฉบับ {{ state.options.terms_version }}</p>
        </div>

        <div class="flex gap-2">
          <button type="submit" :disabled="busy || !form.accept_terms" class="flex-1 rounded-xl bg-[var(--color-accent)] py-3 text-sm font-bold text-white disabled:opacity-40">{{ busy ? 'กำลังส่ง...' : 'ส่งใบสมัคร' }}</button>
          <button v-if="app" type="button" class="rounded-xl border border-[var(--color-sand-dark)] px-4 text-sm font-bold text-[var(--color-text-muted)]" @click="editing = false">ยกเลิก</button>
        </div>
      </form>
    </template>
  </div>
</template>

<script setup>
import { DATE_LOCALE } from '@/i18n';
import { computed, onMounted, ref, watch } from 'vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { useAuthStore } from '../stores/auth';
import { useAuthModal } from '../stores/authModal';
import PartnerDocumentPicker from './partner/PartnerDocumentPicker.vue';
import { money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';

// สมัครพาร์ทเนอร์ช่วยขายเอง — GET partner-program (อ่านได้โดยไม่ล็อกอิน) / POST me/partner-application
// ดู App\Services\PartnerApplicationService · หน้าพาร์ทเนอร์เป็นภาษาไทยอย่างเดียวโดยตั้งใจ

defineProps({ hideIntro: { type: Boolean, default: false } });
const emit = defineEmits(['approved']);
const toast = useToast();
const auth = useAuthStore();
const loading = ref(true);
const busy = ref(false);
const state = ref(null);
const editing = ref(false);
const form = ref(blankForm());
const files = ref({});
const picker = ref(null);

const app = computed(() => state.value?.application || null);
// แก้ใบที่ทีมงานขอข้อมูลเพิ่ม — รูป/บัญชีเดิมยังอยู่ ไม่ต้องส่งซ้ำ
const editingNeedsInfo = computed(() => app.value?.status === 'needs_info');
const keepsAccount = computed(() => editingNeedsInfo.value && !!app.value?.payout_account);

const statusLabel = computed(() => ({
  pending: 'รอพิจารณา',
  needs_info: 'ทีมงานขอข้อมูลเพิ่ม',
  approved: 'ผ่านแล้ว',
  rejected: 'ยังไม่ผ่าน',
  withdrawn: 'ถอนแล้ว',
}[app.value?.status] || app.value?.status));

const statusClass = computed(() => ({
  pending: 'bg-[var(--color-accent-tint)] text-[var(--color-accent)]',
  needs_info: 'bg-amber-50 text-amber-800',
  approved: 'bg-green-50 text-green-700',
}[app.value?.status] || 'bg-gray-100 text-gray-500'));

function blankForm() {
  return {
    display_name: '',
    phone: '',
    desired_code: '',
    channels: [{ type: 'facebook', url: '', followers: null }],
    plan: '',
    experience: '',
    payout_account: { bank: '', number: '', name: '' },
    accept_terms: false,
  };
}

function channelText(channels) {
  const labels = Object.fromEntries((state.value?.options.channel_types || []).map((t) => [t.key, t.label.split(' (')[0]]));
  return (channels || []).map((c) => [labels[c.type] || c.type, c.url].filter(Boolean).join(' ')).join(' · ');
}

function dateTime(iso) {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

function addChannel() {
  form.value.channels.push({ type: 'instagram', url: '', followers: null });
}

function startEdit() {
  const a = app.value;
  form.value = blankForm();
  if (a && a.status === 'needs_info') {
    Object.assign(form.value, {
      display_name: a.display_name,
      phone: a.phone,
      desired_code: a.desired_code || '',
      channels: a.channels?.length ? a.channels.map((c) => ({ ...c })) : form.value.channels,
      plan: a.plan,
      experience: a.experience || '',
    });
  } else {
    form.value.display_name = state.value?.prefill?.display_name || '';
    form.value.phone = state.value?.prefill?.phone || '';
  }
  files.value = {};
  editing.value = true;
}

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/partner-program');
    state.value = res.data.data;
    editing.value = false;
    if (state.value.signed_in && !app.value && state.value.can_apply) startEdit();
    if (app.value?.status === 'approved') emit('approved');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดข้อมูลไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
}

async function signIn() {
  await useAuthModal().show({ redirect: null });
}

// ฟอร์มมีรูป — ส่งเป็น FormData (channels[0][type] ฯลฯ)
function toFormData() {
  const f = form.value;
  const fd = new FormData();
  for (const key of ['display_name', 'phone', 'desired_code', 'plan', 'experience']) {
    if (f[key]) fd.append(key, f[key]);
  }
  f.channels.forEach((c, i) => {
    fd.append(`channels[${i}][type]`, c.type);
    if (c.url) fd.append(`channels[${i}][url]`, c.url);
    if (c.followers !== null && c.followers !== '' && c.followers !== undefined) fd.append(`channels[${i}][followers]`, c.followers);
  });
  if (f.payout_account.number) {
    for (const k of ['bank', 'number', 'name']) fd.append(`payout_account[${k}]`, f.payout_account[k] || '');
  }
  for (const key of ['id_card_image', 'bank_book_image']) {
    const file = files.value[key];
    if (file) fd.append(key, file, file.name || `${key}.jpg`);
  }
  fd.append('accept_terms', '1');
  fd.append('terms_version', state.value?.options?.terms_version || '');
  return fd;
}

async function submit() {
  const missing = picker.value?.missing() || [];
  if (missing.length) {
    toast.error('กรุณาแนบ' + missing.join(' และ'));
    return;
  }
  busy.value = true;
  try {
    const res = await api.post('/me/partner-application', toFormData());
    picker.value?.clear();
    toast.success(res.data.message || 'ส่งใบสมัครแล้ว');
    await load();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  } catch (e) {
    const errors = e.response?.data?.errors;
    toast.error((errors && Object.values(errors)[0]?.[0]) || apiErrorMessage(e, 'ส่งใบสมัครไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}

async function withdraw() {
  if (!window.confirm('ถอนใบสมัครนี้?')) return;
  busy.value = true;
  try {
    await api.post('/me/partner-application/withdraw');
    await load();
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ถอนไม่สำเร็จ'));
  } finally {
    busy.value = false;
  }
}

watch(() => auth.isLoggedIn, () => load());
onMounted(load);
</script>
