<template>
  <div class="min-h-screen bg-[var(--color-sand)] font-heavent flex flex-col" style="height: 100dvh;">

    <!-- Header -->
    <div class="bg-white border-b border-[var(--color-sand-dark)] px-4 py-3 flex items-center gap-3 shrink-0">
      <button @click="$router.back()" class="w-9 h-9 rounded-[10px] border border-[var(--color-sand-dark)] flex items-center justify-center hover:bg-[var(--color-sand)] transition-all">
        <span class="material-symbols-rounded text-[20px] text-[var(--color-text-muted)]">arrow_back</span>
      </button>
      <div class="flex-1 min-w-0">
        <h1 class="text-base font-bold text-[#1a1c1c] truncate" style="font-family:'DB Heavent', sans-serif;">
          {{ tripTitle || $t('แชทกลุ่มทริป') }}
        </h1>
        <p v-if="departureDate" class="text-xs text-[#889696]" style="font-family:'DB Heavent', sans-serif;"> {{ $t('เดินทาง {formatDate}', { formatDate: formatDate(departureDate) }) }}
        </p>
      </div>
      <div class="flex items-center gap-1.5">
        <span class="w-2 h-2 rounded-full transition-colors" :class="wsConnected ? 'bg-green-500' : 'bg-gray-300'"></span>
        <span class="text-[11px] font-medium" :class="wsConnected ? 'text-green-600' : 'text-gray-400'" style="font-family:'DB Heavent', sans-serif;">
          {{ wsConnected ? $t('เรียลไทม์') : $t('ออฟไลน์') }}
        </span>
      </div>
    </div>

    <!-- Error State -->
    <div v-if="errorMsg" class="flex-1 flex flex-col items-center justify-center p-6 sm:p-8 text-center">
      <div class="w-16 h-16 rounded-full bg-red-50 flex items-center justify-center mb-4">
        <span class="material-symbols-rounded text-3xl text-red-400">lock</span>
      </div>
      <p class="text-[#1a1c1c] font-bold mb-1" style="font-family:'DB Heavent', sans-serif;">{{ $t('ไม่สามารถเข้าถึงได้') }}</p>
      <p class="text-sm text-[var(--color-text-muted)]" style="font-family:'DB Heavent', sans-serif;">{{ errorMsg }}</p>
      <button @click="$router.push('/my-bookings')" class="mt-5 px-5 py-2.5 bg-[var(--color-accent)] text-white rounded-full text-sm font-bold" style="font-family:'DB Heavent', sans-serif;"> {{ $t('กลับหน้าการจอง') }} </button>
    </div>

    <template v-else>
      <!-- Load older messages -->
      <div class="shrink-0 text-center py-2" v-if="hasMore">
        <button @click="loadOlder" :disabled="loadingOlder" class="text-xs font-bold text-[var(--color-accent)] hover:underline disabled:opacity-50" style="font-family:'DB Heavent', sans-serif;">
          {{ loadingOlder ? $t('กำลังโหลด...') : $t('โหลดข้อความก่อนหน้า') }}
        </button>
      </div>

      <!-- Message Thread -->
      <div ref="threadEl" class="flex-1 overflow-y-auto px-4 py-3 space-y-3" @scroll="onScroll">
        <div v-if="loading" class="flex justify-center py-6 sm:py-8">
          <div class="w-8 h-8 border-3 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
        </div>

        <template v-else>
          <div v-if="messages.length === 0" class="flex flex-col items-center justify-center py-10 sm:py-16 text-center">
            <div class="w-16 h-16 rounded-full bg-[#E8EEEF] flex items-center justify-center mb-4">
              <span class="material-symbols-rounded text-3xl text-[#A0B0B0]">chat_bubble</span>
            </div>
            <p class="text-[var(--color-text-muted)] text-sm" style="font-family:'DB Heavent', sans-serif;">{{ $t('ยังไม่มีข้อความ เริ่มสนทนากับสตาฟได้เลย!') }}</p>
          </div>

          <!-- ข้อความอัตโนมัติจากระบบ (ไทม์ไลน์ทริป) — การ์ดเต็มความกว้าง อ่านเป็นย่อหน้า -->
          <template v-for="m in messages" :key="m.id">
          <div v-if="m.sender_role === 'system'" class="rounded-2xl border border-[var(--color-accent)]/20 bg-[var(--color-accent)]/[0.06] px-4 py-3">
            <div class="flex items-center justify-between mb-1.5">
              <span class="text-[10px] font-black tracking-wide text-[var(--color-accent)]" style="font-family:'DB Heavent', sans-serif;">{{ $t('ข้อความจากทีมงาน') }}</span>
              <span class="text-[10px] text-[#A0B0B0]">{{ formatTime(m.created_at) }}</span>
            </div>
            <!-- v-html ปลอดภัย: escape ทั้งก้อนก่อน แล้วค่อยแปลงเฉพาะเบอร์โทรเป็นลิงก์ tel: -->
            <!-- กำหนดการที่มีรูปของจุดแวะ: ตัดเป็นท่อนตาม body_photos แล้วแทรกรูปเล็กใต้เวลานั้น -->
            <template v-for="(chunk, ci) in systemChunks(m)" :key="ci">
              <p v-if="chunk.text" class="text-sm text-[#1a1c1c] leading-relaxed whitespace-pre-line" style="font-family:'DB Heavent', sans-serif;" v-html="systemBodyHtml(chunk.text)"></p>
              <div v-if="chunk.photo" class="sys-photo-strip">
                <button
                  v-for="(url, ii) in chunk.photo.images"
                  :key="ii"
                  type="button"
                  class="sys-photo"
                  :aria-label="$t('ดูรูป {caption} ภาพที่ {p}', { caption: chunk.photo.caption, p: ii + 1 })"
                  @click="openImage(url, chunk.photo.caption)"
                >
                  <img :src="url" :alt="chunk.photo.caption" loading="lazy" />
                </button>
              </div>
            </template>
            <!-- "รับทราบ" ใต้ประกาศของทีมงาน — แทนการพิมพ์ "รับทราบครับ" ตามกันทั้งห้อง -->
            <div v-if="m.ack" class="mt-2 flex items-center gap-2" style="font-family:'DB Heavent', sans-serif;">
              <button v-if="m.ack.acked_by_me === false" @click="ackMessage(m)" :disabled="ackingId === m.id"
                class="flex items-center gap-1 px-3.5 py-1.5 rounded-full bg-[var(--color-accent)] text-white text-[12.5px] font-bold disabled:opacity-60">
                <span class="material-symbols-rounded ack-icon">thumb_up</span> {{ $t('รับทราบ') }} </button>
              <span v-else-if="m.ack.acked_by_me" class="flex items-center gap-1 text-[12px] font-bold text-[var(--color-accent)]">
                <span class="material-symbols-rounded ack-icon">check_circle</span> {{ $t('คุณรับทราบแล้ว') }} </span>
              <span class="text-[11.5px] font-bold text-[#889696]">{{ $t('{count}/{total} คน', { count: m.ack.count, total: m.ack.total }) }}</span>
            </div>
          </div>

          <div
            v-else
            class="flex gap-2"
            :class="m.is_mine ? 'flex-row-reverse' : 'flex-row'"
          >
            <!-- Avatar -->
            <div v-if="!m.is_mine" class="w-8 h-8 rounded-full shrink-0 overflow-hidden mt-auto">
              <img v-if="m.user?.avatar_url" :src="m.user.avatar_url" :alt="m.user?.name" class="w-full h-full object-cover" />
              <div v-else class="w-full h-full flex items-center justify-center text-[11px] font-black text-white"
                :class="roleAvatarClass(m.sender_role)">
                {{ roleInitial(m) }}
              </div>
            </div>

            <div class="flex flex-col gap-0.5" :class="m.is_mine ? 'items-end' : 'items-start'" style="max-width: 72%;">
              <!-- Name + role -->
              <div v-if="!m.is_mine" class="flex items-center gap-1.5 px-1">
                <span class="text-[11px] font-bold text-[#374151]" style="font-family:'DB Heavent', sans-serif;">
                  {{ m.user?.nickname || m.user?.name || $t('ผู้ใช้') }}
                </span>
                <TierBadge :tier="m.user?.tier" :label="m.user?.tier_label" size="sm" />
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full" :class="roleTagClass(m.sender_role)" style="font-family:'DB Heavent', sans-serif;">
                  {{ roleLabel(m.sender_role) }}
                </span>
              </div>

              <!-- โพล — การ์ดโหวตแทนบับเบิลข้อความ -->
              <div v-if="m.poll" class="w-full bg-white border border-[var(--color-sand-dark)] rounded-2xl px-3.5 py-3"
                style="font-family:'DB Heavent', sans-serif;">
                <div class="flex items-start gap-1.5 mb-1">
                  <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)] shrink-0">bar_chart</span>
                  <p class="text-sm font-bold text-[#1a1c1c] leading-snug">{{ m.poll.question }}</p>
                </div>
                <p class="text-[11px] text-[#889696] mb-2.5">{{ pollMeta(m.poll) }}</p>

                <button
                  v-for="opt in m.poll.options"
                  :key="opt.id"
                  @click="votePoll(m, opt)"
                  :disabled="m.poll.is_closed || votingPollId === m.poll.id"
                  class="relative w-full mb-1.5 overflow-hidden rounded-xl border text-left transition-all disabled:cursor-default"
                  :class="opt.voted_by_me ? 'border-[var(--color-accent)]' : 'border-[var(--color-sand-dark)] hover:border-[var(--color-accent)]/40'"
                >
                  <span class="absolute inset-y-0 left-0 bg-[var(--color-accent)]/10"
                    :style="{ width: pollPercent(m.poll, opt) + '%' }"></span>
                  <span class="relative flex items-center gap-2 px-3 py-2.5">
                    <span v-if="opt.voted_by_me" class="material-symbols-rounded text-[15px] text-[var(--color-accent)]">check_circle</span>
                    <span class="flex-1 text-[13px] text-[#1a1c1c]" :class="opt.voted_by_me ? 'font-bold' : 'font-medium'">{{ opt.label }}</span>
                    <span class="text-[11px] font-bold text-[#889696]">
                      {{ opt.vote_count === 0 ? '—' : opt.vote_count + ' · ' + pollPercent(m.poll, opt) + '%' }}
                    </span>
                  </span>
                </button>

                <button v-if="canClosePoll(m.poll) && !m.poll.is_closed" @click="closePoll(m)"
                  class="mt-1 flex items-center gap-1 text-[11px] font-bold text-[#889696] hover:text-[var(--color-accent)]">
                  <span class="material-symbols-rounded text-[14px]">lock</span> {{ $t('ปิดโหวต') }} </button>
              </div>

              <!-- สติกเกอร์ — รูปลอยไม่มีกรอบบับเบิล (body เป็นแค่ข้อความสำรองของไคลเอนต์เก่า) -->
              <img v-else-if="m.sticker && !m.is_deleted" :src="m.sticker.url" :alt="m.sticker.label"
                :title="m.sticker.label" class="w-[120px] h-[120px] object-contain" loading="lazy" />

              <!-- Bubble -->
              <div v-else class="px-3.5 py-2.5 rounded-2xl text-sm leading-relaxed whitespace-pre-line"
                :class="m.is_mine
                  ? 'bg-[var(--color-accent)] text-white rounded-tr-sm'
                  : 'bg-white text-[#1a1c1c] border border-[var(--color-sand-dark)] rounded-tl-sm'"
                style="font-family:'DB Heavent', sans-serif; word-break: break-word;">
                <!-- Image -->
                <img v-if="m.image_url" :src="m.image_url" :alt="$t('รูปภาพ')"
                  class="max-w-[220px] rounded-xl mb-1 cursor-pointer"
                  @click="openImage(m.image_url)" />
                <!-- ข้อความเสียง (อัดจากแอป) — บนเว็บฟังได้ด้วยตัวเล่นของเบราว์เซอร์ -->
                <audio v-if="m.audio_url" :src="m.audio_url" controls preload="none"
                  style="display:block;width:240px;max-width:100%;height:36px"></audio>
                <span v-if="m.body">{{ m.body }}</span>
              </div>

              <div v-if="m.ack" class="px-1">
            <!-- "รับทราบ" ใต้ประกาศของทีมงาน — แทนการพิมพ์ "รับทราบครับ" ตามกันทั้งห้อง -->
            <div v-if="m.ack" class="flex items-center gap-2" style="font-family:'DB Heavent', sans-serif;">
              <button v-if="m.ack.acked_by_me === false" @click="ackMessage(m)" :disabled="ackingId === m.id"
                class="flex items-center gap-1 px-3.5 py-1.5 rounded-full bg-[var(--color-accent)] text-white text-[12.5px] font-bold disabled:opacity-60">
                <span class="material-symbols-rounded ack-icon">thumb_up</span> {{ $t('รับทราบ') }} </button>
              <span v-else-if="m.ack.acked_by_me" class="flex items-center gap-1 text-[12px] font-bold text-[var(--color-accent)]">
                <span class="material-symbols-rounded ack-icon">check_circle</span> {{ $t('คุณรับทราบแล้ว') }} </span>
              <span class="text-[11.5px] font-bold text-[#889696]">{{ $t('{count}/{total} คน', { count: m.ack.count, total: m.ack.total }) }}</span>
            </div>
              </div>

              <!-- Time -->
              <span class="text-[10px] text-[#A0B0B0] px-1" style="font-family:'DB Heavent', sans-serif;">{{ formatTime(m.created_at) }}</span>
            </div>
          </div>
          </template>
        </template>
      </div>

      <!-- ทางลัดข้อมูลทริป — ชุดเดียวกับที่แอปมีเหนือช่องพิมพ์ -->
      <div class="shrink-0 bg-white border-t border-[var(--color-sand-dark)] px-4 pt-2.5 flex items-center gap-2 overflow-x-auto">
        <button
          v-for="s in infoShortcuts"
          :key="s.key"
          @click="openInfo(s.key)"
          class="flex items-center gap-1.5 shrink-0 px-3 py-1.5 rounded-full border border-[var(--color-sand-dark)] text-[12.5px] font-bold text-[var(--color-text-muted)] hover:border-[var(--color-accent)]/40 hover:text-[var(--color-accent)] transition-all"
          style="font-family:'DB Heavent', sans-serif;"
        >
          <span class="material-symbols-rounded info-chip-icon">{{ s.icon }}</span>
          {{ s.label }}
        </button>
      </div>

      <!-- Input -->
      <div class="shrink-0 bg-white px-4 py-3 flex items-end gap-2 safe-area-pb">
        <!-- Image preview -->
        <div v-if="imagePreview" class="absolute bottom-20 left-4 right-4 bg-white border border-[var(--color-sand-dark)] rounded-2xl p-3 flex items-center gap-3">
          <img :src="imagePreview" class="w-16 h-16 rounded-xl object-cover" />
          <div class="flex-1 min-w-0">
            <p class="text-sm font-bold text-[#1a1c1c] truncate" style="font-family:'DB Heavent', sans-serif;">{{ imageFile?.name }}</p>
            <p class="text-xs text-[#889696]" style="font-family:'DB Heavent', sans-serif;">{{ $t('แนบรูปภาพ') }}</p>
          </div>
          <button @click="clearImage" class="w-7 h-7 rounded-full bg-[var(--color-sand)] flex items-center justify-center">
            <span class="material-symbols-rounded text-[16px] text-[var(--color-text-muted)]">close</span>
          </button>
        </div>

        <label class="w-9 h-9 rounded-[10px] border border-[var(--color-sand-dark)] flex items-center justify-center cursor-pointer hover:bg-[var(--color-sand)] transition-all shrink-0">
          <span class="material-symbols-rounded text-[20px] text-[var(--color-text-muted)]">image</span>
          <input type="file" accept="image/*" class="hidden" ref="fileInputEl" @change="onFileChange" />
        </label>

        <div class="flex-1 bg-[var(--color-sand)] rounded-[16px] px-3.5 py-2 flex items-center">
          <textarea
            v-model="draft"
            rows="1"
            :placeholder="$t('พิมพ์ข้อความ...')"
            maxlength="2000"
            :disabled="sending"
            @keydown.enter.exact.prevent="send"
            @input="autoResize"
            ref="textareaEl"
            class="flex-1 bg-transparent text-sm text-[#1a1c1c] resize-none outline-none placeholder-[#A0B0B0] max-h-28 leading-relaxed"
            style="font-family:'DB Heavent', sans-serif;"
          ></textarea>
        </div>

        <button @click="send" :disabled="sending || (!draft.trim() && !imageFile)"
          class="w-9 h-9 rounded-[10px] flex items-center justify-center transition-all shrink-0"
          :class="(draft.trim() || imageFile) && !sending ? 'bg-[var(--color-accent)] text-white' : 'bg-[#E8EEEF] text-[#A0B0B0]'">
          <span v-if="sending" class="w-4 h-4 border-2 border-white/40 border-t-white rounded-full animate-spin"></span>
          <span v-else class="material-symbols-rounded text-[20px]">send</span>
        </button>
      </div>
    </template>

    <TripInfoSheet
      v-if="infoTab"
      :schedule-id="scheduleId"
      :initial-tab="infoTab"
      @close="infoTab = null"
    />

    <!-- Lightbox -->
    <div v-if="lightboxUrl" v-dialog="() => (lightboxUrl = null)" class="fixed inset-0 bg-black/90 z-50 flex flex-col items-center justify-center gap-3 p-4" @click="lightboxUrl = null">
      <img :src="lightboxUrl" class="max-w-full min-h-0 flex-1 rounded-xl object-contain" />
      <p v-if="lightboxCaption" class="shrink-0 text-white text-[15px] font-bold text-center" style="font-family:'DB Heavent', sans-serif;">{{ lightboxCaption }}</p>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { DATE_LOCALE } from '@/i18n';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '../lib/axios';
