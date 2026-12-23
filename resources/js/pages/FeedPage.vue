<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32">
    <PageHeader
      :title="$t('ฟีดจากนักเดินทาง')"
      :subtitle="$t('รูปและเรื่องเล่าจากนักเดินทางและครีเอเตอร์ ไม่ได้ผ่านการคัดของทีมงาน')"
      :crumbs="[{ to: '/reviews', label: $t('รีวิว & ชุมชน') }]"
      container="max-w-5xl px-4 sm:px-6"
    />
    <div class="max-w-5xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8">
      <router-link
        to="/creator"
        class="mb-5 flex items-center gap-3 rounded-[18px] border border-[#F3E3BF] bg-[#FFF7E6] px-4 py-3 hover:border-[#B45309] transition-colors"
      >
        <span class="material-symbols-rounded text-[24px] text-[#B45309]">edit_note</span>
        <span class="flex-1 text-[13px] sm:text-[14px] font-bold text-[#1a1c1c]">{{ $t('เล่าทริป ได้เงินจริง') }} <span class="font-normal text-[var(--color-text-muted)]">· {{ $t('เล่าทริปที่อยากแนะนำ ได้โบนัสและค่าคอมมิชชันจริง') }}</span></span>
        <span class="material-symbols-rounded text-[20px] text-[#B45309]">chevron_right</span>
      </router-link>
      <!-- ทั้งหมด / เรื่องเล่า / รูปจากทริป + ปุ่มเขียนโพสต์ -->
      <div class="flex items-center gap-2 mb-5">
      <div class="flex gap-2 overflow-x-auto flex-1 min-w-0">
        <button
          v-for="tab in tabs"
          :key="tab.value"
          type="button"
          class="shrink-0 rounded-full px-4 py-2 text-[13px] font-bold border transition-colors"
          :class="kind === tab.value
            ? 'bg-[var(--color-accent)] border-[var(--color-accent)] text-white'
            : 'bg-white border-[var(--color-sand-dark)] text-[var(--color-text-muted)]'"
          @click="setKind(tab.value)"
        >{{ tab.label }}</button>
      </div>
        <button
          type="button"
          class="hidden sm:inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[var(--color-accent)] px-4 py-2 text-[13px] font-bold text-white hover:opacity-90 transition-opacity"
          @click="openComposer"
        >
          <span class="material-symbols-rounded text-[20px]">add</span>{{ $t('เขียนโพสต์') }}
        </button>
      </div>

      <div v-if="loading" class="columns-2 lg:columns-3 gap-3 sm:gap-4">
        <div
          v-for="i in 6"
          :key="i"
          class="mb-3 sm:mb-4 break-inside-avoid bg-white rounded-[18px] border border-[var(--color-sand-dark)] overflow-hidden animate-pulse"
        >
          <div class="bg-[#EDF1F1]" :class="i % 2 ? 'aspect-[3/4]' : 'aspect-square'"></div>
          <div class="p-3 space-y-2">
            <div class="h-3 w-3/4 bg-[#EDF1F1] rounded"></div>
            <div class="h-3 w-1/2 bg-[#EDF1F1] rounded"></div>
          </div>
        </div>
      </div>

      <div v-else-if="!posts.length" class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 sm:p-8 text-center">
        <span class="material-symbols-rounded text-[44px] text-[#B4C4C4]">photo_library</span>
        <p class="text-[#1a1c1c] font-bold mt-3 mb-1">{{ $t('ยังไม่มีโพสต์ในฟีด') }}</p>
        <p class="text-[var(--color-text-muted)] text-sm">{{ $t('พอมีคนกลับจากทริปและแชร์รูป จะขึ้นที่นี่') }}</p>
        <button
          type="button"
          class="mt-4 inline-flex items-center gap-1.5 rounded-full bg-[var(--color-accent)] px-5 py-2.5 text-[13px] font-bold text-white"
          @click="openComposer"
        >
          <span class="material-symbols-rounded text-[20px]">add</span>{{ $t('เขียนโพสต์') }}
        </button>
      </div>

      <template v-else>
        <!-- waterfall: รูปตั้ง/นอนคงสัดส่วนจริง ฟีดจึงไม่ถูกครอปจนดูเหมือนกันหมด -->
        <div class="columns-2 lg:columns-3 gap-3 sm:gap-4">
          <router-link
            v-for="post in posts"
            :key="post.id"
            :to="`/feed/${post.id}`"
            class="mb-3 sm:mb-4 break-inside-avoid block bg-white rounded-[18px] border border-[var(--color-sand-dark)] overflow-hidden hover:border-[var(--color-accent)] transition-colors"
          >
            <div class="relative">
              <img
                :src="post.cover?.url"
                :alt="post.title || post.caption || $t('รูปจากนักเดินทาง')"
                :style="{ aspectRatio: coverRatio(post) }"
                loading="lazy"
                class="w-full object-cover bg-[#EDF1F1]"
              />
              <span
                v-if="post.kind === 'story'"
                class="absolute top-2.5 left-2.5 bg-white/90 text-[#1a1c1c] text-[11px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1"
              ><span class="material-symbols-rounded text-[14px]">menu_book</span>{{ $t('เรื่องเล่า') }}</span>
              <span
                v-else-if="post.photos.length > 1"
                class="absolute top-2.5 right-2.5 bg-black/55 text-white text-[11px] font-bold px-2 py-0.5 rounded-full"
              >{{ $t('{photosCount} รูป', { photosCount: post.photos.length }) }}</span>
              <span
                v-if="post.featured"
                class="absolute bottom-2.5 left-2.5 bg-[#FFF4D6] text-[#8A5A00] text-[11px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1"
              ><span class="material-symbols-rounded text-[14px]">workspace_premium</span>{{ $t('ทีมงานคัดเลือก') }}</span>
            </div>

            <div class="p-3 space-y-2">
              <p v-if="post.title" class="font-bold text-[14px] text-[#1a1c1c] leading-snug line-clamp-2">{{ post.title }}</p>
              <p v-else-if="post.excerpt" class="text-[13px] text-[#1a1c1c] leading-relaxed line-clamp-3">{{ post.excerpt }}</p>

              <p v-if="post.trip?.title" class="text-[11px] font-bold text-[var(--color-accent)] truncate">
                {{ post.trip.title }}
              </p>

              <div class="flex items-center gap-2">
                <img
                  v-if="post.user?.avatar_url"
                  :src="post.user.avatar_url"
                  :alt="post.user?.name || ''"
                  class="w-5 h-5 rounded-full object-cover"
                />
                <span
                  v-else
                  class="w-5 h-5 rounded-full bg-[#E8EEEF] text-[var(--color-text-muted)] text-[10px] font-bold flex items-center justify-center"
                >{{ (post.user?.name || $t('น'))[0] }}</span>
                <span class="text-[11px] text-[var(--color-text-muted)] truncate flex-1">{{ post.user?.name || $t('นักเดินทาง') }}</span>
                <span
                  v-if="post.user?.is_creator"
                  class="material-symbols-rounded text-[14px] text-[#B45309] shrink-0"
                  :title="$t('ครีเอเตอร์')"
                >edit_note</span>
                <span
                  class="flex items-center gap-0.5 text-[11px] font-bold"
                  :class="post.liked_by_me ? 'text-rose-500' : 'text-[#8A9A9A]'"
                >
                  <span class="material-symbols-rounded text-[15px]" :style="post.liked_by_me ? { fontVariationSettings: `'FILL' 1` } : null">favorite</span>
                  {{ post.likes_count }}
                </span>
              </div>
            </div>
          </router-link>
        </div>

        <div v-if="hasMore" class="mt-6 sm:mt-8 text-center">
          <button
            type="button"
            :disabled="loadingMore"
            class="inline-flex items-center gap-2 rounded-[14px] border border-[var(--color-sand-dark)] bg-white px-6 py-3 text-sm font-bold text-[var(--color-accent)] disabled:opacity-50"
            @click="loadMore"
          >
            {{ loadingMore ? $t('กำลังโหลด...') : $t('ดูเพิ่มเติม') }}
          </button>
        </div>
      </template>
    </div>

    <!-- ปุ่ม "+" ลอยมุมขวาล่าง — เริ่มโพสต์ได้ทันทีไม่ว่าเลื่อนไปถึงไหน -->
    <button
      type="button"
      class="feed-fab"
      :aria-label="$t('เขียนโพสต์')"
      :title="$t('เขียนโพสต์')"
      @click="openComposer"
    >
      <span class="material-symbols-rounded">add</span>
    </button>

    <TripPostComposer
      :open="composerOpen"
      :initial-story="kind === 'story'"
      @close="composerOpen = false"
      @posted="onPosted"
    />
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import PageHeader from '../components/PageHeader.vue';
import TripPostComposer from '../components/feed/TripPostComposer.vue';
import { computed, onMounted, ref } from 'vue';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import { useAuthModal } from '../stores/authModal';

