<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-24">
    <PageHeader
      title="ศูนย์พาร์ทเนอร์"
      :subtitle="partner ? `${partner.display_name} · โค้ด ${partner.code} · คอมมิชชัน ${partner.rate_label}` : 'ลิงก์ ยอดขาย รายได้ และการถอนเงินของคุณในที่เดียว'"
      :crumbs="[{ to: '/profile', label: 'บัญชีของฉัน' }]"
      container="max-w-6xl px-4 sm:px-6"
    >
      <template v-if="partner" #actions>
        <button class="pc-btn" @click="go('links')"><span class="material-symbols-rounded text-[18px]">add_link</span>สร้างลิงก์</button>
        <button class="pc-btn pc-btn--solid" @click="go('earnings')"><span class="material-symbols-rounded text-[18px]">payments</span>ถอนเงิน</button>
      </template>
    </PageHeader>

    <!-- มือถือ/แท็บเล็ต: แท็บบน -->
    <nav
      v-if="partner"
      class="sticky z-20 border-b border-[var(--color-sand-dark)] bg-white lg:hidden"
      :style="{ top: 'var(--site-header-h, 64px)' }"
      aria-label="เมนูศูนย์พาร์ทเนอร์"
    >
      <div class="mx-auto flex max-w-6xl gap-1 overflow-x-auto px-3 sm:px-5">
        <button
          v-for="item in nav"
          :key="item.key"
          class="relative flex shrink-0 items-center gap-1.5 px-3 py-3 text-[14px] font-bold transition-colors"
          :class="tab === item.key ? 'text-[var(--color-accent)]' : 'text-[#6B7C73]'"
          @click="go(item.key)"
        >
          <span class="material-symbols-rounded text-[19px]">{{ item.icon }}</span>{{ item.short }}
          <span v-if="item.badge" class="h-2 w-2 rounded-full" :class="item.badge === 'warn' ? 'bg-amber-500' : 'bg-[var(--color-accent-light)]'"></span>
          <span v-if="tab === item.key" class="absolute inset-x-2 bottom-0 h-[3px] rounded-full bg-[var(--color-accent)]"></span>
        </button>
      </div>
    </nav>

    <div class="mx-auto max-w-6xl px-4 pt-5 sm:px-6 sm:pt-8">
      <div v-if="loading" class="flex justify-center py-20">
        <div class="h-10 w-10 animate-spin rounded-full border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)]"></div>
      </div>

      <div v-else-if="failed" class="pc-card p-8 text-center">
        <p class="pc-title">โหลดข้อมูลไม่สำเร็จ</p>
        <button class="pc-btn pc-btn--solid mt-4" @click="load">ลองอีกครั้ง</button>
      </div>

      <div v-else-if="partner" class="lg:grid lg:grid-cols-[236px_minmax(0,1fr)] lg:gap-7">
        <!-- คอม: เมนูซ้าย -->
        <aside class="hidden lg:block">
          <div class="sticky space-y-4" :style="{ top: 'calc(var(--site-header-h, 64px) + 24px)' }">
            <nav class="pc-card p-2" aria-label="เมนูศูนย์พาร์ทเนอร์">
              <button
                v-for="item in nav"
                :key="item.key"
                class="flex w-full items-center gap-3 rounded-[10px] px-3 py-2.5 text-left text-[15px] font-bold transition-colors"
                :class="tab === item.key ? 'bg-[var(--color-accent-tint)] text-[var(--color-accent)]' : 'text-[#4A5B53] hover:bg-[#F4F7F5]'"
                @click="go(item.key)"
              >
                <span class="material-symbols-rounded text-[21px]">{{ item.icon }}</span>
                <span class="flex-1">{{ item.label }}</span>
                <span v-if="item.badge" class="h-2 w-2 rounded-full" :class="item.badge === 'warn' ? 'bg-amber-500' : 'bg-[var(--color-accent-light)]'"></span>
              </button>
            </nav>

            <div v-if="tab !== 'overview'" class="pc-band p-4">
              <p class="pc-stat-label">ถอนได้ตอนนี้</p>
              <p class="mt-0.5 text-[24px] font-black leading-tight">{{ baht(partner.withdrawal?.available) }}</p>
              <p class="mt-1 text-[12px] text-white/60">รอเดินทาง {{ baht(partner.summary.pending) }}</p>
            </div>

            <div class="pc-card p-4">
              <p class="pc-eyebrow">โค้ดของคุณ</p>
              <div class="mt-1 flex items-center justify-between gap-2">
                <span class="text-[20px] font-black tracking-[0.1em] text-[var(--color-primary)]">{{ partner.code }}</span>
                <button class="pc-icon-btn" :title="copied === 'code' ? 'คัดลอกแล้ว' : 'คัดลอกโค้ด'" @click="copy(partner.code, 'code')">
                  <span class="material-symbols-rounded text-[17px]">{{ copied === 'code' ? 'check' : 'content_copy' }}</span>
                </button>
              </div>
              <router-link to="/contact" class="mt-3 flex items-center gap-1 text-[13px] font-bold text-[var(--color-accent)]">
                <span class="material-symbols-rounded text-[17px]">support_agent</span>ติดต่อทีมงานพาร์ทเนอร์
              </router-link>
            </div>
          </div>
        </aside>

        <main class="min-w-0">
          <PartnerOverviewTab v-if="tab === 'overview'" :partner="partner" @go="go" />
          <PartnerLinksTab v-else-if="tab === 'links'" :partner="partner" />
          <PartnerEarningsTab v-else-if="tab === 'earnings'" :partner="partner" @go="go" @patch="patch" />
          <PartnerAccountTab v-else-if="tab === 'account'" :partner="partner" @patch="patch" />
        </main>
      </div>
    </div>
  </div>
