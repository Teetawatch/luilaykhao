<template>
  <div class="font-anuphan bg-[var(--color-sand)] min-h-screen pt-6 sm:pt-8 pb-10 px-4">
    <div class="max-w-2xl mx-auto">
      <router-link :to="backLink" class="inline-flex items-center gap-1 text-sm font-bold text-[var(--color-text-muted)] hover:text-[var(--color-accent)]">
        <span class="material-symbols-rounded icon-18">arrow_back</span> {{ bookingRef ? $t('กลับไปใบจอง') : $t('กลับไปหน้าที่พัก') }}
      </router-link>

      <div v-if="loading" class="mt-4 h-96 rounded-3xl shimmer"></div>
      <div v-else-if="!data" class="mt-10 text-center text-[var(--color-text-muted)]">{{ $t('เปิดห้องแชทไม่สำเร็จ') }}</div>

      <section v-else class="chat mt-4">
        <header class="chat__head">
          <img v-if="data.stay.cover_image" :src="data.stay.cover_image" :alt="data.stay.name" class="chat__avatar" />
          <span v-else class="chat__avatar chat__avatar--blank material-symbols-rounded">cottage</span>
          <div class="min-w-0 flex-1">
            <p class="truncate font-black text-[var(--color-text-dark)]">{{ data.stay.name }}</p>
            <p class="truncate text-[12.5px] font-semibold text-[var(--color-text-muted)]">
              {{ data.stay.host_name ? $t('เจ้าของที่พัก {name} · ทีมงานลุยเลเขาช่วยตอบด้วย', { name: data.stay.host_name }) : $t('ที่พักตอบเอง · ทีมงานลุยเลเขาช่วยตอบด้วย') }}
            </p>
          </div>
          <a v-if="data.contact?.phone" :href="'tel:' + tel" class="chat__call press" :title="data.contact.phone_label">
            <span class="material-symbols-rounded icon-20">call</span>
          </a>
        </header>

        <div ref="scroller" class="chat__body">
          <div v-if="!messages.length" class="chat__empty">
            <span class="material-symbols-rounded icon-32">forum</span>
            <p class="font-bold text-[var(--color-text-dark)]">{{ $t('ถามที่พักได้เลย') }}</p>
            <p class="text-[13px]">{{ $t('เช่น มีที่จอดรถไหม · เด็กเล็กพักได้ไหม · ถึงดึกเช็คอินได้ไหม') }}</p>
            <div class="mt-3 flex flex-wrap justify-center gap-2">
              <button v-for="q in quickQuestions" :key="q" type="button" class="chat__chip press" @click="draft = q">{{ q }}</button>
            </div>
          </div>
          <div v-for="m in messages" :key="m.id" class="bubble-row" :class="{ 'bubble-row--mine': m.mine }">
            <div class="bubble" :class="{ 'bubble--mine': m.mine, 'bubble--staff': m.role === 'staff' }">
              <p v-if="!m.mine" class="bubble__who">{{ m.sender_label }}</p>
              <p class="whitespace-pre-line break-words">{{ m.body }}</p>
              <p class="bubble__time">{{ timeLabel(m.created_at) }}</p>
            </div>
          </div>
        </div>

        <form class="chat__composer" @submit.prevent="send">
          <textarea v-model="draft" rows="1" :maxlength="data.max_length || 1000" :placeholder="$t('พิมพ์ข้อความถึงที่พัก…')" @keydown.enter.exact.prevent="send"></textarea>
          <button type="submit" class="chat__send press" :disabled="!draft.trim() || sending" :aria-label="$t('ส่ง')">
            <span class="material-symbols-rounded icon-22">send</span>
          </button>
        </form>
      </section>

      <p v-if="data" class="mt-3 text-center text-[12px] text-[var(--color-text-muted)]">
        {{ $t('เพื่อความปลอดภัย กรุณาชำระเงินผ่านลุยเลเขาเท่านั้น อย่าโอนเงินตรงให้ใครทางแชท') }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { apiErrorMessage } from '../lib/apiError';

const route = useRoute();
const toast = useToast();

const loading = ref(true);
const data = ref(null);
const messages = ref([]);
const draft = ref('');
const sending = ref(false);
const scroller = ref(null);
const bookingRef = computed(() => String(route.query.booking || ''));
const backLink = computed(() => (bookingRef.value ? `/stays/bookings/${bookingRef.value}` : `/stays/${route.params.slug}`));
const tel = computed(() => String(data.value?.contact?.phone || '').replace(/[^0-9+]/g, ''));
const quickQuestions = [$t('มีที่จอดรถไหมครับ'), $t('เด็กเล็กพักได้ไหมครับ'), $t('ถึงดึกเช็คอินได้ไหมครับ'), $t('มีรถรับส่งไหมครับ')];

let timer = null;

function timeLabel(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  return d.toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok' });
}

async function scrollDown() {
  await nextTick();
  if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
}

async function load(initial = false) {
  try {
    const lastId = messages.value.length ? messages.value[messages.value.length - 1].id : null;
    const res = await api.get(`/stays/${route.params.slug}/messages`, { params: initial || !lastId ? {} : { after_id: lastId } });
    const payload = res.data.data;
    data.value = payload;
    if (initial || !lastId) messages.value = payload.messages;
    else if (payload.messages.length) messages.value = [...messages.value, ...payload.messages];
    if (initial || payload.messages.length) scrollDown();
    if (initial) document.title = $t('แชทกับ {name} | ที่พักชุมชน', { name: payload.stay.name });
  } catch {
    if (initial) data.value = null;
  } finally {
    loading.value = false;
  }
}

async function send() {
  const body = draft.value.trim();
  if (!body || sending.value) return;
  sending.value = true;
  try {
    const res = await api.post(`/stays/${route.params.slug}/messages`, { body, booking_ref: bookingRef.value || null });
    messages.value = [...messages.value, res.data.data];
    draft.value = '';
    scrollDown();
  } catch (err) {
    toast.error(apiErrorMessage(err, $t('ส่งข้อความไม่สำเร็จ')));
  } finally {
    sending.value = false;
  }
}

watch(() => route.params.slug, (slug) => {
  if (!slug) return;
  loading.value = true;
  messages.value = [];
  load(true);
  clearInterval(timer);
  // ไม่มี realtime ห้องนี้ — ถามข้อความใหม่ทุก 8 วินาทีระหว่างเปิดหน้า
  timer = setInterval(() => { if (document.visibilityState === 'visible') load(); }, 8000);
}, { immediate: true });

onBeforeUnmount(() => clearInterval(timer));
</script>

<style scoped>
.chat { display: flex; flex-direction: column; height: min(72vh, 720px); border-radius: 1.5rem; background: #fff; border: 1px solid var(--color-sand-dark); overflow: hidden; }
.chat__head { display: flex; align-items: center; gap: 0.75rem; padding: 0.9rem 1rem; border-bottom: 1px solid var(--color-sand-dark); }
.chat__avatar { width: 2.75rem; height: 2.75rem; border-radius: 0.9rem; object-fit: cover; flex-shrink: 0; }
.chat__avatar--blank { display: flex; align-items: center; justify-content: center; background: var(--color-accent-tint); color: var(--color-accent); }
.chat__call { display: flex; align-items: center; justify-content: center; width: 2.5rem; height: 2.5rem; border-radius: 999px; background: var(--color-accent-tint); color: var(--color-accent); }
.chat__body { flex: 1; overflow-y: auto; padding: 1rem; display: flex; flex-direction: column; gap: 0.5rem; background: var(--color-sand); }
.chat__empty { margin: auto; max-width: 22rem; text-align: center; color: var(--color-text-muted); display: grid; justify-items: center; gap: 0.25rem; }
.chat__chip { padding: 0.4rem 0.8rem; border-radius: 999px; background: #fff; border: 1px solid var(--color-sand-dark); font-size: 13px; font-weight: 700; color: var(--color-text-dark); }
.bubble-row { display: flex; }
.bubble-row--mine { justify-content: flex-end; }
.bubble { max-width: 80%; padding: 0.6rem 0.85rem; border-radius: 1.1rem 1.1rem 1.1rem 0.35rem; background: #fff; color: var(--color-text-dark); font-size: 15px; }
.bubble--mine { border-radius: 1.1rem 1.1rem 0.35rem 1.1rem; background: var(--color-accent); color: #fff; }
.bubble--staff { box-shadow: inset 0 0 0 1px var(--color-accent); }
.bubble__who { font-size: 12px; font-weight: 800; color: var(--color-accent); margin-bottom: 0.1rem; }
.bubble__time { margin-top: 0.2rem; font-size: 11px; opacity: 0.65; text-align: right; }
.chat__composer { display: flex; align-items: flex-end; gap: 0.5rem; padding: 0.75rem; border-top: 1px solid var(--color-sand-dark); }
.chat__composer textarea { flex: 1; resize: none; max-height: 8rem; padding: 0.65rem 0.9rem; border-radius: 1.2rem; border: 1px solid var(--color-sand-dark); font-size: 15px; }
.chat__send { display: flex; align-items: center; justify-content: center; width: 2.75rem; height: 2.75rem; border-radius: 999px; background: var(--color-accent); color: #fff; flex-shrink: 0; }
.chat__send:disabled { opacity: 0.4; }
</style>
