<template>
  <div class="min-h-screen bg-[var(--color-sand)] pt-6 sm:pt-8 pb-16 sm:pb-32 font-heavent">
    <div class="max-w-lg mx-auto px-4 sm:px-6">

      <div v-if="loading" class="flex justify-center py-14 sm:py-24">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
      </div>

      <!-- ลิงก์ไม่มีอยู่ -->
      <div v-else-if="notFound" class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 sm:p-8 text-center">
        <span class="material-symbols-rounded text-4xl text-[#E11D48]">link_off</span>
        <h1 class="text-xl font-black text-[#1a1c1c] mt-3 mb-2">{{ $t('ใช้ลิงก์นี้ไม่ได้') }}</h1>
        <p class="text-sm text-[var(--color-text-muted)] leading-relaxed mb-6">{{ notFound }}</p>
        <router-link to="/"
          class="inline-flex items-center gap-1.5 bg-[var(--color-accent)] text-white px-5 py-2.5 rounded-full text-sm font-extrabold">
          <span class="material-symbols-rounded text-[18px]">home</span> {{ $t('กลับหน้าแรก') }} </router-link>
      </div>

      <template v-else-if="preview">
        <section class="mb-6">
          <p class="text-xs font-bold text-[var(--color-accent)] tracking-wider mb-1">{{ $t('ส่งต่อที่นั่ง') }}</p>
          <h1 class="text-3xl font-bold text-[#1a1c1c] tracking-tight" style="font-family:'DB Heavent',sans-serif;">
            {{ $t('{from_name} ส่งที่นั่งให้คุณ', { from_name: preview.from_name }) }} </h1>
        </section>

        <!-- ทริปที่ได้รับ -->
        <div class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] overflow-hidden mb-5">
          <img v-if="preview.trip?.cover_image" :src="preview.trip.cover_image" alt=""
            class="w-full h-40 object-cover" />
          <div class="p-6">
            <h2 class="text-lg font-black text-[#1a1c1c] leading-snug mb-3">{{ preview.trip?.title || $t('ทริป') }}</h2>
            <div class="space-y-2 text-sm font-bold text-[var(--color-text-muted)]">
              <p class="flex items-start gap-2">
                <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">event</span>
                <span>
                  {{ preview.schedule?.departure_label }}
                  <span v-if="preview.schedule?.early_departure_label" class="block text-[#B45309]">{{ preview.schedule.early_departure_label }}</span>
                </span>
              </p>
              <p v-if="preview.seat_label" class="flex items-center gap-2">
                <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">event_seat</span> {{ $t('ที่นั่ง {seat_label}', { seat_label: preview.seat_label }) }}
              </p>
              <p v-if="preview.pickup" class="flex items-start gap-2">
                <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">location_on</span>
                <span> {{ $t('ขึ้นรถที่ {label}', { label: preview.pickup.label }) }}<template v-if="preview.pickup.time"> {{ $t('· {time} น.', { time: preview.pickup.time }) }}</template>
                  <a v-if="preview.pickup.map_url" :href="preview.pickup.map_url" target="_blank" rel="noopener"
                    class="block text-[var(--color-accent)] underline font-semibold">{{ $t('ดูแผนที่') }}</a>
                </span>
              </p>
            </div>

            <blockquote v-if="preview.note"
              class="mt-4 border-l-4 border-[#BCDFDF] pl-3 text-sm text-[#1a1c1c] italic">“{{ preview.note }}”</blockquote>

            <div class="mt-4 space-y-2 text-[12px] leading-relaxed">
              <p v-if="preview.transfers_ownership" class="rounded-[12px] bg-[#F0FAFA] text-[#0F3D3E] px-3 py-2"> {{ $t('คุณจะได้ดูแลการจองนี้แทน{from_name}ด้วย (แชท วันเดินทาง และเรื่องการจองทั้งหมด)', { from_name: preview.from_name }) }} </p>
              <p v-if="preview.pending_share_amount" class="rounded-[12px] bg-[#FFFBEB] text-[#92400E] px-3 py-2"> {{ $t('ที่นั่งนี้ยังมีส่วนแบ่งค่าทริปค้างจ่าย ฿{Number} รับแล้วจะเป็นส่วนของคุณ', { Number: Number(preview.pending_share_amount).toLocaleString($dateLocale) }) }} </p>
              <p class="text-[#889696]">{{ $t('ค่าที่นั่งตกลงกันเองกับคนที่ส่งให้คุณ ทางเราไม่เก็บเงินเพิ่มจากการรับที่นั่ง') }}</p>
            </div>
          </div>
        </div>

        <!-- รับไม่ได้ -->
        <div v-if="!preview.claimable" class="bg-white rounded-[0.875rem] border border-[#FDE68A] p-5 text-center">
          <p class="text-sm font-bold text-[#B45309]">{{ preview.blocked_reason }}</p>
          <router-link v-if="preview.claimed_by_viewer" to="/my-bookings"
            class="inline-flex items-center gap-1.5 mt-4 bg-[var(--color-accent)] text-white px-5 py-2.5 rounded-full text-sm font-extrabold"> {{ $t('ไปที่การจองของฉัน') }} </router-link>
        </div>

        <!-- ฟอร์มข้อมูลผู้เดินทาง -->
        <form v-else class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 space-y-4" @submit.prevent="submit" novalidate>
          <div>
            <h2 class="text-lg font-black text-[#1a1c1c]">{{ $t('ข้อมูลของคุณ') }}</h2>
            <p class="text-xs text-[#889696] mt-1">{{ $t('ใช้ทำประกันการเดินทางและให้ทีมงานติดต่อ — กรอกตามบัตรประชาชน') }}</p>
          </div>

          <div v-if="isInternational">
            <label class="lbl">{{ $t('สัญชาติ') }}</label>
            <select v-model="form.nationality" class="inp">
              <option v-for="c in countries" :key="c.code" :value="c.code">{{ c.flag }} {{ c.name }}</option>
            </select>
          </div>

          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="lbl">{{ $t('คำนำหน้า') }}</label>
              <select v-model="form.title" class="inp" :class="{ err: errors.title }">
                <option value="" disabled>{{ $t('เลือก') }}</option>
                <option v-for="t in titles" :key="t" :value="t">{{ $t(t) }}</option>
              </select>
            </div>
            <div class="col-span-2">
              <label class="lbl">{{ $t('ชื่อเล่น') }}</label>
              <input v-model.trim="form.nickname" class="inp" :class="{ err: errors.nickname }" maxlength="100" />
            </div>
          </div>
          <p v-if="errors.title" class="msg">{{ errors.title }}</p>
          <p v-if="errors.nickname" class="msg">{{ errors.nickname }}</p>

          <div>
            <label class="lbl">{{ $t('ชื่อ-นามสกุล{p}', { p: isThai ? $t(' (ภาษาไทยตามบัตร)') : '' }) }}</label>
            <input v-model.trim="form.name" class="inp" :class="{ err: errors.name }" autocomplete="name" />
            <p v-if="errors.name" class="msg">{{ errors.name }}</p>
          </div>

          <div v-if="isThai">
            <label class="lbl">{{ $t('เลขบัตรประชาชน') }}</label>
            <input v-model.trim="form.id_card" class="inp" :class="{ err: errors.id_card }" inputmode="numeric" maxlength="17" autocomplete="off" />
            <p v-if="errors.id_card" class="msg">{{ errors.id_card }}</p>
          </div>

          <p v-if="docMode === 'on_site'" class="text-xs text-[#5f6b6b] bg-[#fff8e6] rounded-xl px-3 py-2.5"> {{ $t('เอกสารเดินทางไม่ต้องกรอกล่วงหน้า วันเดินทางนำฉบับจริงมาแสดงกับทีมงาน') }} </p>

          <div v-if="canChooseBorderPass">
            <label class="lbl">{{ $t('ทริปนี้ใช้พาสปอร์ต หรือ Border Pass ก็ได้ — มีพาสปอร์ตไหม') }}</label>
            <div class="grid grid-cols-2 gap-2">
              <button v-for="opt in docOptions" :key="opt.value" type="button"
                class="inp text-left font-bold" :class="{ 'doc-picked': form.travel_document === opt.value, err: errors.travel_document }"
                @click="form.travel_document = opt.value">
                {{ opt.label }}
                <span v-if="opt.value === 'border_pass' && borderPassFee > 0" data-testid="border-pass-fee-badge"
                  class="mt-1 inline-block rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-800 whitespace-nowrap">
                  {{ $t('ค่าเอกสาร +{fee} บาท', { fee: borderPassFee.toLocaleString() }) }}
                </span>
              </button>
            </div>
            <p v-if="errors.travel_document" class="msg">{{ errors.travel_document }}</p>
            <p v-else-if="form.travel_document === 'border_pass'" class="text-xs text-[#889696] mt-1.5"> {{ $t('ทีมงานยื่นทำ Border Pass จากเลขบัตรประชาชนด้านบน วันเดินทางพกบัตรประชาชนตัวจริงมาด้วย') }} </p>
          </div>

          <template v-if="showPassportFields">
            <div>
              <label class="lbl">{{ $t('ชื่อ-สกุลภาษาอังกฤษ (ตามพาสปอร์ต)') }}</label>
              <input v-model.trim="form.name_en" class="inp uppercase" :class="{ err: errors.name_en }" />
              <p v-if="errors.name_en" class="msg">{{ errors.name_en }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="lbl">{{ $t('เลขที่พาสปอร์ต') }}</label>
                <input v-model.trim="form.passport_no" class="inp uppercase" :class="{ err: errors.passport_no }" />
              </div>
              <div>
                <label class="lbl">{{ $t('วันหมดอายุ') }}</label>
                <input v-model="form.passport_expires_at" type="date" class="inp" :class="{ err: errors.passport_expires_at }" />
              </div>
            </div>
            <p v-if="errors.passport_no" class="msg">{{ errors.passport_no }}</p>
            <p v-if="errors.passport_expires_at" class="msg">{{ errors.passport_expires_at }}</p>
          </template>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="lbl">{{ $t('วันเกิด') }}</label>
              <input v-model="form.birth_date" type="date" class="inp" :class="{ err: errors.birth_date }" />
            </div>
            <div>
              <label class="lbl">{{ $t('กรุ๊ปเลือด') }}</label>
              <select v-model="form.blood_group" class="inp" :class="{ err: errors.blood_group }">
                <option value="" disabled>{{ $t('เลือก') }}</option>
                <option v-for="g in ['A', 'B', 'O', 'AB']" :key="g" :value="g">{{ g }}</option>
              </select>
            </div>
          </div>
          <p v-if="errors.birth_date" class="msg">{{ errors.birth_date }}</p>
          <p v-if="errors.blood_group" class="msg">{{ errors.blood_group }}</p>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="lbl">{{ $t('เบอร์โทร') }}</label>
              <input v-model.trim="form.phone" class="inp" :class="{ err: errors.phone }" inputmode="tel" autocomplete="tel" />
            </div>
            <div>
              <label class="lbl">{{ $t('อีเมล (ไม่บังคับ)') }}</label>
              <input v-model.trim="form.email" type="email" class="inp" :class="{ err: errors.email }" autocomplete="email" />
            </div>
          </div>
          <p v-if="errors.phone" class="msg">{{ errors.phone }}</p>
          <p v-if="errors.email" class="msg">{{ errors.email }}</p>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="lbl">{{ $t('ผู้ติดต่อฉุกเฉิน') }}</label>
              <input v-model.trim="form.emergency_contact" class="inp" :class="{ err: errors.emergency_contact }" :placeholder="$t('ชื่อ-นามสกุล')" />
            </div>
            <div>
              <label class="lbl">{{ $t('เบอร์ฉุกเฉิน') }}</label>
              <input v-model.trim="form.emergency_phone" class="inp" :class="{ err: errors.emergency_phone }" inputmode="tel" />
            </div>
          </div>
          <p v-if="errors.emergency_contact" class="msg">{{ errors.emergency_contact }}</p>
          <p v-if="errors.emergency_phone" class="msg">{{ errors.emergency_phone }}</p>

          <div>
            <label class="lbl">{{ $t('ผู้ติดต่อเป็นอะไรกับคุณ') }}</label>
            <EmergencyRelationPicker v-model="form.emergency_relation" :error="!!errors.emergency_relation" />
          </div>
          <p v-if="errors.emergency_relation" class="msg">{{ errors.emergency_relation }}</p>

          <div>
            <label class="lbl">{{ $t('อาหารฮาลาล') }}</label>
            <div class="flex gap-2">
              <button v-for="opt in [{ v: false, t: $t('ไม่ต้องการ') }, { v: true, t: $t('ต้องการ') }]" :key="opt.t" type="button"
                @click="form.halal_food = opt.v"
                class="flex-1 py-2.5 rounded-[12px] border text-sm font-bold"
                :class="form.halal_food === opt.v ? 'border-[var(--color-accent)] bg-[#F0FAFA] text-[var(--color-accent)]' : 'border-[#D5DEDE] text-[var(--color-text-muted)]'">
                {{ opt.t }}
              </button>
            </div>
            <p v-if="errors.halal_food" class="msg">{{ errors.halal_food }}</p>
          </div>

          <div>
            <label class="lbl">{{ $t('แพ้อาหาร/ยา (ไม่บังคับ)') }}</label>
            <input v-model.trim="form.allergies" class="inp" maxlength="1000" />
          </div>
          <div>
            <label class="lbl">{{ $t('โรคประจำตัว / ข้อมูลสุขภาพ (ไม่บังคับ)') }}</label>
            <textarea v-model.trim="form.health_notes" class="inp" rows="2" maxlength="1000"></textarea>
          </div>

          <label class="flex items-start gap-3 text-[13px] text-[#1a1c1c]">
            <input type="checkbox" v-model="form.accept_terms" class="mt-0.5 w-4 h-4 accent-[var(--color-accent)]" />
            <span> {{ $t('ฉันอ่านและยอมรับ') }} <a :href="preview.terms?.url" target="_blank" rel="noopener" class="text-[var(--color-accent)] underline font-bold">{{ $t('เงื่อนไขการเดินทาง') }}</a> {{ $t('ของลุยเลเขา') }} </span>
          </label>
          <p v-if="errors.accept_terms" class="msg">{{ errors.accept_terms }}</p>
          <p v-if="errors.terms_version" class="msg">{{ errors.terms_version }}</p>

          <p v-if="formError" class="text-sm text-[#DC2626] bg-[#FEF2F2] border border-[#FECACA] rounded-[12px] p-3">{{ formError }}</p>

          <button type="submit" :disabled="submitting || !form.accept_terms"
            class="w-full bg-[var(--color-accent)] hover:bg-[#005252] disabled:opacity-60 text-white py-3.5 rounded-full font-extrabold text-sm flex items-center justify-center gap-2 transition">
            <span v-if="submitting" class="w-4 h-4 border-2 border-white/40 border-t-white rounded-full animate-spin"></span>
            <span v-else class="material-symbols-rounded text-[20px]">how_to_reg</span>
            {{ submitting ? $t('กำลังรับที่นั่ง...') : $t('รับที่นั่งนี้') }}
          </button>
        </form>
      </template>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useHead } from '@unhead/vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import EmergencyRelationPicker from '../components/EmergencyRelationPicker.vue';