</template>

<script setup>
import '../../css/partner-center.css';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '../components/PageHeader.vue';
import PartnerOverviewTab from '../components/partner/center/PartnerOverviewTab.vue';
import PartnerLinksTab from '../components/partner/center/PartnerLinksTab.vue';
import PartnerEarningsTab from '../components/partner/center/PartnerEarningsTab.vue';
import PartnerAccountTab from '../components/partner/center/PartnerAccountTab.vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { baht, useCopy } from '../lib/partnerFormat';
import { useAuthStore } from '../stores/auth';

// ศูนย์พาร์ทเนอร์ — ตัวเลขทุกตัวมาจาก GET /partner (App\Services\PartnerService) และ endpoint ย่อยของแต่ละแท็บ
// ยังไม่เป็นพาร์ทเนอร์ = ส่งกลับไปหน้าชวนสมัคร /partner · หน้าพาร์ทเนอร์เป็นภาษาไทยอย่างเดียวโดยตั้งใจ

const TABS = ['overview', 'links', 'earnings', 'account'];

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToast();
const { copied, copy } = useCopy((m) => toast.error(m));

const loading = ref(true);
const failed = ref(false);
const partner = ref(null);

const tab = computed(() => (TABS.includes(route.params.tab) ? route.params.tab : 'overview'));

const nav = computed(() => {
  const p = partner.value;
  const docs = p?.documents;
  const accountWarn = docs?.required ? !docs.complete || !docs.terms_current : !p?.payout_account;
  return [
    { key: 'overview', icon: 'space_dashboard', label: 'ภาพรวม', short: 'ภาพรวม' },
    { key: 'links', icon: 'link', label: 'ลิงก์ & แชร์', short: 'ลิงก์' },
    { key: 'earnings', icon: 'payments', label: 'รายได้ & ถอนเงิน', short: 'รายได้', badge: p?.withdrawal?.can_request ? 'ok' : null },
    { key: 'account', icon: 'badge', label: 'บัญชี & เอกสาร', short: 'บัญชี', badge: accountWarn ? 'warn' : null },
  ];
});

function go(key) {
  if (!TABS.includes(key)) return;
  const path = key === 'overview' ? '/partner/dashboard' : `/partner/dashboard/${key}`;
  if (route.path !== path) router.push(path);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function patch(values) {
  if (partner.value) Object.assign(partner.value, values);
}

async function load() {
  loading.value = true;
  failed.value = false;
  try {
    const res = await api.get('/partner');
    if (!res.data.data) {
      router.replace('/partner');
      return;
    }
    partner.value = res.data.data;
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}

watch(() => auth.isLoggedIn, (on) => (on ? load() : router.replace('/partner')));
onMounted(load);
</script>
