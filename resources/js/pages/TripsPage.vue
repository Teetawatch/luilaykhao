<template>
  <div class="pb-14 sm:pb-24 bg-[var(--color-sand)] font-heavent selection:bg-[var(--color-accent)] selection:text-white">
    <!-- หัวหน้า: ชื่อ/คำอธิบายเปลี่ยนตามตัวกรอง ช่องค้นหาอยู่ฝั่งขวา
         แท็บในประเทศ/ต่างประเทศวางเส้นใต้ทับขอบล่างของหัว (flush + -mb-px) -->
    <PageHeader
      :title="heroCopy.title"
      :subtitle="heroCopy.subtitle"
      :crumb-label="$t('ทริปทั้งหมด')"
      container="max-w-[1600px] px-4 sm:px-6 md:px-8 lg:px-12"
      flush
    >
      <template #actions>
        <div class="relative w-full md:w-[22rem] xl:w-[26rem]">
          <span class="material-symbols-rounded absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-[20px]">search</span>
          <!-- text-base ไว้เท่าเดิม ถ้าเล็กกว่า 16px ซาฟารีบน iOS จะซูมหน้าจอตอนกดพิมพ์ -->
          <input v-model="searchTerm" type="text" :placeholder="$t('ค้นหาชื่อทริปหรือสถานที่...')"
            :aria-label="$t('ค้นหาทริป')"
            class="w-full bg-white border border-gray-200 rounded-full pl-12 pr-11 py-3 text-base font-medium text-[var(--color-text-dark)] placeholder:text-gray-400 outline-none hover:border-gray-300 focus:border-[var(--color-accent)] focus:ring-4 focus:ring-[var(--color-accent)]/10 transition-all" />
          <button v-if="searchTerm" type="button" @click="clearSearch" :aria-label="$t('ล้างคำค้นหา')"
            class="group absolute right-1 top-1/2 -translate-y-1/2 w-11 h-11 flex items-center justify-center cursor-pointer">
            <!-- วงกลมเล็กเท่าเดิม แต่พื้นที่กดเต็ม 44px -->
            <span class="w-6 h-6 rounded-full bg-gray-100 group-hover:bg-gray-200 text-gray-500 flex items-center justify-center transition-colors">
              <span class="material-symbols-rounded text-[16px]">close</span>
            </span>
          </button>
        </div>
      </template>

      <nav class="mt-5 md:mt-7 -mb-px grid grid-cols-3 sm:flex sm:gap-8" :aria-label="$t('ปลายทาง')">
        <button v-for="tab in destinationTabs" :key="tab.value" type="button"
          @click="selectDestination(tab.value)"
          :aria-pressed="tripsStore.filters.destination === tab.value"
          class="min-w-0 inline-flex items-center justify-center sm:justify-start gap-1.5 sm:gap-2 border-b-2 pb-3 text-sm sm:text-[15px] font-extrabold transition-colors duration-300 cursor-pointer"
          :class="tripsStore.filters.destination === tab.value
            ? 'border-[var(--color-accent)] text-[var(--color-accent)]'
            : 'border-transparent text-[var(--color-text-muted)] hover:text-[var(--color-text-dark)]'">
          <!-- ห่อไว้ เพราะ .material-symbols-rounded ใน app.css ตั้ง display ทับคลาส hidden -->
          <span class="hidden sm:inline-flex"><span class="material-symbols-rounded text-[20px]">{{ tab.icon }}</span></span>
          <span class="truncate">{{ tab.label }}</span>
          <span v-if="tabCount(tab.value) !== null"
            class="shrink-0 text-[10px] sm:text-[11px] font-black tabular-nums px-1.5 py-0.5 rounded-full"
            :class="tripsStore.filters.destination === tab.value
              ? 'bg-[var(--color-accent)] text-white'
              : 'bg-gray-200/70 text-[var(--color-text-muted)]'">
            {{ tabCount(tab.value) }}
          </span>
        </button>
      </nav>
    </PageHeader>
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 md:px-8 lg:px-12 pt-6 md:pt-8">
      <!-- หมวดบริการ ใต้หัวหน้า (ไม่ใช่ชิดเมนูบนสุด) -->
      <ServiceTabs class="mb-6 md:mb-7" />

      <!-- ══════════════════════════════════════════
           แถบปลายทางย่อย — ในประเทศเลือกภาค ต่างประเทศเลือกประเทศ
           แสดงเฉพาะที่มีทริปอยู่จริง จะได้ไม่มีปุ่มที่กดแล้วเจอหน้าว่าง
      ══════════════════════════════════════════ -->
      <section v-if="subRail.items.length || showProvincePill">
        <h2 class="text-xs font-extrabold tracking-[0.14em] uppercase text-[var(--color-text-muted)] mb-3">
          {{ subRail.label }}
        </h2>
        <div class="flex gap-2.5 overflow-x-auto no-scrollbar -mx-4 px-4 sm:mx-0 sm:px-0 pb-1">
          <!-- เลือกตามจังหวัด — ปุ่มแรกของแถบ เปิดแผ่นรายการจังหวัดที่มีทริปอยู่จริง -->
          <template v-if="showProvincePill">
            <button type="button" @click="provinceOpen = true"
              :aria-pressed="Boolean(tripsStore.filters.province)"
              aria-haspopup="dialog"
              class="shrink-0 inline-flex items-center gap-1.5 rounded-full border px-4 py-2.5 text-sm font-bold transition-colors duration-300 cursor-pointer"
              :class="tripsStore.filters.province
                ? 'bg-[var(--color-accent)] border-[var(--color-accent)] text-white'
                : 'bg-white border-[var(--color-accent)]/40 text-[var(--color-accent)] hover:border-[var(--color-accent)]'">
              <span class="material-symbols-rounded text-[18px]">location_on</span>
              {{ activeProvince ? activeProvince.label : $t('จังหวัด') }}
              <span v-if="activeProvince" class="text-[11px] font-black tabular-nums opacity-60">{{ activeProvince.count }}</span>
              <span class="material-symbols-rounded text-[18px] -mr-1">keyboard_arrow_down</span>
            </button>
            <span v-if="subRail.items.length" class="shrink-0 w-px my-2 bg-gray-200" aria-hidden="true"></span>
          </template>
          <button v-for="item in subRail.items" :key="item.key" type="button"
            @click="selectSubDestination(item.key)"
            :aria-pressed="subRail.active === item.key"
            class="shrink-0 inline-flex items-center gap-2 rounded-full border px-4 py-2.5 text-sm font-bold transition-colors duration-300 cursor-pointer"
            :class="subRail.active === item.key
              ? 'bg-[var(--color-accent)] border-[var(--color-accent)] text-white'
              : 'bg-white border-gray-200 text-[var(--color-text-mid)] hover:border-[var(--color-accent)]'">
            <span v-if="item.flag" class="text-base leading-none">{{ item.flag }}</span>
            <span v-else class="material-symbols-rounded text-[18px]">{{ item.icon }}</span>
            {{ item.label }}
            <span class="text-[11px] font-black tabular-nums opacity-60">{{ item.count }}</span>
          </button>
        </div>
      </section>

      <!-- ไปยังไง: ขึ้นเมื่อมีทั้งทริปนั่งรถและทริปบินให้เลือกจริง -->
      <section v-if="showTravelFilter" class="mt-4 flex flex-wrap items-center gap-2" role="group" :aria-label="$t('เดินทางโดย')">
        <span class="mr-1 text-sm font-bold text-[var(--color-text-muted)]">{{ $t('เดินทางโดย') }}</span>
        <button v-for="option in travelOptions" :key="option.value" type="button"
          @click="selectTravel(option.value)"
          :aria-pressed="tripsStore.filters.travel === option.value"
          class="inline-flex items-center gap-1.5 rounded-full border px-4 py-2 text-sm font-bold transition-colors duration-300 cursor-pointer"
          :class="tripsStore.filters.travel === option.value
            ? 'bg-[var(--color-accent)] border-[var(--color-accent)] text-white'
            : 'bg-white border-gray-200 text-[var(--color-text-mid)] hover:border-[var(--color-accent)]'">
          <span v-if="option.icon" class="material-symbols-rounded text-[18px]">{{ option.icon }}</span>
          {{ option.label }}
        </button>
      </section>

      <div class="mt-6 sm:mt-8 flex flex-col lg:flex-row gap-6 sm:gap-8 lg:gap-12">

        <!-- ══════════════════════════════════════════
             ตัวกรอง — คงที่ด้านซ้ายบนจอใหญ่ / เปิดเป็นแผ่นเลื่อนขึ้นบนมือถือ
        ══════════════════════════════════════════ -->
        <aside class="lg:w-72 xl:w-80 shrink-0">
          <div class="hidden lg:block lg:sticky lg:top-28">
            <div class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6">
              <TripFilters
              :categories="categories"
              :difficulties="difficulties"
              :durations="durations"
              :type="tripsStore.filters.type"
              :difficulty="tripsStore.filters.difficulty"
              :duration="activeDuration"
              :months="months"
              :month="tripsStore.filters.month"
              :prices="prices"
              :price="activePrice"
              :active-count="activeFilters.length"
              @pick-type="toggleType"
              @pick-difficulty="toggleDifficulty"
              @pick-duration="selectDuration"
              @pick-month="selectMonth"
              @pick-price="selectPrice"
              @clear="clearAndFetch" />
            </div>
          </div>
        </aside>

        <!-- ══════════════════════════════════════════
             ผลลัพธ์
        ══════════════════════════════════════════ -->
        <div class="flex-1 min-w-0" ref="resultsTop">

          <!-- แถบเครื่องมือ: จำนวน / ปุ่มตัวกรองบนมือถือ / การเรียง -->
          <div class="flex flex-wrap justify-between items-center gap-3 mb-4">
            <div class="flex items-baseline gap-2">
              <span class="text-2xl font-extrabold text-[var(--color-text-dark)] tabular-nums">{{ resultCount.toLocaleString() }}</span>
              <span class="text-[var(--color-text-muted)] text-base font-medium">{{ $t('ทริปที่พบ') }}</span>
            </div>

            <div class="flex items-center gap-2.5">
              <button type="button" @click="filtersOpen = true"
                class="lg:hidden inline-flex items-center gap-2 bg-white border border-gray-200 rounded-full pl-4 pr-3 py-2.5 text-sm font-bold text-[var(--color-text-dark)] cursor-pointer">
                <span class="material-symbols-rounded text-[20px]">tune</span>
                {{ $t('ตัวกรอง') }}
                <span v-if="activeFilters.length"
                  class="w-5 h-5 rounded-full bg-[var(--color-accent)] text-white text-[11px] font-black flex items-center justify-center">
                  {{ activeFilters.length }}
                </span>
              </button>

              <div class="relative">
                <select v-model="tripsStore.filters.sort" @change="applyFilters()"
                  :aria-label="$t('เรียงลำดับ')"
                  class="appearance-none bg-white pl-5 pr-10 py-2.5 rounded-full border border-gray-200 text-base sm:text-sm font-bold text-[var(--color-text-dark)] cursor-pointer hover:border-[var(--color-accent)] transition-colors outline-none focus:ring-2 focus:ring-[var(--color-accent)]/20">
                  <option value="popular">{{ $t('ทริปยอดนิยม') }}</option>
                  <option value="price_asc">{{ $t('ราคาจากน้อยไปมาก') }}</option>
                  <option value="price_desc">{{ $t('ราคาจากมากไปน้อย') }}</option>
                </select>
                <span class="material-symbols-rounded text-[20px] text-gray-400 pointer-events-none absolute right-3 top-1/2 -translate-y-1/2">keyboard_arrow_down</span>
              </div>
            </div>
          </div>

          <!-- ตัวกรองที่เปิดอยู่ กดกากบาทเพื่อเอาออกทีละอัน -->
          <div v-if="activeFilters.length" class="flex flex-wrap items-center gap-2 mb-6">
            <span v-for="chip in activeFilters" :key="chip.key"
              class="inline-flex items-center gap-1.5 bg-white border border-gray-200 rounded-full pl-3.5 pr-2 py-1.5 text-sm font-bold text-[var(--color-text-dark)]">
              {{ chip.label }}
              <button type="button" @click="chip.clear()" :aria-label="$t('เอา {label} ออก', { label: chip.label })"
                class="w-5 h-5 rounded-full bg-gray-100 hover:bg-red-100 hover:text-red-500 text-gray-500 flex items-center justify-center cursor-pointer transition-colors">
                <span class="material-symbols-rounded text-[14px]">close</span>
              </button>
            </span>
            <button type="button" @click="clearAndFetch"
              class="text-sm font-bold text-[var(--color-text-muted)] hover:text-red-500 transition-colors ml-1 cursor-pointer">
              {{ $t('ล้างทั้งหมด') }}
            </button>
          </div>

          <!-- โครงการ์ดระหว่างโหลด บอกล่วงหน้าว่าผลลัพธ์จะมาในรูปแบบไหน -->
          <div v-if="tripsStore.loading" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-x-6 gap-y-7 sm:gap-y-10">
            <div v-for="n in 8" :key="n">
              <div class="rounded-2xl aspect-[4/5] skeleton"></div>
              <div class="pt-3.5 space-y-2.5">
                <div class="h-3 w-28 rounded-full skeleton"></div>
                <div class="h-4 w-full rounded-full skeleton"></div>
                <div class="h-3 w-2/3 rounded-full skeleton"></div>
                <div class="h-4 w-24 rounded-full skeleton mt-4"></div>
              </div>
            </div>
          </div>

          <!-- ไม่พบอะไรเลย -->
          <div v-else-if="tripsStore.trips.length === 0" class="text-center py-14 sm:py-24 bg-white rounded-[2rem] border border-gray-100 px-6">
            <div class="w-20 h-20 bg-[var(--color-sand)] rounded-full flex items-center justify-center mx-auto mb-6">
              <span class="material-symbols-rounded text-gray-300 text-5xl">explore_off</span>
            </div>
            <h3 class="text-[var(--color-text-dark)] text-xl md:text-2xl font-extrabold mb-3">{{ $t('ยังไม่มีทริปที่ตรงกับที่เลือกไว้') }}</h3>
            <p class="text-[var(--color-text-muted)] text-base font-medium mb-6 sm:mb-8 max-w-md mx-auto">
              {{ emptyHint }}
            </p>
            <button @click="clearAndFetch"
              class="inline-flex items-center gap-2 bg-[var(--color-accent)] text-white px-7 py-3.5 rounded-full text-base font-extrabold hover:bg-[var(--color-accent-mid)] transition-colors duration-300 cursor-pointer">
              <span class="material-symbols-rounded text-[20px]">refresh</span>
              {{ $t('ล้างตัวกรองและดูทั้งหมด') }}
            </button>
          </div>

          <!-- ผลลัพธ์ -->
          <div v-else>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-x-6 gap-y-7 sm:gap-y-10">
              <PackageCard
                v-for="(trip, index) in tripsStore.trips"
                :key="trip.id"
                :trip="trip"
                class="animate-fade-in-up"
                :style="{ animationDelay: `${Math.min(index, 8) * 0.06}s` }" />
            </div>

            <!-- แบ่งหน้า -->
            <div v-if="tripsStore.meta && tripsStore.meta.last_page > 1"
              class="mt-9 sm:mt-14 flex justify-center items-center gap-1 bg-white p-3 rounded-full w-max mx-auto border border-gray-100">
              <button
                @click="goToPage(tripsStore.meta.current_page - 1)"
                :disabled="tripsStore.meta.current_page <= 1"
                :aria-label="$t('หน้าก่อนหน้า')"
                class="w-11 h-11 rounded-full flex items-center justify-center transition-colors"
                :class="tripsStore.meta.current_page <= 1 ? 'text-gray-300 cursor-not-allowed' : 'text-[var(--color-text-dark)] hover:bg-[var(--color-sand)] cursor-pointer'">
                <span class="material-symbols-rounded">chevron_left</span>
              </button>

              <!-- มือถือ: เลขหน้าเต็มชุด (สูงสุด 9 ปุ่ม × 44px) กว้างเกินจอ จึงย่อเป็น "หน้า x / y" -->
              <span class="sm:hidden px-3 text-sm font-extrabold text-[var(--color-text-dark)] tabular-nums whitespace-nowrap">
                {{ $t('หน้า {current_page} / {last_page}', { current_page: tripsStore.meta.current_page, last_page: tripsStore.meta.last_page }) }}
              </span>
              <div class="hidden sm:flex items-center gap-1 px-1">
                <template v-for="(page, i) in paginationPages" :key="`${page}-${i}`">
                  <span v-if="page === '...'" class="text-gray-500 font-bold px-1.5">···</span>
                  <button v-else
                    @click="goToPage(page)"
                    :aria-current="page === tripsStore.meta.current_page ? 'page' : undefined"
                    class="w-11 h-11 rounded-full flex items-center justify-center font-extrabold transition-colors duration-300 text-base cursor-pointer"
                    :class="page === tripsStore.meta.current_page
                      ? 'bg-[var(--color-accent)] text-white'
                      : 'text-[var(--color-text-dark)] hover:bg-[var(--color-sand)]'">
                    {{ page }}
                  </button>
                </template>
              </div>

              <button
                @click="goToPage(tripsStore.meta.current_page + 1)"
                :disabled="tripsStore.meta.current_page >= tripsStore.meta.last_page"
                :aria-label="$t('หน้าถัดไป')"
                class="w-11 h-11 rounded-full flex items-center justify-center transition-colors"
                :class="tripsStore.meta.current_page >= tripsStore.meta.last_page ? 'text-gray-300 cursor-not-allowed' : 'text-[var(--color-text-dark)] hover:bg-[var(--color-sand)] cursor-pointer'">
                <span class="material-symbols-rounded">chevron_right</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ══════════════════════════════════════════
         แผ่นตัวกรองบนมือถือ
    ══════════════════════════════════════════ -->
    <Teleport to="body">
      <!-- ไม่ผูกกับ lg:hidden เพราะถ้าย่อ/ขยายจอตอนแผ่นเปิดอยู่ แผ่นจะหายไป
           แต่ body ยังถูกล็อกไม่ให้เลื่อน ปล่อยให้ปิดเองได้ทุกขนาดจอ -->
      <div v-if="filtersOpen" v-dialog="() => (filtersOpen = false)" class="fixed inset-0 z-50 flex items-end" role="dialog" aria-modal="true" :aria-label="$t('ตัวกรอง')">
        <div class="absolute inset-0 bg-black/40" @click="filtersOpen = false"></div>
        <div class="relative w-full bg-white rounded-t-[1.75rem] max-h-[85vh] flex flex-col animate-sheet-up">
          <div class="flex items-center justify-between px-6 pt-5 pb-3 border-b border-gray-100 shrink-0">
            <h2 class="text-lg font-extrabold text-[var(--color-text-dark)]">{{ $t('ตัวกรอง') }}</h2>
            <button type="button" @click="filtersOpen = false" :aria-label="$t('ปิด')"
              class="w-9 h-9 rounded-full bg-[var(--color-sand)] flex items-center justify-center cursor-pointer">
              <span class="material-symbols-rounded text-[20px]">close</span>
            </button>
          </div>
          <div class="overflow-y-auto px-6 py-6">
            <TripFilters
              :categories="categories"
              :difficulties="difficulties"
              :durations="durations"
              :type="tripsStore.filters.type"
              :difficulty="tripsStore.filters.difficulty"
              :duration="activeDuration"
              :months="months"
              :month="tripsStore.filters.month"
              :prices="prices"
              :price="activePrice"
              :active-count="activeFilters.length"
              @pick-type="toggleType"
              @pick-difficulty="toggleDifficulty"
              @pick-duration="selectDuration"
              @pick-month="selectMonth"
              @pick-price="selectPrice"
              @clear="clearAndFetch" />
          </div>
          <div class="px-6 py-4 border-t border-gray-100 shrink-0">
            <button type="button" @click="filtersOpen = false"
              class="w-full bg-[var(--color-accent)] text-white py-4 rounded-full text-base font-extrabold cursor-pointer">
              {{ $t('ดู {toLocaleString} ทริป', { toLocaleString: resultCount.toLocaleString() }) }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <ProvincePicker
      :open="provinceOpen"
      :provinces="provinces"
      :selected="tripsStore.filters.province"
      @pick="selectProvince"
      @close="provinceOpen = false" />
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PackageCard from '../components/PackageCard.vue';
import PageHeader from '../components/PageHeader.vue';
import ProvincePicker from '../components/ProvincePicker.vue';
import ServiceTabs from '../components/ServiceTabs.vue';
import TripFilters from '../components/TripFilters.vue';
import { useTripsStore } from '../stores/trips';
import { useCategoriesStore } from '../stores/categories';
import { licenceNo } from '../lib/licence';
import { opensVanServices, tripOnlyCategories } from '../lib/serviceCategory';

const tripsStore = useTripsStore();
const categoriesStore = useCategoriesStore();
const route = useRoute();
const router = useRouter();

const filtersOpen = ref(false);
const provinceOpen = ref(false);
const resultsTop = ref(null);

/* ── ตัวเลือกคงที่ ────────────────────────────────────────── */

const destinationTabs = [
  { value: '', label: $t('ทั้งหมด'), icon: 'apps' },
  { value: 'domestic', label: $t('ในประเทศ'), icon: 'landscape' },
  { value: 'international', label: $t('ต่างประเทศ'), icon: 'public' },
];

const difficulties = [
  { value: 'easy', label: $t('ระดับเริ่มต้น') },
  { value: 'medium', label: $t('ระดับปานกลาง') },
  { value: 'hard', label: $t('ระดับท้าทาย') },
];

// ช่วงวันที่คนถามกันจริง ๆ ไม่ใช่ให้พิมพ์ตัวเลขเอง
const durations = [
  { key: '1', label: $t('ไปเช้า–เย็นกลับ'), min: 1, max: 1 },
  { key: '2-3', label: $t('2–3 วัน'), min: 2, max: 3 },
  { key: '4-6', label: $t('4–6 วัน'), min: 4, max: 6 },
  { key: '7', label: $t('7 วันขึ้นไป'), min: 7, max: '' },
];

// เดือนที่ออกเดินทาง: เดือนนี้ + 5 เดือนถัดไป (เวลาไทย) — ไกลกว่านั้นแทบไม่มีรอบเปิด
const months = (() => {
  const now = new Date(Date.now() + 7 * 3600 * 1000); // เวลาไทยใน UTC fields
  const list = [];
  for (let i = 0; i < 6; i++) {
    const d = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + i, 1));
    const key = `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
    const label = d.toLocaleDateString(DATE_LOCALE, {
      month: 'short',
      ...(d.getUTCFullYear() !== now.getUTCFullYear() ? { year: '2-digit' } : {}),
      timeZone: 'UTC',
    });
    list.push({ key, label });
  }
  return list;
})();

// งบต่อคน — ช่วงที่ราคาทริปกระจายจริง (ไปเช้าเย็นกลับ → ต่างประเทศ)
const prices = [
  { key: '-1500', min: '', max: '1500', label: $t('ไม่เกิน ฿1,500') },
  { key: '1500-3000', min: '1500', max: '3000', label: '฿1,500–3,000' },
  { key: '3000-6000', min: '3000', max: '6000', label: '฿3,000–6,000' },
  { key: '6000-15000', min: '6000', max: '15000', label: '฿6,000–15,000' },
  { key: '15000-', min: '15000', max: '', label: $t('฿15,000 ขึ้นไป') },
];

// หมวดบริการรถตู้ไม่ใช่ทริป — อยู่ในแท็บ "การเดินทาง" ด้านบนแทน
const categories = computed(() => tripOnlyCategories(categoriesStore.categories).map(c => ({
  value: c.slug,
  label: c.name,
})));

/* ── พาดหัวที่เปลี่ยนตามแท็บ ───────────────────────────────
   แต่ละปลายทางมีสิ่งที่ต้องรู้ก่อนต่างกัน จึงเขียนไว้ตรงนี้เลย แทนที่จะให้ไปเจอตอนกดจอง
   ต่างประเทศห้ามเหมาว่าบินหรือใช้พาสปอร์ตทุกทริป — ลาวนั่งรถไปได้และใช้ใบผ่านแดนได้ */
const heroCopy = computed(() => {
  const dest = tripsStore.filters.destination;
  if (tripsStore.filters.private) {
    return {
      eyebrow: $t('ทัวร์ส่วนตัว'),
      title: $t('ทัวร์ส่วนตัว ไปกันเฉพาะกลุ่มคุณ'),
      subtitle: $t('เลือกวัน เวลา และจำนวนคนเองได้ ราคาต่อคนถูกลงเมื่อไปกันหลายคน ไม่ต้องรวมกับคนอื่น'),
    };
  }
  if (activeProvince.value) {
    return {
      eyebrow: activeProvince.value.region_label || $t('ในประเทศ'),
      title: $t('ทริป{province}', { province: activeProvince.value.label }),
      subtitle: $t('ทุกทริปในจังหวัดนี้ที่เปิดรับจองอยู่ตอนนี้ กรองต่อตามประเภทหรือระยะเวลาได้'),
    };
  }
  if (dest === 'domestic') {
    return {
      eyebrow: $t('ในประเทศ'),
      title: $t('ดอย ทะเล น้ำตก ทั่วไทย'),
      subtitle: $t('มีรถรับจากจุดนัดหมายในหลายภาค ทุกรอบบอกจุดขึ้นรถและเวลาออกไว้ล่วงหน้า'),
    };
  }
  if (dest === 'international') {
    return {
      eyebrow: $t('ต่างประเทศ · ใบอนุญาต {licenceNo}', { licenceNo: licenceNo() }),
      title: $t('ข้ามพรมแดนไปเดินเขากับเรา'),
      subtitle: $t('บางทริปนั่งรถถึงเลย บางทริปต้องบินไป ดูวิธีเดินทาง เอกสารที่ต้องใช้ และจุดนัดพบได้ในหน้าของแต่ละทริป'),
    };
  }
  return {
    eyebrow: $t('ทริปทั้งหมด'),
    title: $t('ไปที่ไหนต่อดี'),
    subtitle: $t('ทุกทริปที่เปิดรับจองอยู่ตอนนี้ ทั้งในประเทศและต่างประเทศ กรองต่อตามประเภทหรือระยะเวลาได้'),
  };
});

/* ── จำนวนบนแท็บ มาจากข้อมูลจริง ไม่ใช่ผลลัพธ์หน้าที่กำลังดู ── */

function tabCount(value) {
  const facets = tripsStore.destinations;
  if (!facets) return null;
  if (value === 'domestic') return facets.domestic.count;
  if (value === 'international') return facets.international.count;
  return facets.total;
}

/* ── แถบปลายทางย่อย ─────────────────────────────────────── */

// จังหวัดที่มีทริปอยู่จริง (มากสุดก่อน) — ทริปต่างประเทศไม่มีจังหวัด
const provinces = computed(() => tripsStore.destinations?.domestic?.provinces || []);
const activeProvince = computed(() => {
  const key = tripsStore.filters.province;
  if (!key) return null;
  return provinces.value.find(p => p.key === key) || { key, label: key, count: '', region_label: '' };
});
const showProvincePill = computed(() =>
  provinces.value.length > 0 && tripsStore.filters.destination !== 'international');

const regionIcons = {
  north: 'filter_hdr', northeast: 'grass', central: 'apartment',
  east: 'waves', west: 'forest', south: 'beach_access',
};

const subRail = computed(() => {
  const facets = tripsStore.destinations;
  if (!facets) return { items: [], label: '', active: '' };

  // แท็บ "ทั้งหมด" โชว์ประเทศ เพราะเป็นสิ่งที่เพิ่งมีและหาเจอยากที่สุด
  const showCountries = tripsStore.filters.destination !== 'domestic';

  if (showCountries) {
    return {
      label: showProvincePill.value ? $t('เลือกปลายทาง') : $t('เลือกประเทศ'),
      active: tripsStore.filters.country,
      items: facets.international.countries.map(c => ({
        key: c.code, label: c.name, flag: c.flag, count: c.count,
      })),
    };
  }

  return {
    label: showProvincePill.value ? $t('เลือกจังหวัดหรือภาค') : $t('เลือกภาค'),
    active: tripsStore.filters.region,
    items: facets.domestic.regions.map(r => ({
      key: r.key, label: r.label, icon: regionIcons[r.key] || 'place', count: r.count,
    })),
  };
});

/* ── วิธีเดินทางของทริปต่างประเทศ ─────────────────────────── */

const travelOptions = [
  { value: '', label: $t('ทั้งหมด'), icon: '' },
  { value: 'road', label: $t('นั่งรถ'), icon: 'directions_bus' },
  { value: 'air', label: $t('เครื่องบิน'), icon: 'flight' },
];

const showTravelFilter = computed(() => {
  if (tripsStore.filters.destination !== 'international') return false;
  const travel = tripsStore.destinations?.international?.travel;
  // กำลังกรองอยู่ต้องเห็นปุ่มเสมอ ไม่งั้นเอาออกไม่ได้
  return Boolean(tripsStore.filters.travel) || (travel?.road > 0 && travel?.air > 0);
});

/* ── ตัวกรองที่เปิดอยู่ ───────────────────────────────────── */

const activeFilters = computed(() => {
  const chips = [];
  const f = tripsStore.filters;

  if (f.search) {
    chips.push({ key: 'search', label: `“${f.search}”`, clear: clearSearch });
  }
  if (f.country) {
    const country = tripsStore.destinations?.international.countries.find(c => c.code === f.country);
    chips.push({
      key: 'country',
      label: country ? `${country.flag} ${country.name}` : f.country,
      clear: () => { f.country = ''; applyFilters(); },
    });
  }
  if (f.travel) {
    chips.push({
      key: 'travel',
      label: travelOptions.find(o => o.value === f.travel)?.label || f.travel,
      clear: () => selectTravel(''),
    });
  }
  if (f.province) {
    chips.push({
      key: 'province',
      label: `📍 ${activeProvince.value?.label || f.province}`,
      clear: () => { f.province = ''; applyFilters(); },
    });
  }
  if (f.region) {
    const region = tripsStore.destinations?.domestic.regions.find(r => r.key === f.region);
    chips.push({ key: 'region', label: region?.label || f.region, clear: () => { f.region = ''; applyFilters(); } });
  }
  if (f.type) {
    const cat = categories.value.find(c => c.value === f.type);
    chips.push({ key: 'type', label: cat?.label || f.type, clear: () => { f.type = ''; applyFilters(); } });
  }
  if (f.difficulty) {
    const diff = difficulties.find(d => d.value === f.difficulty);
    chips.push({ key: 'difficulty', label: diff?.label || f.difficulty, clear: () => { f.difficulty = ''; applyFilters(); } });
  }
  if (activeDuration.value) {
    const dur = durations.find(d => d.key === activeDuration.value);
    chips.push({ key: 'duration', label: dur.label, clear: () => selectDuration(dur.key) });
  }
  if (f.month) {
    const m = months.find(x => x.key === f.month);
    chips.push({ key: 'month', label: m?.label || f.month, clear: () => selectMonth(f.month) });
  }
  if (activePrice.value) {
    const p = prices.find(x => x.key === activePrice.value);
    chips.push({ key: 'price', label: p.label, clear: () => selectPrice(p.key) });
  } else if (f.min_price !== '' || f.max_price !== '') {
    // ลิงก์ที่พิมพ์ช่วงเองมา (ไม่ตรงปุ่มไหน) ยังเอาออกได้
    const label = f.max_price === '' ? `฿${Number(f.min_price).toLocaleString()}+`
      : `฿${Number(f.min_price || 0).toLocaleString()}–${Number(f.max_price).toLocaleString()}`;
    chips.push({ key: 'price', label, clear: () => { f.min_price = ''; f.max_price = ''; applyFilters(); } });
  }
  if (f.date) {
    chips.push({ key: 'date', label: $t('ออกวันที่ {date}', { date: f.date }), clear: () => { f.date = ''; applyFilters(); } });
  }

  return chips;
});

const activeDuration = computed(() => {
  const f = tripsStore.filters;
  if (!f.min_days && !f.max_days) return '';
  return durations.find(d => String(d.min) === String(f.min_days) && String(d.max) === String(f.max_days))?.key || '';
});

const activePrice = computed(() => {
  const f = tripsStore.filters;
  if (f.min_price === '' && f.max_price === '') return '';
  return prices.find(p => p.min === String(f.min_price) && p.max === String(f.max_price))?.key || '';
});

const resultCount = computed(() => tripsStore.meta?.total ?? tripsStore.trips.length);

const emptyHint = computed(() => {
  if (activeFilters.value.length > 1) return $t('ลองเอาตัวกรองออกสักอย่างสองอย่าง แล้วดูใหม่อีกครั้ง');
  if (tripsStore.filters.search) return $t('ลองค้นด้วยชื่อสถานที่หรือชื่อดอยแทนชื่อเต็มของทริป');
  return $t('ปลายทางนี้ยังไม่มีรอบเปิดขายอยู่ตอนนี้ ลองดูปลายทางอื่นก่อนได้');
});

/* ── การกระทำ ───────────────────────────────────────────── */

// ค้นหาเป็นช่องพิมพ์ จึงหน่วงไว้ก่อนยิง ไม่งั้นยิงทุกตัวอักษร
const searchTerm = ref('');
let searchTimer = null;
watch(searchTerm, (value) => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    if (tripsStore.filters.search === value) return;
    tripsStore.filters.search = value;
    applyFilters();
  }, 400);
});

// กดกากบาทคือสั่งชัดเจน ไม่ต้องรอหน่วงเหมือนตอนพิมพ์
function clearSearch() {
  clearTimeout(searchTimer);
  searchTerm.value = '';
  if (!tripsStore.filters.search) return;
  tripsStore.filters.search = '';
  applyFilters();
}

function applyFilters(page = 1) {
  syncUrl();
  return tripsStore.fetchTrips(page);
}

// เก็บตัวกรองไว้ใน URL เพื่อให้ส่งลิงก์ต่อได้และรีเฟรชแล้วไม่หาย ใช้ replace
// เพื่อไม่ให้ทุกครั้งที่ติ๊กตัวกรองกลายเป็นประวัติย้อนกลับหนึ่งขั้น
function syncUrl() {
  const f = tripsStore.filters;
  const query = {};
  for (const key of ['destination', 'region', 'province', 'country', 'travel', 'type', 'difficulty', 'search', 'date', 'min_days', 'max_days', 'month', 'min_price', 'max_price']) {
    if (f[key]) query[key] = f[key];
  }
  if (f.private) query.private = '1';
  if (f.sort && f.sort !== 'popular') query.sort = f.sort;
  router.replace({ query });
}

// แท็บปลายทางล้างตัวเลือกย่อยของอีกฝั่งเสมอ ไม่งั้นจะเหลือ "ในประเทศ + เนปาล"
// ค้างอยู่แล้วผลลัพธ์ว่างโดยไม่มีอะไรบอกว่าทำไม
function selectDestination(value) {
  if (tripsStore.filters.destination === value) return;
  tripsStore.filters.destination = value;
  tripsStore.filters.region = '';
  tripsStore.filters.country = '';
  tripsStore.filters.travel = '';
  tripsStore.filters.province = '';
  applyFilters();
}

function selectTravel(value) {
  if (tripsStore.filters.travel === value) return;
  tripsStore.filters.travel = value;
  applyFilters();
}

function selectSubDestination(key) {
  const f = tripsStore.filters;
  // ภาคกับจังหวัดเลือกได้ทีละอย่าง — ภาคของทริป (trips.region) กับภาคของจังหวัด
  // มาจากคนละที่ ถ้าซ้อนกันอาจได้หน้าว่างทั้งที่จังหวัดนั้นมีทริป
  f.province = '';
  if (f.destination === 'domestic') {
    f.region = f.region === key ? '' : key;
  } else {
    f.country = f.country === key ? '' : key;
    // เลือกประเทศจากแท็บ "ทั้งหมด" = ตั้งใจดูทริปต่างประเทศ ย้ายแท็บให้ตรงกัน
    if (f.country) f.destination = 'international';
  }
  applyFilters();
}

// เลือกจังหวัด = ดูทริปในประเทศ ย้ายแท็บให้ตรงกัน (เหมือนเลือกประเทศจากแท็บ "ทั้งหมด")
function selectProvince(key) {
  provinceOpen.value = false;
  const f = tripsStore.filters;
  if (f.province === key) return;
  f.province = key;
  f.region = '';
  f.country = '';
  f.travel = '';
  if (key) f.destination = 'domestic';
  applyFilters();
}

function toggleType(value) {
  tripsStore.filters.type = tripsStore.filters.type === value ? '' : value;
  // ระดับความยากมีเฉพาะเดินป่า เปลี่ยนหมวดแล้วต้องไม่ค้างไว้
  if (tripsStore.filters.type !== 'trekking') tripsStore.filters.difficulty = '';
  applyFilters();
}

function toggleDifficulty(value) {
  tripsStore.filters.difficulty = tripsStore.filters.difficulty === value ? '' : value;
  applyFilters();
}

function selectDuration(key) {
  const f = tripsStore.filters;
  const next = durations.find(d => d.key === key);
  if (activeDuration.value === key) {
    f.min_days = '';
    f.max_days = '';
  } else {
    f.min_days = next.min;
    f.max_days = next.max;
  }
  applyFilters();
}

function selectMonth(key) {
  const f = tripsStore.filters;
  f.month = f.month === key ? '' : key;
  // วันเดียวกับเดือนอื่นซ้อนกันได้ผลว่าง — เลือกเดือนแล้วเลิกวันที่เจาะจง
  if (f.month) f.date = '';
  applyFilters();
}

function selectPrice(key) {
  const f = tripsStore.filters;
  const next = prices.find(p => p.key === key);
  if (activePrice.value === key) {
    f.min_price = '';
    f.max_price = '';
  } else {
    f.min_price = next.min;
    f.max_price = next.max;
  }
  applyFilters();
}

function clearAndFetch() {
  tripsStore.clearFilters();
  searchTerm.value = '';
  applyFilters();
}

function goToPage(page) {
  const meta = tripsStore.meta;
  if (!meta || page < 1 || page > meta.last_page || page === meta.current_page) return;
  tripsStore.fetchTrips(page).then(() => {
    resultsTop.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
}

const paginationPages = computed(() => {
  if (!tripsStore.meta) return [];
  const current = tripsStore.meta.current_page;
  const last = tripsStore.meta.last_page;
  const pages = [];

  if (last <= 7) {
    for (let i = 1; i <= last; i++) pages.push(i);
  } else {
    pages.push(1);
    if (current > 3) pages.push('...');
    for (let i = Math.max(2, current - 1); i <= Math.min(last - 1, current + 1); i++) {
      pages.push(i);
    }
    if (current < last - 2) pages.push('...');
    pages.push(last);
  }
  return pages;
});

/* ── เริ่มต้น ────────────────────────────────────────────── */

// แผ่นตัวกรองเปิดอยู่แล้วหน้าข้างหลังยังเลื่อนได้ = เลื่อนผิดชั้น ล็อกไว้ก่อน
watch([filtersOpen, provinceOpen], ([filters, province]) => {
  document.body.style.overflow = filters || province ? 'hidden' : '';
});
onUnmounted(() => {
  clearTimeout(searchTimer);
  document.body.style.overflow = '';
});

onMounted(() => {
  // ลิงก์เก่า /trips?type=van-service → หน้าบริการรถตู้ (หมวดนี้ไม่มีทริปแล้ว)
  if (opensVanServices(route.query.type)) {
    router.replace('/van-hire');
    return;
  }
  categoriesStore.fetchCategories();
  tripsStore.fetchDestinations();

  const q = route.query;
  const f = tripsStore.filters;
  if (q.type) f.type = q.type;
  if (q.date) f.date = q.date;
  if (q.difficulty) f.difficulty = q.difficulty;
  if (q.search) f.search = q.search;
  if (q.region) f.region = q.region;
  if (q.province) f.province = String(q.province);
  if (q.country) f.country = String(q.country).toUpperCase();
  if (q.min_days) f.min_days = q.min_days;
  if (q.max_days) f.max_days = q.max_days;
  if (/^\d{4}-\d{2}$/.test(String(q.month || ''))) f.month = String(q.month);
  if (/^\d+$/.test(String(q.min_price || ''))) f.min_price = String(q.min_price);
  if (/^\d+$/.test(String(q.max_price || ''))) f.max_price = String(q.max_price);
  if (['price_asc', 'price_desc', 'popular'].includes(q.sort)) f.sort = q.sort;
  if (['domestic', 'international'].includes(q.destination)) f.destination = q.destination;
  // ลิงก์ ?province=… อย่างเดียว (เช่นจากหน้าสถานที่) = ทริปในประเทศ
  if (f.province && !f.destination) f.destination = 'domestic';
  // ลิงก์ ?travel=road อย่างเดียว = ทริปต่างประเทศ (ในประเทศไม่มีตัวกรองนี้)
  f.travel = ['road', 'air'].includes(q.travel) && f.destination !== 'domestic' ? q.travel : '';
  if (f.travel) f.destination = 'international';
  f.private = Boolean(q.private);

  searchTerm.value = f.search;
  tripsStore.fetchTrips();
});

// แถบหมวดบริการสลับ "ทั้งหมด" ↔ "ทัวร์ส่วนตัว" ด้วยลิงก์ในหน้าเดิม — หน้าไม่ได้เปิดใหม่
// จึงต้องฟัง query เอง (syncUrl เขียน query เดียวกันกลับ ค่าตรงกันแล้วจะไม่ยิงซ้ำ)
watch(() => route.query.private, (value) => {
  const want = Boolean(value);
  if (tripsStore.filters.private === want) return;
  tripsStore.filters.private = want;
  applyFilters();
});
</script>

<style scoped>
@keyframes fadeUp {
  from { opacity: 0; transform: translateY(24px); }
  to { opacity: 1; transform: translateY(0); }
}

@keyframes sheetUp {
  from { transform: translateY(100%); }
  to { transform: translateY(0); }
}

@keyframes shimmer {
  from { background-position: 200% 0; }
  to { background-position: -200% 0; }
}

.animate-fade-in-up {
  animation: fadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
  opacity: 0;
}

.animate-sheet-up {
  animation: sheetUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

.skeleton {
  background: linear-gradient(90deg, #f1f1f1 25%, #e6e6e6 37%, #f1f1f1 63%);
  background-size: 200% 100%;
  animation: shimmer 1.4s ease-in-out infinite;
}

/* แถบปลายทางเลื่อนแนวนอนได้ แต่ไม่ต้องมีสกรอลบาร์มาบังชิป */
.no-scrollbar {
  scrollbar-width: none;
}
.no-scrollbar::-webkit-scrollbar {
  display: none;
}

@media (prefers-reduced-motion: reduce) {
  .animate-fade-in-up,
  .animate-sheet-up,
  .skeleton {
    animation: none;
    opacity: 1;
  }
}
</style>