const auth = useAuthStore();
const composerOpen = ref(false);

const posts = ref([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const loadingMore = ref(false);
const kind = ref('');

const tabs = computed(() => [
  { value: '', label: $t('ทั้งหมด') },
  { value: 'story', label: $t('เรื่องเล่า') },
  { value: 'moment', label: $t('รูปจากทริป') },
]);

const hasMore = computed(() => page.value < lastPage.value);

/** สัดส่วนรูปปก — จำกัดไว้ไม่ให้รูปพาโนรามา/รูปยาวทำให้การ์ดสูงหรือเตี้ยเกิน */
function coverRatio(post) {
  const w = Number(post.cover?.width) || 4;
  const h = Number(post.cover?.height) || 3;
  const ratio = Math.min(Math.max(w / h, 0.75), 1.34);
  return String(ratio);
}

async function fetchPage(target) {
  const params = { page: target, per_page: 18 };
  if (kind.value) params.kind = kind.value;
  const res = await api.get('/trip-posts', { params });
  const body = res.data;

  page.value = body.meta?.current_page ?? target;
  lastPage.value = body.meta?.last_page ?? page.value;

  return body.data || [];
}

async function reload() {
  loading.value = true;
  try {
    posts.value = await fetchPage(1);
  } catch {
    posts.value = [];
  } finally {
    loading.value = false;
  }
}

function setKind(value) {
  if (kind.value === value) return;
  kind.value = value;
  reload();
}

async function loadMore() {
  loadingMore.value = true;
  try {
    posts.value.push(...await fetchPage(page.value + 1));
  } finally {
    loadingMore.value = false;
  }
}

/** ปุ่ม "+" — แขกเข้าสู่ระบบก่อน (หน้าต่างเด้งทับ ไม่ต้องเปลี่ยนหน้า) แล้วเปิดต่อให้เลย */
async function openComposer() {
  if (!auth.isLoggedIn) {
    const ok = await useAuthModal().show({ redirect: null });
    if (!ok) return;
  }
  composerOpen.value = true;
}

/** โพสต์ใหม่ขึ้นบนสุดของฟีด — โหลดหน้าแรกใหม่ให้เห็นโพสต์ของตัวเองทันที */
function onPosted(post) {
  if (post && kind.value && post.kind !== kind.value) kind.value = '';
  reload();
}

onMounted(reload);
</script>

<style scoped>
/* แนวเดียวกับปุ่มกลับขึ้นบน (App.vue: right-8 bottom-24 ขนาด 56px) ที่โผล่เหนือปุ่มนี้ */
.feed-fab {
  position: fixed;
  right: 2rem;
  bottom: calc(1.5rem + env(safe-area-inset-bottom, 0px));
  z-index: 140;
  width: 56px;
  height: 56px;
  border-radius: 999px;
  background: var(--color-accent);
  color: #fff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 10px 24px rgba(15, 23, 42, 0.22);
  transition: transform 0.15s ease;
}
.feed-fab:hover {
  transform: scale(1.06);
}
.feed-fab .material-symbols-rounded {
  font-size: 32px;
}
</style>