import { apiErrorMessage } from '../lib/apiError';

/**
 * ปลายทางของลิงก์ "ส่งต่อที่นั่ง" (url('/handover/{token}')) — คนรับกรอกข้อมูลของ
 * ตัวเองแล้วรับที่นั่ง กติกาทั้งหมดตรวจที่เซิร์ฟเวอร์ (ClaimSeatHandoverRequest)
 * หน้านี้แสดงข้อความผิดพลาดรายช่องตามที่เซิร์ฟเวอร์ตอบ จะได้ไม่ต้องลอกกติกามาไว้สองที่
 */
useHead({ title: $t('รับที่นั่งต่อ — ลุยเลเขา') });

const route = useRoute();
const router = useRouter();
const toast = useToast();

const preview = ref(null);
const loading = ref(true);
const notFound = ref('');
const submitting = ref(false);
const formError = ref('');
const errors = reactive({});
const countries = ref([{ code: 'TH', name: 'ไทย', flag: '🇹🇭' }]);

const form = reactive({
  title: '', name: '', nickname: '', nationality: 'TH', id_card: '', birth_date: '',
  phone: '', email: '', blood_group: '', halal_food: null, allergies: '', health_notes: '',
  emergency_contact: '', emergency_relation: '', emergency_phone: '', name_en: '', passport_no: '', passport_expires_at: '',
  travel_document: '', accept_terms: false,
});

