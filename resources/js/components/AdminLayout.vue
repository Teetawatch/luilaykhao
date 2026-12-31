<template>
  <div class="admin-layout" :class="{ 'is-mobile': isMobile }">
    <!-- มือถือ/แท็บเล็ตแนวตั้ง: เมนูเป็นลิ้นชักทับเนื้อหา แตะพื้นหลังเพื่อปิด -->
    <div v-if="isMobile && mobileNavOpen" class="sidebar-backdrop" @click="mobileNavOpen = false"></div>

    <!-- Sidebar -->
    <aside class="admin-sidebar" :class="{ collapsed: sidebarCollapsed, open: mobileNavOpen }">
      <div class="sidebar-header flex flex-col items-center">
        <img src="/images/logo.png?v=2" alt="TrailDive" class="w-18 h-18 object-contain" />
        <span v-if="!sidebarCollapsed" class="brand-subtitle mt-1">แผงควบคุมระบบ</span>
        <button v-if="isMobile" class="drawer-close" @click="mobileNavOpen = false" aria-label="ปิดเมนู">
          <i class="fas fa-times"></i>
        </button>
      </div>

      <nav class="sidebar-nav">
        <div v-for="group in visibleGroups" :key="group.id" class="nav-group">
          <div 
            class="group-header" 
            :class="{ active: group.isOpen }"
            @click="toggleGroup(group.id)"
          >
            <div class="group-title-wrapper">
              <i :class="group.icon"></i>
              <span v-if="!sidebarCollapsed">{{ group.label }}</span>
              <!-- กลุ่มที่พับอยู่ซ่อนตัวเลขของเมนูย่อย — งานที่พักค้างต้องเห็นแม้ไม่ได้กางกลุ่ม -->
              <span v-if="group.id === 'stays' && !group.isOpen && !sidebarCollapsed && stayAttentionCount"
                class="nav-badge calm">{{ stayAttentionCount }}</span>
            </div>
            <i 
              v-if="!sidebarCollapsed" 
              class="fas fa-chevron-right chevron" 
              :class="{ rotated: group.isOpen }"
            ></i>
          </div>
          
          <div v-show="group.isOpen && !sidebarCollapsed" class="group-items">
            <router-link
              v-for="item in group.items"
              :key="item.to"
              :to="item.to"
              class="nav-item sub-item"
              :class="{ active: item.to === '/admin' ? $route.path === '/admin' : $route.path.startsWith(item.to) }"
            >
              <i :class="item.icon"></i>
              <span>{{ item.label }}</span>
              <span v-if="item.badge === 'sos' && sosCount" class="nav-badge">{{ sosCount }}</span>
              <span v-if="item.badge === 'intake' && intakeCount" class="nav-badge calm">{{ intakeCount }}</span>
              <span v-if="item.badge === 'stays' && stayAttentionCount" class="nav-badge calm">{{ stayAttentionCount }}</span>
              <span v-if="item.badge === 'finance' && financeOverdueCount" class="nav-badge calm">{{ financeOverdueCount }}</span>
              <span v-if="item.badge === 'tracking' && trackingAttentionCount" class="nav-badge">{{ trackingAttentionCount }}</span>
              <span v-if="item.badge === 'staffApps' && staffApplicationCount" class="nav-badge calm">{{ staffApplicationCount }}</span>
              <span v-if="item.badge === 'partnerApps' && partnerApplicationCount" class="nav-badge calm">{{ partnerApplicationCount }}</span>
              <span v-if="item.badge === 'staffJobs' && staffJobCount" class="nav-badge calm">{{ staffJobCount }}</span>
              <span v-if="item.badge === 'staffPay' && staffPayCount" class="nav-badge calm">{{ staffPayCount }}</span>
              <span v-if="item.badge === 'reviews' && reviewPendingCount" class="nav-badge calm">{{ reviewPendingCount }}</span>
              <span v-if="item.badge === 'transfers' && transferCount" class="nav-badge calm">{{ transferCount }}</span>
              <span v-if="item.badge === 'vanHires' && vanHireCount" class="nav-badge calm">{{ vanHireCount }}</span>
              <span v-if="item.badge === 'boardingPay' && boardingPayCount" class="nav-badge">{{ boardingPayCount }}</span>
            </router-link>
          </div>

          <!-- Mini menu for collapsed sidebar -->
          <div v-if="sidebarCollapsed" class="collapsed-group-items">
             <router-link
              v-for="item in group.items"
              :key="item.to"
              :to="item.to"
              class="nav-item collapsed-sub-item"
              :title="item.label"
              :class="{ active: item.to === '/admin' ? $route.path === '/admin' : $route.path.startsWith(item.to) }"
            >
              <i :class="item.icon"></i>
              <span v-if="item.badge === 'sos' && sosCount" class="nav-badge collapsed-badge">{{ sosCount }}</span>
              <span v-if="item.badge === 'intake' && intakeCount" class="nav-badge calm collapsed-badge">{{ intakeCount }}</span>
              <span v-if="item.badge === 'stays' && stayAttentionCount" class="nav-badge calm collapsed-badge">{{ stayAttentionCount }}</span>
              <span v-if="item.badge === 'finance' && financeOverdueCount" class="nav-badge calm collapsed-badge">{{ financeOverdueCount }}</span>
              <span v-if="item.badge === 'tracking' && trackingAttentionCount" class="nav-badge collapsed-badge">{{ trackingAttentionCount }}</span>
              <span v-if="item.badge === 'staffApps' && staffApplicationCount" class="nav-badge calm collapsed-badge">{{ staffApplicationCount }}</span>
              <span v-if="item.badge === 'partnerApps' && partnerApplicationCount" class="nav-badge calm collapsed-badge">{{ partnerApplicationCount }}</span>
              <span v-if="item.badge === 'staffJobs' && staffJobCount" class="nav-badge calm collapsed-badge">{{ staffJobCount }}</span>
              <span v-if="item.badge === 'staffPay' && staffPayCount" class="nav-badge calm collapsed-badge">{{ staffPayCount }}</span>
              <span v-if="item.badge === 'reviews' && reviewPendingCount" class="nav-badge calm collapsed-badge">{{ reviewPendingCount }}</span>
              <span v-if="item.badge === 'transfers' && transferCount" class="nav-badge calm collapsed-badge">{{ transferCount }}</span>
              <span v-if="item.badge === 'vanHires' && vanHireCount" class="nav-badge calm collapsed-badge">{{ vanHireCount }}</span>
              <span v-if="item.badge === 'boardingPay' && boardingPayCount" class="nav-badge collapsed-badge">{{ boardingPayCount }}</span>
            </router-link>
          </div>
        </div>
      </nav>

      <div class="sidebar-footer">
        <router-link to="/" class="nav-item back-link">
          <i class="fas fa-arrow-left"></i>
          <span v-if="!sidebarCollapsed">กลับหน้าเว็บไซต์</span>
        </router-link>
      </div>
    </aside>

    <!-- Main Content -->
    <div class="admin-main" :class="{ expanded: sidebarCollapsed }">
      <!-- Top Bar -->
      <header class="admin-topbar">
        <div class="topbar-left">
          <button class="toggle-btn" @click="toggleSidebar" aria-label="เมนู">
            <i class="fas fa-bars"></i>
            <!-- เมนูซ่อนอยู่บนมือถือ — ป้ายแดงบนเมนูจะไม่มีใครเห็น จึงยกจุดแดงมาไว้ที่ปุ่มแทน -->
            <span v-if="isMobile && hasMenuAlert" class="toggle-dot" :class="{ pulse: sosCount > 0 }"></span>
          </button>
          <span v-if="isMobile && currentPageLabel" class="topbar-title">{{ currentPageLabel }}</span>
        </div>

        <div class="topbar-right">
          <div class="admin-user">
            <div class="user-avatar">
              {{ auth.userName?.charAt(0)?.toUpperCase() || 'A' }}
            </div>
            <div class="user-info" v-if="!isMobile">
              <span class="user-name">{{ auth.userName }}</span>
              <span class="user-role">Admin</span>
            </div>
          </div>
          <button class="logout-btn" @click="handleLogout" title="ออกจากระบบ">
            <i class="fas fa-sign-out-alt"></i>
          </button>
        </div>
      </header>

      <!-- Page Content -->
      <main class="admin-content">
        <router-view />
      </main>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import api from '../lib/axios';
