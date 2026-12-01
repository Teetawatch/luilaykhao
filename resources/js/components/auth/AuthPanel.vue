<template>
  <div class="auth-panel">
    <!-- รอทำรายการในหน้าต่างเล็กของผู้ให้บริการ -->
    <div v-if="waiting" class="text-center py-6 sm:py-10">
      <div class="w-14 h-14 rounded-full bg-accent/10 flex items-center justify-center mx-auto mb-4">
        <i class="fa-solid fa-circle-notch fa-spin text-accent text-2xl"></i>
      </div>
      <p class="font-bold text-text-dark mb-1">{{ $t('ทำรายการต่อในหน้าต่างที่เปิดขึ้นมา') }}</p>
      <p class="text-sm text-text-muted mb-6">{{ $t('เข้าสู่ระบบเสร็จแล้ว หน้านี้จะไปต่อให้เอง') }}</p>
      <div class="flex flex-col sm:flex-row gap-2 justify-center">
        <button type="button" class="auth-btn-outline" @click="waiting.reopen()">
          <i class="fa-solid fa-up-right-from-square text-xs"></i>{{ $t('ไม่เห็นหน้าต่าง? เปิดอีกครั้ง') }}
        </button>
        <button type="button" class="auth-btn-ghost" @click="waiting.cancel()">{{ $t('ยกเลิก') }}</button>
      </div>
    </div>

    <!-- คอมพิวเตอร์: ฝั่งซ้ายมี QR ให้สแกนด้วยแอป ฝั่งขวาเป็นฟอร์มแบบกระชับ (ขั้นแรกเท่านั้น) -->
    <div v-else :class="{ 'auth-split': showQr }">
      <div class="min-w-0">
      <!-- หัวข้อ -->
      <div class="mb-5 sm:mb-6" :class="step === 'email' ? 'text-center' : ''">
        <button v-if="step !== 'email'" type="button" @click="backToEmail"
          :class="{ 'max-sm:hidden': mobileHeaderBack }"
          class="mb-3 inline-flex items-center gap-1.5 text-sm font-medium text-text-muted hover:text-text-dark">
          <i class="fa-solid fa-arrow-left text-xs"></i>{{ $t('ย้อนกลับ') }}
        </button>
        <h2 class="font-anuphan text-2xl font-bold text-text-dark mb-1" :class="{ 'sm:text-3xl': !showQr }">{{ heading }}</h2>
        <p class="text-sm text-text-muted">{{ subheading }}</p>
      </div>

      <!-- ① อีเมล + ปุ่มโซเชียล -->
      <!-- คอมพิวเตอร์ (มี QR): อีเมลก่อน แล้วปุ่มโซเชียลเป็นไอคอนแถวเดียว ไม่ยืดยาว -->
      <div v-if="step === 'email'" class="auth-email-step" :class="{ 'auth-compact': showQr }">
        <div class="auth-socials flex flex-col gap-2.5">
          <button v-for="p in providers" :key="p" type="button" @click="social(p)"
            :title="showQr ? providerName(p) : undefined"
            :aria-label="$t('ดำเนินการต่อด้วย {provider}', { provider: providerName(p) })"
            class="auth-social" :class="`auth-social--${p}`">
            <img v-if="p === 'google'" src="https://www.svgrepo.com/show/355037/google.svg" class="w-5 h-5" alt="" />
            <img v-else-if="p === 'line'" src="https://upload.wikimedia.org/wikipedia/commons/4/41/LINE_logo.svg" class="w-5 h-5" alt="" />
            <i v-else-if="p === 'apple'" class="fa-brands fa-apple text-xl"></i>
            <i v-else class="fa-brands fa-facebook text-xl"></i>
            <span v-if="!showQr">{{ $t('ดำเนินการต่อด้วย {provider}', { provider: providerName(p) }) }}</span>
          </button>
        </div>

        <div class="auth-or relative my-5 text-center">
          <div class="absolute inset-0 flex items-center" aria-hidden="true"><div class="w-full border-t border-sand-dark/40"></div></div>
          <span class="relative px-3 bg-white text-xs font-bold text-text-muted">{{ showQr ? $t('หรือเข้าสู่ระบบด้วย') : $t('หรือใช้อีเมล') }}</span>
        </div>

        <form @submit.prevent="submitEmail" class="auth-email-form space-y-3">
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
              <i class="fa-regular fa-envelope text-text-muted/60"></i>
            </div>
            <input ref="emailInput" v-model="email" type="email" name="email" required autocomplete="username" inputmode="email"
              class="auth-input pl-11" :aria-label="$t('อีเมล')" placeholder="example@gmail.com" />
          </div>
          <!-- ให้ Chrome / iCloud Keychain เติมรหัสผ่านที่บันทึกไว้มาพร้อมอีเมลได้ในจังหวะเดียว
               มองไม่เห็นแต่ยังโฟกัสได้ (display:none เบราว์เซอร์ไม่เติมให้) — มีค่า = ข้ามขั้นรหัสผ่าน -->
          <input v-model="autofillPassword" type="password" name="password" autocomplete="current-password"
            tabindex="-1" aria-hidden="true" class="auth-autofill-trap" />
          <button type="submit" :disabled="busy" class="auth-btn-primary">
            <i v-if="busy" class="fa-solid fa-circle-notch fa-spin"></i>
            {{ $t('ดำเนินการต่อ') }}
          </button>
        </form>
      </div>

      <!-- ② มีบัญชีแล้ว: ถามรหัสผ่าน -->
      <form v-else-if="step === 'password'" @submit.prevent="submitPassword" class="space-y-4"
        :class="{ 'animate-shake-x': shake }">
        <EmailChip :email="email" @change="backToEmail" />
        <!-- บอกตัวจัดการรหัสผ่านว่ารหัสนี้เป็นของอีเมลไหน (ตอนบันทึก/เติมให้) -->
        <input type="email" name="email" autocomplete="username" :value="email" readonly tabindex="-1" aria-hidden="true" class="sr-only" />
        <div class="space-y-1.5">
          <div class="flex items-center justify-between">
            <label for="auth-password" class="text-sm font-medium text-text-dark">{{ $t('รหัสผ่าน') }}</label>
            <router-link to="/forgot-password" class="text-xs text-accent hover:text-accent-mid font-medium">{{ $t('ลืมรหัสผ่าน?') }}</router-link>
          </div>
          <PasswordInput id="auth-password" ref="passwordInput" v-model="password" autocomplete="current-password" />
        </div>
        <button type="submit" :disabled="busy" class="auth-btn-primary">
          <i v-if="busy" class="fa-solid fa-circle-notch fa-spin"></i>
          {{ busy ? $t('กำลังเข้าสู่ระบบ...') : $t('เข้าสู่ระบบ') }}
        </button>
      </form>

      <!-- ③ บัญชีที่สมัครด้วยโซเชียล (ไม่มีรหัสผ่าน) -->
      <div v-else-if="step === 'social-only'" class="space-y-4">
        <EmailChip :email="email" @change="backToEmail" />
        <template v-if="knownProvider">
          <button type="button" @click="social(knownProvider)" class="auth-social" :class="`auth-social--${knownProvider}`">
            <img v-if="knownProvider === 'google'" src="https://www.svgrepo.com/show/355037/google.svg" class="w-5 h-5" alt="" />
            <img v-else-if="knownProvider === 'line'" src="https://upload.wikimedia.org/wikipedia/commons/4/41/LINE_logo.svg" class="w-5 h-5" alt="" />
            <i v-else-if="knownProvider === 'apple'" class="fa-brands fa-apple text-xl"></i>
            <i v-else class="fa-brands fa-facebook text-xl"></i>
            <span>{{ $t('ดำเนินการต่อด้วย {provider}', { provider: providerName(knownProvider) }) }}</span>
          </button>
          <p class="text-xs text-text-muted text-center">
            {{ $t('อยากใช้รหัสผ่านแทน?') }}
            <router-link to="/forgot-password" class="text-accent font-semibold hover:underline">{{ $t('ตั้งรหัสผ่านทางอีเมล') }}</router-link>
          </p>
        </template>
        <router-link v-else to="/forgot-password" class="auth-btn-primary">
          <i class="fa-solid fa-key text-sm"></i>{{ $t('ตั้งรหัสผ่านทางอีเมล') }}
        </router-link>
      </div>

      <!-- ④ ยังไม่มีบัญชี: สมัคร -->
      <form v-else-if="step === 'register'" @submit.prevent="submitRegister" class="space-y-4">
        <EmailChip :email="email" @change="backToEmail" />
        <input type="email" name="email" autocomplete="username" :value="email" readonly tabindex="-1" aria-hidden="true" class="sr-only" />

        <div class="grid grid-cols-12 gap-3">
          <div class="col-span-4 space-y-1.5">
            <label for="auth-title" class="text-sm font-medium text-text-dark">{{ $t('คำนำหน้า') }}</label>
            <select id="auth-title" v-model="reg.title" required class="auth-input px-3">
              <option value="" disabled>{{ $t('เลือก...') }}</option>
              <option value="นาย">{{ $t('นาย') }}</option>
              <option value="นาง">{{ $t('นาง') }}</option>
              <option value="นางสาว">{{ $t('นางสาว') }}</option>
            </select>
          </div>
          <div class="col-span-8 space-y-1.5">
            <label for="auth-name" class="text-sm font-medium text-text-dark">{{ $t('ชื่อ-นามสกุล') }}</label>
            <input id="auth-name" ref="nameInput" v-model="reg.name" type="text" required autocomplete="name"
              class="auth-input" :placeholder="$t('สมชาย ใจดี')" />
          </div>
        </div>

        <div class="space-y-1.5">
          <label for="auth-phone" class="text-sm font-medium text-text-dark">
            {{ $t('เบอร์โทรศัพท์') }} <span class="font-normal text-text-muted">({{ $t('ไม่บังคับ') }})</span>
          </label>
          <input id="auth-phone" v-model="reg.phone" type="tel" autocomplete="tel" inputmode="tel"
            class="auth-input" placeholder="08X-XXX-XXXX" />
        </div>

        <div class="space-y-1.5">
          <label for="auth-new-password" class="text-sm font-medium text-text-dark">{{ $t('ตั้งรหัสผ่าน') }}</label>
          <PasswordInput id="auth-new-password" v-model="reg.password" autocomplete="new-password" minlength="8"
            :placeholder="$t('อย่างน้อย 8 ตัวอักษร')" />
        </div>

        <label class="flex items-start gap-3 text-sm text-text-muted leading-relaxed cursor-pointer">
          <input v-model="reg.accepted" type="checkbox" required
            class="mt-0.5 w-4 h-4 shrink-0 text-accent border-sand-dark rounded focus:ring-accent focus:ring-2" />
          <span>
            {{ $t('ฉันยอมรับ') }} <router-link to="/terms" target="_blank" class="text-accent hover:underline font-medium">{{ $t('ข้อกำหนดการใช้งาน') }}</router-link>
            {{ $t('และ') }} <router-link to="/privacy" target="_blank" class="text-accent hover:underline font-medium">{{ $t('นโยบายความเป็นส่วนตัว') }}</router-link>
            {{ $t('ของ ลุยเลเขา') }}
          </span>
        </label>

        <button type="submit" :disabled="busy" class="auth-btn-primary">
          <i v-if="busy" class="fa-solid fa-circle-notch fa-spin"></i>
          {{ busy ? $t('กำลังสร้างบัญชี...') : $t('สร้างบัญชี') }}
        </button>
      </form>

      <!-- ข้อผิดพลาด -->
      <div v-if="error" role="alert" class="mt-4 p-3 bg-red-50 border border-red-100 rounded-xl flex items-start gap-2.5">
        <i class="fa-solid fa-circle-exclamation text-red-600 text-sm mt-0.5"></i>
        <p class="text-red-700 text-sm leading-relaxed">{{ error }}</p>
      </div>

      <p v-if="step === 'email'" class="mt-5 text-[12px] text-text-muted text-center leading-relaxed">
        {{ $t('มีบัญชีแล้ว: ใส่อีเมลแล้วเราจะถามรหัสผ่าน') }}<br />
        {{ $t('ยังไม่มีบัญชี: เราจะพาไปสมัครต่อ') }}
      </p>
      </div>

      <aside v-if="showQr" class="auth-qr-col">
        <QrLoginPanel @success="emit('success')" />
      </aside>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, h } from 'vue';
