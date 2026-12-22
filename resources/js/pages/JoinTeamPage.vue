<template>
  <div class="join-team-page font-anuphan bg-[var(--color-sand)] min-h-screen">
    <PageHero
      :title="$t('ร่วมงานกับเรา')"
      :subtitle="$t('สมัครเป็นสตาฟฟรีแลนซ์ของลุยเลเขา พาลูกทริปเดินป่า ขึ้นดอย ลงทะเล ในวันที่คุณสะดวก')"
      image="/images/landscape.webp"
      :strip="false"
    />

    <section class="py-7 sm:py-10 md:py-16 px-6 md:px-8">
      <div class="max-w-5xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-8">
        <!-- ทำงานกับเราเป็นอย่างไร -->
        <aside class="lg:col-span-4 space-y-6">
          <div class="bg-white rounded-[2rem] p-6 border border-sand-dark/20">
            <h3 class="text-lg font-bold text-text-dark mb-4">{{ $t('ขั้นตอนการสมัคร') }}</h3>
            <ol class="space-y-4">
              <li v-for="(step, i) in steps" :key="i" class="flex gap-3">
                <span class="w-7 h-7 rounded-full bg-primary/10 text-primary font-bold text-sm flex items-center justify-center shrink-0">{{ i + 1 }}</span>
                <div>
                  <p class="font-bold text-text-dark text-sm">{{ step.title }}</p>
                  <p class="text-xs text-text-muted leading-relaxed">{{ step.body }}</p>
                </div>
              </li>
            </ol>
          </div>
          <div class="bg-white rounded-[2rem] p-6 border border-sand-dark/20">
            <h3 class="text-lg font-bold text-text-dark mb-3">{{ $t('สิ่งที่ต้องเตรียม') }}</h3>
            <ul class="space-y-2 text-sm text-text-muted">
              <li class="flex gap-2"><span class="material-symbols-rounded text-primary text-[20px]">badge</span>{{ $t('รูปบัตรประชาชน (ใช้ยืนยันตัวตนและทำใบขออนุญาตเข้าพื้นที่)') }}</li>
              <li class="flex gap-2"><span class="material-symbols-rounded text-primary text-[20px]">portrait</span>{{ $t('รูปถ่ายหน้าตรงที่เห็นหน้าชัด') }}</li>
              <li class="flex gap-2"><span class="material-symbols-rounded text-primary text-[20px]">cake</span>{{ $t('อายุ {age} ปีขึ้นไป', { age: options.min_age || 18 }) }}</li>
            </ul>
          </div>
        </aside>

        <div class="lg:col-span-8">
          <div class="bg-white rounded-[2.5rem] p-6 sm:p-8 md:p-10 border border-sand-dark/20">
            <div v-if="loading" class="py-16 flex justify-center">
              <span class="w-8 h-8 border-2 border-primary/30 border-t-primary rounded-full animate-spin"></span>
            </div>

            <!-- ยังไม่ได้เข้าสู่ระบบ — อ่านได้ สมัครต้องมีบัญชี -->
            <div v-else-if="!auth.isLoggedIn" class="text-center py-8">
              <span class="material-symbols-rounded text-5xl text-primary">hiking</span>
              <h3 class="text-2xl font-bold text-text-dark mt-3 mb-2">{{ $t('เข้าสู่ระบบเพื่อสมัคร') }}</h3>
              <p class="text-text-muted mb-6">{{ $t('ใบสมัครผูกกับบัญชีของคุณ อนุมัติแล้วใช้บัญชีเดิมเข้าเมนูทีมงานในแอปได้เลย') }}</p>
              <button type="button" class="px-8 py-4 bg-accent text-white rounded-2xl font-bold hover:bg-accent-mid transition-colors" @click="signIn">
                {{ $t('เข้าสู่ระบบ / สมัครสมาชิก') }}
              </button>
            </div>

            <!-- เป็นทีมงานอยู่แล้ว -->
            <div v-else-if="state.is_staff" class="text-center py-8">
              <span class="material-symbols-rounded text-5xl text-green-600">verified</span>
              <h3 class="text-2xl font-bold text-text-dark mt-3 mb-2">{{ $t('คุณเป็นทีมงานของเราแล้ว') }}</h3>
              <p class="text-text-muted mb-6">{{ $t('ดูงานที่ได้รับมอบหมายได้ที่ตารางงานสตาฟ') }}</p>
              <router-link to="/my-staff-trips" class="inline-block px-8 py-4 bg-accent text-white rounded-2xl font-bold hover:bg-accent-mid transition-colors">
                {{ $t('ตารางงานสตาฟ') }}
              </router-link>
            </div>

            <template v-else>
              <!-- สถานะใบสมัครล่าสุด -->
              <div v-if="application && !editing" class="mb-2">
                <div class="flex items-start gap-4 p-5 rounded-2xl border" :class="statusTone.box">
                  <span class="material-symbols-rounded text-3xl" :class="statusTone.icon">{{ statusTone.symbol }}</span>
                  <div class="flex-1 min-w-0">
                    <p class="font-bold text-text-dark text-lg">{{ statusTitle }}</p>
                    <p class="text-sm text-text-muted">{{ statusBody }}</p>
                    <p v-if="application.submitted_at" class="text-xs text-text-muted mt-1">
                      {{ $t('ส่งเมื่อ {date}', { date: thaiLong(application.submitted_at) }) }}
                    </p>
                  </div>
                </div>

                <div v-if="application.review_message" class="mt-4 p-5 rounded-2xl bg-sand/40 border border-sand-dark/30">
                  <p class="text-xs font-bold text-text-muted mb-1">{{ $t('ข้อความจากทีมงาน') }}</p>
                  <p class="text-text-dark whitespace-pre-line">{{ application.review_message }}</p>
                </div>

                <div class="mt-6 flex flex-wrap gap-3">
                  <button v-if="application.status === 'needs_info'" type="button" class="px-6 py-3 bg-accent text-white rounded-2xl font-bold hover:bg-accent-mid transition-colors" @click="startEditing">
                    {{ $t('แก้ไขใบสมัคร') }}
                  </button>
                  <button v-if="state.can_submit && application.status !== 'needs_info'" type="button" class="px-6 py-3 bg-accent text-white rounded-2xl font-bold hover:bg-accent-mid transition-colors" @click="startEditing">
                    {{ $t('สมัครอีกครั้ง') }}
                  </button>
                  <button v-if="isOpen" type="button" :disabled="busy" class="px-6 py-3 rounded-2xl font-bold border border-sand-dark/40 text-text-muted hover:border-red-400 hover:text-red-600 transition-colors" @click="withdraw">
                    {{ $t('ถอนใบสมัคร') }}
                  </button>
                </div>
              </div>

              <!-- ฟอร์ม -->
              <form v-if="editing" class="space-y-8" @submit.prevent="submit">
                <div>
                  <h3 class="text-2xl font-bold text-text-dark mb-1">{{ application?.status === 'needs_info' ? $t('แก้ไขใบสมัคร') : $t('ใบสมัครสตาฟฟรีแลนซ์') }}</h3>
                  <p class="text-text-muted text-sm">{{ $t('ทีมงานจะพิจารณาและแจ้งผลทางแอป LINE และอีเมลภายใน 3–5 วันทำการ') }}</p>
                </div>

                <fieldset class="space-y-5">
                  <legend class="section-title">{{ $t('ข้อมูลส่วนตัว') }}</legend>
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <label class="field">
                      <span>{{ $t('ชื่อ-นามสกุล') }} *</span>
                      <input v-model="form.full_name" type="text" required maxlength="150" autocomplete="name" class="input" />
                    </label>
                    <label class="field">
                      <span>{{ $t('ชื่อเล่น') }}</span>
                      <input v-model="form.nickname" type="text" maxlength="60" class="input" />
                    </label>
                    <label class="field">
                      <span>{{ $t('เบอร์โทรศัพท์') }} *</span>
                      <input v-model="form.phone" type="tel" required placeholder="08X-XXX-XXXX" autocomplete="tel-national" class="input" />
                    </label>
                    <label class="field">
                      <span>{{ $t('LINE ID') }}</span>
                      <input v-model="form.line_id" type="text" maxlength="60" class="input" />
                    </label>
                    <label class="field">
                      <span>{{ $t('วันเกิด') }} *</span>
                      <input v-model="form.birth_date" type="date" required :max="maxBirthDate" class="input" />
                    </label>
                    <label class="field">
                      <span>{{ $t('จังหวัดที่อยู่ตอนนี้') }}</span>
                      <input v-model="form.province" type="text" maxlength="100" class="input" />
                    </label>
                    <label class="field md:col-span-2">
                      <span>{{ $t('เลขบัตรประชาชน') }} *</span>
                      <input v-model="form.id_card_number" type="text" inputmode="numeric" maxlength="17" required
                        :placeholder="application?.id_card_masked || 'X-XXXX-XXXXX-XX-X'" class="input" />
                      <small v-if="application?.id_card_masked" class="hint">{{ $t('กรอกเลขบัตรอีกครั้งเพื่อยืนยัน') }}</small>
                    </label>
                  </div>
                </fieldset>

                <fieldset class="space-y-5">
                  <legend class="section-title">{{ $t('งานที่อยากทำ') }}</legend>
                  <div>
                    <p class="field-label">{{ $t('ตำแหน่ง (เลือกได้หลายอย่าง)') }} *</p>
                    <div class="chips">
                      <button v-for="o in options.positions" :key="o.key" type="button" class="chip" :class="{ on: form.positions.includes(o.key) }" @click="toggle(form.positions, o.key)">{{ o.label }}</button>
                    </div>
                  </div>
                  <div>
                    <p class="field-label">{{ $t('ภาคที่สะดวกไปทำงาน') }} *</p>
                    <div class="chips">
                      <button v-for="o in options.regions" :key="o.key" type="button" class="chip" :class="{ on: form.regions.includes(o.key) }" @click="toggle(form.regions, o.key)">{{ o.label }}</button>
                    </div>
                  </div>
                  <div>
                    <p class="field-label">{{ $t('ทักษะพิเศษ') }}</p>
                    <div class="chips">
                      <button v-for="o in options.skills" :key="o.key" type="button" class="chip" :class="{ on: form.skills.includes(o.key) }" @click="toggle(form.skills, o.key)">{{ o.label }}</button>
                    </div>
                  </div>
                  <div>
                    <p class="field-label">{{ $t('วันที่สะดวก') }} *</p>
                    <div class="chips">
                      <button v-for="o in options.availability" :key="o.key" type="button" class="chip" :class="{ on: form.availability === o.key }" @click="form.availability = o.key">{{ o.label }}</button>
                    </div>
                  </div>
                </fieldset>

                <fieldset class="space-y-5">
                  <legend class="section-title">{{ $t('ประสบการณ์') }}</legend>
                  <label class="field max-w-[220px]">
                    <span>{{ $t('ประสบการณ์ (ปี)') }} *</span>
                    <input v-model.number="form.experience_years" type="number" min="0" max="50" required class="input" />
                  </label>
                  <label class="field">
                    <span>{{ $t('เล่าประสบการณ์ของคุณ') }} *</span>
                    <textarea v-model="form.experience" rows="5" required minlength="20" maxlength="2000" class="input resize-none"
                      :placeholder="$t('เช่น เคยเป็นสตาฟเดินป่าดอยหลวงเชียงดาว 10 ทริป ดูแลกลุ่ม 15 คน มีใบเซอร์ปฐมพยาบาล')"></textarea>
                  </label>
                </fieldset>

                <fieldset class="space-y-5">
                  <legend class="section-title">{{ $t('ผู้ติดต่อฉุกเฉิน') }}</legend>
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <label class="field">
                      <span>{{ $t('ชื่อผู้ติดต่อ') }} *</span>
                      <input v-model="form.emergency_contact_name" type="text" required maxlength="150" class="input" />
                    </label>
                    <label class="field">
                      <span>{{ $t('เบอร์ผู้ติดต่อ') }} *</span>
                      <input v-model="form.emergency_contact_phone" type="tel" required class="input" />
                    </label>
                  </div>
                </fieldset>

                <fieldset class="space-y-5">
                  <legend class="section-title">{{ $t('รูปถ่าย') }}</legend>
                  <p v-if="application?.status === 'needs_info'" class="text-sm text-text-muted -mt-2">{{ $t('ส่งรูปใหม่เฉพาะรูปที่ทีมงานขอ รูปเดิมยังอยู่') }}</p>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div v-for="slot in fileSlots" :key="slot.key">
                      <p class="field-label">{{ slot.label }}{{ requireFiles ? ' *' : '' }}</p>
                      <label class="upload">
                        <img v-if="previews[slot.key]" :src="previews[slot.key]" alt="" class="w-full h-full object-cover" />
                        <template v-else>
                          <span class="material-symbols-rounded text-3xl text-primary">{{ slot.icon }}</span>
                          <span class="text-sm font-bold text-text-dark">{{ $t('เลือกรูป') }}</span>
                          <span class="text-xs text-text-muted">{{ $t('JPG หรือ PNG ไม่เกิน 10MB') }}</span>
                        </template>
                        <input type="file" accept="image/*" class="hidden" @change="pick(slot.key, $event)" />
                      </label>
                    </div>
                  </div>
                </fieldset>

                <label class="flex items-start gap-3 p-5 rounded-2xl bg-primary/5 border border-primary/15 cursor-pointer">
                  <input v-model="form.consent" type="checkbox" class="mt-1 w-5 h-5 accent-[var(--color-primary)]" />
                  <span class="text-sm text-text-dark leading-relaxed">
                    {{ $t('ยินยอมให้ลุยเลเขาเก็บข้อมูลและรูปบัตรประชาชนเพื่อพิจารณาใบสมัคร และใช้ทำเอกสารเข้าพื้นที่เมื่อได้ร่วมงาน หากไม่ผ่านการคัดเลือกหรือถอนใบสมัคร ระบบจะลบรูปบัตรและเลขบัตรทันที') }}
                    <router-link to="/privacy" class="text-primary underline underline-offset-2">{{ $t('นโยบายความเป็นส่วนตัว') }}</router-link>
                  </span>
                </label>

                <div class="flex flex-col sm:flex-row gap-3">
                  <button type="submit" :disabled="busy" class="flex-1 py-4 bg-accent text-white rounded-2xl font-bold text-lg hover:bg-accent-mid transition-colors disabled:opacity-70 flex items-center justify-center gap-2">
                    <span v-if="busy" class="w-5 h-5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                    {{ busy ? $t('กำลังส่ง...') : $t('ส่งใบสมัคร') }}
                  </button>
                  <button v-if="application" type="button" class="px-6 py-4 rounded-2xl font-bold border border-sand-dark/40 text-text-muted" @click="editing = false">
                    {{ $t('ยกเลิก') }}
                  </button>
                </div>
              </form>
            </template>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import { useAuthModal } from '../stores/authModal';