import { ensureStylesheet, PLAYFAIR_CSS } from '../lib/fonts';
import { whenVisible } from '../lib/visibility';

// ชื่อแบรนด์บนแถบแอดมินใช้ Playfair — โหลดเฉพาะหลังบ้าน ไม่ให้ลูกค้าทุกคนต้องโหลด
ensureStylesheet(PLAYFAIR_CSS);

const router = useRouter();
const auth = useAuthStore();
const sidebarCollapsed = ref(false);

// ต่ำกว่า 1024px (มือถือ, แท็บเล็ตแนวตั้ง) เมนูข้างกินจอเกินไป — เปลี่ยนเป็นลิ้นชัก
// ที่ซ่อนไว้แล้วเปิดจากปุ่มแฮมเบอร์เกอร์แทน
const MOBILE_QUERY = '(max-width: 1023.98px)';
const mobileMql = typeof window !== 'undefined' ? window.matchMedia(MOBILE_QUERY) : null;
const isMobile = ref(mobileMql?.matches ?? false);
const mobileNavOpen = ref(false);

const onMobileChange = (e) => {
  isMobile.value = e.matches;
  if (!e.matches) mobileNavOpen.value = false;
};

const toggleSidebar = () => {
  if (isMobile.value) {
    mobileNavOpen.value = !mobileNavOpen.value;
  } else {
    sidebarCollapsed.value = !sidebarCollapsed.value;
  }
};

const onKeydown = (e) => {
  if (e.key === 'Escape' && mobileNavOpen.value) mobileNavOpen.value = false;
};

// ลิ้นชักเปิดอยู่ = หน้าข้างหลังต้องไม่เลื่อนตามนิ้ว
watch(mobileNavOpen, (open) => {
  document.body.style.overflow = open ? 'hidden' : '';
});

// จำนวนเคส SOS ที่ยังไม่ปิด — ติดไว้บนเมนูเพื่อให้เห็นได้จากทุกหน้าในหลังบ้าน
// ไม่ใช่เฉพาะตอนเปิดหน้า SOS ค้างไว้
const sosCount = ref(0);
let sosTimer = null;