import api from '../../lib/axios';
import { useAuthStore } from '../../stores/auth';
import { useSeatsStore } from '../../stores/seats';
import { isDesktopPointer, loadSocialProviders, orderedProviders, startSocialLogin } from '../../lib/socialAuth';
import QrLoginPanel from './QrLoginPanel.vue';

const props = defineProps({
  /** 'login' | 'register' — เปลี่ยนแค่หัวข้อ ขั้นตอนเหมือนกัน (กรอกอีเมลก่อน) */
  mode: { type: String, default: 'login' },
  /** หน้าที่จะกลับมาเมื่อต้องออกไปหน้าผู้ให้บริการทั้งหน้า (มือถือ) */
  returnTo: { type: String, default: null },
  /** ข้อผิดพลาดที่ส่งมาจากภายนอก เช่น ?error= ของหน้า /login */
  initialError: { type: String, default: '' },
  /** หน้าต่างบนมือถือมีปุ่มย้อนกลับที่แถบบนแล้ว — ซ่อนปุ่มในเนื้อหาบนจอแคบ */
  mobileHeaderBack: { type: Boolean, default: false },
  /** แสดง QR สแกนด้วยแอปข้างฟอร์ม (คอมพิวเตอร์เท่านั้น — มือถือสแกนจอตัวเองไม่ได้) */
  withQr: { type: Boolean, default: false },
});

