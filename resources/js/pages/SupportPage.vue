<template>
  <div class="font-heavent bg-[var(--color-sand)] min-h-screen pb-6 sm:pb-8 md:pb-12">
    <PageHeader
      :title="$t('ศูนย์ช่วยเหลือ')"
      :subtitle="$t('คุยกับทีมงานได้ที่นี่ ข้อความอยู่ในเธรดเดียวกันทั้งหมด ทีมงานเห็นประวัติการจองของคุณอยู่แล้ว ไม่ต้องเล่าใหม่ทุกครั้ง')"
      :crumbs="[{ to: '/profile', label: $t('บัญชีของฉัน') }]"
      container="max-w-3xl px-4 sm:px-6"
    />
    <div class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 md:pt-8">

      <div class="bg-white rounded-[2rem] border border-sand-dark/30 overflow-hidden flex flex-col h-[calc(100vh-20rem)] min-h-[26rem]">

        <!-- Thread -->
        <div ref="threadEl" class="flex-1 overflow-y-auto px-4 md:px-6 py-5 space-y-3">
          <div v-if="loading" class="h-full flex items-center justify-center">
            <div class="w-8 h-8 rounded-full border-4 border-sand-dark/40 border-t-primary animate-spin"></div>
          </div>

          <template v-else>
            <button v-if="hasMore" type="button" @click="loadOlder" :disabled="loadingOlder"
              class="mx-auto block px-4 py-1.5 rounded-full text-xs font-bold text-text-muted bg-sand/60 hover:bg-sand disabled:opacity-50">
              {{ loadingOlder ? $t('กำลังโหลด...') : $t('ดูข้อความก่อนหน้า') }}
            </button>

            <!-- Empty state: ตัวอย่างเรื่องที่ทักเข้ามาบ่อย กดแล้วเติมให้เลย -->
            <div v-if="!messages.length" class="h-full flex flex-col items-center justify-center text-center px-4">
              <span class="material-symbols-rounded text-5xl text-sand-dark">forum</span>
              <p class="mt-3 font-bold text-text-dark">{{ $t('ยังไม่มีข้อความ') }}</p>
              <p class="mt-1 text-sm text-text-muted">{{ $t('พิมพ์เรื่องที่อยากถามได้เลย หรือเริ่มจากหัวข้อเหล่านี้') }}</p>
              <div class="mt-4 flex flex-wrap justify-center gap-2">
                <button v-for="s in starters" :key="s" type="button" @click="draft = s"
                  class="px-3 py-2 rounded-xl text-sm font-bold text-text-mid bg-sand/60 border border-sand-dark/40 hover:border-primary hover:text-primary transition-colors">
                  {{ s }}
                </button>
              </div>
            </div>

            <template v-for="(m, i) in messages" :key="m.id">
              <div v-if="m.sender_role === 'system'" class="text-center text-xs text-text-muted font-medium py-2">
                <p>{{ translator.display(m) }}</p>
                <button v-if="translator.translationOf(m)" type="button" @click="translator.toggle(m.id)"
                  class="mt-1 inline-flex items-center gap-1 text-[11px] font-bold underline underline-offset-2">
                  <span class="material-symbols-rounded text-[14px]">translate</span>
                  {{ translator.state.original[m.id] ? $t('ข้อความต้นฉบับ · ดูคำแปล') : $t('แปลอัตโนมัติ · ดูต้นฉบับ') }}
                </button>
              </div>
              <div v-else class="flex gap-2" :class="m.is_mine ? 'justify-end' : 'justify-start'">
                <div v-if="!m.is_mine" class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center shrink-0 self-end"
                  :class="{ 'opacity-0': !showAvatar(i) }">
                  <span class="material-symbols-rounded text-primary text-[18px]">support_agent</span>
                </div>
                <div class="max-w-[78%] rounded-2xl px-4 py-2.5"
                  :class="m.is_mine ? 'bg-accent text-white' : 'bg-sand/70 text-text-dark'">
                  <button v-if="m.image_url" type="button" @click="lightbox = m.image_url" class="block mb-1.5">
                    <img :src="m.image_url" :alt="$t('รูปที่แนบมา')" class="rounded-xl max-h-64 w-auto" />
                  </button>
                  <p v-if="m.body" class="text-sm leading-relaxed whitespace-pre-line break-words">{{ translator.display(m) }}</p>
                  <button v-if="m.body && translator.translationOf(m)" type="button" @click="translator.toggle(m.id)"
                    class="mt-1 inline-flex items-center gap-1 text-[11px] font-bold text-text-muted underline underline-offset-2">
                    <span class="material-symbols-rounded text-[14px]">translate</span>
                    {{ translator.state.original[m.id] ? $t('ข้อความต้นฉบับ · ดูคำแปล') : $t('แปลอัตโนมัติ · ดูต้นฉบับ') }}
                  </button>
                  <p class="text-[10px] mt-1 font-medium" :class="m.is_mine ? 'text-white/60' : 'text-text-muted'">
                    {{ formatTime(m.created_at) }}
                  </p>
                </div>
              </div>
            </template>
          </template>
        </div>

        <!-- Composer -->
        <div class="border-t border-sand-dark/30 px-4 md:px-6 py-3">
          <div v-if="imagePreview" class="mb-3 relative w-20 h-20">
            <img :src="imagePreview" alt="" class="w-full h-full object-cover rounded-xl border border-sand-dark/40" />
            <button type="button" @click="clearPendingImage"
              class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-text-dark text-white flex items-center justify-center">
              <span class="material-symbols-rounded text-[15px]">close</span>
            </button>
          </div>

          <form class="flex items-end gap-2" @submit.prevent="send">
            <label class="w-11 h-11 rounded-xl bg-sand/60 border border-sand-dark/40 flex items-center justify-center cursor-pointer hover:bg-sand transition-colors shrink-0"
              :class="{ 'opacity-50 pointer-events-none': sending }" :title="$t('แนบรูปภาพ')">
              <span class="material-symbols-rounded text-text-mid">image</span>
              <input type="file" accept="image/*" hidden :disabled="sending" @change="onPickImage" />
            </label>
            <textarea v-model="draft" rows="1" maxlength="2000" :disabled="sending"
              :placeholder="$t('พิมพ์ข้อความถึงทีมงาน...')"
              @keydown.enter.exact.prevent="send"
              class="flex-1 resize-none px-4 py-3 bg-sand/30 border border-sand-dark/40 rounded-2xl text-sm focus:outline-none focus:border-primary focus:bg-white transition-colors max-h-32"></textarea>
            <button type="submit" :disabled="sending || (!draft.trim() && !pendingImage)"
              class="w-11 h-11 rounded-xl bg-accent text-white flex items-center justify-center disabled:opacity-40 active:scale-95 transition-all shrink-0">
              <span v-if="sending" class="w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
              <span v-else class="material-symbols-rounded text-[20px]">send</span>
            </button>
          </form>
        </div>
      </div>

      <p class="mt-4 text-sm text-text-muted text-center"> {{ $t('เรื่องด่วนวันเดินทาง โทร') }} <a :href="supportPhoneHref()" class="font-bold text-primary">{{ supportPhone() }}</a> {{ $t('· เรื่องทั่วไปตอบในเวลาทำการ {supportHours}', { supportHours: supportHours() }) }}
      </p>
    </div>

    <!-- Lightbox -->
    <div v-if="lightbox" v-dialog="() => (lightbox = null)" class="fixed inset-0 z-[200] bg-black/90 flex items-center justify-center p-4" @click="lightbox = null">
      <img :src="lightbox" :alt="$t('รูปที่แนบมา')" class="max-w-full max-h-full object-contain rounded-xl" />
      <button type="button" class="absolute top-5 right-5 w-11 h-11 rounded-full bg-white/10 text-white flex items-center justify-center">
        <span class="material-symbols-rounded">close</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { DATE_LOCALE } from '@/i18n';