const loadSosCount = async () => {
  try {
    const res = await api.get('/admin/sos/active-count');
    sosCount.value = res.data.data.count || 0;
  } catch {
    // เน็ตสะดุด/สิทธิ์ไม่พอ — ไม่ต้องรบกวนผู้ใช้ รอบหน้าค่อยลองใหม่
  }
};

// จำนวนลูกค้าที่กรอกข้อมูลผ่านลิงก์เข้ามาแล้วยังไม่ได้เปิดการจองให้
// ไม่เร่งด่วนเท่า SOS จึงถามถี่น้อยกว่ากันมาก
const intakeCount = ref(0);
let intakeTimer = null;

const loadIntakeCount = async () => {
  try {
    const res = await api.get('/admin/intakes/summary');
    intakeCount.value = res.data.data.new_count || 0;
  } catch {
    // เน็ตสะดุด/สิทธิ์ไม่พอ — ไม่ต้องรบกวนผู้ใช้ รอบหน้าค่อยลองใหม่
  }
};

// ใบสมัครสตาฟฟรีแลนซ์ที่รอพิจารณา + สตาฟที่ขอรับงานจากกระดานงานแล้วรอยืนยัน
// ไม่เร่งด่วนระดับนาที — ถามทุก 5 นาทีพอ
const staffApplicationCount = ref(0);
const staffJobCount = ref(0);
// ค่าตอบแทนสตาฟ: รายการรออนุมัติ + คนที่ถึงกำหนดจ่าย
const staffPayCount = ref(0);
// รีวิวที่รอแอดมินอนุมัติก่อนแสดง (โหมดอนุมัติรีวิวใน /admin/settings) — ถามพร้อมกันทุก 5 นาที
const reviewPendingCount = ref(0);
// รถรับส่งที่ลูกค้าจ่ายแล้วแต่ยังไม่ได้จัดรถ (ยังไม่ถึงวัน)
const transferCount = ref(0);
// เหมารถตู้: คำขอรอยืนยัน + สลิปรอตรวจ + จ่ายแล้วยังไม่จัดรถ + เงินคืนรอโอน
const vanHireCount = ref(0);
// ใบสมัครพาร์ทเนอร์ช่วยขายที่รอพิจารณา
const partnerApplicationCount = ref(0);
let staffApplicationTimer = null;

const loadStaffApplicationCount = async () => {
  const [apps, jobs, pay, reviews, transfers, vanHires, partnerApps] = await Promise.allSettled([
    api.get('/admin/staff-applications/summary'),
    api.get('/admin/staff-jobs/summary'),
    api.get('/admin/staff-pay/summary'),
    api.get('/admin/reviews/summary'),
    api.get('/admin/transfers/summary'),
    api.get('/admin/van-hires/summary'),
    api.get('/admin/partner-applications/summary'),
  ]);
  // เน็ตสะดุด/สิทธิ์ไม่พอ — รอบหน้าค่อยลองใหม่
  if (apps.status === 'fulfilled') staffApplicationCount.value = apps.value.data.data.pending || 0;
  if (jobs.status === 'fulfilled') staffJobCount.value = jobs.value.data.data.pending || 0;
  if (pay.status === 'fulfilled') staffPayCount.value = pay.value.data.data.attention || 0;
  if (reviews.status === 'fulfilled') reviewPendingCount.value = reviews.value.data.data.pending || 0;
  if (transfers.status === 'fulfilled') transferCount.value = transfers.value.data.data.unassigned || 0;
  if (vanHires.status === 'fulfilled') vanHireCount.value = vanHires.value.data.data.attention || 0;
  // ใบสมัครที่รอตรวจ + คำขอถอนเงินที่รอโอน
  if (partnerApps.status === 'fulfilled') partnerApplicationCount.value = (partnerApps.value.data.data.pending || 0) + (partnerApps.value.data.data.withdrawals || 0) + (partnerApps.value.data.data.review || 0);
};

// งานที่พักที่รอทีมงาน: คำขอรอยืนยันห้อง + สลิปรอตรวจ + เงินคืนรอโอน — คำขอแบบส่งคำขอ
// ลูกค้ารอคำตอบอยู่ ถ้าไม่มีใครเห็นจะหมดเวลาเองใน 48 ชม.
const stayAttentionCount = ref(0);
let stayTimer = null;

const loadStayAttention = async () => {
  try {
    const res = await api.get('/admin/stay-bookings/summary');
    stayAttentionCount.value = res.data.data.attention || 0;
  } catch {
    // เน็ตสะดุด/สิทธิ์ไม่พอ — รอบหน้าค่อยลองใหม่
  }
};

/**
 * เมนูที่ต้องมีสิทธิ์การเงินถึงจะเห็น — ตัวเลขกำไร/ต้นทุนของบริษัท
 * ฝั่งเซิร์ฟเวอร์กันด้วย middleware อยู่แล้ว ตรงนี้แค่ไม่โชว์ลิงก์ที่กดไปก็ 403
 */
const canSeeFinance = computed(() => {
  const roles = auth.user?.roles || [];
  return roles.includes('admin') || roles.includes('finance');
});

const visibleGroups = computed(() => menuGroups.value
  .map(group => ({ ...group, items: group.items.filter(item => !item.finance || canSeeFinance.value) }))
  .filter(group => group.items.length > 0));