const emit = defineEmits(['success']);

const auth = useAuthStore();

const step = ref('email'); // email | password | social-only | register
const email = ref('');
const password = ref('');
const autofillPassword = ref('');
const knownProvider = ref(null);
const reg = ref({ title: '', name: '', phone: '', password: '', accepted: false });
const busy = ref(false);
const error = ref(props.initialError);
const shake = ref(false);
const waiting = ref(null);
const enabledProviders = ref({ google: true, facebook: true, line: true, apple: false });

const emailInput = ref(null);
const passwordInput = ref(null);
const nameInput = ref(null);

const providers = computed(() => orderedProviders(enabledProviders.value));
const desktop = isDesktopPointer();
const showQr = computed(() => props.withQr && desktop && step.value === 'email' && !waiting.value);

const PROVIDER_NAMES = { line: 'LINE', google: 'Google', apple: 'Apple', facebook: 'Facebook' };
const providerName = (p) => PROVIDER_NAMES[p] || p;

const heading = computed(() => ({
  email: props.mode === 'register' ? $t('สมัครสมาชิก') : $t('เข้าสู่ระบบหรือสมัครสมาชิก'),
  password: $t('ยินดีต้อนรับกลับมา'),
  'social-only': $t('ยินดีต้อนรับกลับมา'),
  register: $t('สร้างบัญชีใหม่'),
}[step.value]));

