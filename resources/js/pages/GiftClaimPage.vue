<template>
  <div class="gift-claim min-h-screen bg-[var(--color-sand)] pt-6 sm:pt-10 pb-16 sm:pb-28 font-heavent">
    <div class="max-w-lg mx-auto px-4 sm:px-6">

      <header class="mb-5">
        <p class="text-xs font-bold text-[var(--color-accent)] tracking-wider mb-1">{{ $t('รับของขวัญ') }}</p>
        <h1 class="text-2xl sm:text-3xl font-bold text-[#1a1c1c] tracking-tight" style="font-family:'DB Heavent',sans-serif;">
          {{ preview ? $t('มีคนส่งทริปมาให้คุณ 🎁') : $t('กรอกโค้ดของขวัญ') }}
        </h1>
      </header>

      <!-- ช่องกรอกโค้ด — เปิดหน้าโดยไม่มีโค้ด หรืออยากเปลี่ยนโค้ด -->
      <form v-if="!preview && !loading" class="gc-card p-5 sm:p-6" @submit.prevent="lookup(codeInput)" novalidate>
        <label for="gift-code" class="block text-[13px] font-bold text-[#1a1c1c] mb-1.5">{{ $t('โค้ดของขวัญ') }}</label>
        <input id="gift-code" v-model="codeInput" class="gc-input" :class="{ 'is-invalid': lookupError }"
          autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="32"
          :placeholder="$t('เช่น GIFT7K2P9Q')" @input="codeInput = codeInput.toUpperCase().replace(/[^A-Z0-9]/g, '')" />
        <p v-if="lookupError" class="text-[12px] font-semibold text-[#DC2626] mt-1.5">{{ lookupError }}</p>
        <p v-else class="text-[12px] text-[#889696] mt-1.5">{{ $t('โค้ดอยู่ในข้อความที่ผู้ให้ส่งมา หรือกดลิงก์ของขวัญแล้วระบบจะกรอกให้เอง') }}</p>
        <button type="submit" :disabled="!codeInput || checking" data-buddy-avoid class="gc-btn mt-4">
          <span v-if="checking" class="gc-spin"></span>
          <span v-else class="material-symbols-rounded text-[19px]">redeem</span>
          {{ checking ? $t('กำลังตรวจโค้ด...') : $t('ดูของขวัญ') }}
        </button>
      </form>

      <div v-if="loading" class="flex justify-center py-14 sm:py-20">
        <div class="gc-spin gc-spin--lg"></div>
      </div>

      <template v-else-if="preview">
        <!-- การ์ดของขวัญ -->
        <article class="gc-card overflow-hidden mb-4">
          <div class="relative h-40 sm:h-48 bg-[var(--color-accent-tint)]">
            <img v-if="coverImage" :src="coverImage" alt="" class="absolute inset-0 w-full h-full object-cover" />
            <div v-else class="absolute inset-0 flex items-center justify-center">
              <span class="material-symbols-rounded text-[56px] text-[var(--color-accent)]/60">redeem</span>
            </div>
            <span class="absolute left-3 top-3 inline-flex items-center gap-1 rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-extrabold text-[var(--color-accent)]">
              <span class="material-symbols-rounded text-[15px]">featured_seasonal_and_gifts</span>{{ $t('ของขวัญ') }}
            </span>
          </div>

          <div class="p-5 sm:p-6">
            <p class="text-[13px] font-bold text-[var(--color-accent)]">
              {{ $t('ของขวัญจาก {name}', { name: preview.from_name || $t('เพื่อนของคุณ') }) }}
            </p>
            <h2 class="text-lg sm:text-xl font-black text-[#1a1c1c] leading-snug mt-1">{{ preview.trip?.title || $t('ทริปเดินทาง') }}</h2>

            <ul class="mt-3 space-y-1.5 text-[13px] font-semibold text-[var(--color-text-muted)]">
              <li v-if="departureText" class="flex items-center gap-2">
                <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">event</span>{{ departureText }}
              </li>
              <li class="flex items-center gap-2">
                <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">group</span>{{ $t('{count} ที่นั่ง', { count: preview.traveler_count || 1 }) }}
              </li>
              <li v-if="preview.trip?.location" class="flex items-center gap-2">
                <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">location_on</span>{{ preview.trip.location }}
              </li>
            </ul>

            <blockquote v-if="preview.message" class="mt-4 rounded-[12px] bg-[#FFF8EC] border border-[#F6E2B8] px-4 py-3 text-[14px] text-[#5B4200] leading-relaxed whitespace-pre-line">
              “{{ preview.message }}”
            </blockquote>
          </div>
        </article>

        <!-- สถานะ / ปุ่มรับ -->
        <section v-if="preview.claimable" class="gc-card p-5 sm:p-6">
          <h3 class="text-[15px] font-extrabold text-[#1a1c1c]">{{ $t('รับแล้วจะเกิดอะไรขึ้น') }}</h3>
          <ol class="mt-3 space-y-2.5">
            <li v-for="(step, i) in claimSteps" :key="i" class="flex gap-3 text-[13px] text-[var(--color-text-muted)] leading-relaxed">
              <span class="gc-step">{{ i + 1 }}</span><span>{{ step }}</span>
            </li>
          </ol>
          <p v-if="claimError" class="mt-4 text-sm text-[#DC2626] bg-[#FEF2F2] border border-[#FECACA] rounded-[12px] p-3">{{ claimError }}</p>
          <button type="button" data-buddy-avoid class="gc-btn mt-5" :disabled="claiming" @click="claim">
            <span v-if="claiming" class="gc-spin"></span>
            <span v-else class="material-symbols-rounded text-[20px]">redeem</span>
            {{ claiming ? $t('กำลังรับของขวัญ...') : $t('รับของขวัญนี้') }}
          </button>
          <p class="mt-2.5 text-center text-[11px] text-[#889696]">{{ $t('รับในบัญชี {name}', { name: accountName }) }}</p>
        </section>

        <section v-else class="gc-card p-5 sm:p-6 text-center">
          <span class="material-symbols-rounded text-[36px]" :class="blocked.tone">{{ blocked.icon }}</span>
          <p class="mt-2 text-sm font-bold text-[#1a1c1c] leading-relaxed">{{ preview.claim_blocked_reason }}</p>
          <div class="mt-4 flex flex-col sm:flex-row gap-2 justify-center">
            <router-link v-if="preview.viewer_is_giver" to="/my-bookings" data-buddy-avoid class="gc-btn gc-btn--ghost gc-btn--auto">{{ $t('ไปที่การจองของฉัน') }}</router-link>
            <button type="button" data-buddy-avoid class="gc-btn gc-btn--ghost gc-btn--auto" @click="reset">{{ $t('ใช้โค้ดอื่น') }}</button>
          </div>
        </section>

        <button v-if="preview.claimable" type="button" class="mt-4 w-full text-center text-[12px] font-bold text-[#889696] hover:text-[var(--color-accent)]" @click="reset">
          {{ $t('ใช้โค้ดอื่น') }}
        </button>
      </template>
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useHead } from '@unhead/vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { useAuthStore } from '../stores/auth';
import { apiErrorMessage } from '../lib/apiError';