const isInternational = computed(() => !!preview.value?.trip?.is_international);
const isThai = computed(() => form.nationality === 'TH');
// passport | passport_or_border_pass | on_site — backend เก่าที่ไม่ส่งมา = พาสปอร์ต
const docMode = computed(() => preview.value?.trip?.travel_document_mode
  ?? (isInternational.value ? 'passport' : null));
const canChooseBorderPass = computed(() => docMode.value === 'passport_or_border_pass' && isThai.value);
const showPassportFields = computed(() => ['passport', 'passport_or_border_pass'].includes(docMode.value)
  && (!canChooseBorderPass.value || form.travel_document === 'passport'));
const borderPassFee = computed(() => Number(preview.value?.trip?.border_pass_fee || 0));
const docOptions = [
  { value: 'passport', label: $t('มีพาสปอร์ต') },
  { value: 'border_pass', label: $t('ไม่มี ให้ทำ Border Pass') },
];
const titles = computed(() => (preview.value?.trip?.is_women_only
  ? ['นาง', 'นางสาว']
  : ['นาย', 'นาง', 'นางสาว']));

function fillFrom(prefill) {
  if (!prefill) return;
  for (const key of Object.keys(form)) {
    if (key === 'accept_terms' || key === 'halal_food') continue;
    const value = prefill[key];
    if (value !== null && value !== undefined && value !== '') form[key] = value;
  }
  if (!titles.value.includes(form.title)) form.title = '';
}

