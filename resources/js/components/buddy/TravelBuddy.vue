<template>
  <Teleport to="body">
    <div v-if="visible" class="travel-buddy" :class="{ 'is-lifted': lifted, 'has-side-fab': route.name === 'home' }">
      <!-- บับเบิลทักทาย — ครั้งเดียวต่อแท็บ -->
      <Transition name="buddy-bubble">
        <div v-if="showGreeting && !tucked" class="buddy-greet" role="status">
          <button type="button" class="buddy-greet-close" :aria-label="$t('ปิด')" @click="buddy.markGreeted()">
            <span class="material-symbols-rounded">close</span>
          </button>
          <button type="button" class="buddy-greet-body" @click="openPanel">
            <strong>{{ $t('สวัสดี! น้องนำทางเอง') }}</strong>
            <span>{{ $t('อยากไปเที่ยวไหน ถามน้องได้เลยนะ') }}</span>
          </button>
        </div>
      </Transition>

      <!-- ปุ่มลอย — dock อยู่กับที่เสมอ ใช้วัดว่าทับปุ่มสำคัญของหน้าไหม (ตัวปุ่มขยับ/จางได้ แต่ dock ไม่ขยับ) -->
      <div ref="dock" class="buddy-dock" :class="{ 'is-tucked': tucked }">
        <Transition name="buddy-launcher">
          <button
            v-if="!buddy.open"
            type="button"
            class="buddy-launcher"
            :aria-label="$t('คุยกับน้องนำทาง ผู้ช่วย AI')"
            :aria-hidden="tucked ? 'true' : undefined"
            :tabindex="tucked ? -1 : undefined"
            @click="openPanel"
          >
            <BuddyMascot :size="50" :wave="waving" />
            <span class="buddy-launcher-dot"></span>
          </button>
        </Transition>
      </div>

      <!-- หน้าต่างแชท: มุมขวาล่างบนจอใหญ่ เต็มจอบนมือถือ -->
      <Transition name="buddy-panel">
        <section
          v-if="buddy.open"
          class="buddy-panel"
          role="dialog"
          :aria-label="$t('น้องนำทาง')"
          @keydown.esc="buddy.toggle(false)"
        >
          <BuddyChat :context="context" autofocus @close="buddy.toggle(false)" @navigate="onNavigate" />
        </section>
      </Transition>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useBuddyStore } from '../../stores/buddy';
import { trackEvent } from '../../lib/analytics';
import BuddyMascot from './BuddyMascot.vue';
import BuddyChat from './BuddyChat.vue';

/**
 * น้องนำทาง — ปุ่มลอยมุมขวาล่างทุกหน้าลูกค้า
 *
 * ไม่โผล่บนหน้าที่ต้องโฟกัส (จอง จ่ายเงิน แชท ศูนย์ช่วยเหลือ เข้าสู่ระบบ หน้าทีมงาน)
 * และหน้า /assistant ที่ฝังแชทเต็มหน้าอยู่แล้ว
 */
const HIDDEN_ROUTES = new Set([
  'assistant', 'booking', 'payment', 'extra-payment', 'installment-payment',
  'booking-rentals', 'booking-transfers', 'trip-chat', 'stay-chat', 'support',
  'login', 'register', 'forgot-password', 'reset-password', 'social-callback',
  'qr-login', 'stay-host', 'my-staff-trips', 'my-staff-earnings', 'join-booking',
  'handover-claim',
]);

const PAGE_BY_ROUTE = {
  home: 'home',
  trips: 'trips',
  'trip-calendar': 'trips',
  'trip-finder': 'trips',
  'explore-map': 'trips',
  'trip-detail': 'trip',
  confirmation: 'booking',
  'my-bookings': 'my_bookings',
  stays: 'stays',
  'stay-detail': 'stays',
  'saved-stays': 'stays',
  'van-hire': 'van_hire',
  'van-hire-detail': 'van_hire',
};

const route = useRoute();
const buddy = useBuddyStore();

const visible = computed(() => !HIDDEN_ROUTES.has(route.name) && !route.meta.hideBuddy);

// หน้าทริปบนมือถือมีแถบจองติดขอบล่าง — ยกปุ่มขึ้นเหนือแถบนั้น
const lifted = computed(() => route.name === 'trip-detail');

const context = computed(() => {
  const page = PAGE_BY_ROUTE[route.name] || 'other';
  return {
    page,
    trip_slug: page === 'trip' ? String(route.params.slug || '') : null,
    booking_ref: page === 'booking' ? String(route.params.bookingRef || '') : null,
  };
});