import { useToast } from '../lib/toast';
import { useSwal } from '../lib/swal';
import { thaiLong } from '../lib/thaiDate';
import { shrinkDocument } from '../lib/shrinkDocument';
import PageHero from '../components/PageHero.vue';
import { apiErrorMessage } from '../lib/apiError';

const auth = useAuthStore();
const toast = useToast();
const swal = useSwal();

const loading = ref(true);
const busy = ref(false);
const editing = ref(false);
const state = ref({});
const files = reactive({ id_card_image: null, photo: null });
const previews = reactive({ id_card_image: null, photo: null });

const blankForm = () => ({
  full_name: '', nickname: '', phone: '', line_id: '', birth_date: '', province: '',
  id_card_number: '', positions: [], regions: [], skills: [], availability: '',
  experience_years: 0, experience: '', emergency_contact_name: '', emergency_contact_phone: '',
  consent: false,
});
const form = reactive(blankForm());

const application = computed(() => state.value.application || null);
const options = computed(() => state.value.options || { positions: [], regions: [], skills: [], availability: [] });
const isOpen = computed(() => ['pending', 'needs_info'].includes(application.value?.status));
const requireFiles = computed(() => application.value?.status !== 'needs_info');

const maxBirthDate = computed(() => {
  const d = new Date();
  d.setFullYear(d.getFullYear() - (options.value.min_age || 18));
  return d.toISOString().slice(0, 10);
});