// รอบที่เดินทางจบแล้วแต่ยังไม่ปิดงบ — ค้างไว้ต้องเห็นจากทุกหน้า ไม่ใช่เห็นตอน
// บังเอิญเปิดหน้าบัญชี ขยับช้าเป็นวัน ๆ จึงถามถี่น้อยกว่างานอื่น
const financeOverdueCount = ref(0);
let financeTimer = null;

const loadFinanceOverdueCount = async () => {
  if (!canSeeFinance.value) return;
  try {
    const res = await api.get('/admin/finance/overdue-count');
    financeOverdueCount.value = res.data.data.count || 0;
  } catch {
    // สิทธิ์ไม่พอ/เน็ตสะดุด — เงียบไว้ รอบหน้าค่อยลองใหม่
  }
};

// สตาฟขอให้ลูกค้าที่ยังค้างชำระขึ้นรถ — ยืนรอคำตอบอยู่ข้างรถ จึงถามถี่
const boardingPayCount = ref(0);
let boardingPayTimer = null;

const loadBoardingPayCount = async () => {
  try {
    const res = await api.get('/admin/boarding-payments/summary');
    boardingPayCount.value = res.data.data.attention || 0;
  } catch {
    // เน็ตสะดุด/สิทธิ์ไม่พอ — รอบหน้าค่อยลองใหม่
  }
};

// รถที่ออกไปแล้วแต่ลูกค้ามองไม่เห็นตำแหน่ง (สตาฟยังไม่เปิดแชร์/แชร์หลุด) — คนที่
// ออฟฟิศต้องโทรตามระหว่างที่รถยังวิ่งเก็บคนอยู่ ไม่ใช่มารู้ตอนลูกค้าโทรมาถาม
const trackingAttentionCount = ref(0);
let trackingTimer = null;

const loadTrackingAttention = async () => {
  try {
    const res = await api.get('/admin/tracking/sharing');
    const rows = res.data.data || [];
    trackingAttentionCount.value = rows.filter(r => r.needs_attention).length;
  } catch {
    // เน็ตสะดุด/สิทธิ์ไม่พอ — เงียบไว้ รอบหน้าค่อยลองใหม่
  }
};

