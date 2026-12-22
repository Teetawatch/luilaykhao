<template>
  <div class="min-h-screen flex flex-col" v-if="!isAdminRoute">
    <LanguageSuggestBar />
    <Navbar />
    <SaleCampaignBar />

    <!-- Global Active Booking Banner -->
    <Transition name="booking-banner">
      <div v-if="seatsStore.hasActiveBooking && !isOnActiveBookingPage && !checkingActiveBooking"
        class="sticky z-40 w-full transition-all duration-300 shadow-[0_8px_30px_rgb(0,0,0,0.04)]"
        :style="{ top: 'var(--site-header-h, 64px)' }">
        <div class="bg-white/80 backdrop-blur-md border-b border-gray-200/50">
          <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 md:py-3 flex items-center gap-3">
            <!-- Icon + Status -->
            <div class="w-8 h-8 md:w-9 md:h-9 rounded-2xl flex items-center justify-center shrink-0 shadow-sm border"
              :class="seatsStore.countdownSeconds <= 60 
                ? 'bg-red-50 border-red-100' 
                : seatsStore.countdownSeconds <= 180 
                  ? 'bg-amber-50 border-amber-100' 
                  : 'bg-accent-tint border-accent/15'">
              <span class="material-symbols-rounded text-[18px] md:text-[20px]"
                :class="seatsStore.countdownSeconds <= 60 ? 'text-red-600 animate-pulse' : seatsStore.countdownSeconds <= 180 ? 'text-amber-600' : 'text-accent'"
                style="font-variation-settings:'FILL' 1,'wght' 400">timer</span>
            </div>

            <div class="flex-1 min-w-0">
              <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest leading-none mb-1">{{ $t('รายการจองที่ค้างอยู่') }}</p>
              <p class="text-sm font-bold text-gray-900 truncate leading-tight">{{ seatsStore.activeBookingInfo?.tripTitle || $t('กำลังทำรายการจอง...') }}</p>
            </div>

            <!-- Countdown pill -->
            <div class="shrink-0 flex items-center gap-1.5 px-3 py-1.5 rounded-xl font-black text-xs md:text-sm shadow-sm border transition-all duration-500"
              :class="seatsStore.countdownSeconds <= 60 
                ? 'bg-red-600 text-white border-red-500' 
                : seatsStore.countdownSeconds <= 180 
                  ? 'bg-amber-100 text-amber-700 border-amber-200' 
                  : 'bg-accent text-white border-accent'">
              <span class="material-symbols-rounded text-[14px] md:text-[16px]" :class="seatsStore.countdownSeconds <= 60 ? 'animate-spin-slow' : ''">hourglass_bottom</span>
              <span class="font-heavent tracking-tighter">{{ formattedGlobal }}</span>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center gap-2 shrink-0">
               <!-- Cancel button -->
               <button
                  @click="cancelCurrentBooking"
                  class="flex items-center gap-1.5 px-3 py-1.5 md:px-4 md:py-2 rounded-xl text-xs font-black text-gray-500 hover:text-red-600 hover:bg-red-50 transition-all active:scale-95">
                  <span class="material-symbols-rounded text-[16px] md:text-[18px]">close</span>
                  <span class="hidden md:inline">{{ $t('ยกเลิก') }}</span>
               </button>

              <!-- Go back to booking button (carry region so the session isn't treated as a mismatch) -->
              <router-link
                :to="{ path: `/booking/${seatsStore.activeBookingInfo?.scheduleId}`, query: seatsStore.activeBookingInfo?.region ? { region: seatsStore.activeBookingInfo.region } : {} }"
                class="flex items-center gap-1.5 px-3 py-1.5 md:px-4 md:py-2 rounded-xl text-xs font-black bg-gray-900 text-white hover:bg-black transition-all active:scale-95 shadow-lg shadow-gray-900/10">
                <span class="hidden md:inline">{{ $t('ดำเนินการต่อ') }}</span>
                <span class="material-symbols-rounded text-[16px] md:text-[18px]">arrow_forward</span>
              </router-link>
            </div>
          </div>

          <!-- Progress bar -->
          <div class="h-1 w-full bg-gray-100/50 relative overflow-hidden">
            <div class="h-full transition-all duration-1000 ease-linear shadow-[0_1px_4px_rgba(0,0,0,0.1)]"
              :class="seatsStore.countdownSeconds <= 60 ? 'bg-red-500' : seatsStore.countdownSeconds <= 180 ? 'bg-amber-500' : 'bg-accent-light'"
              :style="{ width: `${seatsStore.countdownProgress * 100}%` }">
            </div>
          </div>
        </div>
      </div>
    </Transition>

    <main class="flex-1">
      <!--
        key ผูกกับ path เพื่อให้เปลี่ยนพารามิเตอร์ในเส้นทางเดียวกัน (เช่นกดทริปใกล้เคียง
        จาก /trips/a ไป /trips/b) สร้างหน้าใหม่จริง ไม่ใช่ใช้ instance เดิมที่ onMounted
        ไม่ทำงานซ้ำ แล้วค้างข้อมูลของทริปเดิมไว้ทั้งหน้า

        ใช้ path ไม่ใช่ fullPath ตั้งใจ — การเปลี่ยน query (เช่น ?schedule=) ต้องไม่รีเซ็ตหน้า
      -->
      <router-view :key="$route.path" />
    </main>
    <Footer />
  </div>
  <router-view v-else />
  <ToastNotification />
  <AuthModal v-if="!isAdminRoute" />
  <UrgentTripsPopup v-if="!isAdminRoute" />
  <CookieConsentBanner v-if="!isAdminRoute" />
  <!-- น้องนำทาง ผู้ช่วย AI ปุ่มลอย (ซ่อนเองบนหน้าจอง/จ่ายเงิน/แชท) -->
  <TravelBuddy v-if="!isAdminRoute" />

  <!-- Wishlist Toast (Teleported to body to avoid transform conflicts) -->
  <Teleport to="body">
    <Transition name="wishlist-toast">
      <div
        v-if="wishlistStore.lastAdded"
        class="fixed bottom-16 left-1/2 z-[300] flex items-center gap-3 bg-white rounded-2xl shadow-2xl border border-gray-200 px-5 py-3.5"
        style="transform: translateX(-50%); min-width: 280px; max-width: 400px;"
      >
        <div class="w-10 h-10 rounded-xl overflow-hidden shrink-0 bg-gray-100">
          <img v-if="wishlistStore.lastAdded.cover_image" :src="wishlistStore.lastAdded.cover_image" class="w-full h-full object-cover" />
          <span v-else class="material-symbols-rounded text-[20px] text-red-400 flex items-center justify-center w-full h-full" style="font-variation-settings:'FILL' 1">favorite</span>
        </div>
        <div class="flex-1 min-w-0">
          <p class="text-[12px] font-bold text-accent">{{ $t('เพิ่มเข้ารายการที่ชอบแล้ว') }}</p>
          <p class="text-[13px] font-bold text-gray-900 truncate">{{ wishlistStore.lastAdded.title || $t('ทริป #{id}', { id: wishlistStore.lastAdded.id }) }}</p>
          <p v-if="wishlistStore.lastAddedAlertOn" class="text-[11px] font-semibold text-gray-500">{{ $t('จะแจ้งเตือนเมื่อเปิดรอบใหม่หรือราคาลด') }}</p>
        </div>
        <span class="material-symbols-rounded text-[22px] text-red-500 shrink-0" style="font-variation-settings:'FILL' 1">favorite</span>
      </div>
    </Transition>
  </Teleport>
  
  <!-- Back to Top Button — แนวเดียวกับปุ่มน้องนำทางด้านล่าง (กึ่งกลาง 51px จากขอบขวา / มือถือ 41px) -->
  <Teleport to="body">
    <Transition name="back-to-top">
      <button
        v-if="showBackToTop && !route.meta.hideBackToTop"
        @click="scrollToTop"
        :class="route.name === 'trip-detail' ? 'max-lg:bottom-44' : ''"
        class="fixed bottom-28 right-[13px] sm:right-[23px] z-[150] w-14 h-14 bg-[var(--color-accent)] text-white rounded-2xl shadow-[0_15px_40px_rgba(45,122,79,0.3)] hover:shadow-[0_20px_50px_rgba(45,122,79,0.5)] hover:bg-[var(--color-primary)] transition-all duration-500 hover:-translate-y-2 group flex items-center justify-center cursor-pointer border border-white/20 backdrop-blur-md"
        aria-label="Back to Top"
      >
        <span class="material-symbols-rounded text-3xl transition-transform duration-500 group-hover:-translate-y-1">arrow_upward</span>
        <div class="absolute inset-0 rounded-2xl border-2 border-white/20 group-hover:scale-110 group-hover:opacity-0 transition-all duration-700"></div>
      </button>
    </Transition>
  </Teleport>
</template>

<script setup>
import { $t, LOCALE, absoluteUrl } from '@/i18n';
import LanguageSuggestBar from './components/LanguageSuggestBar.vue';
import { ref, computed, onMounted, onUnmounted, watch, defineAsyncComponent } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Navbar from './components/Navbar.vue';
import Footer from './components/Footer.vue';
import ToastNotification from './components/ToastNotification.vue';
import AuthModal from './components/auth/AuthModal.vue';
import UrgentTripsPopup from './components/UrgentTripsPopup.vue';
import CookieConsentBanner from './components/CookieConsentBanner.vue';
// โหลดแยกไฟล์ — ปุ่มลอยไม่ต้องถ่วงการเปิดหน้าแรก
const TravelBuddy = defineAsyncComponent(() => import('./components/buddy/TravelBuddy.vue'));
import SaleCampaignBar from './components/SaleCampaignBar.vue';
import { useSeatsStore } from './stores/seats';
import { useBookingStore } from './stores/booking';
import { useWishlistStore } from './stores/wishlist';
import { withLicence } from './lib/licence';
import { useSwal } from './lib/swal';
import { useHead } from '@unhead/vue';
import api from './lib/axios';
import { hasSession } from './lib/authSession';

const route = useRoute();
const router = useRouter();
const isAdminRoute = computed(() => route.path.startsWith('/admin'));
// The global banner is meant for OTHER pages — hide it on the active booking's
// own page (that page shows its own countdown) and on the payment page.
const isOnActiveBookingPage = computed(() => {
  const sid = seatsStore.activeBookingInfo?.scheduleId;
  if (!sid) return false;
  return route.path === `/booking/${sid}` || route.path.startsWith('/payment/');
});
const seatsStore = useSeatsStore();
const bookingStore = useBookingStore();
const wishlistStore = useWishlistStore();
const swal = useSwal();

// og:title / twitter:title — same shape as SeoMeta::assemble() so the card
// doesn't change once Vue boots.
const ogTitle = computed(() => {
  if (!route.meta.title) return '';
  const title = $t(route.meta.title);
  return route.meta.brandFirst ? $t('ลุยเลเขา | {title}', { title }) : $t('{title} | ลุยเลเขา', { title });
});

// meta ที่เซิร์ฟเวอร์ใส่ให้ URL แรกที่เปิด (App\Support\SeoMeta — รูป/คำอธิบายของที่พัก สถานที่ บทความ ฯลฯ)
// unhead เอาแท็กเดิมมาใช้ต่อ (dedupe key) แล้วเขียนค่าใหม่ทับ — เดิมค่าทั่วไปข้างล่างทับรูปและคำอธิบาย
// เฉพาะหน้าของเซิร์ฟเวอร์ทุกหน้าทันทีที่ Vue ขึ้น Google ที่รัน JS จึงเห็น og:image เป็นรูปแชร์กลางทุกหน้า
// ตอนนี้: ยังอยู่ที่ URL แรก = ใช้ค่าของเซิร์ฟเวอร์ ย้ายหน้าแล้วค่อยใช้ค่าทั่วไป (หน้าที่ตั้งเองยังชนะเสมอ)
const SERVER_PATH = typeof window !== 'undefined' ? window.location.pathname : '';
const SERVER_META = (() => {
  if (typeof document === 'undefined') return {};
  const read = (selector) => document.head.querySelector(selector)?.getAttribute('content') || '';
  return {
    description: read('meta[name="description"]'),
    ogTitle: read('meta[property="og:title"]'),
    ogDescription: read('meta[property="og:description"]'),
    ogImage: read('meta[property="og:image"]'),
    twitterTitle: read('meta[name="twitter:title"]'),
    twitterDescription: read('meta[name="twitter:description"]'),
    twitterImage: read('meta[name="twitter:image"]'),
  };
})();
function serverMeta(key) {
  void route.path; // ให้ computed คิดใหม่เมื่อเปลี่ยนหน้า
  return typeof window !== 'undefined' && window.location.pathname === SERVER_PATH ? SERVER_META[key] || '' : '';
}

useHead({
  title: computed(() => $t(route.meta.title) || $t('แพลตฟอร์มจองและจัดทริปเที่ยว ทั้งในไทยและต่างประเทศ เดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว')),
  // หน้าที่ตั้ง meta.brandFirst (หน้าแรก) ขึ้นต้นด้วยชื่อแบรนด์ — ตรงกับ SeoMeta::assemble()
  titleTemplate: (title) => (route.meta.brandFirst ? $t('ลุยเลเขา Luilaykhao | %s') : $t('%s | ลุยเลเขา Luilaykhao')).replace('%s', title),
  link: [
    { rel: 'canonical', href: computed(() => absoluteUrl(route.path)) }
  ],
  meta: [
    // Primary SEO
    { name: 'description', content: computed(() => serverMeta('description') || withLicence(route.meta.description) || $t('ลุยเลเขา แพลตฟอร์มจองและจัดทริปเที่ยวทั่วประเทศไทยและต่างประเทศ บริการเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว ตอบโจทย์คนรักธรรมชาติ จองง่าย ปลอดภัย')) },
    { name: 'robots', content: computed(() => route.meta.robots || 'index, follow, max-image-preview:large, max-snippet:-1') },

    // Open Graph
    { property: 'og:site_name', content: $t('ลุยเลเขา Luilaykhao') },
    { property: 'og:type', content: computed(() => route.meta.ogType || 'website') },
    { property: 'og:locale', content: { en: 'en_US', zh: 'zh_CN' }[LOCALE] || 'th_TH' },
    { property: 'og:url', content: computed(() => absoluteUrl(route.path)) },
    { property: 'og:title', content: computed(() => serverMeta('ogTitle') || ogTitle.value || $t('ลุยเลเขา | จองและจัดทริปเที่ยวในไทยและต่างประเทศ เดินป่า ดำน้ำตื้น เช่ารถตู้')) },
    { property: 'og:description', content: computed(() => serverMeta('ogDescription') || withLicence(route.meta.description) || $t('ลุยเลเขา แพลตฟอร์มจองและจัดทริปเที่ยวทั่วประเทศไทยและต่างประเทศ บริการเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว ตอบโจทย์คนรักธรรมชาติ จองง่าย ปลอดภัย')) },
    { property: 'og:image', content: computed(() => serverMeta('ogImage') || `${window.location.origin}/images/og-share.jpg?v=1`) },
    { property: 'og:image:width', content: '1200' },
    { property: 'og:image:height', content: '630' },
    { property: 'og:image:alt', content: $t('ลุยเลเขา Luilaykhao - แพลตฟอร์มจองทริปท่องเที่ยวในไทยและต่างประเทศ') },

    // Twitter Card
    { name: 'twitter:card', content: 'summary_large_image' },
    { name: 'twitter:title', content: computed(() => serverMeta('twitterTitle') || ogTitle.value || $t('ลุยเลเขา | แพลตฟอร์มจองทริปเที่ยวในไทยและต่างประเทศ')) },
    { name: 'twitter:description', content: computed(() => serverMeta('twitterDescription') || withLicence(route.meta.description) || $t('ลุยเลเขา แพลตฟอร์มจองและจัดทริปเที่ยวทั่วประเทศไทยและต่างประเทศ')) },
    { name: 'twitter:image', content: computed(() => serverMeta('twitterImage') || `${window.location.origin}/images/og-share.jpg?v=1`) },
    { name: 'twitter:image:alt', content: $t('ลุยเลเขา Luilaykhao') }
  ]
});

const formattedGlobal = computed(() => {
  const s = seatsStore.countdownSeconds;
  const m = Math.floor(s / 60);
  const sec = s % 60;
  return `${m}:${sec.toString().padStart(2, '0')}`;
});

async function cancelCurrentBooking() {
  const isConfirmed = await swal.confirm(
    $t('ยกเลิกการจองนี้?'),
    $t('ที่นั่งที่คุณเลือกจะถูกปลดล็อค และข้อมูลที่กรอกไว้จะหายไป'),
    $t('ยืนยันยกเลิก'),
    $t('ไม่ ยกเลิก')
  );

  if (!isConfirmed) return;

  try {
    const bookingRef = seatsStore.activeBookingInfo?.bookingRef;
    if (bookingRef) {
      await bookingStore.cancelBooking(bookingRef, 'ผู้ใช้กดยกเลิกจากแถบแจ้งเตือนส่วนกลาง');
    } else if (seatsStore.activeBookingInfo?.scheduleId) {
      // If only seats are locked but no booking record yet
      await seatsStore.unlockSeats(seatsStore.activeBookingInfo.scheduleId);
    }
    
    seatsStore.clearSelection();
    swal.success($t('ยกเลิกการจองแล้ว'), $t('คุณสามารถเลือกทริปและที่นั่งใหม่ได้ตามต้องการ'));
    
    // Redirect if we are currently on booking/payment pages
    if (route.path.startsWith('/booking/') || route.path.startsWith('/payment/')) {
      router.push('/trips');
    }
  } catch (err) {
    console.error('Cancellation failed:', err);
    // Even if server call fails, we clear local state to avoid getting stuck
    seatsStore.clearSelection();
    router.push('/trips');
  }
}

/*
 * แถบ "รายการจองที่ค้างอยู่" อ่านสถานะจาก sessionStorage ซึ่งล้างได้เฉพาะในหน้าชำระเงินของ SPA
 * แต่การจ่ายผ่านหน้าของ Beam (บัตร/e-Wallet/แอปธนาคาร) จบที่ /payment/return เป็นหน้า Blade
 * แล้วลูกค้ากด "ดูรายละเอียดการจอง" กลับเข้า SPA — สถานะเก่ายังอยู่ แถบจึงขึ้นนับถอยหลังทั้งที่
 * จ่ายแล้ว (และพอหมดเวลาก็ขึ้นว่า "หมดเวลาการจอง") ถามเซิร์ฟเวอร์ก่อนว่ายังรอจ่ายจริงไหม
 */
const checkingActiveBooking = ref(false);

/** ใบจองในเครื่องจ่าย/จบไปแล้ว → ล้างทิ้ง คืน true ถ้าล้าง */
async function dropSettledBooking() {
  const bookingRef = seatsStore.activeBookingInfo?.bookingRef;
  // ยังไม่ล็อกอิน = ถามไม่ได้ (401 จะพาไปหน้าล็อกอิน) ปล่อยไว้ตามเดิม
  if (!bookingRef || !hasSession()) return false;
  try {
    const res = await api.get(`/bookings/${bookingRef}`);
    const booking = res.data?.data;
    // กติกาเดียวกับเส้นตายของหน้าชำระเงิน — ส่งสลิปแล้วก็ไม่ต้องนับถอยหลังแล้ว
    if (booking?.status === 'pending' && !booking.slip_ocr_status) return false;
  } catch (e) {
    // เน็ตสะดุด — ไม่รู้ผล อย่าเพิ่งทิ้ง (404/403 = ใบนี้ไม่ใช่ของเราแล้ว ทิ้งได้)
    if (![403, 404].includes(e?.response?.status)) return false;
  }
  if (seatsStore.activeBookingInfo?.bookingRef === bookingRef) seatsStore.clearSelection();
  return true;
}

async function checkActiveBooking() {
  if (!seatsStore.activeBookingInfo?.bookingRef) return;
  checkingActiveBooking.value = true;
  try {
    await dropSettledBooking();
  } finally {
    checkingActiveBooking.value = false;
  }
}

// มาถึงหน้ายืนยันของใบนี้แล้ว = จบขั้นจ่ายเงิน (หน้านั้นบอกสถานะเอง) ไม่ต้องรอถามเซิร์ฟเวอร์
watch(() => route.path, (path) => {
  const bookingRef = seatsStore.activeBookingInfo?.bookingRef;
  if (bookingRef && path === `/confirmation/${bookingRef}`) seatsStore.clearSelection();
}, { immediate: true });

async function handleGlobalExpiry() {
  const isOnBookingPage = route.path.startsWith('/booking/');
  const isOnPaymentPage = route.path.startsWith('/payment/');
  if (isOnBookingPage || isOnPaymentPage) return; // These pages handle their own expiry
  // จ่ายผ่าน Beam แล้วแต่เครื่องยังไม่รู้ — เงียบ ๆ ล้างทิ้ง ไม่ขึ้นว่าหมดเวลา
  if (await dropSettledBooking()) return;
  // Read the minutes BEFORE clearing — clearSelection wipes activeBookingInfo
  const minutes = seatsStore.bookingTotalMinutes;
  seatsStore.clearSelection();
  swal.error(
    $t('หมดเวลาการจองแล้ว!'),
    $t('เวลา {minutes} นาทีสำหรับการจองหมดลงแล้ว ที่นั่งที่ล็อคไว้ถูกปลดล็อคแล้ว กรุณาเริ่มต้นการจองใหม่', { minutes })
  ).then(() => {
    router.push('/trips');
  });
}

const showBackToTop = ref(false);
const isScrolled = ref(false);

const handleScroll = () => {
  showBackToTop.value = window.scrollY > 400;
  isScrolled.value = window.scrollY > 20;
};

const scrollToTop = () => {
  window.scrollTo({
    top: 0,
    behavior: 'smooth'
  });
};

onMounted(() => {
  seatsStore.restoreCountdown();
  seatsStore.onExpire(handleGlobalExpiry);
  checkActiveBooking();
  window.addEventListener('scroll', handleScroll);
});

onUnmounted(() => {
  seatsStore.offExpire(handleGlobalExpiry);
  window.removeEventListener('scroll', handleScroll);
});
</script>

<style scoped>
/* Wishlist toast */
.wishlist-toast-enter-active,
.wishlist-toast-leave-active {
  transition: opacity 0.3s ease, transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.wishlist-toast-enter-from {
  opacity: 0;
  transform: translateX(-50%) translateY(20px) scale(0.9);
}
.wishlist-toast-enter-to {
  opacity: 1;
  transform: translateX(-50%) translateY(0) scale(1);
}
.wishlist-toast-leave-from {
  opacity: 1;
  transform: translateX(-50%) translateY(0) scale(1);
}
.wishlist-toast-leave-to {
  opacity: 0;
  transform: translateX(-50%) translateY(20px) scale(0.9);
}

.booking-banner-enter-active,
.booking-banner-leave-active {
  transition: all 0.3s ease;
  overflow: hidden;
}
.booking-banner-enter-from,
.booking-banner-leave-to {
  opacity: 0;
  max-height: 0;
  transform: translateY(-8px);
}
.booking-banner-enter-to,
.booking-banner-leave-from {
  opacity: 1;
  max-height: 80px;
  transform: translateY(0);
}

/* Back to Top Transition */
.back-to-top-enter-active,
.back-to-top-leave-active {
  transition: all 0.5s cubic-bezier(0.16, 1, 0.3, 1);
}
.back-to-top-enter-from,
.back-to-top-leave-to {
  opacity: 0;
  transform: translateY(20px) scale(0.8);
}
</style>