const subheading = computed(() => {
  if (step.value === 'password') return $t('ใส่รหัสผ่านเพื่อเข้าสู่ระบบ');
  if (step.value === 'register') return $t('อีกนิดเดียว กรอกข้อมูลแล้วจองทริปได้เลย');
  if (step.value === 'social-only') {
    return knownProvider.value
      ? $t('อีเมลนี้สมัครไว้ด้วย {provider} กดปุ่มด้านล่างเพื่อเข้าสู่ระบบ', { provider: providerName(knownProvider.value) })
      : $t('บัญชีนี้ยังไม่ได้ตั้งรหัสผ่าน ตั้งรหัสผ่านทางอีเมลได้เลย');
  }

  return $t('จองทริป ดูใบจอง และคุยกับเพื่อนร่วมทริปได้ทุกที่');
});

function focus(target) {
  nextTick(() => target.value?.focus?.());
}

function backToEmail() {
  step.value = 'email';
  error.value = '';
  password.value = '';
  autofillPassword.value = '';
  focus(emailInput);
}

function messageFrom(e, fallback) {
  const data = e?.response?.data;
  if (data?.errors) return Object.values(data.errors).flat()[0];
  if (data?.message) return data.message === 'Unauthorized' ? $t('อีเมลหรือรหัสผ่านไม่ถูกต้อง') : data.message;
  if (!e?.response) return $t('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ในขณะนี้');

  return fallback;
}

async function submitEmail() {
  error.value = '';
  busy.value = true;
  try {
    const res = await api.post('/auth/check-email', { email: email.value.trim() });
    const info = res.data?.data || {};
    email.value = email.value.trim().toLowerCase();

    if (info.exists && info.has_password) {
      step.value = 'password';
      if (autofillPassword.value) {
        // เบราว์เซอร์เติมรหัสผ่านที่บันทึกไว้มาแล้ว — เข้าสู่ระบบเลย ผิดก็อยู่ขั้นรหัสผ่านพร้อมข้อความ
        password.value = autofillPassword.value;
        autofillPassword.value = '';
        busy.value = false;
        await submitPassword();
        if (!auth.isLoggedIn) focus(passwordInput);
        return;
      }
      focus(passwordInput);
    } else if (info.exists) {
      knownProvider.value = PROVIDER_NAMES[info.provider] ? info.provider : null;
      step.value = 'social-only';
    } else if (!info.domain_allowed) {
      error.value = $t('กรุณาใช้อีเมลจากผู้ให้บริการที่รองรับ เช่น Gmail, Hotmail, Outlook, Yahoo หรือ iCloud');
    } else {
      step.value = 'register';
      focus(nameInput);
    }
  } catch (e) {
    error.value = messageFrom(e, $t('เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง'));
  } finally {
    busy.value = false;
  }
}