import TierBadge from '../components/TierBadge.vue';
import TripInfoSheet from '../components/TripInfoSheet.vue';
import { useAuthStore } from '../stores/auth';
import { useEchoReady } from '../lib/echo';
import { apiErrorMessage } from '../lib/apiError';
import { thaiLong as formatDate } from '../lib/thaiDate';
import { pageHidden } from '../lib/visibility';

const whenEcho = useEchoReady(); // โหลด Reverb เฉพาะหน้านี้ (lib/echo.js)
let echoChecked = false;

const route = useRoute();
const auth = useAuthStore();
const scheduleId = route.params.scheduleId;
const votingPollId = ref(null);

const tripTitle = ref(route.query.title || '');
const departureDate = ref(route.query.date || '');
const messages = ref([]);
const loading = ref(true);
const loadingOlder = ref(false);
const hasMore = ref(false);
const draft = ref('');
const sending = ref(false);
const wsConnected = ref(false);
const errorMsg = ref('');
const threadEl = ref(null);
const textareaEl = ref(null);
const fileInputEl = ref(null);
const imageFile = ref(null);
const imagePreview = ref(null);
const lightboxUrl = ref(null);
const lightboxCaption = ref('');

const infoShortcuts = [
  { key: 'itinerary', label: $t('กำหนดการ'), icon: 'route' },
  { key: 'pickup', label: $t('จุดรับ'), icon: 'pin_drop' },
  { key: 'meals', label: $t('อาหาร'), icon: 'restaurant' },
  { key: 'crew', label: $t('รถและทีมงาน'), icon: 'directions_bus' },
];
const infoTab = ref(null);