const steps = computed(() => [
  { title: $t('กรอกใบสมัคร'), body: $t('บอกเราว่าถนัดงานแบบไหน ไปภาคไหนได้ และเคยทำอะไรมาบ้าง') },
  { title: $t('ทีมงานพิจารณา'), body: $t('ภายใน 3–5 วันทำการ อาจโทรคุยหรือขอข้อมูลเพิ่ม') },
  { title: $t('เริ่มงาน'), body: $t('ผ่านแล้วบัญชีของคุณเปิดเมนูทีมงานในแอป ทีมงานจะชวนลงทริปแรก') },
]);

const fileSlots = computed(() => [
  { key: 'id_card_image', label: $t('รูปบัตรประชาชน'), icon: 'badge' },
  { key: 'photo', label: $t('รูปถ่ายหน้าตรง'), icon: 'portrait' },
]);

const statusTone = computed(() => ({
  pending: { box: 'bg-amber-50 border-amber-200', icon: 'text-amber-600', symbol: 'hourglass_top' },
  needs_info: { box: 'bg-orange-50 border-orange-200', icon: 'text-orange-600', symbol: 'edit_note' },
  approved: { box: 'bg-green-50 border-green-200', icon: 'text-green-600', symbol: 'verified' },
  rejected: { box: 'bg-sand/40 border-sand-dark/30', icon: 'text-text-muted', symbol: 'info' },
  withdrawn: { box: 'bg-sand/40 border-sand-dark/30', icon: 'text-text-muted', symbol: 'undo' },
}[application.value?.status] || {}));