import PageHeader from '../components/PageHeader.vue';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { supportHours, supportPhone, supportPhoneHref } from '../lib/contact';
import { useChatAutoTranslate } from '../lib/chatAutoTranslate';
import { useEchoReady } from '../lib/echo';
import { apiErrorMessage } from '../lib/apiError';
import { createRequestIds } from '../lib/requestId';

const whenEcho = useEchoReady(); // โหลด Reverb เฉพาะหน้านี้ (lib/echo.js)

const toast = useToast();

const conversationId = ref(null);
const messages = ref([]);
const loading = ref(true);
const loadingOlder = ref(false);
const hasMore = ref(false);
const draft = ref('');
const sending = ref(false);
const threadEl = ref(null);
const pendingImage = ref(null);
const imagePreview = ref(null);
const lightbox = ref(null);

let channel = null;
let pollTimer = null;

// แปลอัตโนมัติ — ลูกค้าต่างชาติอ่านคำตอบของทีมงานเป็นภาษาตัวเอง (ภาษาจากบัญชี/เว็บ /en)
const translator = useChatAutoTranslate({
  messages,
  isMine: (m) => m.sender_role === 'customer',
  fetch: async (lang, ids) => {
    const res = await api.post('/support/translations', { lang, message_ids: ids });
    return res.data.data;
  },
});