function openInfo(tab) {
  infoTab.value = tab;
}
let channel = null;
let pollTimer = null;

async function loadMessages() {
  loading.value = true;
  try {
    const res = await api.get(`/schedules/${scheduleId}/chat/messages`, { params: { per_page: 30 } });
    const data = res.data.data;
    messages.value = data.messages || [];
    hasMore.value = !!data.has_more;

    scrollToBottom(true);
    markRead();
  } catch (e) {
    const status = e?.response?.status;
    if (status === 403) {
      errorMsg.value = 'คุณไม่มีสิทธิ์เข้าถึงห้องแชทนี้';
    } else if (status === 404) {
      errorMsg.value = 'ไม่พบห้องแชทนี้';
    } else {
      errorMsg.value = 'ไม่สามารถโหลดข้อความได้ กรุณาลองใหม่';
    }
  } finally {
    loading.value = false;
  }
}

async function loadOlder() {
  if (loadingOlder.value || !hasMore.value) return;
  const oldestId = messages.value[0]?.id;
  if (!oldestId) return;

  loadingOlder.value = true;
  const prevHeight = threadEl.value?.scrollHeight ?? 0;
  try {
    const res = await api.get(`/schedules/${scheduleId}/chat/messages`, {
      params: { per_page: 30, before_id: oldestId },
    });
    const data = res.data.data;
    messages.value = [...(data.messages || []), ...messages.value];
    hasMore.value = !!data.has_more;
    await nextTick();
    if (threadEl.value) {
      threadEl.value.scrollTop = threadEl.value.scrollHeight - prevHeight;
    }
  } finally {
    loadingOlder.value = false;
  }
}

