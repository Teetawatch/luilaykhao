import { nextTick } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { useAuthModal } from '../stores/authModal';
import { pageView } from '../lib/analytics';
import { rememberPartnerCode, reportPartnerClick } from '../lib/partnerRef';
import { safeRedirect } from '../lib/safeRedirect';
import { ROUTER_BASE, localePath } from '../i18n';

// Home stays eagerly bundled so the most common landing renders without a
// second round-trip. Every other page is lazy-loaded (route-level code
// splitting) so a first-time visitor no longer downloads the entire admin
// panel + all customer pages up front.
import HomePage from '../pages/HomePage.vue';

const routes = [
  // ── Public / Customer Routes ──
  {
    path: '/',
    name: 'home',
    component: HomePage,
    meta: {
      title: 'จองทริปเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว ทั่วไทยและต่างประเทศ',
      // ชื่อแบรนด์ขึ้นก่อน (config/seo.php 'brand_first') — การ์ดลิงก์ตัดท้ายชื่อทิ้ง
      brandFirst: true,
      description: 'ลุยเลเขา แพลตฟอร์มจองและจัดทริปเที่ยวทั่วประเทศไทยและต่างประเทศ บริการเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว ตอบโจทย์คนรักธรรมชาติ จองง่าย ปลอดภัย ใบอนุญาตนำเที่ยว :licence',
      ogType: 'website'
    }
  },
  {
    path: '/trips',
    name: 'trips',
    component: () => import('../pages/TripsPage.vue'),
    meta: {
      title: 'ค้นหาทริปทั้งหมด | เดินป่า ดำน้ำตื้น เช่ารถตู้',
      description: 'รวมทริปท่องเที่ยวทั่วประเทศไทยและต่างประเทศ ทริปเดินป่าภูกระดึง ภูสอยดาว เขาช้างเผือก ทริปเทรกกิ้งต่างประเทศ ทริปดำน้ำตื้นดูปะการัง และบริการเช่ารถตู้นำเที่ยว VIP พร้อมคนขับ จองออนไลน์ได้เลย',
      ogType: 'website'
    }
  },
  {
    path: '/find',
    name: 'trip-finder',
    component: () => import('../pages/TripFinderPage.vue'),
    meta: {
      title: 'ค้นหาทริปที่ใช่ | ตอบไม่กี่ข้อ เจอทริปที่ชอบ',
      description: 'ตอบคำถามสั้นๆ เรื่องประเภทกิจกรรม ระดับความท้าทาย และจำนวนวัน แล้วให้เราแนะนำทริปที่ใช่สำหรับคุณ',
      ogType: 'website'
    }
  },
  {
    path: '/assistant',
    name: 'assistant',
    component: () => import('../pages/AssistantPage.vue'),
    meta: {
      title: 'ถามน้องนำทาง | ผู้ช่วย AI วางทริปลุยเลเขา',
      description: 'บอกงบ จำนวนวัน และระดับที่ไหว แล้วให้ผู้ช่วยหาทริปที่เปิดจองอยู่จริงมาให้',
      ogType: 'website'
    }
  },
  {
    // ปฏิทินทริป — หน้าที่ทีมงานส่งลิงก์ให้ลูกค้าเวลาถามว่า "เดือนหน้ามีทริปอะไร"
    // หัวเรื่องจริงตั้งในหน้าเอง (useHead) เพราะเปลี่ยนตามเดือนที่เปิดดู
    path: '/calendar/:month?',
    name: 'trip-calendar',
    component: () => import('../pages/TripCalendarPage.vue'),
    meta: {
      title: 'ปฏิทินทริป | เดือนนี้เดือนหน้ามีทริปอะไรบ้าง',
      description: 'ดูทุกรอบเดินทางของลุยเลเขาในเดือนนี้และเดือนหน้า พร้อมราคา ที่นั่งที่เหลือ และทริปไฟไหม้ที่ใกล้ออกเดินทาง จองออนไลน์ได้เลย',
      ogType: 'website'
    }
  },
  {
    path: '/explore',
    name: 'explore-map',
    component: () => import('../pages/ExploreMapPage.vue'),
    meta: {
      title: 'สำรวจทริปบนแผนที่ | ดูว่าทริปไหนอยู่ตรงไหนของไทย',
      description: 'เลือกทริปจากตำแหน่งจริงบนแผนที่ประเทศไทย กรองตามภูมิภาค ระดับความยาก และเดือนที่อยากไป',
      ogType: 'website'
    }
  },
  {
    path: '/trips/:slug',
    name: 'trip-detail',
    component: () => import('../pages/TripDetailPage.vue'),
    meta: {
      ogType: 'product'
    }
  },
  { path: '/booking/:scheduleId', name: 'booking', component: () => import('../pages/BookingPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  // NOTE: /payment/return ไม่ได้อยู่ที่นี่ — เป็นหน้า Blade (PaymentReturnController)
  // ที่ routes/web.php จับไว้ก่อน catch-all ของ SPA เพราะธนาคารเด้งกลับมาแบบโหลดหน้าใหม่
  // และบางเบราว์เซอร์บนมือถือกลับมาโดยไม่มี session เดิม
  { path: '/payment/:bookingRef', name: 'payment', component: () => import('../pages/PaymentPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/confirmation/:bookingRef', name: 'confirmation', component: () => import('../pages/ConfirmationPage.vue'), meta: { robots: 'noindex, nofollow' } },
  { path: '/login', name: 'login', component: () => import('../pages/LoginPage.vue'), meta: { title: 'เข้าสู่ระบบ', description: 'เข้าสู่ระบบลุยเลเขา เพื่อจองทริปเดินป่า ดำน้ำตื้น และเช่ารถตู้นำเที่ยว', robots: 'noindex, follow' } },
  { path: '/register', name: 'register', component: () => import('../pages/LoginPage.vue'), meta: { title: 'สมัครสมาชิก', description: 'สมัครสมาชิกลุยเลเขา เพื่อรับสิทธิพิเศษและจองทริปได้ง่ายขึ้น', robots: 'noindex, follow' } },
  { path: '/forgot-password', name: 'forgot-password', component: () => import('../pages/ForgotPasswordPage.vue'), meta: { title: 'ลืมรหัสผ่าน', description: 'ขอลิงก์ตั้งรหัสผ่านใหม่สำหรับบัญชีลุยเลเขา', robots: 'noindex, follow' } },
  // noindex + the token in the query string: this URL is personal to one inbox.
  { path: '/reset-password', name: 'reset-password', component: () => import('../pages/ResetPasswordPage.vue'), meta: { title: 'ตั้งรหัสผ่านใหม่', robots: 'noindex, nofollow' } },
  { path: '/my-bookings', name: 'my-bookings', component: () => import('../pages/MyBookingsPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  // ยอดเพิ่มเติมบนใบที่ยืนยันแล้ว (ค่าทำ Border Pass ที่เพิ่มทีหลัง, ค่าเช่าที่สั่งเพิ่ม) และเช่าอุปกรณ์เพิ่มหลังจอง
  { path: '/extra-payment/:bookingRef', name: 'extra-payment', component: () => import('../pages/ExtraPaymentPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/booking-rentals/:bookingRef', name: 'booking-rentals', component: () => import('../pages/BookingRentalsPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/booking-transfers/:bookingRef', name: 'booking-transfers', component: () => import('../pages/BookingTransfersPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/installment-payment/:bookingRef', name: 'installment-payment', component: () => import('../pages/InstallmentPaymentPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/chat/schedule/:scheduleId', name: 'trip-chat', component: () => import('../pages/TripChatPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/my-reviews', name: 'my-reviews', component: () => import('../pages/MyReviewsPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/my-staff-earnings', name: 'my-staff-earnings', component: () => import('../pages/MyStaffEarningsPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/my-staff-trips', name: 'my-staff-trips', component: () => import('../pages/MyStaffTripsPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/loyalty', name: 'loyalty', component: () => import('../pages/LoyaltyPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/referral', name: 'referral', component: () => import('../pages/ReferralPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  // ร่วมงานกับเรา — อ่านได้ทุกคน ส่งใบสมัครต้องเข้าสู่ระบบ (หน้าเปิดหน้าต่างเข้าสู่ระบบเอง)
  { path: '/join-team', name: 'join-team', component: () => import('../pages/JoinTeamPage.vue'), meta: { title: 'ร่วมงานกับเรา', description: 'สมัครเป็นสตาฟฟรีแลนซ์ของลุยเลเขา พาลูกทริปเดินป่า ขึ้นดอย ลงทะเล ในวันที่คุณสะดวก' } },
  { path: '/creator', name: 'creator', component: () => import('../pages/CreatorPage.vue'), meta: { title: 'ครีเอเตอร์ เล่าทริป', description: 'เล่าทริปที่อยากแนะนำ ได้โบนัสและค่าคอมมิชชันจริง ไม่ต้องเคยไปกับเราก็สมัครได้' } },
  // ไม่ต้องล็อกอิน: คนที่ยังไม่เป็นพาร์ทเนอร์เห็นหน้าชวนสมัคร (ลิงก์นี้แชร์ไปชวนคนได้)
  { path: '/partner', name: 'partner', component: () => import('../pages/PartnerLandingPage.vue'), meta: { title: 'พาร์ทเนอร์ช่วยขาย', description: 'แชร์ลิงก์ทริปของลุยเลเขา ลูกค้าจองและจ่ายกับเราโดยตรง คุณได้ค่าคอมมิชชันเมื่อเขาเดินทางจริง สมัครฟรี' } },
  // ศูนย์พาร์ทเนอร์ — แท็บ ภาพรวม (ไม่มี :tab) · links · earnings · account
  { path: '/partner/dashboard/:tab(links|earnings|account)?', name: 'partner-center', component: () => import('../pages/PartnerCenterPage.vue'), meta: { title: 'ศูนย์พาร์ทเนอร์', requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/notifications', name: 'notifications', component: () => import('../pages/NotificationsPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  {
    path: '/about',
    name: 'about',
    component: () => import('../pages/AboutPage.vue'),
    meta: {
      title: 'เกี่ยวกับเรา',
      description: 'ทำความรู้จักกับลุยเลเขา ทีมงานผู้อยู่เบื้องหลังการจัดทริปเที่ยวทั่วไทยและต่างประเทศ เดินป่า ดำน้ำตื้น เช่ารถตู้ ที่ใส่ใจในทุกรายละเอียด ใบอนุญาตนำเที่ยว :licence นำเที่ยวได้ทั้งในและต่างประเทศ',
      ogType: 'website'
    }
  },
  {
    path: '/goal',
    name: 'goal',
    component: () => import('../pages/GoalPage.vue'),
    meta: {
      title: 'จุดมุ่งหมายของเรา',
      description: 'เป้าหมายของลุยเลเขาคือการทำให้ทุกคนออกไปเที่ยวธรรมชาติได้ง่ายขึ้น ปลอดภัย และมีความสุขในทุกการเดินทาง',
      ogType: 'website'
    }
  },
  {
    path: '/problem',
    name: 'problem',
    component: () => import('../pages/ProblemPage.vue'),
    meta: {
      title: 'แจ้งปัญหาการใช้งาน',
      description: 'แจ้งปัญหาเกี่ยวกับการจองทริป การชำระเงิน หรือการใช้งานเว็บไซต์ลุยเลเขา ทีมงานพร้อมช่วยเหลือ',
      robots: 'noindex, follow'
    }
  },
  {
    path: '/privacy',
    name: 'privacy',
    component: () => import('../pages/PrivacyPage.vue'),
    meta: {
      title: 'นโยบายความเป็นส่วนตัว',
      description: 'นโยบายความเป็นส่วนตัวของลุยเลเขา เราให้ความสำคัญกับการปกป้องข้อมูลส่วนบุคคลของผู้ใช้งานทุกท่าน'
    }
  },
  {
    path: '/terms',
    name: 'terms',
    component: () => import('../pages/TermsPage.vue'),
    meta: {
      title: 'เงื่อนไขการให้บริการ',
      description: 'เงื่อนไขการให้บริการของลุยเลเขา ข้อกำหนดการจองทริป การยกเลิก การคืนเงิน และข้อตกลงในการใช้บริการ'
    }
  },
  {
    path: '/reviews',
    name: 'reviews',
    component: () => import('../pages/ReviewsPage.vue'),
    meta: {
      title: 'รีวิวจากนักเดินทาง',
      description: 'อ่านรีวิวจากนักเดินทางที่เคยไปทริปกับลุยเลเขา ประสบการณ์จริงจากผู้ใช้งาน ทริปเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว',
      ogType: 'website'
    }
  },
  {
    path: '/gallery',
    name: 'gallery',
    component: () => import('../pages/GalleryPage.vue'),
    meta: {
      title: 'รูปจากคนที่ไปมาแล้ว | ลุยเลเขา',
      description: 'รูปที่ผู้ร่วมทริปถ่ายเองและแนบมากับรีวิว ทั้งเดินป่า ดำน้ำตื้น และทริปธรรมชาติทั่วไทย ไม่ผ่านการคัดของทีมงาน',
      ogType: 'website'
    }
  },
  {
    path: '/how-to-book',
    name: 'how-to-book',
    component: () => import('../pages/BookingGuidePage.vue'),
    meta: {
      title: 'วิธีการจองทริป',
      description: 'คู่มือวิธีการจองทริปกับลุยเลเขา ขั้นตอนง่ายๆ เลือกทริป เลือกวัน จ่ายเงิน รอรับการยืนยัน พร้อมชำระผ่าน PromptPay',
      ogType: 'article'
    }
  },
  {
    path: '/faq',
    name: 'faq',
    component: () => import('../pages/FAQPage.vue'),
    meta: {
      title: 'คำถามที่พบบ่อย (FAQ)',
      description: 'รวมคำถามที่พบบ่อยเกี่ยวกับการจองทริปลุยเลเขา การยกเลิก การคืนเงิน สิ่งที่ต้องเตรียม ความปลอดภัย และอื่นๆ',
      ogType: 'article'
    }
  },
  {
    path: '/contact',
    name: 'contact',
    component: () => import('../pages/ContactPage.vue'),
    meta: {
      title: 'ติดต่อเรา',
      description: 'ติดต่อลุยเลเขา สอบถามเรื่องจองทริปเดินป่า ดำน้ำตื้น เช่ารถตู้ โทร :phone LINE :line อีเมล :email',
      ogType: 'website'
    }
  },
  // ── สถานที่ + ฤดูกาล + คู่มือ (เนื้อหา ไม่ใช่หน้าขาย) ──
  {
    path: '/places',
    name: 'places',
    component: () => import('../pages/PlacesPage.vue'),
    meta: {
      title: 'สถานที่ธรรมชาติในไทย | ภูเขา เกาะ อุทยาน',
      description: 'ข้อมูลภูเขา เกาะ น้ำตก และอุทยานทั่วไทย ความสูง ระยะเดิน ระดับความยาก ช่วงที่ควรไปและช่วงที่ปิด อ่านได้แม้ยังไม่มีรอบเปิดจอง',
      ogType: 'website'
    }
  },
  {
    path: '/places/:slug',
    name: 'place-detail',
    component: () => import('../pages/PlaceDetailPage.vue'),
    meta: { ogType: 'article' }
  },
  // ── ที่พักชุมชน ──
  {
    path: '/stays',
    name: 'stays',
    component: () => import('../pages/StaysPage.vue'),
    meta: {
      title: 'ที่พักชุมชนใกล้ทริป | โฮมสเตย์ จองคืนก่อนหรือหลังทริป',
      description: 'จองโฮมสเตย์และที่พักชุมชนใกล้ทริปเดินป่าและธรรมชาติ ดูห้องว่างและราคาจริง จองคืนก่อนหรือหลังทริปได้ในที่เดียว',
      ogType: 'website'
    }
  },
  // ที่พักที่กดหัวใจไว้ + ตารางเทียบ — ต้องมาก่อน /stays/:slug
  {
    path: '/stays/saved',
    name: 'saved-stays',
    component: () => import('../pages/SavedStaysPage.vue'),
    meta: { requiresAuth: true, title: 'ที่พักที่บันทึกไว้', robots: 'noindex, nofollow' }
  },
  {
    path: '/stays/bookings/:ref/refund',
    name: 'stay-refund',
    component: () => import('../pages/StayRefundPage.vue'),
    meta: { requiresAuth: true, title: 'ติดตามการคืนเงิน', robots: 'noindex, nofollow' }
  },
  {
    path: '/stays/bookings/:ref',
    name: 'stay-booking',
    component: () => import('../pages/StayBookingPage.vue'),
    meta: { requiresAuth: true, title: 'ใบจองที่พัก', robots: 'noindex, nofollow' }
  },
  {
    path: '/stays/:slug/chat',
    name: 'stay-chat',
    component: () => import('../pages/StayChatPage.vue'),
    meta: { requiresAuth: true, title: 'แชทกับที่พัก', robots: 'noindex, nofollow' }
  },
  {
    path: '/stays/:slug',
    name: 'stay-detail',
    component: () => import('../pages/StayDetailPage.vue'),
    meta: { ogType: 'article' }
  },
  // ── เหมารถตู้พร้อมคนขับรายวัน ──
  {
    path: '/van-hire',
    name: 'van-hire',
    component: () => import('../pages/VanHirePage.vue'),
    meta: {
      title: 'เหมารถตู้พร้อมคนขับรายวัน | รถและคนขับมีใบอนุญาต',
      description: 'เหมารถตู้ทั้งคันพร้อมคนขับเป็นรายวัน รถและคนขับมีใบอนุญาตขนส่งและประกันครบ ส่งคำขอก่อน ทีมงานยืนยันรถว่างและราคาแล้วค่อยจ่าย',
      ogType: 'website'
    }
  },
  {
    path: '/van-hire/:id(\\d+)',
    name: 'van-hire-detail',
    component: () => import('../pages/VanHireDetailPage.vue'),
    meta: { title: 'เหมารถตู้พร้อมคนขับ', ogType: 'article' }
  },
  {
    path: '/van-hire/bookings/:ref',
    name: 'van-hire-booking',
    component: () => import('../pages/VanHireBookingPage.vue'),
    meta: { requiresAuth: true, title: 'ใบเหมารถตู้', robots: 'noindex, nofollow' }
  },
  // ใบจองที่พักรวมอยู่ใน "การจองของฉัน" แล้ว — ลิงก์เก่า (อีเมล/บุ๊กมาร์ก) พาไปที่ประเภทที่พัก
  { path: '/my-stays', name: 'my-stays', redirect: { path: '/my-bookings', query: { kind: 'stay' } }, meta: { requiresAuth: true, title: 'ที่พักของฉัน', robots: 'noindex, nofollow' } },
  // หน้าของเจ้าของที่พัก — ลิงก์ลับที่ทีมงานส่งให้ทาง LINE ไม่ต้องล็อกอิน
  { path: '/host/:token', name: 'stay-host', component: () => import('../pages/StayHostPage.vue'), meta: { title: 'จัดการที่พัก', robots: 'noindex, nofollow' } },
  {
    path: '/seasons',
    name: 'seasons',
    component: () => import('../pages/SeasonsPage.vue'),
    meta: {
      title: 'เดือนไหนไปไหนดี | ปฏิทินธรรมชาติไทยทั้งปี',
      description: 'ปฏิทิน 12 เดือนของธรรมชาติไทย เดือนนี้ที่ไหนอยู่ในช่วงพีค ที่ไหนปิดฟื้นฟู ใช้วางแผนเที่ยวล่วงหน้าได้ทั้งปี',
      ogType: 'article'
    }
  },
  {
    path: '/difficulty',
    name: 'difficulty',
    component: () => import('../pages/DifficultyPage.vue'),
    meta: {
      title: 'ระดับความยากเดินป่าหมายถึงอะไร',
      description: 'อธิบายเกณฑ์ระดับความยากของทริปเดินป่า สายชิล ปานกลาง สายโหด ต่างกันยังไง ใช้ระยะทางและความสูงที่ต้องไต่เท่าไหร่ และจะรู้ได้ยังไงว่าเราไหว',
      ogType: 'article'
    }
  },
  {
    path: '/checklist',
    name: 'checklist',
    component: () => import('../pages/ChecklistPage.vue'),
    meta: {
      title: 'เช็คลิสต์ของที่ต้องเตรียม | เดินป่า ทะเล แคมป์ปิ้ง',
      description: 'เช็คลิสต์อุปกรณ์เดินป่า ดำน้ำตื้น และแคมป์ปิ้ง แยกตามฤดูและจำนวนวัน ติ๊กได้ ปรินต์ได้ ใช้ฟรีแม้ไม่ได้จองทริปกับเรา',
      ogType: 'article'
    }
  },
  {
    path: '/feed',
    name: 'feed',
    component: () => import('../pages/FeedPage.vue'),
    meta: {
      title: 'ฟีดจากนักเดินทาง | รูปและเรื่องเล่าจากนักเดินทางและครีเอเตอร์',
      description: 'รูปและเรื่องเล่าที่นักเดินทางและครีเอเตอร์โพสต์เอง ไม่ผ่านการคัดของทีมงาน ดูบรรยากาศก่อนตัดสินใจ',
      ogType: 'website'
    }
  },
  {
    // โพสต์/เรื่องเล่าเดี่ยว — ปลายทางของลิงก์ที่แชร์ (og ทำฝั่งเซิร์ฟเวอร์ใน SeoMeta)
    path: '/feed/:id(\\d+)',
    name: 'feed-post',
    component: () => import('../pages/FeedPostPage.vue'),
    meta: {
      ogType: 'article'
    }
  },

  // ── ของสะสม/สถิติส่วนตัว ──
  { path: '/passport', name: 'passport', component: () => import('../pages/PassportPage.vue'), meta: { requiresAuth: true, title: 'สมุดสะสมการเดินทาง', robots: 'noindex, nofollow' } },
  { path: '/my-tracks', name: 'my-tracks', component: () => import('../pages/MyTracksPage.vue'), meta: { requiresAuth: true, title: 'บันทึกการเดินของฉัน', robots: 'noindex, nofollow' } },
  { path: '/recap/:ref', name: 'recap', component: () => import('../pages/RecapPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },

  // ── ไปด้วยกัน (group plans) ──
  { path: '/group-plans', name: 'group-plans', component: () => import('../pages/MyGroupPlansPage.vue'), meta: { requiresAuth: true, title: 'กลุ่มไปด้วยกัน', robots: 'noindex, nofollow' } },
  { path: '/group/:code', name: 'group-plan', component: () => import('../pages/GroupPlanPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  // ปลายทางของลิงก์ "เชิญเพื่อนร่วมทริป" ที่แอปแชร์ออกไป (url('/join/{token}'))
  // requiresAuth พาไปล็อกอินแล้วเด้งกลับมาที่ลิงก์เดิมเอง
  { path: '/join/:token', name: 'join-booking', component: () => import('../pages/JoinBookingPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  // รับของขวัญทริปบนเว็บ — ปลายทางของปุ่มในหน้า /gift/{code} (Blade) และเมนูบัญชี
  { path: '/gifts/claim/:code?', name: 'gift-claim', component: () => import('../pages/GiftClaimPage.vue'), meta: { requiresAuth: true, title: 'รับของขวัญ', robots: 'noindex, nofollow' } },
  // ปลายทางของลิงก์ "ส่งต่อที่นั่ง" (url('/handover/{token}')) — ล็อกอินก่อน ระบบเด้งกลับมาที่ลิงก์เดิมผ่าน ?redirect
  { path: '/handover/:token', name: 'handover-claim', component: () => import('../pages/HandoverClaimPage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },

  { path: '/profile', name: 'profile', component: () => import('../pages/ProfilePage.vue'), meta: { requiresAuth: true, robots: 'noindex, nofollow' } },
  { path: '/support', name: 'support', component: () => import('../pages/SupportPage.vue'), meta: { requiresAuth: true, title: 'ศูนย์ช่วยเหลือ', robots: 'noindex, nofollow' } },
  { path: '/qr-login/:id', name: 'qr-login', component: () => import('../pages/QrLoginLandingPage.vue'), meta: { title: 'เข้าสู่ระบบบนคอมพิวเตอร์', robots: 'noindex, nofollow' } },
  { path: '/auth/social/callback', name: 'social-callback', component: () => import('../pages/SocialCallbackPage.vue'), meta: { robots: 'noindex, nofollow' } },



  // ── Admin Routes ──
  {
    path: '/admin',
    component: () => import('../components/AdminLayout.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, robots: 'noindex, nofollow' },
    children: [
      { path: '', name: 'admin-dashboard', component: () => import('../pages/admin/DashboardPage.vue') },
      { path: 'trips', name: 'admin-trips', component: () => import('../pages/admin/TripsPage.vue') },
      { path: 'trips/create', name: 'admin-trip-create', component: () => import('../pages/admin/TripEditPage.vue') },
      { path: 'trips/:id/edit', name: 'admin-trip-edit', component: () => import('../pages/admin/TripEditPage.vue') },
      { path: 'van-trips', name: 'admin-van-trips', component: () => import('../pages/admin/VanTripsPage.vue') },
      // เดิม "เพิ่มบริการรถตู้" เปิดฟอร์มสร้างทริป — บริการรถตู้จริงอยู่ที่รถรับส่ง/เหมารถตู้แล้ว ลิงก์เก่าพาไปที่ถูก
      { path: 'van-trips/create', redirect: { name: 'admin-van-trips' } },
      { path: 'van-trips/:id/edit', redirect: (to) => ({ name: 'admin-trip-edit', params: { id: to.params.id } }) },
      { path: 'schedules', name: 'admin-schedules', component: () => import('../pages/admin/SchedulesPage.vue') },
      { path: 'price-sheet', name: 'admin-price-sheet', component: () => import('../pages/admin/PriceSheetPage.vue') },
      { path: 'manual-booking', name: 'admin-manual-booking', component: () => import('../pages/admin/ManualBookingPage.vue') },
      // ปุ่มหลักของแต่ละการ์ดอยู่ขวามือ ปุ่มกลับขึ้นบนลอยทับพอดีบนมือถือ
      { path: 'intakes', name: 'admin-intakes', component: () => import('../pages/admin/IntakesPage.vue'), meta: { hideBackToTop: true } },
      { path: 'bookings', name: 'admin-bookings', component: () => import('../pages/admin/BookingsPage.vue') },
      { path: 'installments', name: 'admin-installments', component: () => import('../pages/admin/InstallmentsPage.vue') },
      { path: 'vehicles', name: 'admin-vehicles', component: () => import('../pages/admin/VehiclesPage.vue') },
      { path: 'drivers', name: 'admin-drivers', component: () => import('../pages/admin/DriversPage.vue') },
      { path: 'users', name: 'admin-users', component: () => import('../pages/admin/UsersPage.vue') },
      { path: 'staff-assignments', name: 'admin-staff-assignments', component: () => import('../pages/admin/StaffAssignmentsPage.vue') },
      { path: 'staff-applications', name: 'admin-staff-applications', component: () => import('../pages/admin/StaffApplicationsPage.vue') },
      { path: 'staff-jobs', name: 'admin-staff-jobs', component: () => import('../pages/admin/StaffJobsPage.vue') },
      { path: 'staff-pay', name: 'admin-staff-pay', component: () => import('../pages/admin/StaffPayPage.vue') },
      { path: 'calendar', name: 'admin-calendar', component: () => import('../pages/admin/CalendarPage.vue') },
      { path: 'customers', name: 'admin-customers', component: () => import('../pages/admin/CustomersPage.vue') },
      { path: 'birthdate-followup', name: 'admin-birthdate-followup', component: () => import('../pages/admin/BirthdateFollowupPage.vue') },
      { path: 'passport-followup', name: 'admin-passport-followup', component: () => import('../pages/admin/PassportFollowupPage.vue') },
      { path: 'travel-prep', name: 'admin-travel-prep', component: () => import('../pages/admin/TravelPrepPage.vue') },
      { path: 'maintenance', name: 'admin-maintenance', component: () => import('../pages/admin/MaintenancePage.vue') },
      { path: 'reports', name: 'admin-reports', component: () => import('../pages/admin/ReportsPage.vue') },
      { path: 'finance', name: 'admin-finance', component: () => import('../pages/admin/ProfitPage.vue') },
      { path: 'onsite-money', name: 'admin-onsite-money', component: () => import('../pages/admin/OnsiteMoneyPage.vue') },
      { path: 'boarding-payments', name: 'admin-boarding-payments', component: () => import('../pages/admin/BoardingPaymentsPage.vue') },
      { path: 'check-in', name: 'admin-checkin', component: () => import('../pages/admin/CheckInPage.vue') },
      { path: 'chat', name: 'admin-chat', component: () => import('../pages/admin/ChatPage.vue') },
      { path: 'support', name: 'admin-support', component: () => import('../pages/admin/SupportPage.vue') },
      { path: 'announcements', name: 'admin-announcements', component: () => import('../pages/admin/AnnouncementsPage.vue') },
      { path: 'itinerary', name: 'admin-itinerary', component: () => import('../pages/admin/ItineraryPage.vue') },
      { path: 'rooms', name: 'admin-rooms', component: () => import('../pages/admin/RoomsPage.vue') },
      { path: 'lost-items', name: 'admin-lost-items', component: () => import('../pages/admin/LostItemsPage.vue') },
      { path: 'gift-vouchers', name: 'admin-gift-vouchers', component: () => import('../pages/admin/GiftVouchersPage.vue') },
      { path: 'partners', name: 'admin-partners', component: () => import('../pages/admin/PartnersPage.vue') },
      { path: 'charter-requests', name: 'admin-charter-requests', component: () => import('../pages/admin/CharterRequestsPage.vue') },
      { path: 'incidents', name: 'admin-incidents', component: () => import('../pages/admin/IncidentsPage.vue') },
      { path: 'sos', name: 'admin-sos', component: () => import('../pages/admin/SosPage.vue') },
      { path: 'action-queue', name: 'admin-action-queue', component: () => import('../pages/admin/ActionQueuePage.vue') },
      { path: 'broadcasts', name: 'admin-broadcasts', component: () => import('../pages/admin/BroadcastPage.vue') },
      { path: 'rentals', name: 'admin-rentals', component: () => import('../pages/admin/RentalsPage.vue') },
      { path: 'rental-orders', name: 'admin-rental-orders', component: () => import('../pages/admin/RentalOrdersPage.vue') },
      { path: 'transfers', name: 'admin-transfers', component: () => import('../pages/admin/TransfersPage.vue') },
      { path: 'van-hires', name: 'admin-van-hires', component: () => import('../pages/admin/VanHiresPage.vue') },
      { path: 'shopping', name: 'admin-shopping', component: () => import('../pages/admin/ShoppingPage.vue') },
      { path: 'staff-reviews', name: 'admin-staff-reviews', component: () => import('../pages/admin/StaffReviewsPage.vue') },
      { path: 'settings', name: 'admin-settings', component: () => import('../pages/admin/SettingsPage.vue') },
      { path: 'reviews', name: 'admin-reviews', component: () => import('../pages/admin/ReviewsPage.vue') },
      { path: 'trip-posts', name: 'admin-trip-posts', component: () => import('../pages/admin/TripPostsModerationPage.vue') },
      { path: 'content-reports', name: 'admin-content-reports', component: () => import('../pages/admin/ContentReportsPage.vue') },
      { path: 'loyalty', name: 'admin-loyalty', component: () => import('../pages/admin/LoyaltyPage.vue') },
      { path: 'analytics', name: 'admin-analytics', component: () => import('../pages/admin/AnalyticsPage.vue') },
      { path: 'tracking', name: 'admin-tracking', component: () => import('../pages/admin/TrackingPage.vue') },
      { path: 'categories', name: 'admin-categories', component: () => import('../pages/admin/CategoriesPage.vue') },
      { path: 'trip-collections', name: 'admin-trip-collections', component: () => import('../pages/admin/TripCollectionsPage.vue') },
      { path: 'national-parks', name: 'admin-national-parks', component: () => import('../pages/admin/NationalParksPage.vue') },
      { path: 'pickup-vehicles', name: 'admin-pickup-vehicles', component: () => import('../pages/admin/PickupVehiclesPage.vue') },
      { path: 'inquiries', name: 'admin-inquiries', component: () => import('../pages/admin/InquiriesPage.vue') },
      { path: 'promotions', name: 'admin-promotions', component: () => import('../pages/admin/PromotionsPage.vue') },
      { path: 'urgent-popup', name: 'admin-urgent-popup', component: () => import('../pages/admin/UrgentPopupPage.vue') },
      { path: 'sale-campaigns', name: 'admin-sale-campaigns', component: () => import('../pages/admin/SaleCampaignsPage.vue') },
      { path: 'schedule-overview', name: 'admin-schedule-overview', component: () => import('../pages/admin/ScheduleOverviewPage.vue') },
      { path: 'at-risk', name: 'admin-at-risk', component: () => import('../pages/admin/AtRiskSchedulesPage.vue') },
      { path: 'underfilled-emails', name: 'admin-underfilled-emails', component: () => import('../pages/admin/UnderfilledEmailsPage.vue') },
      { path: 'postponed', name: 'admin-postponed', component: () => import('../pages/admin/PostponedBookingsPage.vue') },
      { path: 'flexi-price', name: 'admin-flexi-price', component: () => import('../pages/admin/FlexiPricePage.vue') },
      { path: 'hero-slides', name: 'admin-hero-slides', component: () => import('../pages/admin/HeroSlidesPage.vue') },
      { path: 'stickers', name: 'admin-stickers', component: () => import('../pages/admin/StickersPage.vue') },
      { path: 'party-games', name: 'admin-party-games', component: () => import('../pages/admin/PartyGamesPage.vue') },
      // ตัววางช่องมีปุ่มเลขหน้าของตัวเอง ปุ่มเลื่อนขึ้นบนของทั้งเว็บจะไปบังแผงขวาที่ลอยอยู่
      { path: 'permit-forms', name: 'admin-permit-forms', component: () => import('../pages/admin/PermitFormsPage.vue'), meta: { hideBackToTop: true } },
      { path: 'gallery', name: 'admin-gallery', component: () => import('../pages/admin/GalleryPage.vue') },
      { path: 'schedule-photos', name: 'admin-schedule-photos', component: () => import('../pages/admin/SchedulePhotosPage.vue') },
      { path: 'places', name: 'admin-places', component: () => import('../pages/admin/PlacesPage.vue') },
      { path: 'stays', name: 'admin-stays', component: () => import('../pages/admin/StaysPage.vue') },
      { path: 'stay-bookings', name: 'admin-stay-bookings', component: () => import('../pages/admin/StayBookingsPage.vue') },
      { path: 'content', name: 'admin-content', component: () => import('../pages/admin/ContentPagesPage.vue') },
      { path: 'content/:key', name: 'admin-content-edit', component: () => import('../pages/admin/ContentEditPage.vue') },
      { path: 'articles', name: 'admin-articles', component: () => import('../pages/admin/ArticlesPage.vue') },
      { path: 'articles/create', name: 'admin-article-create', component: () => import('../pages/admin/ArticleEditPage.vue') },
      { path: 'articles/:id/edit', name: 'admin-article-edit', component: () => import('../pages/admin/ArticleEditPage.vue') },
    ],

  },
];

const router = createRouter({
  // หน้าอังกฤษใช้ base /en — ลิงก์ภายในทุกตัวจึงอยู่ใต้ /en ต่อเอง (ดู i18n/index.js)
  history: createWebHistory(ROUTER_BASE),
  routes,
  scrollBehavior() {
    return { top: 0 };
  },
});

// หน้าที่เปิดหน้าต่างเข้าสู่ระบบทับได้ — ต้องเป็นการกดจากในเว็บ (ไม่ใช่โหลดหน้าแรก)
// และหน้าเดิมต้องดูได้โดยไม่ล็อกอิน: ออกจากระบบในหน้าโปรไฟล์/หลังบ้านแล้วพาไป /login
// ต้องได้หน้าเต็ม ไม่ใช่หน้าต่างลอยทับหน้าที่ไม่มีสิทธิ์ดูแล้ว
const AUTH_FLOW_PAGES = ['login', 'register', 'social-callback', 'forgot-password', 'reset-password'];

function opensAuthModal(from) {
  if (!from.matched.length) return false;
  if (AUTH_FLOW_PAGES.includes(from.name)) return false;
  if (from.meta.requiresAuth || from.meta.requiresAdmin || from.path.startsWith('/admin')) return false;

  return true;
}

router.beforeEach((to, from, next) => {
  const auth = useAuthStore();

  // ลิงก์ของพาร์ทเนอร์ช่วยขาย — จำไว้ก่อนเรื่องอื่น (เด้งไปล็อกอินแล้วก็ยังไม่หาย)
  // + นับว่ามีคนกดลิงก์จริง (?pl= = ลิงก์ติดตามที่พาร์ทเนอร์ทำแยกตามที่โพสต์)
  if (to.query.partner) {
    const link = to.query.pl ? String(to.query.pl) : null;
    rememberPartnerCode(String(to.query.partner), 'link', link);
    reportPartnerClick(String(to.query.partner), link);
  }

  // กดเข้าสู่ระบบ/สมัคร หรือไปหน้าที่ต้องล็อกอินจากในเว็บ = เด้งหน้าต่างทับหน้าเดิม
  // ไม่เปลี่ยนหน้า เปิดลิงก์ตรง (อีเมล, LINE, รีเฟรช) ยังได้หน้า /login เต็มแบบเดิม
  if (!auth.isLoggedIn && opensAuthModal(from)) {
    if (to.name === 'login' || to.name === 'register') {
      useAuthModal().show({ mode: to.name, redirect: safeRedirect(to.query.redirect) });
      next(false);
      return;
    }
    if (to.meta.requiresAuth) {
      useAuthModal().show({ redirect: to.fullPath });
      next(false);
      return;
    }
  }

  if (to.meta.requiresAuth && !auth.isLoggedIn) {
    next({ name: 'login', query: { redirect: to.fullPath } });
    return;
  }

  if (to.meta.requiresAdmin) {
    const userRoles = auth.user?.roles?.map(r => typeof r === 'string' ? r : r.name) || [];
    if (!userRoles.includes('admin') && !userRoles.includes('operator')) {
      next({ name: 'home' });
      return;
    }
  }

  next();
});

// A single-page app navigates without ever reloading the document, so nothing
// tells GA4 the page changed — every route change has to be reported by hand.
// Sent from afterEach so the title the page set is already in place, and only
// for customer-facing routes: /admin traffic is staff at work, not a funnel.
router.afterEach((to) => {
  if (to.path.startsWith('/admin')) return;

  nextTick(() => pageView(localePath(to.fullPath), document.title));
});

export default router;
