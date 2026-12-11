<template>
  <div class="pb-14 sm:pb-24 bg-[var(--color-sand)] font-anuphan min-h-screen">
    <!-- หัวหน้าแบบเดียวกับหน้าทริป แล้วตามด้วยหมวดบริการ + การ์ดแพ็กเกจเรียงเป็นตาราง
         กดการ์ดเข้าหน้ารายละเอียด (/van-hire/:id) ที่มีฟอร์มขอเหมา -->
    <PageHeader
      :title="$t('เหมารถตู้พร้อมคนขับ')"
      :subtitle="$t('เหมาทั้งคันเป็นรายวัน ไปไหนก็ได้ในพื้นที่ให้บริการ รถและคนขับมีใบอนุญาตขนส่งและประกันครบ ส่งคำขอก่อน ทีมงานยืนยันรถว่างและราคาแล้วค่อยจ่าย')"
      container="max-w-[1600px] px-4 sm:px-6 md:px-8 lg:px-12"
    />

    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 md:px-8 lg:px-12 pt-6 md:pt-8">
      <!-- หมวดบริการ ใต้หัวหน้า (ไม่ใช่ชิดเมนูบนสุด) -->
      <ServiceTabs class="mb-6 md:mb-7" />

      <div v-if="loading" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" aria-hidden="true">
        <div v-for="i in 4" :key="i" class="rounded-[0.875rem] bg-white overflow-hidden">
          <div class="aspect-[3/2] bg-gray-100 animate-pulse"></div>
          <div class="p-4 space-y-2">
            <div class="h-3 w-1/2 rounded bg-gray-100 animate-pulse"></div>
            <div class="h-4 w-4/5 rounded bg-gray-100 animate-pulse"></div>
            <div class="h-6 w-1/3 rounded bg-gray-100 animate-pulse mt-4"></div>
          </div>
        </div>
      </div>

      <div v-else-if="!packages.length" class="rounded-3xl bg-white border border-[var(--color-sand-dark)] py-16 px-6 text-center" data-testid="van-empty">
        <span class="material-symbols-rounded icon-48 text-gray-300">airport_shuttle</span>
        <p class="mt-3 font-bold text-[var(--color-text-dark)]">{{ $t('ยังไม่มีแพ็กเกจเหมารถเปิดให้จองตอนนี้') }}</p>
      </div>

      <template v-else>
        <p class="mb-4 text-[15px] text-[var(--color-text-muted)]">
          <span class="text-xl font-extrabold text-[var(--color-text-dark)] tabular-nums">{{ packages.length }}</span>
          {{ $t('บริการที่เปิดให้จอง') }}
        </p>
        <section class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-testid="van-packages">
          <VanHireCard v-for="p in packages" :key="p.id" :pkg="p" />
        </section>
      </template>

      <!-- คำขอของฉัน -->
      <section v-if="mine.length" class="mt-10 max-w-3xl space-y-3" data-testid="van-mine">
        <h2 class="text-lg font-bold text-[var(--color-text-dark)]">{{ $t('การเหมารถของฉัน') }}</h2>
        <router-link v-for="h in mine" :key="h.ref" :to="`/van-hire/bookings/${h.ref}`"
          class="flex items-center gap-3 bg-white rounded-2xl border border-[var(--color-sand-dark)] p-4 hover:border-gray-300">
          <span class="material-symbols-rounded text-[var(--color-accent)]">airport_shuttle</span>
          <span class="flex-1 min-w-0">
            <span class="block font-bold text-gray-900 truncate">{{ h.package_title }}</span>
            <span class="block text-xs text-gray-500">{{ formatDate(h.start_date) }} · {{ $t('{count} วัน', { count: h.days }) }} · {{ h.ref }}</span>
          </span>
          <span class="text-xs font-black px-2.5 py-1 rounded-full" :class="statusClass(h.status)">{{ statusLabel(h.status) }}</span>
        </router-link>
      </section>
    </div>
  </div>
</template>

<script setup>
import { DATE_LOCALE } from '@/i18n';
import { onMounted, ref } from 'vue';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import PageHeader from '../components/PageHeader.vue';
import ServiceTabs from '../components/ServiceTabs.vue';
import VanHireCard from '../components/VanHireCard.vue';
import { vanHireStatusClass as statusClass, vanHireStatusLabel as statusLabel } from '../lib/vanHire';

/**
 * เหมารถตู้พร้อมคนขับรายวัน — หน้ารายการแพ็กเกจ (การ์ดแบบหน้าทริป)
 * ฟอร์มขอเหมาอยู่ที่หน้ารายละเอียด /van-hire/:id (VanHireDetailPage)
 */
const auth = useAuthStore();

const loading = ref(true);
const packages = ref([]);
const mine = ref([]);

function formatDate(d) {
  return d ? new Date(`${d}T12:00:00`).toLocaleDateString(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short' }) : '';
}

async function loadMine() {
  if (!auth.isLoggedIn) return;
  try {
    const res = await api.get('/van-hires');
    mine.value = res.data.data || [];
  } catch {
    mine.value = [];
  }
}

onMounted(async () => {
  try {
    const res = await api.get('/van-hire/packages');
    packages.value = res.data.data || [];
  } catch {
    packages.value = [];
  } finally {
    loading.value = false;
  }
  loadMine();
});
</script>