const starters = [
  $t('สอบถามเรื่องการจองของฉัน'),
  $t('โอนเงินแล้วแต่สถานะยังไม่อัปเดต'),
  $t('ขอเลื่อนวันเดินทาง'),
  $t('สอบถามจุดขึ้นรถ'),
];

// รูปคนตอบแสดงเฉพาะข้อความแรกของชุดที่ทีมงานส่งติดกัน
function showAvatar(i) {
  if (i === 0) return true;
  const prev = messages.value[i - 1];
  return prev.is_mine || prev.sender_role === 'system';
}

function formatTime(d) {
  if (!d) return '';
  const date = new Date(d);
  const sameDay = date.toDateString() === new Date().toDateString();
  return sameDay
    ? date.toLocaleTimeString(DATE_LOCALE, { hour: '2-digit', minute: '2-digit' })
    : `${date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short' })} ${date.toLocaleTimeString(DATE_LOCALE, { hour: '2-digit', minute: '2-digit' })}`;
}

function scrollToBottom() {
  nextTick(() => {
    if (threadEl.value) threadEl.value.scrollTop = threadEl.value.scrollHeight;
  });
}

async function load() {
  try {
    const [conv, msgs] = await Promise.all([
      api.get('/support/conversation'),
      api.get('/support/messages', { params: { per_page: 30 } }),
    ]);
    conversationId.value = conv.data.data?.id ?? null;
    messages.value = msgs.data.data?.messages || [];
    hasMore.value = Boolean(msgs.data.data?.has_more);
    translator.applyMeta(conv.data.data?.auto_translate);
    translator.collect(messages.value);
    scrollToBottom();
    markRead();
  } catch {
    toast.error($t('โหลดข้อความไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'));
  } finally {
    loading.value = false;
  }
}

async function loadOlder() {
  const oldest = messages.value[0];
  if (!oldest || loadingOlder.value) return;
  loadingOlder.value = true;
  const keepHeight = threadEl.value?.scrollHeight ?? 0;
  try {
    const res = await api.get('/support/messages', { params: { per_page: 30, before_id: oldest.id } });
    const older = res.data.data?.messages || [];
    messages.value = [...older, ...messages.value];
    hasMore.value = Boolean(res.data.data?.has_more);
    translator.collect(older);
    // คงตำแหน่งที่อ่านอยู่ไว้ ไม่ให้เนื้อหาที่เพิ่งเติมดันจอ
    nextTick(() => {
      if (threadEl.value) threadEl.value.scrollTop = threadEl.value.scrollHeight - keepHeight;
    });
  } catch {
    toast.error($t('โหลดข้อความก่อนหน้าไม่สำเร็จ'));
  } finally {
    loadingOlder.value = false;
  }
}