const menuGroups = ref([
  {
    id: 'main',
    label: 'หน้าหลัก',
    icon: 'fas fa-home',
    items: [
      { to: '/admin', icon: 'fas fa-tachometer-alt', label: 'แดชบอร์ด' },
      { to: '/admin/action-queue', icon: 'fas fa-list-check', label: 'สิ่งที่รอคุณ' },
      { to: '/admin/analytics', icon: 'fas fa-chart-area', label: 'Analytics' },
      { to: '/admin/reports', icon: 'fas fa-chart-line', label: 'รายงาน' },
      { to: '/admin/finance', icon: 'fas fa-money-bill-wave', label: 'บัญชีทริป', finance: true, badge: 'finance' },
      { to: '/admin/onsite-money', icon: 'fas fa-wallet', label: 'เงินหน้างาน', finance: true },
      { to: '/admin/staff-pay', icon: 'fas fa-hand-holding-dollar', label: 'ค่าตอบแทนสตาฟ', finance: true, badge: 'staffPay' },
    ],
    isOpen: true
  },
  {
    id: 'trips',
    label: 'จัดการทริป',
    icon: 'fas fa-map-marked-alt',
    items: [
      { to: '/admin/schedule-overview', icon: 'fas fa-th-list', label: 'ตารางที่นั่งว่าง' },
      { to: '/admin/trips', icon: 'fas fa-route', label: 'ทริปทั้งหมด' },
      { to: '/admin/schedules', icon: 'fas fa-calendar-alt', label: 'รอบเดินทาง' },
      { to: '/admin/price-sheet', icon: 'fas fa-tag', label: 'ราคาทริป' },
      { to: '/admin/at-risk', icon: 'fas fa-triangle-exclamation', label: 'รอบเสี่ยงไม่ออก' },
      { to: '/admin/underfilled-emails', icon: 'fas fa-envelope-circle-check', label: 'หลักฐานแจ้งคนไม่ครบ' },
      { to: '/admin/postponed', icon: 'fas fa-calendar-xmark', label: 'ลูกค้าที่ถูกเลื่อนรอบ' },
      { to: '/admin/flexi-price', icon: 'fas fa-people-arrows', label: 'Flexi-Price ไปต่อ' },
      { to: '/admin/calendar', icon: 'fas fa-calendar', label: 'ปฏิทินทริป' },
      { to: '/admin/categories', icon: 'fas fa-tags', label: 'หมวดหมู่กิจกรรม' },
      { to: '/admin/trip-collections', icon: 'fas fa-layer-group', label: 'คอลเลกชันทริปพิเศษ' },
      { to: '/admin/national-parks', icon: 'fas fa-stamp', label: 'สมุดตราอุทยาน' },
    ],
    isOpen: false
  },
  {
    id: 'bookings',
    label: 'การจองและลูกค้า',
    icon: 'fas fa-ticket-alt',
    items: [
      { to: '/admin/intakes', icon: 'fas fa-address-card', label: 'ข้อมูลลูกค้าจากลิงก์', badge: 'intake' },
      { to: '/admin/manual-booking', icon: 'fas fa-headset', label: 'จองแทนลูกค้า' },
      { to: '/admin/charter-requests', icon: 'fas fa-people-group', label: 'คำขอเหมาทริป' },
      { to: '/admin/bookings', icon: 'fas fa-ticket-alt', label: 'การจอง' },
      { to: '/admin/installments', icon: 'fas fa-calendar-check', label: 'ผ่อนชำระ' },
      { to: '/admin/boarding-payments', icon: 'fas fa-hand-holding-dollar', label: 'ค้างชำระก่อนขึ้นรถ', badge: 'boardingPay' },
      { to: '/admin/customers', icon: 'fas fa-user-friends', label: 'จัดการลูกค้า' },
      { to: '/admin/birthdate-followup', icon: 'fas fa-birthday-cake', label: 'ตามเก็บวันเกิด' },
      { to: '/admin/passport-followup', icon: 'fas fa-passport', label: 'ตามเก็บพาสปอร์ต' },
      { to: '/admin/travel-prep', icon: 'fas fa-plane-departure', label: 'เตรียมบิน' },
      { to: '/admin/reviews', icon: 'fas fa-star', label: 'รีวิวจากลูกค้า', badge: 'reviews' },
      { to: '/admin/trip-posts', icon: 'fas fa-images', label: 'ฟีดนักเดินทาง' },
      { to: '/admin/content-reports', icon: 'fas fa-flag', label: 'เนื้อหาที่ถูกรายงาน' },
      { to: '/admin/inquiries', icon: 'fas fa-envelope', label: 'ข้อความติดต่อ' },
    ],
    isOpen: false
  },
  {
    id: 'stays',
    label: 'ที่พักชุมชน',
    icon: 'fas fa-house-chimney',
    items: [
      { to: '/admin/stay-bookings', icon: 'fas fa-bed', label: 'ใบจองที่พัก', badge: 'stays' },
      { to: '/admin/stays', icon: 'fas fa-house-chimney', label: 'ที่พักและห้อง' },
    ],
    isOpen: false
  },
  {
    id: 'transport',
    label: 'ขนส่งและรถตู้',
    icon: 'fas fa-shuttle-van',
    items: [
      { to: '/admin/van-trips', icon: 'fas fa-shuttle-van', label: 'บริการรถตู้' },
      { to: '/admin/transfers', icon: 'fas fa-plane-arrival', label: 'รถรับส่ง (สนามบิน/โรงแรม)', badge: 'transfers' },
      { to: '/admin/van-hires', icon: 'fas fa-route', label: 'เหมารถตู้รายวัน', badge: 'vanHires' },
      { to: '/admin/vehicles', icon: 'fas fa-car', label: 'จัดการยานพาหนะ' },
      { to: '/admin/drivers', icon: 'fas fa-id-card', label: 'ทะเบียนคนขับ' },
      { to: '/admin/pickup-vehicles', icon: 'fas fa-car-side', label: 'รถรับ-ส่งจุดรับ' },
      { to: '/admin/tracking', icon: 'fas fa-map-marker-alt', label: 'ติดตามรถ GPS', badge: 'tracking' },
      { to: '/admin/maintenance', icon: 'fas fa-tools', label: 'ประวัติบำรุงรักษา' },
    ],
    isOpen: false
  },
  {
    id: 'marketing',
    label: 'การตลาด',
    icon: 'fas fa-bullhorn',
    items: [
      { to: '/admin/broadcasts', icon: 'fas fa-bullhorn', label: 'ส่งข้อความถึงลูกค้า' },
      { to: '/admin/articles', icon: 'fas fa-pen-nib', label: 'บทความ/บล็อก' },
      { to: '/admin/content', icon: 'fas fa-file-lines', label: 'เนื้อหาหน้าเว็บ' },
      { to: '/admin/places', icon: 'fas fa-mountain', label: 'สถานที่/ฤดูกาล' },
      { to: '/admin/promotions', icon: 'fas fa-percent', label: 'โปรโมชั่น/ส่วนลด' },
      { to: '/admin/sale-campaigns', icon: 'fas fa-calendar-day', label: 'แคมเปญวันพิเศษ (9.9)' },
      { to: '/admin/urgent-popup', icon: 'fas fa-fire', label: 'ป๊อปอัพทริปด่วน' },
      { to: '/admin/loyalty', icon: 'fas fa-coins', label: 'ระบบสะสมแต้ม' },
      { to: '/admin/gift-vouchers', icon: 'fas fa-gift', label: 'บัตรของขวัญ' },
      { to: '/admin/partners', icon: 'fas fa-handshake', label: 'พาร์ทเนอร์ช่วยขาย', badge: 'partnerApps' },
    ],
    isOpen: false
  },
  {
    id: 'operations',
    label: 'ปฏิบัติงาน',
    icon: 'fas fa-clipboard-check',
    items: [
      { to: '/admin/sos', icon: 'fas fa-tower-broadcast', label: 'ศูนย์เฝ้าระวัง SOS', badge: 'sos' },
      { to: '/admin/check-in', icon: 'fas fa-qrcode', label: 'เช็คอิน QR' },
      { to: '/admin/incidents', icon: 'fas fa-triangle-exclamation', label: 'แจ้งเหตุ/อุบัติเหตุ' },
      { to: '/admin/rentals', icon: 'fas fa-suitcase-rolling', label: 'อุปกรณ์เช่าที่ต้องเตรียม' },
      { to: '/admin/rental-orders', icon: 'fas fa-cart-plus', label: 'เช่าอุปกรณ์เพิ่มในแอป' },
      { to: '/admin/permit-forms', icon: 'fas fa-file-signature', label: 'แบบฟอร์มอุทยาน' },
      { to: '/admin/shopping', icon: 'fas fa-cart-shopping', label: 'ของที่ต้องซื้อก่อนออกทริป' },
      { to: '/admin/staff-assignments', icon: 'fas fa-user-check', label: 'มอบหมายสตาฟ' },
      { to: '/admin/staff-applications', icon: 'fas fa-id-card-clip', label: 'ใบสมัครสตาฟ', badge: 'staffApps' },
      { to: '/admin/staff-jobs', icon: 'fas fa-clipboard-list', label: 'กระดานงานสตาฟ', badge: 'staffJobs' },
      { to: '/admin/staff-reviews', icon: 'fas fa-award', label: 'คะแนนรีวิวทีมงาน' },
      { to: '/admin/chat', icon: 'fas fa-comments', label: 'แชทกลุ่มทริป' },
      { to: '/admin/support', icon: 'fas fa-headset', label: 'ศูนย์ช่วยเหลือ' },
      { to: '/admin/announcements', icon: 'fas fa-bullhorn', label: 'ประกาศจากผู้จัด' },
      { to: '/admin/itinerary', icon: 'fas fa-list-check', label: 'กำหนดการเดินทาง' },
      { to: '/admin/rooms', icon: 'fas fa-bed', label: 'จัดห้องพัก' },
      { to: '/admin/lost-items', icon: 'fas fa-box-open', label: 'ของหาย / ลืมของ' },
      { to: '/admin/stickers', icon: 'fas fa-face-smile-wink', label: 'สติกเกอร์ในห้องแชท' },
      { to: '/admin/party-games', icon: 'fas fa-campground', label: 'เกมรอบวง' },
      { to: '/admin/schedule-photos', icon: 'fas fa-camera-retro', label: 'ภาพให้ลูกค้า' },
    ],
    isOpen: false
  },
  {
    id: 'system',
    label: 'ตั้งค่าระบบ',
    icon: 'fas fa-cog',
    items: [
      { to: '/admin/settings', icon: 'fas fa-sliders', label: 'ตั้งค่าระบบทั่วไป' },
      { to: '/admin/users', icon: 'fas fa-users-cog', label: 'ผู้ใช้งานระบบ' },
      { to: '/admin/hero-slides', icon: 'fas fa-images', label: 'สไลด์หน้าแรก' },
      { to: '/admin/gallery', icon: 'fas fa-photo-film', label: 'ภาพประทับใจ' },
    ],
    isOpen: false
  }
]);

