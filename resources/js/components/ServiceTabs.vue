<template>
  <!-- แถบหมวดบริการ — วางใต้หัวหน้าเพจ (แบบ Klook) ไม่ใช่ชิดเมนูบนสุด เจ้าของบอกว่าอยู่บนสุด
       แล้วเกะกะ จึงเป็นปุ่มแคปซูลเล็ก ๆ ในกรอบเนื้อหาของหน้า ไม่ใช่แถบเต็มจอมีเส้นขอบ
       ตำแหน่ง/ความกว้างให้หน้าที่ใช้กำหนดเอง อันที่เปิดอยู่เป็นสีหลักของแบรนด์ ไม่ใช่ส้ม -->
  <nav class="flex items-center gap-2" :aria-label="$t('หมวดบริการ')" data-testid="service-tabs">
    <div class="flex-1 min-w-0 flex items-center gap-2 overflow-x-auto no-scrollbar py-0.5">
      <router-link v-for="tab in tabs" :key="tab.key" :to="tab.to" :data-tab="tab.key"
        :aria-current="active === tab.key ? 'page' : undefined"
        class="service-pill shrink-0"
        :class="{ 'is-active': active === tab.key }">
        <span class="material-symbols-rounded pill-icon">{{ tab.icon }}</span>
        {{ tab.label }}
      </router-link>
    </div>

    <!-- "อื่น ๆ" อยู่นอกแถบที่เลื่อนได้ ไม่งั้นเมนูที่เปิดลงมาจะถูกตัด -->
    <div ref="moreEl" class="relative shrink-0">
      <button type="button" data-tab="more" :aria-expanded="moreOpen" aria-haspopup="menu"
        class="service-pill cursor-pointer" :class="{ 'is-open': moreOpen }"
        @click="moreOpen = !moreOpen">
        <span class="material-symbols-rounded pill-icon">more_horiz</span>
        {{ $t('อื่น ๆ') }}
      </button>
      <div v-if="moreOpen" role="menu" data-testid="service-tabs-more"
        class="absolute right-0 top-full mt-2 z-40 w-72 bg-white rounded-2xl border border-gray-100 shadow-xl p-2">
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
  { to: '/assistant', icon: 'auto_awesome', label: $t('ถามน้องนำทาง'), desc: $t('พิมพ์บอกงบและวันที่ไหว แล้วให้ AI หาให้') },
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
.service-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  padding: 0.4rem 0.9rem 0.4rem 0.7rem;
  border-radius: 9999px;
  border: 1px solid var(--color-sand-dark, #e5e7eb);
  background: #fff;
  color: var(--color-text-dark);
  font-size: 0.875rem;
  font-weight: 700;
  white-space: nowrap;
  transition: color 0.2s, border-color 0.2s, background-color 0.2s;
}
.service-pill:hover,
.service-pill.is-open {
  color: var(--color-accent);
  border-color: color-mix(in srgb, var(--color-accent) 35%, transparent);
}
.service-pill.is-active {
  color: var(--color-accent);
  border-color: color-mix(in srgb, var(--color-accent) 40%, transparent);
  background: color-mix(in srgb, var(--color-accent) 8%, #fff);
}
/* app.css ตั้ง .material-symbols-rounded ไว้ 24px — scoped selector นี้ชนะ */
.pill-icon {
  font-size: 18px;
  font-variation-settings: 'wght' 300;
}
</style>