function markRead() {
  const last = messages.value[messages.value.length - 1];
  if (!last) return;
  api.post('/support/read', { message_id: last.id }).catch(() => {});
}

function onPickImage(e) {
  const file = e.target.files?.[0];
  e.target.value = '';
  if (!file) return;
  if (file.size > 5 * 1024 * 1024) {
    toast.error($t('ไฟล์รูปต้องไม่เกิน 5MB'));
    return;
  }
  clearPendingImage();
  pendingImage.value = file;
  imagePreview.value = URL.createObjectURL(file);
}

function clearPendingImage() {
  if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
  pendingImage.value = null;
  imagePreview.value = null;
}

const requestIds = createRequestIds();

async function send() {
  const body = draft.value.trim();
  if ((!body && !pendingImage.value) || sending.value) return;
  sending.value = true;
  const file = pendingImage.value;
  // กดส่งใหม่หลังเน็ตหลุดด้วยข้อความเดิม = รหัสเดิม เซิร์ฟเวอร์จึงไม่ลงข้อความซ้ำ
  const clientToken = requestIds.idFor({ body, file: file && [file.name, file.size, file.lastModified] });
  try {
    let res;
    if (file) {
      const fd = new FormData();
      if (body) fd.append('body', body);
      fd.append('image', file);
      fd.append('client_token', clientToken);
      res = await api.post('/support/messages', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    } else {
      res = await api.post('/support/messages', { body, client_token: clientToken });
    }
    requestIds.clear();
    // ข้อความที่ส่งถึงไปแล้วตั้งแต่ครั้งแรกอาจมาทางเรียลไทม์/poll ก่อนแล้ว
    if (!messages.value.some((m) => m.id === res.data.data.id)) messages.value.push(res.data.data);
    if (!conversationId.value) {
      // ห้องเพิ่งถูกสร้างตอนส่งข้อความแรก — ต้องรู้ id ถึงจะฟังเรียลไทม์ได้
      conversationId.value = res.data.data?.conversation_id ?? null;
      subscribe();
    }
    draft.value = '';
    clearPendingImage();
    scrollToBottom();
  } catch (e) {
    toast.error(apiErrorMessage(e, $t('ส่งข้อความไม่สำเร็จ กรุณาลองใหม่อีกครั้ง')));
  } finally {
    sending.value = false;
  }
}

function subscribe() {
  if (!window.Echo) return conversationId.value && whenEcho(subscribe);
  if (!conversationId.value || channel) return;
  channel = window.Echo.private(`support.conversation.${conversationId.value}`)
    .listen('.support.message', (data) => {
      if (data.sender_role === 'customer') return; // ข้อความของเราเอง ต่อท้ายไปแล้ว
      messages.value.push({ ...data, is_mine: false });
      scrollToBottom();
      markRead();
    })
    .listen('.support.message.translated', (data) => translator.onSignal(data));
}

// สำรองไว้เมื่อ WebSocket ต่อไม่ติด — ดึงเฉพาะข้อความที่ใหม่กว่าอันล่าสุด
function startPolling() {
  pollTimer = setInterval(async () => {
    if (document.hidden || !messages.value.length) return;
    const last = messages.value[messages.value.length - 1];
    try {
      const res = await api.get('/support/messages', { params: { after_id: last.id } });
      const fresh = (res.data.data?.messages || []).filter(
        (m) => !messages.value.some((existing) => existing.id === m.id)
      );
      if (!fresh.length) return;
      messages.value.push(...fresh);
      translator.collect(fresh);
      scrollToBottom();
      markRead();
    } catch {}
  }, 20000);
}

onMounted(async () => {
  await load();
  subscribe();
  startPolling();
});

onBeforeUnmount(() => {
  translator.dispose();
  clearInterval(pollTimer);
  clearPendingImage();
  if (channel && window.Echo && conversationId.value) {
    window.Echo.leave(`support.conversation.${conversationId.value}`);
  }
});
</script>