async function send() {
  if (sending.value || (!draft.value.trim() && !imageFile.value)) return;
  sending.value = true;
  try {
    let res;
    if (imageFile.value) {
      const form = new FormData();
      if (draft.value.trim()) form.append('body', draft.value.trim());
      form.append('image', imageFile.value);
      res = await api.post(`/schedules/${scheduleId}/chat/messages`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
    } else {
      res = await api.post(`/schedules/${scheduleId}/chat/messages`, { body: draft.value.trim() });
    }
    messages.value.push(res.data.data);
    draft.value = '';
    clearImage();
    resetTextarea();
    scrollToBottom();
  } catch (e) {
    alert(apiErrorMessage(e, $t('ส่งข้อความไม่สำเร็จ')));
  } finally {
    sending.value = false;
  }
}

function markRead() {
  api.post(`/schedules/${scheduleId}/chat/read`).catch(() => {});
}

// ── โพลในห้อง ────────────────────────────────────────────────────────────────
// สร้างโพลทำได้จากแอป ส่วนบนเว็บโหวต/ดูผล/ปิดโหวตได้ครบ

function pollMeta(poll) {
  const parts = [];
  if (poll.allow_multiple) parts.push($t('เลือกได้หลายข้อ'));
  parts.push(poll.voter_count > 0 ? $t('โหวตแล้ว {voter_count} คน', { voter_count: poll.voter_count }) : $t('ยังไม่มีใครโหวต'));
  if (poll.is_closed) parts.push($t('ปิดโหวตแล้ว'));
  return parts.join(' · ');
}

function pollPercent(poll, option) {
  if (!poll.voter_count) return 0;
  return Math.round((option.vote_count / poll.voter_count) * 100);
}

function canClosePoll(poll) {
  const myId = auth.user?.id;
  return !!myId && Number(poll.created_by_id) === Number(myId);
}

async function votePoll(message, option) {
  const poll = message.poll;
  if (!poll || poll.is_closed || votingPollId.value) return;

  const current = poll.my_option_ids || [];
  const chosen = poll.allow_multiple
    ? (current.includes(option.id) ? current.filter(id => id !== option.id) : [...current, option.id])
    : (current.includes(option.id) ? [] : [option.id]);

  votingPollId.value = poll.id;
  try {
    const res = await api.post(`/schedules/${scheduleId}/chat/polls/${poll.id}/vote`, {
      option_ids: chosen,
    });
    message.poll = res.data.data.poll;
  } catch (e) {
    alert(apiErrorMessage(e, $t('บันทึกคะแนนไม่สำเร็จ')));
  } finally {
    votingPollId.value = null;
  }
}

const ackingId = ref(null);

// broadcast ไม่มี acked_by_me (เป็นของรวมทั้งห้อง) — คงค่าที่หน้านี้รู้อยู่แล้ว
function applyAck(messageId, ack) {
  const m = messages.value.find(x => x.id === messageId);
  if (!m) return;
  m.ack = ack ? { ...ack, acked_by_me: ack.acked_by_me ?? m.ack?.acked_by_me ?? false } : null;
}

async function ackMessage(message) {
  if (ackingId.value) return;
  ackingId.value = message.id;
  try {
    const res = await api.post(`/schedules/${scheduleId}/chat/messages/${message.id}/ack`);
    applyAck(message.id, res.data.data.ack);
  } catch (e) {
    alert(apiErrorMessage(e, $t('กดรับทราบไม่สำเร็จ')));
  } finally {
    ackingId.value = null;
  }
}

async function closePoll(message) {
  const poll = message.poll;
  if (!poll) return;
  try {
    const res = await api.post(`/schedules/${scheduleId}/chat/polls/${poll.id}/close`);
    message.poll = res.data.data.poll;
  } catch (e) {
    alert(apiErrorMessage(e, $t('ปิดโพลไม่สำเร็จ')));
  }
}

function subscribe() {
  if (!window.Echo) {
    if (!echoChecked) {
      echoChecked = true;
      whenEcho(subscribe, startPolling); // Echo โหลดแบบ lazy (lib/echo.js) — ยังไม่มา ≠ ใช้ไม่ได้
      return;
    }
    startPolling();
    return;
  }
  channel = window.Echo.private(`chat.schedule.${scheduleId}`)
    .listen('.chat.message', (data) => {
      if (!messages.value.find(m => m.id === data.id)) {
        messages.value.push({ ...data, is_mine: false });
        scrollToBottom();
        markRead();
      }
    })
    .listen('.chat.ack', (data) => applyAck(data.message_id, data.ack))
    .subscribed(() => { wsConnected.value = true; })
    .error(() => {
      wsConnected.value = false;
      startPolling();
    });
}

function startPolling() {
  if (pollTimer) return;
  pollTimer = setInterval(async () => {
    if (pageHidden()) return; // แท็บถูกซ่อน — กลับมาแล้วรอบถัดไปดึงต่อจาก id ล่าสุดเอง
    const lastId = messages.value.at(-1)?.id ?? 0;
    try {
      const res = await api.get(`/schedules/${scheduleId}/chat/messages`, {
        params: { after_id: lastId, per_page: 20 },
      });
      const newMsgs = res.data.data?.messages || [];
      if (newMsgs.length) {
        messages.value.push(...newMsgs);
        scrollToBottom();
        markRead();
      }
    } catch {}
  }, 5000);
}

function onFileChange(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  imageFile.value = file;
  imagePreview.value = URL.createObjectURL(file);
}

function clearImage() {
  imageFile.value = null;
  if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
  imagePreview.value = null;
  if (fileInputEl.value) fileInputEl.value.value = '';
}

function openImage(url, caption = '') {
  lightboxUrl.value = url;
  lightboxCaption.value = caption;
}

/**
 * ข้อความระบบเป็นท่อน ๆ ตาม body_photos — [{text, photo}] ท่อนหนึ่งคือข้อความจนถึง
 * บรรทัด after_line แล้วตามด้วยรูปของจุดแวะนั้น ข้อความที่ไม่มีรูปได้ท่อนเดียวทั้งก้อน
 */
function systemChunks(m) {
  const lines = String(m.body || '').split('\n');
  const byLine = new Map();
  for (const photo of Array.isArray(m.body_photos) ? m.body_photos : []) {
    const line = Number(photo?.after_line);
    const images = (Array.isArray(photo?.images) ? photo.images : []).map((u) => String(u || '').trim()).filter(Boolean);
    // บรรทัดหัวและบรรทัดที่เลยท้ายข้อความถือว่าชี้ผิด ข้ามทิ้ง
    if (!Number.isInteger(line) || line < 1 || line >= lines.length || images.length === 0) continue;
    byLine.set(line, { caption: String(photo?.caption || '').trim(), images });
  }
  if (byLine.size === 0) return [{ text: m.body, photo: null }];

  const chunks = [];
  let buffer = [];
  const flush = (photo) => {
    // ตัดบรรทัดว่างหัว/ท้ายของท่อน ไม่งั้นรูปจะลอยห่างจากบรรทัดของมัน
    while (buffer.length && !buffer[0].trim()) buffer.shift();
    while (buffer.length && !buffer[buffer.length - 1].trim()) buffer.pop();
    chunks.push({ text: buffer.join('\n'), photo });
    buffer = [];
  };
  lines.forEach((line, i) => {
    buffer.push(line);
    if (byLine.has(i)) flush(byLine.get(i));
  });
  flush(null);
  return chunks;
}

function scrollToBottom(instant = false) {
  nextTick(() => {
    if (threadEl.value) {
      threadEl.value.scrollTo({ top: threadEl.value.scrollHeight, behavior: instant ? 'instant' : 'smooth' });
    }
  });
}

function autoResize() {
  if (!textareaEl.value) return;
  textareaEl.value.style.height = 'auto';
  textareaEl.value.style.height = Math.min(textareaEl.value.scrollHeight, 112) + 'px';
}

function resetTextarea() {
  if (!textareaEl.value) return;
  textareaEl.value.style.height = 'auto';
}

function onScroll() {
  if (threadEl.value?.scrollTop === 0 && hasMore.value) loadOlder();
}

function roleLabel(role) {
  return { customer: $t('ลูกค้า'), staff: $t('สตาฟ'), admin: $t('แอดมิน'), system: $t('ระบบ') }[role] || role;
}

function roleInitial(m) {
  const name = m.user?.nickname || m.user?.name || '?';
  return name.charAt(0).toUpperCase();
}

function roleAvatarClass(role) {
  return {
    staff: 'bg-[#0C4A6E]',
    admin: 'bg-[#92400E]',
    customer: 'bg-[var(--color-accent)]',
  }[role] || 'bg-[#A0B0B0]';
}

function roleTagClass(role) {
  return {
    staff: 'bg-cyan-50 text-cyan-700',
    admin: 'bg-amber-50 text-amber-700',
    customer: 'bg-[#E3F2F2] text-[var(--color-accent)]',
  }[role] || 'bg-gray-100 text-gray-500';
}

/**
 * ข้อความระบบ (เช่น สรุปสตาฟ/คนขับก่อนเดินทาง) มีเบอร์โทรอยู่ในเนื้อความ —
 * ทำให้กดโทรได้เหมือนในแอป แทนที่จะต้องคัดลอกเอง
 *
 * escape HTML ก่อนเสมอ แล้วค่อยใส่แท็ก <a> ทีหลัง (เนื้อความมาจากเซิร์ฟเวอร์ก็จริง
 * แต่ห้ามเปิดช่องให้ข้อความใด ๆ กลายเป็น markup ได้)
 * ไม่ใช้ lookbehind ใน regex — Safari รุ่นก่อน 16.4 จะพังทั้งหน้า
 */
function systemBodyHtml(body) {
  const escaped = String(body || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');

  return escaped.replace(
    /(^|[^\d])(0\d{1,2}[-\s]?\d{3}[-\s]?\d{3,4})(?!\d)/g,
    (_all, before, phone) =>
      `${before}<a href="tel:${phone.replace(/[^0-9+]/g, '')}" class="font-bold text-[var(--color-accent)] underline">${phone}</a>`,
  );
}

function formatTime(d) {
  if (!d) return '';
  return new Date(d).toLocaleTimeString(DATE_LOCALE, { hour: '2-digit', minute: '2-digit' });
}

onMounted(async () => {
  await loadMessages();
  if (!errorMsg.value) subscribe();
});

onBeforeUnmount(() => {
  if (channel && window.Echo) window.Echo.leave(`chat.schedule.${scheduleId}`);
  if (pollTimer) clearInterval(pollTimer);
  if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
});
</script>

<style scoped>
/* รูปเล็กของจุดแวะในข้อความกำหนดการ — แถวเลื่อนข้างได้ กดดูเต็มจอ */
.sys-photo-strip {
  display: flex;
  gap: 6px;
  margin: 6px 0 8px;
  padding-left: 10px;
  overflow-x: auto;
  scrollbar-width: none;
}
.sys-photo-strip::-webkit-scrollbar { display: none; }
.sys-photo {
  flex: 0 0 auto;
  width: 92px;
  height: 68px;
  border-radius: 12px;
  overflow: hidden;
  background: rgb(0 101 101 / 0.08);
  cursor: zoom-in;
}
.sys-photo img { width: 100%; height: 100%; object-fit: cover; }
/* app.css ตั้ง .material-symbols-rounded { font-size: 24px } ไว้นอก cascade layer
   utility อย่าง text-[16px] จึงแพ้เสมอ — ต้องชนะด้วย specificity สองคลาสแทน */
.material-symbols-rounded.info-chip-icon {
  font-size: 16px;
}
.material-symbols-rounded.ack-icon {
  font-size: 15px;
}
</style>