async function submitPassword() {
  error.value = '';
  busy.value = true;
  try {
    await auth.login({ email: email.value, password: password.value });
    emit('success');
  } catch (e) {
    shake.value = true;
    setTimeout(() => { shake.value = false; }, 500);
    error.value = messageFrom(e, $t('อีเมลหรือรหัสผ่านไม่ถูกต้อง'));
  } finally {
    busy.value = false;
  }
}

async function submitRegister() {
  error.value = '';
  busy.value = true;
  try {
    await auth.register({
      title: reg.value.title,
      name: reg.value.name,
      phone: reg.value.phone || null,
      email: email.value,
      password: reg.value.password,
      // หน้าต่างนี้ให้กรอกครั้งเดียวแล้วกดดูได้ — ฝั่ง API ยังใช้กฎ confirmed เดิม
      password_confirmation: reg.value.password,
    });
    emit('success');
  } catch (e) {
    error.value = messageFrom(e, $t('สมัครสมาชิกล้มเหลว'));
  } finally {
    busy.value = false;
  }
}

async function social(provider) {
  error.value = '';
  const started = startSocialLogin(provider, { returnTo: props.returnTo });
  if (started.mode !== 'popup') return; // กำลังไปทั้งหน้า

  waiting.value = started;
  const result = await started.result;
  waiting.value = null;

  if (result.status === 'success') {
    auth.syncFromStorage();
    useSeatsStore().restoreCountdown();
    emit('success');
  } else if (result.status === 'error') {
    error.value = result.message || $t('การเข้าสู่ระบบล้มเหลว กรุณาลองใหม่อีกครั้ง');
  }
}

defineExpose({ step, waiting, back: backToEmail, wide: showQr });

onMounted(async () => {
  focus(emailInput);
  enabledProviders.value = await loadSocialProviders();
});

onBeforeUnmount(() => waiting.value?.cancel());

/* ── ชิ้นส่วนเล็ก ๆ ที่ใช้ซ้ำในหลายขั้น ─────────────────────── */

const EmailChip = (p, { emit: chipEmit }) => h('div', {
  class: 'flex items-center justify-between gap-3 rounded-xl bg-sand/40 border border-sand-dark/40 px-4 py-2.5',
}, [
  h('span', { class: 'flex items-center gap-2 min-w-0 text-sm text-text-dark' }, [
    h('i', { class: 'fa-regular fa-envelope text-text-muted/70' }),
    h('span', { class: 'truncate font-medium' }, p.email),
  ]),
  h('button', {
    type: 'button',
    class: 'shrink-0 text-xs font-semibold text-accent hover:text-accent-mid',
    onClick: () => chipEmit('change'),
  }, $t('เปลี่ยน')),
]);
EmailChip.props = ['email'];
EmailChip.emits = ['change'];

