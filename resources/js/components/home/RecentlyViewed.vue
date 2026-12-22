<template>
  <!-- ทริปที่ดูล่าสุด — มาจากเครื่องนี้เท่านั้น (lib/recentlyViewed.js) คนที่เพิ่งเข้าเว็บครั้งแรกจะไม่เห็นแถวนี้ -->
  <section v-if="items.length" class="bg-white pt-8 sm:pt-12 pb-2" :aria-label="$t('ทริปที่คุณดูล่าสุด')">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex items-end justify-between gap-4 mb-4">
        <h2 class="text-[1.25rem] sm:text-[1.4rem] font-bold text-[var(--color-text-dark)]">{{ $t('ทริปที่คุณดูล่าสุด') }}</h2>
        <button type="button" @click="clearAll"
          class="shrink-0 min-h-[44px] px-2 text-[14px] font-bold text-[var(--color-text-muted)] hover:text-[var(--color-text-dark)] cursor-pointer">
          {{ $t('ล้างประวัติ') }}
        </button>
      </div>

      <ul class="flex gap-3 sm:gap-4 overflow-x-auto no-scrollbar -mx-4 px-4 sm:mx-0 sm:px-0 pb-2 snap-x">
        <li v-for="trip in items" :key="trip.slug" class="recent-item snap-start">
          <router-link :to="`/trips/${trip.slug}`" class="group block">
            <span class="block aspect-[4/3] rounded-xl overflow-hidden bg-[var(--color-sand)]">
              <img v-if="trip.image" :src="trip.image" alt="" loading="lazy"
                class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" />
            </span>
            <span class="mt-2 block text-[14.5px] font-bold leading-snug text-[var(--color-text-dark)] line-clamp-2 group-hover:text-[var(--color-accent)] transition-colors">
              {{ trip.title }}
            </span>
            <span v-if="trip.location" class="mt-0.5 block truncate text-[12.5px] text-[var(--color-text-muted)]">{{ trip.location }}</span>
            <span v-if="trip.min_price" class="mt-1 block text-[14px] font-extrabold text-[var(--color-text-dark)] tabular-nums">
              {{ $t('เริ่มต้น ฿{price}', { price: Number(trip.min_price).toLocaleString() }) }}
            </span>
          </router-link>
        </li>
      </ul>
    </div>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { clearRecent, readRecent, withLiveData } from '../../lib/recentlyViewed';

const props = defineProps({
  // รายการทริปสดที่หน้าแรกโหลดไว้แล้ว — ใช้แทนข้อมูลเก่าในเครื่อง (ไม่ยิง API เพิ่ม)
  trips: { type: Array, default: () => [] },
});

// อ่านตอน mount เท่านั้น — server render ไม่มี localStorage
const recent = ref([]);
onMounted(() => {
  recent.value = readRecent();
});

const items = computed(() => withLiveData(recent.value, props.trips));

function clearAll() {
  recent.value = clearRecent();
}
</script>

<style scoped>
.recent-item {
  flex: 0 0 auto;
  width: 11.5rem;
}
@media (min-width: 640px) {
  .recent-item { width: 13.5rem; }
}
.no-scrollbar { scrollbar-width: none; }
.no-scrollbar::-webkit-scrollbar { display: none; }
</style>