const statusTitle = computed(() => ({
  pending: $t('ทีมงานกำลังพิจารณาใบสมัคร'),
  needs_info: $t('ทีมงานขอข้อมูลเพิ่ม'),
  approved: $t('ใบสมัครผ่านแล้ว'),
  rejected: $t('รอบนี้ยังไม่ผ่านการคัดเลือก'),
  withdrawn: $t('ถอนใบสมัครแล้ว'),
}[application.value?.status] || ''));

const statusBody = computed(() => {
  const status = application.value?.status;
  if (status === 'pending') return $t('แจ้งผลภายใน 3–5 วันทำการ ทางแอป LINE และอีเมล');
  if (status === 'needs_info') return $t('แก้ไขใบสมัครตามที่ทีมงานขอแล้วส่งอีกครั้ง');
  if (status === 'approved') return $t('ทีมงานจะติดต่อเรื่องงานแรกเร็ว ๆ นี้');
  if (status === 'rejected' && state.value.reapply_at) {
    return state.value.can_submit
      ? $t('สมัครใหม่ได้แล้ว')
      : $t('สมัครใหม่ได้ตั้งแต่ {date}', { date: thaiLong(state.value.reapply_at) });
  }
  return $t('สมัครใหม่ได้ทุกเมื่อ');
});

