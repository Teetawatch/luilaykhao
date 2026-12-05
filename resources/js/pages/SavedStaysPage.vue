<template>
  <div class="font-anuphan bg-[var(--color-sand)] min-h-screen pt-6 sm:pt-8 pb-28 px-4">
    <div class="max-w-6xl mx-auto">
      <router-link to="/stays" class="inline-flex items-center gap-1 text-sm font-bold text-[var(--color-text-muted)] hover:text-[var(--color-accent)]">
        <span class="material-symbols-rounded icon-18">arrow_back</span> {{ $t('ที่พักชุมชน') }}
      </router-link>
      <h1 class="mt-3 text-3xl font-black text-[var(--color-text-dark)]">{{ $t('ที่พักที่บันทึกไว้') }}</h1>
      <p class="mt-1 text-[15px] text-[var(--color-text-muted)]">{{ $t('ติ๊ก "เทียบ" ได้สูงสุด 3 ที่ เพื่อดูราคา นโยบายยกเลิก และสิ่งอำนวยความสะดวกข้างกัน') }}</p>

      <div v-if="loading" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div v-for="n in 3" :key="n" class="h-72 rounded-3xl shimmer"></div>
      </div>

      <div v-else-if="!stays.length" class="mt-10 text-center">
        <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[#fff1f2] text-[#e11d48]">
          <span class="material-symbols-rounded icon-32">favorite</span>
        </span>
        <p class="mt-4 text-xl font-extrabold text-[var(--color-text-dark)]">{{ $t('ยังไม่ได้บันทึกที่พักไหน') }}</p>
        <p class="mt-1 text-[var(--color-text-muted)]">{{ $t('กดรูปหัวใจบนที่พักที่สนใจ แล้วกลับมาเทียบที่นี่') }}</p>
        <router-link to="/stays" class="mt-6 inline-flex rounded-full bg-[var(--color-accent)] px-6 py-3 text-sm font-bold text-white press">{{ $t('ดูที่พักทั้งหมด') }}</router-link>
      </div>

      <template v-else>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <article v-for="s in stays" :key="s.slug" class="card" :class="{ 'card--picked': picked.includes(s.slug) }">
            <router-link :to="`/stays/${s.slug}`" class="block relative">
              <img v-if="s.cover_image" :src="s.cover_image" :alt="s.name" class="h-44 w-full object-cover" loading="lazy" />
              <div v-else class="h-44 w-full bg-[var(--color-sand-dark)]"></div>
              <StaySaveButton :stay="s" class="absolute right-3 top-3" />
              <span v-if="!s.bookable" class="absolute left-3 top-3 rounded-full bg-black/70 px-3 py-1 text-[12px] font-bold text-white">{{ $t('ปิดรับจองชั่วคราว') }}</span>
            </router-link>
            <div class="p-4">
              <router-link :to="`/stays/${s.slug}`" class="block truncate text-lg font-extrabold text-[var(--color-text-dark)] hover:text-[var(--color-accent)]">{{ s.name }}</router-link>
              <p class="truncate text-[13px] font-semibold text-[var(--color-text-muted)]">{{ [s.type_label, s.province].filter(Boolean).join(' · ') }}</p>
              <div class="mt-3 flex items-end justify-between gap-2">
                <p v-if="s.price_from != null">
                  <span class="text-[12px] font-bold text-[var(--color-text-muted)]">{{ $t('เริ่ม') }}</span>
                  <span class="text-xl font-black text-[var(--color-text-dark)]"> ฿{{ money(s.price_from) }}</span>
                  <span class="text-[12px] font-semibold text-[var(--color-text-muted)]">{{ $t('/คืน') }}</span>
                </p>
                <p v-if="s.rating_count" class="text-[13px] font-bold text-[var(--color-text-dark)]">
                  <span class="material-symbols-rounded icon-16 align-[-3px] text-amber-500">star</span> {{ s.rating_avg.toFixed(1) }} <span class="text-[var(--color-text-muted)]">({{ s.rating_count }})</span>
                </p>
              </div>
              <p class="mt-2 text-[13px] font-semibold text-[var(--color-text-mid)]">
                {{ $t('ยกเลิกแบบ{label}', { label: s.cancellation_policy.label }) }} · {{ s.booking_mode === 'instant' ? $t('ยืนยันทันที') : $t('ส่งคำขอก่อนจ่าย') }}
              </p>
              <label class="compare-toggle mt-3" :class="{ 'is-disabled': !picked.includes(s.slug) && picked.length >= 3 }">
                <input type="checkbox" :checked="picked.includes(s.slug)" :disabled="!picked.includes(s.slug) && picked.length >= 3" @change="togglePick(s.slug)" />
                {{ $t('เทียบ') }}
              </label>
            </div>
          </article>
        </div>

        <!-- ตารางเทียบ -->
        <section v-if="compared.length >= 2" ref="compareEl" class="mt-10">
          <h2 class="text-2xl font-black text-[var(--color-text-dark)]">{{ $t('เทียบ {n} ที่พัก', { n: compared.length }) }}</h2>
          <div class="mt-4 overflow-x-auto rounded-3xl border border-[var(--color-sand-dark)] bg-white">
            <table class="compare">
              <thead>
                <tr>
                  <th></th>
                  <th v-for="s in compared" :key="s.slug">
                    <router-link :to="`/stays/${s.slug}`" class="block">
                      <img v-if="s.cover_image" :src="s.cover_image" :alt="s.name" class="mb-2 h-24 w-full rounded-xl object-cover" />
                      <span class="font-extrabold text-[var(--color-text-dark)] hover:text-[var(--color-accent)]">{{ s.name }}</span>
                    </router-link>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in rows" :key="row.label">
                  <th>{{ row.label }}</th>
                  <td v-for="s in compared" :key="s.slug" :class="{ best: row.best && row.best(s) }">
                    <template v-if="row.list">
                      <span v-if="!row.value(s).length" class="text-[var(--color-text-muted)]">—</span>
                      <span v-for="item in row.value(s)" :key="item" class="block">{{ item }}</span>
                    </template>
                    <template v-else>{{ row.value(s) }}</template>
                  </td>
                </tr>
                <tr>
                  <th></th>
                  <td v-for="s in compared" :key="s.slug">
                    <router-link :to="`/stays/${s.slug}`" class="inline-flex rounded-full bg-[var(--color-accent)] px-4 py-2 text-[13px] font-bold text-white press">{{ $t('ดูห้องว่าง') }}</router-link>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="mt-2 text-[12px] text-[var(--color-text-muted)]">{{ $t('ราคาเป็นราคาเริ่มต้นต่อคืน ราคาจริงขึ้นกับวันที่และจำนวนคน — เลือกวันที่หน้าที่พักเพื่อดูยอดจริง') }}</p>
        </section>
      </template>
    </div>

    <div v-if="picked.length" class="compare-bar">
      <span class="font-bold">{{ $t('เลือกเทียบ {n}/3', { n: picked.length }) }}</span>
      <button type="button" class="text-[13px] font-bold underline opacity-80" @click="picked = []">{{ $t('ล้าง') }}</button>
      <button type="button" class="compare-bar__go press" :disabled="picked.length < 2" @click="goCompare">
        {{ picked.length < 2 ? $t('เลือกอีกอย่างน้อย 1 ที่') : $t('ดูตารางเทียบ') }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, nextTick, onMounted, ref } from 'vue';
import StaySaveButton from '../components/stays/StaySaveButton.vue';
import { useSavedStaysStore } from '../stores/savedStays';

const store = useSavedStaysStore();
const loading = ref(true);
const picked = ref([]);
const compareEl = ref(null);

const stays = computed(() => store.items);
const compared = computed(() => picked.value.map((slug) => stays.value.find((s) => s.slug === slug)).filter(Boolean));

function money(n) {
  return Math.round(Number(n || 0)).toLocaleString(DATE_LOCALE);
}

const minPrice = computed(() => Math.min(...compared.value.map((s) => s.price_from ?? Infinity)));
const maxRating = computed(() => Math.max(...compared.value.map((s) => (s.rating_count ? s.rating_avg : 0))));
const policyRank = { flexible: 3, moderate: 2, strict: 1 };
const bestPolicy = computed(() => Math.max(...compared.value.map((s) => policyRank[s.cancellation_policy.key] || 0)));

const rows = computed(() => [
  {
    label: $t('ราคาเริ่มต้น/คืน'),
    value: (s) => (s.price_from != null ? `฿${money(s.price_from)}${s.price_to && s.price_to !== s.price_from ? ` – ฿${money(s.price_to)}` : ''}` : '—'),
    best: (s) => compared.value.length > 1 && s.price_from === minPrice.value,
  },
  {
    label: $t('คะแนนรีวิว'),
    value: (s) => (s.rating_count ? `★ ${s.rating_avg.toFixed(1)} (${s.rating_count})` : $t('ยังไม่มีรีวิว')),
    best: (s) => s.rating_count > 0 && s.rating_avg === maxRating.value,
  },
  { label: $t('ประเภท'), value: (s) => s.type_label },
  { label: $t('ที่ตั้ง'), value: (s) => [s.district, s.province].filter(Boolean).join(', ') || '—' },
  { label: $t('การจอง'), value: (s) => (s.booking_mode === 'instant' ? $t('ยืนยันทันทีหลังจ่าย') : $t('ส่งคำขอ ที่พักยืนยันก่อนจ่าย')) },
  {
    label: $t('การยกเลิก'),
    value: (s) => [s.cancellation_policy.label, ...s.cancellation_policy.lines],
    list: true,
    best: (s) => (policyRank[s.cancellation_policy.key] || 0) === bestPolicy.value,
  },
  { label: $t('เช็คอิน / เช็คเอาต์'), value: (s) => `${s.check_in_time} / ${s.check_out_time}` },
  { label: $t('พักได้สูงสุด/ห้อง'), value: (s) => (s.max_guests ? $t('{n} คน', { n: s.max_guests }) : '—') },
  { label: $t('แบบห้อง'), value: (s) => $t('{n} แบบ', { n: s.room_type_count }) },
  { label: $t('อาหารเช้า'), value: (s) => (s.breakfast ? $t('มีห้องที่รวมอาหารเช้า') : '—') },
  { label: $t('สิ่งอำนวยความสะดวก'), value: (s) => s.amenities.map((a) => a.label), list: true },
]);

function togglePick(slug) {
  picked.value = picked.value.includes(slug)
    ? picked.value.filter((x) => x !== slug)
    : [...picked.value, slug].slice(0, 3);
}

async function goCompare() {
  await nextTick();
  compareEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

onMounted(async () => {
  document.title = $t('ที่พักที่บันทึกไว้ | ลุยเลเขา');
  await store.load();
  // เข้ามาครั้งแรกมี 2–3 ที่ — ติ๊กเทียบให้เลย
  if (store.items.length >= 2 && store.items.length <= 3) picked.value = store.items.map((s) => s.slug);
  loading.value = false;
});
</script>

<style scoped>
.card { overflow: hidden; border-radius: 1.5rem; background: #fff; border: 1px solid var(--color-sand-dark); }
.card--picked { border-color: var(--color-accent); box-shadow: inset 0 0 0 1px var(--color-accent); }
.compare-toggle { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.4rem 0.85rem; border-radius: 999px; background: var(--color-sand); font-size: 13px; font-weight: 800; color: var(--color-text-dark); cursor: pointer; }
.compare-toggle.is-disabled { opacity: 0.5; cursor: not-allowed; }
.compare { width: 100%; min-width: 640px; border-collapse: collapse; font-size: 14px; }
.compare th, .compare td { padding: 0.8rem 1rem; vertical-align: top; text-align: left; border-bottom: 1px solid var(--color-sand); }
.compare thead th { width: calc((100% - 10rem) / 3); }
.compare thead th:first-child, .compare tbody th { width: 10rem; font-size: 13px; font-weight: 800; color: var(--color-text-muted); }
.compare td { color: var(--color-text-dark); }
.compare td.best { background: #ecfdf5; font-weight: 800; color: #047857; }
.compare-bar { position: fixed; left: 50%; bottom: 1.25rem; transform: translateX(-50%); z-index: 40; display: flex; align-items: center; gap: 0.9rem; padding: 0.6rem 0.6rem 0.6rem 1.1rem; border-radius: 999px; background: var(--color-text-dark); color: #fff; font-size: 14px; }
.compare-bar__go { padding: 0.55rem 1.1rem; border-radius: 999px; background: var(--color-accent); color: #fff; font-weight: 800; }
.compare-bar__go:disabled { opacity: 0.5; }
</style>