function clearErrors() {
  for (const key of Object.keys(errors)) delete errors[key];
  formError.value = '';
}

async function submit() {
  clearErrors();
  if (form.halal_food === null) {
    errors.halal_food = $t('กรุณาระบุว่าทานอาหารฮาลาลหรือไม่');
    return;
  }
  if (canChooseBorderPass.value && !form.travel_document) {
    errors.travel_document = $t('กรุณาเลือกว่ามีพาสปอร์ต หรือให้ทีมงานทำ Border Pass');
    return;
  }

  submitting.value = true;
  try {
    const payload = {
      ...form,
      terms_version: preview.value?.terms?.version,
      channel: 'web',
    };
    if (!showPassportFields.value) {
      delete payload.name_en;
      delete payload.passport_no;
      delete payload.passport_expires_at;
    }
    if (!canChooseBorderPass.value) delete payload.travel_document;
    await api.post(`/seat-handovers/${route.params.token}/claim`, payload);
    toast.success($t('รับที่นั่งเรียบร้อย ยินดีต้อนรับสู่ทริปครับ'));
    router.push('/my-bookings');
  } catch (e) {
    const data = e?.response?.data;
    if (data?.errors) {
      for (const [key, messages] of Object.entries(data.errors)) {
        errors[key] = Array.isArray(messages) ? messages[0] : messages;
      }
      formError.value = 'กรุณาตรวจสอบข้อมูลที่ไฮไลต์ไว้';
    } else {
      formError.value = data?.message || $t('รับที่นั่งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
      // สถานะของลิงก์อาจเปลี่ยนไปแล้ว (มีคนรับก่อน/ถูกยกเลิก) — โหลดใหม่ให้เห็นความจริง
      if (e?.response?.status === 422) await load(false);
    }
  } finally {
    submitting.value = false;
  }
}

async function load(prefill = true) {
  try {
    const res = await api.get(`/seat-handovers/${route.params.token}`);
    preview.value = res.data.data;
    if (prefill) fillFrom(preview.value.prefill);
  } catch (e) {
    notFound.value = apiErrorMessage(e, $t('ลิงก์นี้ใช้ไม่ได้แล้ว — ขอลิงก์ใหม่จากคนที่ส่งให้คุณได้เลย'));
  } finally {
    loading.value = false;
  }
}

onMounted(async () => {
  await load();
  if (isInternational.value) {
    try {
      const res = await api.get('/countries');
      if (res.data?.data?.length) countries.value = res.data.data;
    } catch {
      // ใช้แค่ไทยไปก่อน
    }
  }
});
</script>

<style scoped>
.lbl { display: block; font-size: 0.875rem; font-weight: 700; color: #1a1c1c; margin-bottom: 0.375rem; }
.inp { width: 100%; border-radius: 12px; border: 1px solid #D5DEDE; padding: 0.625rem 0.75rem; font-size: 0.875rem; background: #fff; }
.inp:focus { border-color: var(--color-accent); outline: none; }
.inp.err { border-color: #F87171; }
.inp.doc-picked { border-color: var(--color-accent); background: #E6F2F2; color: var(--color-accent); }
.msg { font-size: 0.75rem; color: #DC2626; margin-top: -0.5rem; }
</style>