function toggle(list, key) {
  const i = list.indexOf(key);
  if (i === -1) list.push(key);
  else list.splice(i, 1);
}

function fillFrom(source) {
  Object.assign(form, blankForm());
  for (const key of Object.keys(form)) {
    if (source?.[key] !== undefined && source[key] !== null) {
      form[key] = Array.isArray(source[key]) ? [...source[key]] : source[key];
    }
  }
  form.id_card_number = '';
  form.consent = false;
}

function clearFiles() {
  for (const key of ['id_card_image', 'photo']) {
    if (previews[key]) URL.revokeObjectURL(previews[key]);
    previews[key] = null;
    files[key] = null;
  }
}

function startEditing() {
  clearFiles();
  // ขอข้อมูลเพิ่ม = แก้ใบเดิม · สมัครใหม่หลังไม่ผ่าน/ถอน = เริ่มจากข้อมูลบัญชี
  fillFrom(application.value?.status === 'needs_info' ? application.value : state.value.prefill);
  editing.value = true;
}

async function load() {
  if (!auth.isLoggedIn) {
    loading.value = false;
    return;
  }
  loading.value = true;
  try {
    const res = await api.get('/me/staff-application');
    state.value = res.data.data || {};
    editing.value = !application.value && state.value.can_submit;
    if (editing.value) fillFrom(state.value.prefill);
  } catch (e) {
    toast.error(apiErrorMessage(e, $t('โหลดข้อมูลไม่สำเร็จ')));
  } finally {
    loading.value = false;
  }
}

async function signIn() {
  await useAuthModal().show({ redirect: null });
}

async function pick(key, event) {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file) return;
  let shrunk = file;
  try {
    shrunk = await shrinkDocument(file);
  } catch {
    shrunk = file;
  }
  if (shrunk.size > 10 * 1024 * 1024) {
    toast.error($t('ไฟล์ใหญ่เกิน 10MB'));
    return;
  }
  if (previews[key]) URL.revokeObjectURL(previews[key]);
  files[key] = shrunk;
  previews[key] = URL.createObjectURL(shrunk);
}