const isItemActive = (item) =>
  item.to === '/admin' ? route.path === '/admin' : route.path.startsWith(item.to);

// ชื่อหน้าปัจจุบันบนแถบบน — บนมือถือเมนูซ่อนอยู่ ไม่งั้นไม่รู้ว่าอยู่หน้าไหน
// เลือกเมนูที่ path ยาวสุดที่ตรงกัน (/admin/trips ไม่ใช่ /admin)
const currentPageLabel = computed(() => {
  let best = null;
  for (const group of menuGroups.value) {
    for (const item of group.items) {
      if (isItemActive(item) && (!best || item.to.length > best.to.length)) best = item;
    }
  }
  return best?.label || '';
});

const hasMenuAlert = computed(() =>
  sosCount.value > 0 || intakeCount.value > 0 || financeOverdueCount.value > 0);

const toggleGroup = (groupId) => {
  if (sidebarCollapsed.value) {
    sidebarCollapsed.value = false;
  }
  menuGroups.value = menuGroups.value.map(group => ({
    ...group,
    isOpen: group.id === groupId ? !group.isOpen : group.isOpen
  }));
};


const route = useRoute();

onMounted(() => {
  mobileMql?.addEventListener('change', onMobileChange);
  window.addEventListener('keydown', onKeydown);

  menuGroups.value.forEach(group => {
    const hasActiveItem = group.items.some(item => 
      item.to === '/admin' ? route.path === '/admin' : route.path.startsWith(item.to)
    );
    if (hasActiveItem) {
      group.isOpen = true;
    }
  });

  loadSosCount();
  // SOS นับต่อแม้แท็บถูกซ่อน — ตัวเลขนี้ต้องขึ้นทันทีที่กลับมาดู
  sosTimer = setInterval(loadSosCount, 30000);

  loadIntakeCount();
  intakeTimer = setInterval(whenVisible(loadIntakeCount), 120000);

  loadStayAttention();
  stayTimer = setInterval(whenVisible(loadStayAttention), 120000);

  loadStaffApplicationCount();
  staffApplicationTimer = setInterval(whenVisible(loadStaffApplicationCount), 300000);

  loadFinanceOverdueCount();
  financeTimer = setInterval(whenVisible(loadFinanceOverdueCount), 600000);

  loadBoardingPayCount();
  boardingPayTimer = setInterval(whenVisible(loadBoardingPayCount), 60000);
  loadTrackingAttention();
  trackingTimer = setInterval(whenVisible(loadTrackingAttention), 120000);
});