/**
 * หลบปุ่มของหน้า: ปุ่มที่ติด data-buddy-avoid (เช่น "บันทึก QR Code" หน้า confirmation)
 * เลื่อนมาอยู่ใต้ปุ่มลอยเมื่อไหร่ ปุ่มลอยหลบออกไปก่อน แล้วกลับมาเองเมื่อเลื่อนพ้น
 */
const dock = ref(null);
const tucked = ref(false);
const AVOID_GAP = 8;
let overlapFrame = 0;
let mutationObserver = null;

function checkOverlap() {
  overlapFrame = 0;
  const el = dock.value;
  if (!el || buddy.open) { tucked.value = false; return; }
  const r = el.getBoundingClientRect();
  tucked.value = Array.from(document.querySelectorAll('[data-buddy-avoid]')).some((target) => {
    const b = target.getBoundingClientRect();
    if (!b.width || !b.height) return false;
    return b.left < r.right + AVOID_GAP && b.right > r.left - AVOID_GAP
      && b.top < r.bottom + AVOID_GAP && b.bottom > r.top - AVOID_GAP;
  });
}

function scheduleOverlapCheck() {
  if (!overlapFrame) overlapFrame = requestAnimationFrame(checkOverlap);
}

watch([() => route.fullPath, () => buddy.open, visible], () => scheduleOverlapCheck(), { flush: 'post' });

const greetingReady = ref(false);
const waving = ref(false);
const showGreeting = computed(() => greetingReady.value && !buddy.greeted && !buddy.open);
let greetTimer = null;
let hideTimer = null;

const isPhone = () => window.matchMedia?.('(max-width: 639px)').matches;

function openPanel() {
  buddy.toggle(true);
  trackEvent('buddy_open', { page: context.value.page });
}

function onNavigate() {
  // มือถือ: แชทเต็มจอ ต้องปิดให้เห็นหน้าที่กดไป / จอใหญ่: เปิดค้างไว้คุยต่อ
  if (isPhone()) buddy.toggle(false);
}

// เปิดแชทหรือเปลี่ยนหน้าระหว่างเปิด — โหลดคำทักทาย/คำถามแนะนำของหน้านั้น (ไม่เสียค่า AI)
watch([() => buddy.open, context], ([open]) => {
  if (open && visible.value) buddy.loadHello(context.value);
}, { immediate: true });

// มือถือเปิดเต็มจอ — ล็อกหน้าข้างหลังไม่ให้เลื่อน
watch(() => buddy.open && visible.value, (locked) => {
  if (typeof document === 'undefined') return;
  document.documentElement.classList.toggle('buddy-locked', locked && isPhone());
}, { immediate: true });

onMounted(() => {
  window.addEventListener('scroll', scheduleOverlapCheck, { passive: true, capture: true });
  window.addEventListener('resize', scheduleOverlapCheck, { passive: true });
  // หน้าโหลดข้อมูลทีหลัง (ปุ่มโผล่หลังเรียก API) — ตรวจใหม่เมื่อ DOM เปลี่ยน
  if (typeof MutationObserver !== 'undefined') {
    mutationObserver = new MutationObserver(scheduleOverlapCheck);
    mutationObserver.observe(document.body, { childList: true, subtree: true });
  }
  scheduleOverlapCheck();

  if (buddy.greeted) return;
  greetTimer = setTimeout(() => {
    greetingReady.value = true;
    waving.value = true;
    hideTimer = setTimeout(() => {
      if (!buddy.open) buddy.markGreeted();
    }, 14000);
  }, 3500);
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', scheduleOverlapCheck, { capture: true });
  window.removeEventListener('resize', scheduleOverlapCheck);
  mutationObserver?.disconnect();
  if (overlapFrame) cancelAnimationFrame(overlapFrame);
  clearTimeout(greetTimer);
  clearTimeout(hideTimer);
  document.documentElement.classList.remove('buddy-locked');
});
</script>

<style scoped>
.travel-buddy { position: fixed; right: 0; bottom: 0; z-index: 240; pointer-events: none; }
.travel-buddy > * { pointer-events: auto; }

