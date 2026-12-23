<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32">
    <div v-if="loading" class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 sm:pt-10 animate-pulse">
      <div class="aspect-[4/3] sm:aspect-[16/9] rounded-[20px] bg-[#EDF1F1]"></div>
      <div class="h-6 w-2/3 bg-[#EDF1F1] rounded mt-6"></div>
      <div class="h-3 w-1/3 bg-[#EDF1F1] rounded mt-3"></div>
    </div>

    <div v-else-if="!post" class="max-w-3xl mx-auto px-4 sm:px-6 pt-10">
      <div class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 sm:p-8 text-center">
        <span class="material-symbols-rounded text-[44px] text-[#B4C4C4]">hide_image</span>
        <p class="text-[#1a1c1c] font-bold mt-3 mb-1">{{ $t('ไม่พบโพสต์นี้') }}</p>
        <p class="text-[var(--color-text-muted)] text-sm">{{ $t('โพสต์อาจถูกลบหรือซ่อนไปแล้ว') }}</p>
        <router-link to="/feed" class="inline-block mt-4 font-bold text-[var(--color-accent)] text-sm">{{ $t('กลับไปที่ฟีด') }}</router-link>
      </div>
    </div>

    <article v-else class="max-w-3xl mx-auto px-4 sm:px-6 pt-4 sm:pt-8">
      <nav class="text-[12px] text-[#8A9A9A] mb-3 flex items-center gap-1.5">
        <router-link to="/feed" class="font-bold text-[var(--color-accent)]">{{ $t('ฟีดจากนักเดินทาง') }}</router-link>
        <span class="material-symbols-rounded text-[16px]">chevron_right</span>
        <span class="truncate">{{ isStory ? $t('เรื่องเล่า') : $t('รูปจากทริป') }}</span>
      </nav>

      <!-- รูปหัว: เรื่องเล่า = รูปปก, โพสต์สั้น = ทุกรูปเลื่อนดูได้ -->
      <div class="rounded-[20px] overflow-hidden bg-[#EDF1F1]">
        <img
          v-if="isStory && post.cover?.url"
          :src="post.cover.url"
          :alt="post.title || ''"
          class="w-full max-h-[70vh] object-cover"
        />
        <div v-else class="flex overflow-x-auto snap-x snap-mandatory">
          <img
            v-for="(photo, i) in post.photos"
            :key="i"
            :src="photo.url"
            :alt="post.caption || $t('รูปจากนักเดินทาง')"
            class="w-full shrink-0 snap-center max-h-[75vh] object-contain bg-black"
          />
        </div>
      </div>
      <p v-if="!isStory && post.photos.length > 1" class="text-[11px] text-[#8A9A9A] mt-2 text-center">
        {{ $t('{photosCount} รูป', { photosCount: post.photos.length }) }} · {{ $t('เลื่อนดูรูปถัดไป') }}
      </p>

      <p
        v-if="post.featured"
        class="inline-flex items-center gap-1 mt-5 px-2.5 py-1 rounded-full bg-[#FFF4D6] text-[#8A5A00] text-[12px] font-bold"
      >
        <span class="material-symbols-rounded text-[15px]">workspace_premium</span>{{ $t('ทีมงานคัดเลือก') }}
      </p>

      <h1 v-if="isStory" class="text-[24px] sm:text-[32px] font-bold text-[#1a1c1c] leading-tight mt-6">{{ post.title }}</h1>

      <!-- ผู้เขียน + ทริป -->
      <div class="flex items-center gap-3 mt-5">
        <img
          v-if="post.user?.avatar_url"
          :src="post.user.avatar_url"
          :alt="post.user?.name || ''"
          class="w-10 h-10 rounded-full object-cover"
        />
        <span
          v-else
          class="w-10 h-10 rounded-full bg-[#E8EEEF] text-[var(--color-text-muted)] text-[14px] font-bold flex items-center justify-center"
        >{{ (post.user?.name || $t('น'))[0] }}</span>
        <div class="min-w-0 flex-1">
          <p class="font-bold text-[14px] text-[#1a1c1c] truncate">
            {{ post.user?.name || $t('นักเดินทาง') }}
            <TierBadge :tier="post.user?.tier" :label="post.user?.tier_label" size="sm" class="ml-1" />
            <span
              v-if="post.user?.is_creator"
              class="ml-1 inline-flex items-center gap-0.5 rounded-full bg-[#FFF4D6] px-2 py-0.5 align-middle text-[11px] font-bold text-[#8A5A00]"
            ><span class="material-symbols-rounded text-[13px]">edit_note</span>{{ $t('ครีเอเตอร์') }}</span>
          </p>
          <p class="text-[12px] text-[#8A9A9A] truncate">
            {{ dateLabel(post.created_at) }}<template v-if="post.place_name"> · {{ post.place_name }}</template>
          </p>
        </div>
      </div>

      <!-- เนื้อหา -->
      <div class="mt-6 space-y-5 text-[15px] sm:text-[16px] leading-[1.8] text-[#1a1c1c]">
        <template v-if="isStory">
          <template v-for="(block, i) in post.blocks" :key="i">
            <p v-if="block.type === 'text'" class="whitespace-pre-line">{{ block.text }}</p>
            <figure v-else-if="block.type === 'photo'">
              <img :src="block.url" :alt="block.caption || post.title || ''" loading="lazy" class="w-full rounded-[16px]" />
              <figcaption v-if="block.caption" class="text-[12px] text-[#8A9A9A] mt-2 text-center">{{ block.caption }}</figcaption>
            </figure>
          </template>
        </template>
        <p v-else-if="post.caption" class="whitespace-pre-line">{{ post.caption }}</p>
      </div>

      <!-- ทริปที่เล่าถึง -->
      <router-link
        v-if="post.trip?.slug"
        :to="`/trips/${post.trip.slug}`"
        @click="rememberCreator"
        class="mt-8 flex items-center gap-3 bg-white rounded-[16px] border border-[var(--color-sand-dark)] p-4 hover:border-[var(--color-accent)] transition-colors"
      >
        <span class="material-symbols-rounded text-[26px] text-[var(--color-accent)]">hiking</span>
        <div class="min-w-0 flex-1">
          <p class="text-[11px] text-[#8A9A9A] font-bold">{{ $t('เล่าจากทริป') }}</p>
          <p class="font-bold text-[14px] text-[#1a1c1c] truncate">{{ post.trip.title }}</p>
        </div>
        <span class="text-[13px] font-bold text-[var(--color-accent)] shrink-0">{{ $t('ดูทริปนี้') }}</span>
      </router-link>

      <!-- ถูกใจ / แชร์ -->
      <div class="flex items-center gap-5 mt-6 pb-5 border-b border-[var(--color-sand-dark)]">
        <button
          type="button"
          class="flex items-center gap-1.5 text-[13px] font-bold"
          :class="post.liked_by_me ? 'text-rose-500' : 'text-[var(--color-text-muted)]'"
          @click="toggleLike"
        >
          <span class="material-symbols-rounded text-[22px]" :style="post.liked_by_me ? { fontVariationSettings: `'FILL' 1` } : null">favorite</span>
          {{ post.likes_count }}
        </button>
        <span class="flex items-center gap-1.5 text-[13px] font-bold text-[var(--color-text-muted)]">
          <span class="material-symbols-rounded text-[20px]">chat_bubble</span>
          {{ post.comments_count }}
        </span>
        <button type="button" class="ml-auto flex items-center gap-1.5 text-[13px] font-bold text-[var(--color-text-muted)]" @click="share">
          <span class="material-symbols-rounded text-[20px]">ios_share</span>
          {{ $t('แชร์') }}
        </button>
      </div>

      <!-- คอมเมนต์ -->
      <section class="mt-5">
        <h2 class="font-bold text-[15px] text-[#1a1c1c] mb-3">{{ $t('{comments_count} ความเห็น', { comments_count: post.comments_count }) }}</h2>

        <div v-if="commentsLoading" class="py-6 flex justify-center">
          <div class="w-6 h-6 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
        </div>
        <ul v-else-if="comments.length" class="space-y-3">
          <li v-for="comment in comments" :key="comment.id" class="flex gap-2.5">
            <img
              v-if="comment.user?.avatar_url"
              :src="comment.user.avatar_url"
              :alt="comment.user?.name || ''"
              class="w-8 h-8 rounded-full object-cover shrink-0"
            />
            <span
              v-else
              class="w-8 h-8 rounded-full bg-[#E8EEEF] text-[var(--color-text-muted)] text-[12px] font-bold flex items-center justify-center shrink-0"
            >{{ (comment.user?.name || $t('น'))[0] }}</span>
            <div class="min-w-0">
              <p class="text-[13px] text-[#1a1c1c]">
                <span class="font-bold">{{ comment.user?.name || $t('นักเดินทาง') }}</span>
                {{ comment.body }}
              </p>
              <p class="text-[11px] text-[#8A9A9A] mt-0.5">{{ dateLabel(comment.created_at) }}</p>
            </div>
          </li>
        </ul>
        <p v-else class="text-[13px] text-[#8A9A9A]">{{ $t('ยังไม่มีความเห็น') }}</p>

        <form v-if="isLoggedIn" class="mt-4 flex gap-2" @submit.prevent="submitComment">
          <input
            v-model.trim="commentBody"
            maxlength="500"
            :placeholder="$t('เขียนความเห็น...')"
            class="flex-1 min-w-0 rounded-[12px] border border-[var(--color-sand-dark)] bg-white px-3.5 py-2.5 text-sm"
          />
          <button
            type="submit"
            :disabled="!commentBody || posting"
            class="rounded-[12px] bg-[var(--color-accent)] text-white px-4 py-2.5 text-[13px] font-bold shrink-0 disabled:opacity-40"
          >{{ $t('ส่ง') }}</button>
        </form>
        <p v-else class="mt-4 text-[13px] text-[#8A9A9A]">
          <router-link :to="{ path: '/login', query: { redirect: route.fullPath } }" class="font-bold text-[var(--color-accent)]">{{ $t('เข้าสู่ระบบ') }}</router-link> {{ $t('เพื่อกดถูกใจและแสดงความเห็น') }}
        </p>
      </section>

      <!-- เรื่องอื่นจากทริปเดียวกัน -->
      <section v-if="more.length" class="mt-10">
        <h2 class="font-bold text-[16px] text-[#1a1c1c] mb-3">{{ $t('เล่าจากทริปเดียวกัน') }}</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
          <router-link
            v-for="item in more"
            :key="item.id"
            :to="`/feed/${item.id}`"
            class="bg-white rounded-[16px] border border-[var(--color-sand-dark)] overflow-hidden"
          >
            <img :src="item.cover?.url" :alt="item.title || item.excerpt || ''" loading="lazy" class="w-full aspect-square object-cover" />
            <p class="p-2.5 text-[12px] font-bold text-[#1a1c1c] line-clamp-2">{{ item.title || item.excerpt || item.user?.name }}</p>
          </router-link>
        </div>
      </section>
    </article>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useHead } from '@unhead/vue';