/**
 * รับของขวัญทริปบนเว็บ (/gifts/claim/:code?) — ก่อนหน้านี้รับได้แค่ในแอป
 * ลิงก์ /gift/{code} (หน้า Blade เปิดของขวัญ) ส่งมาที่นี่ กติกาทั้งหมดอยู่ที่
 * GiftService (preview → claim) หน้านี้แค่แสดงผลและข้อความที่เซิร์ฟเวอร์ตอบ
 */
useHead({ title: $t('รับของขวัญ — ลุยเลเขา'), meta: [{ name: 'robots', content: 'noindex, nofollow' }] });

const route = useRoute();
const router = useRouter();
const toast = useToast();
const auth = useAuthStore();

const codeInput = ref('');
const preview = ref(null);
const loading = ref(false);
const checking = ref(false);
const claiming = ref(false);
const lookupError = ref('');
const claimError = ref('');

const accountName = computed(() => auth.user?.name || auth.user?.email || '');
const coverImage = computed(() => preview.value?.trip?.thumbnail_image || preview.value?.trip?.cover_image || null);

const departureText = computed(() => {
  const p = preview.value;
  if (!p) return '';
  if (p.departure_date) {
    const d = new Date(`${p.departure_date}T00:00:00`);
    if (!Number.isNaN(d.getTime())) {
      return $t('เดินทาง {date}', {
        date: d.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'long', year: 'numeric' }),
      });
    }
  }
  return p.departure_label ? $t('เดินทาง {date}', { date: p.departure_label }) : '';
});

const claimSteps = computed(() => [
  $t('การจองย้ายมาอยู่ในบัญชีของคุณ ผู้ให้ชำระเงินไว้แล้ว คุณไม่ต้องจ่ายเพิ่ม'),
  $t('ระบบเติมข้อมูลผู้เดินทางคนแรกจากโปรไฟล์ของคุณ ตรวจและแก้ได้ในหน้าการจอง'),
  $t('ถ้ามีเพื่อนร่วมทริป ส่งลิงก์ให้เพื่อนกรอกข้อมูลของตัวเองได้จากหน้าการจอง'),
]);