.buddy-dock { position: fixed; right: 20px; bottom: 20px; width: 62px; height: 62px; pointer-events: none !important; }
.buddy-launcher {
  position: relative; pointer-events: auto;
  width: 100%; height: 100%; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  background: radial-gradient(circle at 35% 30%, #FFFFFF 0%, #E6F6EC 60%, #C9EBD7 100%);
  border: 2px solid #fff;
  box-shadow: 0 10px 30px rgba(4, 120, 87, 0.28), 0 2px 6px rgba(13, 43, 30, 0.12);
  transition: transform 0.25s ease, box-shadow 0.25s ease, opacity 0.2s ease;
}
/* ทับปุ่มของหน้าอยู่ — หลบไปทางขวา */
.buddy-dock.is-tucked .buddy-launcher { opacity: 0; transform: translateX(28px) scale(0.6); pointer-events: none; }
.buddy-launcher:hover { transform: translateY(-3px) scale(1.04); box-shadow: 0 16px 36px rgba(4, 120, 87, 0.36), 0 2px 6px rgba(13, 43, 30, 0.12); }
.buddy-launcher-dot {
  position: absolute; right: 3px; top: 4px; width: 11px; height: 11px; border-radius: 50%;
  background: #22C55E; border: 2px solid #fff;
}

.buddy-greet {
  position: fixed; right: 92px; bottom: 30px; max-width: 250px;
  background: #fff; border: 1px solid #E2EDE6; border-radius: 16px 16px 4px 16px;
  box-shadow: 0 12px 32px rgba(13, 43, 30, 0.16);
}
.buddy-greet-body { display: flex; flex-direction: column; gap: 2px; text-align: left; padding: 12px 30px 12px 14px; font-size: 13px; line-height: 1.45; color: #35584A; }
.buddy-greet-body strong { color: var(--color-text-dark); font-size: 14px; }
.buddy-greet-close { position: absolute; right: 6px; top: 6px; width: 24px; height: 24px; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #6B8F7A; }
.buddy-greet-close:hover { background: #F2F7F4; }
.buddy-greet-close .material-symbols-rounded { font-size: 18px; }

.buddy-panel {
  position: fixed; right: 20px; bottom: 20px;
  width: 400px; height: min(660px, calc(100vh - 40px));
  border-radius: 20px; overflow: hidden;
  border: 1px solid #DCE8E0;
  box-shadow: 0 24px 60px rgba(13, 43, 30, 0.24);
  z-index: 260;
}

/* หน้าแรกมีปุ่ม "แชทผ่าน LINE" อยู่ซ้ายมือของปุ่มลอย (HomePage.vue) — บับเบิลทักทายขึ้นไปอยู่เหนือปุ่มนั้น */
.has-side-fab .buddy-greet { bottom: 86px; }

/* หน้าทริปบนมือถือ/แท็บเล็ต: แถบจองสูงราว 72px ชิดขอบล่าง */
@media (max-width: 1023px) {
  .is-lifted .buddy-dock { bottom: calc(88px + env(safe-area-inset-bottom)); }
  .is-lifted .buddy-greet { bottom: calc(102px + env(safe-area-inset-bottom)); }
}

@media (max-width: 639px) {
  .buddy-dock { right: 14px; bottom: calc(14px + env(safe-area-inset-bottom)); width: 54px; height: 54px; }
  .buddy-launcher .buddy-mascot { width: 44px; height: 44px; }
  .buddy-greet { right: 78px; bottom: calc(22px + env(safe-area-inset-bottom)); max-width: calc(100vw - 94px); }
  .has-side-fab .buddy-greet { bottom: calc(74px + env(safe-area-inset-bottom)); }
  .buddy-panel { inset: 0; width: auto; height: 100dvh; border-radius: 0; border: 0; padding-bottom: env(safe-area-inset-bottom); background: #fff; }
}

.buddy-launcher-enter-active, .buddy-launcher-leave-active { transition: opacity 0.2s, transform 0.2s; }
.buddy-launcher-enter-from, .buddy-launcher-leave-to { opacity: 0; transform: scale(0.6); }
.buddy-bubble-enter-active, .buddy-bubble-leave-active { transition: opacity 0.3s, transform 0.3s; }
.buddy-bubble-enter-from, .buddy-bubble-leave-to { opacity: 0; transform: translateY(8px) scale(0.96); }
.buddy-panel-enter-active, .buddy-panel-leave-active { transition: opacity 0.22s ease, transform 0.22s ease; transform-origin: bottom right; }
.buddy-panel-enter-from, .buddy-panel-leave-to { opacity: 0; transform: translateY(16px) scale(0.97); }

@media (prefers-reduced-motion: reduce) {
  .buddy-launcher, .buddy-panel-enter-active, .buddy-panel-leave-active { transition: none; }
}
</style>

<style>
/* ล็อกหน้าข้างหลังตอนแชทเต็มจอบนมือถือ */
html.buddy-locked, html.buddy-locked body { overflow: hidden; }
</style>