const PasswordInput = {
  props: ['modelValue', 'id', 'autocomplete', 'placeholder', 'minlength'],
  emits: ['update:modelValue'],
  setup(p, { emit: inputEmit, expose }) {
    const visible = ref(false);
    const el = ref(null);
    expose({ focus: () => el.value?.focus() });

    return () => h('div', { class: 'relative' }, [
      h('div', { class: 'absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none' }, [
        h('i', { class: 'fa-solid fa-lock text-text-muted/60' }),
      ]),
      h('input', {
        ref: el,
        id: p.id,
        value: p.modelValue,
        type: visible.value ? 'text' : 'password',
        required: true,
        minlength: p.minlength,
        autocomplete: p.autocomplete,
        placeholder: p.placeholder || '••••••••',
        class: 'auth-input pl-11 pr-12',
        onInput: (event) => inputEmit('update:modelValue', event.target.value),
      }),
      h('button', {
        type: 'button',
        class: 'absolute inset-y-0 right-0 pr-4 flex items-center text-text-muted/60 hover:text-text-muted',
        'aria-label': visible.value ? $t('ซ่อนรหัสผ่าน') : $t('แสดงรหัสผ่าน'),
        onClick: () => { visible.value = !visible.value; },
      }, [h('i', { class: visible.value ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye' })]),
    ]);
  },
};
</script>

<style>
/* ไม่ scoped: ช่องรหัสผ่าน/ชิปอีเมลเป็น render function ไม่ได้ data-v ของไฟล์นี้ */
.auth-panel .auth-input {
  width: 100%;
  background: #fff;
  border: 1px solid #E2E6E4;
  border-radius: 0.75rem;
  padding-top: 0.75rem;
  padding-bottom: 0.75rem;
  font-size: 0.875rem;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
}
.auth-panel .auth-input:not(.pl-11) { padding-left: 1rem; }
.auth-panel .auth-input:not(.pr-12) { padding-right: 1rem; }
.auth-panel .auth-input:focus {
  border-color: var(--color-accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-accent) 20%, transparent);
}
.auth-panel .auth-input::placeholder { color: color-mix(in srgb, var(--color-text-muted, #6b7280) 50%, transparent); }

.auth-panel .auth-autofill-trap {
  position: absolute;
  width: 100%;
  height: 2.75rem;
  left: 0;
  bottom: 0;
  opacity: 0;
  pointer-events: none;
  clip-path: inset(50%);
}
.auth-panel form { position: relative; }

.auth-panel .auth-split {
  display: grid;
  grid-template-columns: 230px minmax(0, 1fr);
  gap: 2rem;
  align-items: center;
}
/* QR อยู่ซ้าย (ใน DOM อยู่ท้าย ให้ฟอร์มได้โฟกัส/อ่านก่อน) */
.auth-panel .auth-qr-col {
  order: -1;
  border-right: 1px solid #E2E6E4;
  padding-right: 2rem;
}
.auth-panel .auth-email-step { display: flex; flex-direction: column; }
/* ฟอร์มไม่ยืดเต็มคอลัมน์ — ช่องอีเมลกับปุ่มกว้างพอดีมือแบบ Klook */
.auth-panel .auth-compact { width: 100%; max-width: 340px; margin-inline: auto; }
.auth-panel .auth-compact .auth-email-form { order: 0; }
.auth-panel .auth-compact .auth-or { order: 1; }
.auth-panel .auth-compact .auth-socials {
  order: 2;
  flex-direction: row;
  justify-content: center;
  gap: 0.75rem;
}
.auth-panel .auth-compact .auth-social {
  width: 3.25rem;
  height: 3.25rem;
  padding: 0;
  border-radius: 9999px;
}

.auth-panel .auth-btn-primary {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  padding: 0.8rem 1rem;
  border-radius: 0.75rem;
  font-weight: 700;
  color: #fff;
  background: var(--color-accent);
  transition: background-color 0.2s;
}
.auth-panel .auth-btn-primary:hover { background: var(--color-accent-mid, var(--color-accent)); }
.auth-panel .auth-btn-primary:disabled { opacity: 0.7; cursor: not-allowed; }

.auth-panel .auth-btn-outline,
.auth-panel .auth-btn-ghost {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  padding: 0.65rem 1rem;
  border-radius: 0.75rem;
  font-size: 0.875rem;
  font-weight: 700;
}
.auth-panel .auth-btn-outline { border: 1px solid var(--color-accent); color: var(--color-accent); }
.auth-panel .auth-btn-ghost { color: var(--color-text-muted, #6b7280); }
.auth-panel .auth-btn-ghost:hover { color: var(--color-text-dark, #111); }

.auth-panel .auth-social {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  border-radius: 0.75rem;
  font-size: 0.875rem;
  font-weight: 700;
  transition: background-color 0.2s, border-color 0.2s;
}
.auth-panel .auth-social--line { background: #06c755; color: #fff; }
.auth-panel .auth-social--line:hover { background: #05b34c; }
.auth-panel .auth-social--google { background: #fff; color: var(--color-text-dark, #111); border: 1px solid #E2E6E4; }
.auth-panel .auth-social--google:hover { background: #f9fafb; border-color: #d1d5db; }
.auth-panel .auth-social--apple { background: #000; color: #fff; }
.auth-panel .auth-social--apple:hover { background: #1f1f1f; }
.auth-panel .auth-social--facebook { background: #1877f2; color: #fff; }
.auth-panel .auth-social--facebook:hover { background: #0c63d4; }

@keyframes shake-x {
  0%, 100% { transform: translateX(0); }
  10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
  20%, 40%, 60%, 80% { transform: translateX(5px); }
}
.auth-panel .animate-shake-x { animation: shake-x 0.5s cubic-bezier(.36,.07,.19,.97) both; }
</style>
