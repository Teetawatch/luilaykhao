<template>
  <!-- แถบหมวดบริการ (ไอคอน + ชื่อ) — อยู่บนหน้าทริป ที่พักชุมชน และเหมารถตู้ ให้สลับบริการได้จากหน้าไหนก็ได้
       อันที่เปิดอยู่เป็นสีหลักของแบรนด์ ไม่ใช่ส้ม (ส้มสงวนไว้ให้เรื่องด่วน/โปรโมชัน) -->
  <div class="bg-white border-b border-[var(--color-sand-dark)]" data-testid="service-tabs">
    <nav class="max-w-[1600px] mx-auto px-4 sm:px-6 md:px-8 lg:px-12 flex items-stretch gap-2" :aria-label="$t('หมวดบริการ')">
      <div class="flex-1 min-w-0 flex items-stretch gap-6 sm:gap-9 overflow-x-auto no-scrollbar">
        <router-link v-for="tab in tabs" :key="tab.key" :to="tab.to" :data-tab="tab.key"
          :aria-current="active === tab.key ? 'page' : undefined"
          class="service-tab shrink-0 inline-flex items-center gap-2 py-3.5 sm:py-4 border-b-2 text-[15px] sm:text-base font-bold whitespace-nowrap transition-colors"
          :class="active === tab.key
            ? 'border-[var(--color-accent)] text-[var(--color-accent)]'
            : 'border-transparent text-[var(--color-text-dark)] hover:text-[var(--color-accent)]'">
          <span class="material-symbols-rounded tab-icon">{{ tab.icon }}</span>
          {{ tab.label }}
        </router-link>
      </div>

      <!-- "อื่น ๆ" อยู่นอกแถบที่เลื่อนได้ ไม่งั้นเมนูที่เปิดลงมาจะถูกตัด -->
      <div ref="moreEl" class="relative shrink-0 flex items-stretch">
        <button type="button" data-tab="more" :aria-expanded="moreOpen" aria-haspopup="menu"
          class="service-tab inline-flex items-center gap-2 py-3.5 sm:py-4 border-b-2 border-transparent text-[15px] sm:text-base font-bold whitespace-nowrap text-[var(--color-text-dark)] hover:text-[var(--color-accent)] cursor-pointer transition-colors"
          @click="moreOpen = !moreOpen">
          <span class="material-symbols-rounded tab-icon">menu</span>
          {{ $t('อื่น ๆ') }}
        </button>
        <div v-if="moreOpen" role="menu" data-testid="service-tabs-more"
          class="absolute right-0 top-full mt-1 z-40 w-72 bg-white rounded-2xl border border-gray-100 shadow-xl p-2">
          <router-link v-for="item in more" :key="item.to" :to="item.to" role="menuitem"
            class="flex items-start gap-3 rounded-xl px-3 py-2.5 hover:bg-[var(--color-sand)] transition-colors"
            @click="moreOpen = false">
            <span class="material-symbols-rounded text-[22px] text-[var(--color-accent)] mt-0.5">{{ item.icon }}</span>
            <span class="min-w-0">
              <span class="block text-sm font-bold text-[var(--color-text-dark)]">{{ item.label }}</span>
              <span class="block text-xs text-[var(--color-text-muted)]">{{ item.desc }}</span>
            </span>
          </router-link>
        </div>
      </div>
    </nav>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useTripsStore } from '../stores/trips';

const route = useRoute();
const tripsStore = useTripsStore();

const moreOpen = ref(false);
const moreEl = ref(null);

// แท็บทัวร์ส่วนตัวขึ้นเฉพาะเมื่อมีทริปที่ขายแบบส่วนตัวอยู่จริง (กดแล้วไม่เจอหน้าว่าง)
const privateCount = computed(() => tripsStore.destinations?.private ?? 0);

const tabs = computed(() => [
  { key: 'all', to: '/trips', icon: 'grid_view', label: $t('ทั้งหมด') },
  ...(privateCount.value > 0
    ? [{ key: 'private', to: { path: '/trips', query: { private: '1' } }, icon: 'diversity_3', label: $t('ทัวร์ส่วนตัว') }]
    : []),
  { key: 'stays', to: '/stays', icon: 'cottage', label: $t('ที่พักชุมชน') },
  { key: 'transport', to: '/van-hire', icon: 'airport_shuttle', label: $t('การเดินทาง') },
]);

const more = computed(() => [
  { to: '/calendar', icon: 'event', label: $t('ปฏิทินทริป'), desc: $t('เดือนนี้เดือนหน้ามีรอบไหนบ้าง') },
  { to: '/explore', icon: 'map', label: $t('แผนที่ทริป'), desc: $t('ดูว่าแต่ละทริปอยู่ตรงไหนของประเทศ') },
  { to: '/find', icon: 'travel_explore', label: $t('ค้นหาทริปที่ใช่'), desc: $t('ตอบไม่กี่ข้อ แล้วให้เราแนะนำ') },
  { to: '/assistant', icon: 'auto_awesome', label: $t('ถามผู้ช่วย'), desc: $t('พิมพ์บอกงบและวันที่ไหว แล้วให้ AI หาให้') },
  { to: '/places', icon: 'landscape', label: $t('สถานที่ธรรมชาติ'), desc: $t('ความสูง ระยะเดิน และช่วงที่ควรไปของแต่ละที่') },
]);

// path ของหน้าอังกฤษ/จีนขึ้นต้นด้วย /en, /zh — ตัดออกก่อนเทียบ
const path = computed(() => route.path.replace(/^\/(en|zh)(?=\/|$)/, '') || '/');

const active = computed(() => {
  if (path.value.startsWith('/trips')) return route.query.private ? 'private' : 'all';
  if (path.value.startsWith('/stays')) return 'stays';
  if (path.value.startsWith('/van-hire')) return 'transport';
  return '';
});

function onDocClick(e) {
  if (moreOpen.value && moreEl.value && !moreEl.value.contains(e.target)) moreOpen.value = false;
}
function onKey(e) {
  if (e.key === 'Escape') moreOpen.value = false;
}

watch(() => route.fullPath, () => { moreOpen.value = false; });

onMounted(() => {
  document.addEventListener('click', onDocClick);
  document.addEventListener('keydown', onKey);
  if (!tripsStore.destinations) tripsStore.fetchDestinations().catch(() => {});
});
onBeforeUnmount(() => {
  document.removeEventListener('click', onDocClick);
  document.removeEventListener('keydown', onKey);
});
</script>

<style scoped>
.tab-icon {
  font-size: 24px;
  font-variation-settings: 'wght' 300;
}
</style>