const blocked = computed(() => {
  const p = preview.value;
  if (p?.claimed) return { icon: 'task_alt', tone: 'text-[#047857]' };
  if (p?.viewer_is_giver) return { icon: 'info', tone: 'text-[var(--color-accent)]' };
  return { icon: 'hourglass_top', tone: 'text-[#B45309]' };
});

function normalise(code) {
  return String(code || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}

async function lookup(raw, { initial = false } = {}) {
  const code = normalise(raw);
  if (!code) return;
  lookupError.value = '';
  claimError.value = '';
  if (initial) loading.value = true; else checking.value = true;
  try {
    const { data } = await api.get(`/gifts/${encodeURIComponent(code)}`);
    preview.value = data.data;
    codeInput.value = code;
    if (route.params.code !== code) router.replace({ name: 'gift-claim', params: { code } });
  } catch (e) {
    preview.value = null;
    codeInput.value = code;
    lookupError.value = apiErrorMessage(e, $t('ไม่พบโค้ดของขวัญนี้ กรุณาตรวจสอบอีกครั้ง'));
  } finally {
    loading.value = false;
    checking.value = false;
  }
}

async function claim() {
  const code = preview.value?.gift_code;
  if (!code || claiming.value) return;
  claiming.value = true;
  claimError.value = '';
  try {
    const { data } = await api.post(`/gifts/${encodeURIComponent(code)}/claim`);
    toast.success($t('รับของขวัญสำเร็จ 🎉'));
    const ref = data.data?.booking_ref;
    router.replace(ref ? `/confirmation/${ref}` : '/my-bookings');
  } catch (e) {
    claimError.value = apiErrorMessage(e, $t('รับของขวัญไม่สำเร็จ ลองใหม่อีกครั้ง'));
    // สถานะอาจเปลี่ยนไปแล้ว (มีคนรับไปก่อน / ถูกยกเลิก) — โหลดใหม่ให้เห็นของจริง
    if (e.response?.status === 422) {
      const msg = claimError.value;
      await lookup(code);
      claimError.value = preview.value?.claimable ? msg : '';
    }
  } finally {
    claiming.value = false;
  }
}

function reset() {
  preview.value = null;
  codeInput.value = '';
  lookupError.value = '';
  claimError.value = '';
  router.replace({ name: 'gift-claim', params: {} });
}

onMounted(() => {
  const code = route.params.code || route.query.code;
  if (code) lookup(code, { initial: true });
});
</script>

<style scoped>
.gc-card { background: #fff; border: 1px solid #E8EEEF; border-radius: 20px; }
.gc-input {
  width: 100%; height: 48px; border: 1px solid #D5DEDE; border-radius: 12px; padding: 0 14px;
  font-size: 18px; font-weight: 800; letter-spacing: .12em; color: #1a1c1c; background: #fff; outline: none;
  transition: border-color .15s, box-shadow .15s;
}
.gc-input::placeholder { letter-spacing: normal; font-weight: 500; font-size: 15px; color: #A3B0B0; }
.gc-input:focus { border-color: var(--color-accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-accent) 18%, transparent); }
.gc-input.is-invalid { border-color: #F87171; }
.gc-btn {
  width: 100%; height: 48px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  border-radius: 12px; background: var(--color-accent); color: #fff; font-size: 15px; font-weight: 800;
  transition: background .15s, opacity .15s;
}
.gc-btn:hover:not(:disabled) { background: var(--color-accent-mid, #005252); }
.gc-btn:disabled { opacity: .55; cursor: not-allowed; }
.gc-btn--ghost { background: #fff; color: var(--color-accent); border: 1px solid #D5DEDE; height: 44px; font-size: 14px; }
.gc-btn--ghost:hover:not(:disabled) { background: var(--color-accent-tint, #F0FAFA); }
/* width: 100% ของ .gc-btn ชนะ sm:w-auto ของ Tailwind — ใช้ class นี้แทน */
@media (min-width: 640px) {
  .gc-btn--auto { width: auto; padding: 0 20px; white-space: nowrap; }
}
.gc-step {
  flex: none; width: 22px; height: 22px; border-radius: 999px; background: var(--color-accent-tint, #F0FAFA);
  color: var(--color-accent); font-size: 12px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
}
.gc-spin { width: 16px; height: 16px; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; border-radius: 999px; animation: gc-spin .8s linear infinite; }
.gc-spin--lg { width: 40px; height: 40px; border-width: 4px; border-color: color-mix(in srgb, var(--color-accent) 20%, transparent); border-top-color: var(--color-accent); }
@keyframes gc-spin { to { transform: rotate(360deg); } }
</style>
