<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32">
    <PageHeader
      :title="$t('การแจ้งเตือน')"
      :subtitle="unreadCount > 0 ? $t('คุณมี {unreadCount} รายการใหม่ที่ยังไม่ได้อ่าน', { unreadCount }) : $t('คุณอ่านการแจ้งเตือนครบทุกรายการแล้ว')"
      :crumbs="[{ to: '/profile', label: $t('บัญชีของฉัน') }]"
      container="max-w-3xl px-4 sm:px-6"
    >
      <template #actions>
        <button v-if="unreadCount > 0" type="button" class="ph-btn" @click="markAllRead">
          <span class="material-symbols-rounded icon-20">done_all</span> {{ $t('อ่านทั้งหมด') }} </button>
      </template>
    </PageHeader>
    <div class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8">

      <div v-if="loading" class="flex flex-col items-center justify-center py-14 sm:py-24 space-y-4">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
        <p class="text-[var(--color-text-muted)] font-medium animate-pulse text-sm" style="font-family:'DB Heavent', sans-serif;">{{ $t('กำลังโหลดข้อมูล...') }}</p>
      </div>

      <div v-else-if="notifications.length === 0" class="text-center py-12 sm:py-20 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] flex flex-col items-center justify-center">
        <div class="w-20 h-20 bg-[var(--color-sand)] rounded-full flex items-center justify-center mb-5">
          <span class="material-symbols-rounded text-4xl text-[#A0B0B0]">notifications_off</span>
        </div>
        <h3 class="text-lg font-bold text-[#1a1c1c] mb-2" style="font-family:'DB Heavent', sans-serif;">{{ $t('ไม่มีการแจ้งเตือนใหม่') }}</h3>
        <p class="text-[var(--color-text-muted)] text-sm" style="font-family:'DB Heavent', sans-serif;">{{ $t('ขณะนี้คุณยังไม่มีข้อความแจ้งเตือนใดๆ') }}</p>
      </div>

      <div v-else class="space-y-3">
        <div
          v-for="n in notifications"
          :key="n.id"
          @click="handleNotificationClick(n)"
          class="group relative bg-white rounded-[0.875rem] p-5 flex gap-4 cursor-pointer transition-all duration-300 border border-[var(--color-sand-dark)] hover:border-[var(--color-accent)]/30 overflow-hidden"
          :class="{ 'opacity-80': n.is_read }">
          
          <!-- Unread Indicator Line -->
          <div v-if="!n.is_read" class="absolute left-0 top-0 bottom-0 w-1.5 bg-[var(--color-accent)]"></div>

          <div
            class="w-14 h-14 rounded-[16px] flex items-center justify-center shrink-0 transition-transform group-hover:scale-105"
            :class="[notifStyle(n.type).bg, !n.is_read ? 'ml-1' : '']">
            <span class="material-symbols-rounded text-[28px]" :class="notifStyle(n.type).text">
              {{ notifIcon(n.type) }}
            </span>
          </div>

          <div class="flex-1 min-w-0 pr-6">
            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-1 sm:gap-4 mb-1">
              <h4 class="font-semibold text-[15px] text-[#1a1c1c] line-clamp-1" :class="{ 'font-bold': !n.is_read }" style="font-family:'DB Heavent', sans-serif;">
                {{ n.title }}
              </h4>
              <p class="text-xs font-medium text-[#889696] whitespace-nowrap shrink-0 sm:mt-0.5" style="font-family:'DB Heavent', sans-serif;">
                {{ timeAgo(n.created_at) }}
              </p>
            </div>
            <p class="text-[14px] text-[var(--color-text-muted)] line-clamp-2 leading-relaxed" style="font-family:'DB Heavent', sans-serif;">
              {{ n.body }}
            </p>
          </div>

          <button
            @click.stop="deleteNotification(n.id)"
            class="absolute top-1/2 -translate-y-1/2 right-4 w-10 h-10 flex items-center justify-center rounded-full text-[#A0B0B0] bg-white opacity-0 md:group-hover:opacity-100 max-md:opacity-100 hover:bg-[#FFF0F0] hover:text-[#DC2626] transition-all duration-200 border border-transparent hover:border-[#FCA5A5]"
            :title="$t('ลบการแจ้งเตือน')">
            <span class="material-symbols-rounded text-[20px]">delete</span>
          </button>
        </div>
      </div>

    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { DATE_LOCALE } from '@/i18n';
import PageHeader from '../components/PageHeader.vue';
import { ref, computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import api from '../lib/axios';

const router = useRouter();
const loading = ref(true);
const notifications = ref([]);

const unreadCount = computed(() => notifications.value.filter(n => !n.is_read).length);

async function loadNotifications() {
  loading.value = true;
  try {
    const res = await api.get('/notifications', { params: { per_page: 50 } });
    notifications.value = res.data.data;
  } finally {
    loading.value = false;
  }
}

async function handleNotificationClick(n) {
  if (!n.is_read) {
    await api.put(`/notifications/${n.id}/read`);
    n.is_read = true;
    n.read_at = new Date().toISOString();
  }
  if (n.data?.booking_ref) {
    router.push(`/confirmation/${n.data.booking_ref}`);
  } else if (n.data?.trip_slug) {
    router.push(`/trips/${n.data.trip_slug}`);
  } else if (n.type === 'loyalty_points_received') {
    router.push('/loyalty?tab=transfer');
  }
}

async function markAllRead() {
  await api.put('/notifications/read-all');
  notifications.value.forEach(n => { n.is_read = true; });
}

async function deleteNotification(id) {
  await api.delete(`/notifications/${id}`);
  notifications.value = notifications.value.filter(n => n.id !== id);
}

function notifIcon(type) {
  const map = {
    seat_alert: 'local_fire_department',
    booking_reminder: 'calendar_month',
    promo: 'featured_seasonal_and_gifts',
    system: 'info',
    loyalty: 'star',
    loyalty_points_received: 'redeem',
  };
  return map[type] || 'notifications';
}

function notifStyle(type) {
  const map = {
    seat_alert: { bg: 'bg-[#FEF2F2]', text: 'text-[#DC2626]' },
    booking_reminder: { bg: 'bg-[#EFF6FF]', text: 'text-[#2563EB]' },
    promo: { bg: 'bg-[#FFFBEB]', text: 'text-[#D97706]' },
    system: { bg: 'bg-[var(--color-sand)]', text: 'text-[var(--color-text-muted)]' },
    loyalty: { bg: 'bg-[#FFF7ED]', text: 'text-[#EA580C]' },
    loyalty_points_received: { bg: 'bg-[#FFF7ED]', text: 'text-[#EA580C]' },
  };
  return map[type] || { bg: 'bg-[#E3F2F2]', text: 'text-[var(--color-accent)]' };
}

function timeAgo(dateStr) {
  if (!dateStr) return '';
  const diff = Date.now() - new Date(dateStr).getTime();
  const m = Math.floor(diff / 60000);
  if (m < 1) return $t('เมื่อกี้');
  if (m < 60) return $t('{m} นาทีที่แล้ว', { m });
  const h = Math.floor(m / 60);
  if (h < 24) return $t('{h} ชั่วโมงที่แล้ว', { h });
  const d = Math.floor(h / 24);
  if (d < 7) return $t('{d} วันที่แล้ว', { d });
  return new Date(dateStr).toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short' });
}

onMounted(loadNotifications);
</script>