async function submit() {
  if (!form.positions.length) return toast.error($t('เลือกตำแหน่งที่อยากทำอย่างน้อย 1 อย่าง'));
  if (!form.regions.length) return toast.error($t('เลือกภาคที่สะดวกไปทำงานอย่างน้อย 1 ภาค'));
  if (!form.availability) return toast.error($t('เลือกวันที่สะดวก'));
  if (requireFiles.value && (!files.id_card_image || !files.photo)) return toast.error($t('กรุณาแนบรูปบัตรประชาชนและรูปถ่ายของคุณ'));
  if (!form.consent) return toast.error($t('กรุณายินยอมให้เก็บข้อมูลเพื่อพิจารณาใบสมัคร'));

  const fd = new FormData();
  for (const [key, value] of Object.entries(form)) {
    if (key === 'consent') continue;
    if (Array.isArray(value)) value.forEach((v) => fd.append(`${key}[]`, v));
    else if (value !== null && value !== '') fd.append(key, value);
  }
  fd.append('consent', '1');
  for (const key of ['id_card_image', 'photo']) {
    if (files[key]) fd.append(key, files[key], files[key].name || `${key}.jpg`);
  }

  busy.value = true;
  try {
    const res = await api.post('/me/staff-application', fd);
    state.value = res.data.data || {};
    editing.value = false;
    clearFiles();
    toast.success(res.data.message);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  } catch (e) {
    const errors = e.response?.data?.errors;
    const first = errors ? Object.values(errors)[0]?.[0] : null;
    toast.error(first || apiErrorMessage(e, $t('ส่งใบสมัครไม่สำเร็จ กรุณาลองใหม่อีกครั้ง')));
  } finally {
    busy.value = false;
  }
}

async function withdraw() {
  const { isConfirmed } = await swal.confirm({
    title: $t('ถอนใบสมัคร?'),
    text: $t('รูปบัตรและเลขบัตรจะถูกลบทันที สมัครใหม่ได้ภายหลัง'),
    icon: 'warning',
    confirmText: $t('ถอนใบสมัคร'),
  });
  if (!isConfirmed) return;
  busy.value = true;
  try {
    const res = await api.post('/me/staff-application/withdraw');
    state.value = res.data.data || {};
    toast.success(res.data.message);
  } catch (e) {
    toast.error(apiErrorMessage(e, $t('ทำรายการไม่สำเร็จ')));
  } finally {
    busy.value = false;
  }
}

watch(() => auth.isLoggedIn, () => load());
onMounted(load);
onBeforeUnmount(clearFiles);
</script>

<style scoped>
.section-title { font-weight: 700; font-size: 1.05rem; color: var(--color-text-dark, #1f2937); margin-bottom: 0.25rem; }
.field { display: flex; flex-direction: column; gap: 0.4rem; }
.field > span, .field-label { font-size: 0.875rem; font-weight: 700; color: var(--color-text-dark, #1f2937); margin-left: 0.25rem; }
.field-label { display: block; margin-bottom: 0.5rem; }
.hint { font-size: 0.75rem; color: var(--color-text-muted, #6b7280); margin-left: 0.25rem; }
.input { width: 100%; padding: 0.85rem 1.25rem; background: rgb(245 240 230 / 0.3); border: 1px solid rgb(0 0 0 / 0.12); border-radius: 1rem; transition: border-color 0.2s, background 0.2s; }
.input:focus { outline: none; border-color: var(--color-primary); background: #fff; }
.chips { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.chip { padding: 0.5rem 1rem; border-radius: 999px; border: 1px solid rgb(0 0 0 / 0.14); background: #fff; font-size: 0.875rem; font-weight: 600; color: var(--color-text-dark, #1f2937); transition: all 0.15s; }
.chip:hover { border-color: var(--color-primary); }
.chip.on { background: var(--color-primary); border-color: var(--color-primary); color: #fff; }
.upload { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.35rem; aspect-ratio: 4 / 3; overflow: hidden; border: 2px dashed rgb(0 0 0 / 0.18); border-radius: 1rem; cursor: pointer; text-align: center; transition: border-color 0.2s, background 0.2s; }
.upload:hover { border-color: var(--color-primary); background: rgb(0 0 0 / 0.02); }
</style>