onBeforeUnmount(() => {
  mobileMql?.removeEventListener('change', onMobileChange);
  window.removeEventListener('keydown', onKeydown);
  document.body.style.overflow = '';
  if (sosTimer) clearInterval(sosTimer);
  if (intakeTimer) clearInterval(intakeTimer);
  if (staffApplicationTimer) clearInterval(staffApplicationTimer);
  if (stayTimer) clearInterval(stayTimer);
  if (financeTimer) clearInterval(financeTimer);
  if (trackingTimer) clearInterval(trackingTimer);
  if (boardingPayTimer) clearInterval(boardingPayTimer);
});

// ออกจากหน้าข้อมูลลูกค้าแล้วนับใหม่ทันที ไม่ต้องรอรอบถัดไปสองนาที — คนที่เพิ่ง
// กดดึงไปจองหรือเก็บเข้ากรุจะได้ไม่เห็นตัวเลขเดิมค้างอยู่บนเมนู
watch(() => route.path, (to, from) => {
  // แตะเมนูแล้วต้องเห็นหน้าใหม่ทันที ไม่ใช่ลิ้นชักค้างทับอยู่
  mobileNavOpen.value = false;
  // เพิ่งออกจากหน้าบัญชีทริป — อาจเพิ่งปิดงบไป ตัวเลขบนเมนูต้องตามทันที
  if (from === '/admin/finance' && to !== from) loadFinanceOverdueCount();
  if (from === '/admin/intakes' && to !== from) {
    loadIntakeCount();
  }
});

const handleLogout = async () => {
  await auth.logout();
  router.replace('/');
};
</script>

<style scoped>
.admin-layout {
  display: flex;
  min-height: 100vh;
  background: #F5F5F5;
}

/* ─── Sidebar ─────────────────────────── */
.admin-sidebar {
  width: 260px;
  background: #ffffff;
  border-right: 1px solid #e5e7eb;
  display: flex;
  flex-direction: column;
  transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  position: fixed;
  top: 0;
  left: 0;
  bottom: 0;
  z-index: 100;
  overflow-x: hidden;
}

.admin-sidebar.collapsed {
  width: 72px;
}

.sidebar-header {
  padding: 24px 20px;
  border-bottom: 1px solid #e5e7eb;
}

.brand {
  display: flex;
  align-items: center;
  gap: 12px;
}

.brand-collapsed {
  justify-content: center;
}

.brand-icon {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: #2d7a4f;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-size: 18px;
  flex-shrink: 0;
}

.brand-title {
  font-family: 'Playfair Display', serif;
  font-size: 20px;
  font-weight: 700;
  color: #111827;
  margin: 0;
  line-height: 1.2;
}

.brand-subtitle {
  font-size: 11px;
  color: #6b7280;
  text-transform: uppercase;
  letter-spacing: 1.5px;
}

/* ─── Navigation ──────────────────────── */
.sidebar-nav {
  flex: 1;
  padding: 16px 12px;
  display: flex;
  flex-direction: column;
  gap: 2px;
  overflow-y: auto;
}

.nav-item {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 10px 16px;
  border-radius: 8px;
  color: #6b7280;
  text-decoration: none;
  font-size: 14px;
  font-weight: 500;
  transition: all 0.15s ease;
  white-space: nowrap;
}

.sub-item {
  padding-left: 44px;
  font-size: 13.5px;
  margin-bottom: 2px;
}

.nav-item i {
  width: 20px;
  text-align: center;
  font-size: 15px;
  flex-shrink: 0;
}

.nav-item:hover {
  color: #2d7a4f;
  background: #F5F5F5;
}

.nav-item.active {
  color: #2d7a4f;
  background: #EEEEEE;
  font-weight: 600;
}

/* ─── Group Styles ─────────────────────── */
.nav-group {
  margin-bottom: 4px;
}

.group-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 16px;
  cursor: pointer;
  border-radius: 8px;
  color: #374151;
  transition: all 0.2s;
  user-select: none;
}

.group-header:hover {
  background: #f3f4f6;
}

.group-title-wrapper {
  display: flex;
  align-items: center;
  gap: 14px;
}

.group-title-wrapper i {
  width: 20px;
  text-align: center;
  font-size: 16px;
  color: #6b7280;
}

.group-header span {
  font-size: 14px;
  font-weight: 600;
  color: #4b5563;
}

.chevron {
  font-size: 10px;
  color: #9ca3af;
  transition: transform 0.3s ease;
}

.chevron.rotated {
  transform: rotate(90deg);
}

.group-items {
  margin-top: 4px;
  display: flex;
  flex-direction: column;
}

.collapsed-group-items {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  margin-top: 4px;
  border-bottom: 1px solid #f3f4f6;
  padding-bottom: 8px;
}

.collapsed-sub-item {
  padding: 10px 0;
  width: 100%;
  justify-content: center;
}

/* ─── SOS badge ───────────────────────── */
.nav-badge {
  margin-left: auto;
  min-width: 20px;
  padding: 1px 6px;
  border-radius: 999px;
  background: #dc2626;
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  text-align: center;
  animation: badge-pulse 1.6s ease-in-out infinite;
}