import api from '../lib/axios';
import TierBadge from '../components/TierBadge.vue';
import { useAuthStore } from '../stores/auth';
import { useToast } from '../lib/toast';
import { rememberFromPost } from '../lib/partnerRef';
import { apiErrorMessage } from '../lib/apiError';
import { thaiShort as dateLabel } from '../lib/thaiDate';

/**
 * โพสต์เดี่ยวในฟีดนักเดินทาง (/feed/:id) — ทั้งเรื่องเล่าและโพสต์รูป
 * เป็นปลายทางของลิงก์ที่ถูกแชร์ หัวหน้า (og) ฝั่งเซิร์ฟเวอร์ทำไว้แล้วใน SeoMeta
 */
const route = useRoute();
const auth = useAuthStore();
const toast = useToast();

const post = ref(null);
const loading = ref(true);
const comments = ref([]);
const commentsLoading = ref(false);
const commentBody = ref('');
const posting = ref(false);
const more = ref([]);

const isLoggedIn = computed(() => auth.isLoggedIn);
const isStory = computed(() => post.value?.kind === 'story');

// ครีเอเตอร์ได้คอมเมื่อคนอ่านไปจองทริปจากโพสต์ — ไม่นับโพสต์ของตัวเอง
function rememberCreator() {
  if (!post.value || post.value.is_mine) return;
  if (post.value.creator_code) rememberFromPost(post.value.creator_code, post.value.id);
  // สถิติ "กดดูทริป" ให้ผู้เขียน — ไม่รอผล ไม่ขวางการเปิดหน้าทริป
  api.post(`/trip-posts/${post.value.id}/trip-click`).catch(() => {});
}