.collapsed-badge {
  position: absolute;
  top: 4px;
  right: 12px;
  margin-left: 0;
}

.collapsed-sub-item {
  position: relative;
}

/* ป้ายที่ไม่ใช่เรื่องฉุกเฉิน — แดงเหมือนกันแต่ไม่ต้องกะพริบเรียกร้องความสนใจ */
.nav-badge.calm {
  animation: none;
  background: #dc2626;
}

@keyframes badge-pulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.45; }
}

.sidebar-footer {
  padding: 16px 12px;
  border-top: 1px solid #e5e7eb;
}

.back-link {
  color: #9ca3af !important;
}

.back-link:hover {
  color: #2d7a4f !important;
  background: #F5F5F5 !important;
}

/* ─── Main Area ───────────────────────── */
.admin-main {
  flex: 1;
  margin-left: 260px;
  transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  display: flex;
  flex-direction: column;
  min-height: 100vh;
}

.admin-main.expanded {
  margin-left: 72px;
}

/* ─── Top Bar ─────────────────────────── */
.admin-topbar {
  height: 64px;
  background: #ffffff;
  border-bottom: 1px solid #e5e7eb;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 24px;
  position: sticky;
  top: 0;
  z-index: 50;
}

.toggle-btn {
  width: 36px;
  height: 36px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: transparent;
  color: #6b7280;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.15s;
}

.toggle-btn:hover {
  background: #EEEEEE;
  color: #374151;
}

.topbar-right {
  display: flex;
  align-items: center;
  gap: 16px;
}

.admin-user {
  display: flex;
  align-items: center;
  gap: 10px;
}

.user-avatar {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: #2d7a4f;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-weight: 700;
  font-size: 14px;
}

.user-info {
  display: flex;
  flex-direction: column;
}

.user-name {
  font-size: 13px;
  font-weight: 600;
  color: #111827;
}

.user-role {
  font-size: 11px;
  color: #6b7280;
}

.logout-btn {
  width: 36px;
  height: 36px;
  border-radius: 8px;
  border: 1px solid #fce8e8;
  background: transparent;
  color: #dc2626;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.15s;
}

.logout-btn:hover {
  background: #fef2f2;
}

/* ─── Content ─────────────────────────── */
.admin-content {
  flex: 1;
  padding: 28px;
}

/* ─── Responsive ──────────────────────── */
.sidebar-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(17, 24, 39, 0.45);
  z-index: 140;
  animation: backdrop-in 0.2s ease;
}

@keyframes backdrop-in {
  from { opacity: 0; }
  to { opacity: 1; }
}

.drawer-close {
  position: absolute;
  top: 12px;
  right: 12px;
  width: 36px;
  height: 36px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: #fff;
  color: #6b7280;
  display: flex;
  align-items: center;
  justify-content: center;
}

.topbar-left {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
  flex: 1;
}

.toggle-btn {
  position: relative;
  flex-shrink: 0;
}

.toggle-dot {
  position: absolute;
  top: -3px;
  right: -3px;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #dc2626;
  border: 2px solid #fff;
}

.toggle-dot.pulse {
  animation: badge-pulse 1.6s ease-in-out infinite;
}

.topbar-title {
  font-size: 16px;
  font-weight: 700;
  color: #111827;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  min-width: 0;
}

@media (max-width: 1023.98px) {
  .admin-sidebar,
  .admin-sidebar.collapsed {
    width: min(300px, 86vw);
    transform: translateX(-100%);
    transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    z-index: 150;
    padding-bottom: env(safe-area-inset-bottom);
  }

  .admin-sidebar.open {
    transform: translateX(0);
  }

  .sidebar-header {
    position: relative;
    padding: 16px 20px;
  }

  /* นิ้วแตะไม่แม่นเท่าเมาส์ — เมนูต้องสูงพอให้แตะโดนบรรทัดเดียว */
  .nav-item,
  .group-header {
    padding-top: 12px;
    padding-bottom: 12px;
  }

  .admin-main,
  .admin-main.expanded {
    margin-left: 0;
    min-width: 0;
  }

  .admin-topbar {
    height: 56px;
    padding: 0 12px;
    gap: 12px;
  }

  .toggle-btn,
  .logout-btn {
    width: 40px;
    height: 40px;
  }

  .topbar-right {
    gap: 8px;
    flex-shrink: 0;
  }

  .admin-content {
    padding: 16px 12px calc(24px + env(safe-area-inset-bottom));
    min-width: 0;
  }
}
</style>

<style>
/* ไม่ scoped — คุมทุกหน้าในหลังบ้านจากจุดเดียว */
@media (max-width: 1023.98px) and (pointer: coarse) {
  /* iOS ซูมหน้าเข้าเองทุกครั้งที่แตะช่องกรอกที่ตัวอักษรเล็กกว่า 16px
     แล้วไม่ซูมกลับ — แอดมินต้องถ่างนิ้วออกทุกครั้งที่พิมพ์ */
  .admin-layout input:not([type='checkbox']):not([type='radio']):not([type='range']):not([type='color']):not([type='file']),
  .admin-layout select,
  .admin-layout textarea {
    font-size: 16px !important;
  }
}

@media (max-width: 1023.98px) {
  .admin-content img,
  .admin-content video,
  .admin-content iframe {
    max-width: 100%;
  }
}
</style>