useHead({
  title: computed(() => {
    if (!post.value) return $t('ฟีดจากนักเดินทาง');
    if (post.value.title) return post.value.title;
    return $t('{name} เล่าทริป {trip}', { name: post.value.user?.name || $t('นักเดินทาง'), trip: post.value.trip?.title || '' });
  }),
});

async function load(id) {
  loading.value = true;
  post.value = null;
  comments.value = [];
  more.value = [];
  try {
    const res = await api.get(`/trip-posts/${id}`);
    post.value = res.data?.data || null;
  } catch {
    post.value = null;
  } finally {
    loading.value = false;
  }
  if (!post.value) return;

  loadComments();
  loadMore();
}

async function loadComments() {
  if (!post.value?.comments_count) return;
  commentsLoading.value = true;
  try {
    const res = await api.get(`/trip-posts/${post.value.id}/comments`);
    comments.value = res.data?.data || [];
  } finally {
    commentsLoading.value = false;
  }
}

async function loadMore() {
  const slug = post.value?.trip?.slug;
  if (!slug) return;
  try {
    const res = await api.get(`/trips/${slug}/posts`, { params: { exclude: post.value.id, per_page: 6 } });
    more.value = res.data?.data || [];
  } catch {
    more.value = [];
  }
}

async function toggleLike() {
  if (!isLoggedIn.value) {
    toast.error($t('เข้าสู่ระบบเพื่อกดถูกใจ'));
    return;
  }
  const target = post.value;
  const wasLiked = target.liked_by_me;
  target.liked_by_me = !wasLiked;
  target.likes_count += wasLiked ? -1 : 1;
  try {
    const res = await api.post(`/trip-posts/${target.id}/like`);
    const data = res.data?.data;
    if (data) {
      target.liked_by_me = data.liked ?? target.liked_by_me;
      target.likes_count = data.likes_count ?? target.likes_count;
    }
  } catch {
    target.liked_by_me = wasLiked;
    target.likes_count += wasLiked ? 1 : -1;
    toast.error($t('กดถูกใจไม่สำเร็จ'));
  }
}

async function submitComment() {
  if (!post.value || !commentBody.value) return;
  posting.value = true;
  try {
    const res = await api.post(`/trip-posts/${post.value.id}/comments`, { body: commentBody.value });
    const comment = res.data?.data;
    if (comment) {
      comments.value.push(comment);
      post.value.comments_count += 1;
    }
    commentBody.value = '';
  } catch (err) {
    toast.error(apiErrorMessage(err, $t('ส่งความเห็นไม่สำเร็จ')));
  } finally {
    posting.value = false;
  }
}

async function share() {
  const url = window.location.href;
  const title = post.value?.title || post.value?.trip?.title || '';
  if (navigator.share) {
    try {
      await navigator.share({ title, url });
      return;
    } catch {
      // ผู้ใช้ปิดหน้าแชร์ — ไม่ต้องทำอะไร
      return;
    }
  }
  try {
    await navigator.clipboard.writeText(url);
    toast.success($t('คัดลอกลิงก์แล้ว'));
  } catch {
    toast.error($t('คัดลอกลิงก์ไม่สำเร็จ'));
  }
}

watch(() => route.params.id, (id) => {
  if (id) load(id);
}, { immediate: true });
</script>
