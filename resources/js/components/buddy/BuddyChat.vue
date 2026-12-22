<template>
  <div class="buddy-chat">
    <!-- หัว: มาสคอต ชื่อ คำโปรย + ปุ่มเริ่มใหม่ / คุยกับทีมงาน / ปิด -->
    <header class="buddy-head">
      <BuddyMascot :size="44" :animated="false" />
      <div class="min-w-0 flex-1">
        <p class="buddy-name">{{ $t('น้องนำทาง') }}</p>
        <p class="buddy-tagline">Your AI Travel Buddy · {{ $t('เพื่อนคู่ใจทุกการเดินทาง') }}</p>
      </div>
      <button v-if="buddy.turns.length" type="button" class="buddy-icon-btn" :title="$t('เริ่มคุยใหม่')" :aria-label="$t('เริ่มคุยใหม่')" @click="buddy.clear()">
        <span class="material-symbols-rounded">restart_alt</span>
      </button>
      <button type="button" class="buddy-icon-btn" :title="$t('คุยกับทีมงาน')" :aria-label="$t('คุยกับทีมงาน')" @click="runAction({ type: 'support' })">
        <span class="material-symbols-rounded">support_agent</span>
      </button>
      <button v-if="closable" type="button" class="buddy-icon-btn" :aria-label="$t('ปิด')" @click="$emit('close')">
        <span class="material-symbols-rounded">close</span>
      </button>
    </header>

    <div ref="scroller" class="buddy-scroll">
      <!-- ยังไม่ได้คุย: ทักทาย + คำถามแนะนำของหน้านี้ -->
      <div v-if="!buddy.turns.length" class="buddy-welcome">
        <BuddyMascot :size="96" wave />
        <p class="buddy-welcome-text">{{ buddy.hello?.greeting || $t('สวัสดี! น้องนำทางเอง เพื่อนคู่ใจทุกการเดินทาง อยากไปเที่ยวแบบไหน ถามได้เลย') }}</p>
        <p v-if="buddy.hello?.trip_title" class="buddy-welcome-sub">
          {{ $t('ถามเรื่องทริป {title} ได้เลยนะ', { title: buddy.hello.trip_title }) }}
        </p>
        <div class="buddy-chips buddy-chips--stack">
          <button v-for="text in suggestions" :key="text" type="button" class="buddy-chip" @click="send(text)">
            <span class="material-symbols-rounded">auto_awesome</span>{{ text }}
          </button>
        </div>
      </div>

      <div v-for="(turn, i) in buddy.turns" :key="i" class="buddy-turn">
        <div v-if="turn.role === 'user'" class="flex justify-end">
          <p class="buddy-bubble buddy-bubble--me">{{ turn.content }}</p>
        </div>

        <div v-else class="buddy-answer">
          <BuddyMascot class="buddy-answer-avatar" :size="30" :animated="false" />
          <div class="min-w-0 flex-1">
            <!-- ระหว่างรอ: น้องกำลังเช็กให้ -->
            <div v-if="turn.pending" class="buddy-steps buddy-steps--pending">
              <span class="buddy-dots"><i></i><i></i><i></i></span>
              {{ $t('น้องนำทางกำลังเช็กทริปให้...') }}
            </div>

            <!-- สิ่งที่เช็กจริงก่อนตอบ (พับได้) -->
            <div v-else-if="turn.steps?.length" class="buddy-steps">
              <button type="button" class="buddy-steps-toggle" @click="turn.showSteps = !turn.showSteps">
                <span class="material-symbols-rounded buddy-steps-ok">task_alt</span>
                {{ $t('เช็กให้แล้ว {count} ขั้น', { count: turn.steps.length }) }}
                <span class="material-symbols-rounded buddy-steps-caret" :class="{ open: turn.showSteps }">expand_more</span>
              </button>
              <ul v-if="turn.showSteps" class="buddy-steps-list">
                <li v-for="step in turn.steps" :key="step">
                  <span class="material-symbols-rounded">check</span>{{ step }}
                </li>
              </ul>
            </div>

            <div v-if="!turn.pending" class="buddy-bubble buddy-bubble--bot" :class="{ 'is-error': turn.error }" @click="finishTurn(turn, i)">
              <BuddyTypewriter
                :ref="(el) => { if (el) typers[i] = el; }"
                :text="turn.content"
                :typing="!!turn.typing"
                @tick="stickToBottom"
                @done="buddy.finishTyping(turn)"
              />
            </div>

            <template v-if="!turn.pending && !turn.typing">
              <!-- การ์ดทริปจริงจากระบบ -->
              <div v-if="turn.trips?.length" class="buddy-cards">
                <article v-for="trip in turn.trips" :key="trip.slug" class="buddy-card">
                  <router-link :to="`/trips/${trip.slug}`" class="buddy-card-media" @click="$emit('navigate')">
                    <img v-if="trip.image" :src="trip.image" :alt="trip.title" loading="lazy" />
                    <span v-else class="material-symbols-rounded">landscape</span>
                    <span v-if="trip.seats_left" class="buddy-card-badge">{{ $t('เหลือ {count} ที่', { count: trip.seats_left }) }}</span>
                  </router-link>
                  <div class="buddy-card-body">
                    <p class="buddy-card-title">{{ trip.title }}</p>
                    <p class="buddy-card-meta">
                      <span class="material-symbols-rounded">location_on</span>{{ trip.location }}<template v-if="trip.duration_label"> · {{ trip.duration_label }}</template>
                    </p>
                    <p v-if="trip.rating" class="buddy-card-meta">
                      <span class="material-symbols-rounded buddy-star">star</span>{{ Number(trip.rating).toFixed(1) }}
                      <template v-if="trip.review_count"> ({{ trip.review_count }})</template>
                    </p>
                    <p v-if="trip.next_departure_label" class="buddy-card-meta">
                      <span class="material-symbols-rounded">event</span>{{ $t('รอบถัดไป {date}', { date: trip.next_departure_label }) }}
                    </p>
                    <div class="buddy-card-foot">
                      <p class="buddy-card-price">
                        <small>{{ $t('เริ่ม') }}</small> ฿{{ money(trip.price_from) }}
                      </p>
                      <router-link :to="`/trips/${trip.slug}`" class="buddy-card-cta" @click="$emit('navigate')">{{ $t('ดูรายละเอียด') }}</router-link>
                    </div>
                  </div>
                </article>
              </div>

              <!-- ปุ่มลัดไปหน้าที่ตอบคำถามนั้น -->
              <div v-if="turn.actions?.length" class="buddy-actions">
                <button
                  v-for="action in turn.actions"
                  :key="action.type + (action.booking_ref || '')"
                  type="button"
                  class="buddy-action"
                  :class="{ 'buddy-action--team': action.type === 'support' }"
                  :disabled="action.type === 'support' && buddy.handingOff"
                  @click="runAction(action)"
                >
                  <span class="material-symbols-rounded">{{ actionIcon(action.type) }}</span>
                  {{ action.label }}
                </button>
              </div>

              <!-- คำถามต่อ (เฉพาะคำตอบล่าสุด) -->
              <div v-if="i === buddy.turns.length - 1 && turn.follow_ups?.length" class="buddy-chips">
                <button v-for="text in turn.follow_ups" :key="text" type="button" class="buddy-chip" @click="send(text)">{{ text }}</button>
              </div>
            </template>
          </div>
        </div>
      </div>
    </div>

    <form class="buddy-input" @submit.prevent="send(draft)">
      <input
        ref="input"
        v-model="draft"
        type="text"
        maxlength="500"
        enterkeyhint="send"
        :placeholder="$t('ถามน้องนำทางได้เลย...')"
        :aria-label="$t('ถามน้องนำทางได้เลย...')"
      >
      <button type="submit" class="buddy-send" :disabled="buddy.loading || !draft.trim()" :aria-label="$t('ส่ง')">
        <span class="material-symbols-rounded">arrow_upward</span>
      </button>
    </form>
    <p class="buddy-disclaimer">{{ $t('คำตอบจาก AI อาจคลาดเคลื่อน ตรวจรายละเอียดในหน้าทริปอีกครั้งก่อนจอง') }}</p>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { $t, DATE_LOCALE } from '../../i18n';
import { useBuddyStore } from '../../stores/buddy';
import { useAuthStore } from '../../stores/auth';
import { useAuthModal } from '../../stores/authModal';
import { useToast } from '../../lib/toast';
import { trackEvent } from '../../lib/analytics';
import BuddyMascot from './BuddyMascot.vue';
import BuddyTypewriter from './BuddyTypewriter.vue';
import { money } from '../../lib/money';
import { apiErrorMessage } from '../../lib/apiError';

const props = defineProps({
  // { page, trip_slug, booking_ref } ของหน้าที่เปิดอยู่
  context: { type: Object, default: () => ({ page: 'other' }) },
  closable: { type: Boolean, default: true },
  autofocus: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'navigate']);

const buddy = useBuddyStore();
const auth = useAuthStore();
const authModal = useAuthModal();
const router = useRouter();
const toast = useToast();

const draft = ref('');
const scroller = ref(null);
const input = ref(null);
const typers = {};

const FALLBACK_SUGGESTIONS = [
  'งบ 3,000 ไปเหนือ 2 วัน มือใหม่',
  'เดือนหน้ามีทริปทะเลไหม',
  'ทริปเดินป่าที่ไม่โหดมาก',
  'วันหยุดยาวนี้ไปไหนดี',
];
const suggestions = computed(() => buddy.hello?.suggestions?.length
  ? buddy.hello.suggestions
  : FALLBACK_SUGGESTIONS.map((text) => $t(text)));

function stickToBottom() {
  const el = scroller.value;
  if (!el) return;
  // ผู้ใช้เลื่อนขึ้นไปอ่านข้างบนอยู่ — อย่าดึงกลับลงมา
  if (el.scrollHeight - el.scrollTop - el.clientHeight < 160) el.scrollTop = el.scrollHeight;
}

async function scrollToBottom() {
  await nextTick();
  if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
}

function finishTurn(turn, index) {
  if (turn.typing) typers[index]?.finish();
}

async function send(text) {
  const message = String(text || '').trim();
  if (!message || buddy.loading) return;
  draft.value = '';
  trackEvent('buddy_ask', { page: props.context.page });
  const asking = buddy.ask(message, props.context);
  scrollToBottom();
  await asking;
  scrollToBottom();
}

function actionIcon(type) {
  return {
    booking_detail: 'confirmation_number',
    payment: 'payments',
    pickup: 'location_on',
    itinerary: 'route',
    checklist: 'checklist',
    weather: 'partly_cloudy_day',
    trip_day: 'directions_bus',
    chat: 'forum',
    my_bookings: 'luggage',
    support: 'support_agent',
    login: 'login',
  }[type] || 'arrow_forward';
}

function go(path) {
  emit('navigate');
  router.push(path);
}

async function handoff() {
  if (!auth.isLoggedIn) {
    const ok = await authModal.show();
    if (!ok) return;
  }
  try {
    if (buddy.history.length) await buddy.handoff();
    trackEvent('buddy_handoff', { page: props.context.page });
    go('/support');
  } catch (error) {
    toast.error(apiErrorMessage(error, $t('ส่งเรื่องไม่สำเร็จ ลองใหม่อีกครั้งนะ')));
  }
}

function runAction(action) {
  const ref = action.booking_ref;
  switch (action.type) {
    case 'support':
      return handoff();
    case 'login':
      return authModal.show();
    case 'my_bookings':
      return go('/my-bookings');
    case 'payment':
      return ref ? go(`/payment/${ref}`) : go('/my-bookings');
    case 'chat':
      if (action.schedule_id) return go(`/chat/schedule/${action.schedule_id}`);
      return ref ? go(`/confirmation/${ref}`) : go('/my-bookings');
    default:
      return ref ? go(`/confirmation/${ref}`) : go('/my-bookings');
  }
}

watch(() => buddy.turns.length, scrollToBottom);

onMounted(() => {
  scrollToBottom();
  if (props.autofocus && window.matchMedia?.('(pointer: fine)').matches) input.value?.focus();
});
</script>

<style scoped>
.buddy-chat {
  display: flex;
  flex-direction: column;
  height: 100%;
  min-height: 0;
  background: #F6FAF7;
  color: var(--color-text-dark);
}

.buddy-head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px 10px 12px 14px;
  background: linear-gradient(180deg, #E3F5EB 0%, #F6FAF7 100%);
  border-bottom: 1px solid #E2EDE6;
}
.buddy-name { font-weight: 800; font-size: 16px; line-height: 1.2; }
.buddy-tagline { font-size: 11.5px; color: var(--color-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.buddy-icon-btn {
  width: 36px; height: 36px; border-radius: 12px;
  display: inline-flex; align-items: center; justify-content: center;
  color: #35584A; flex-shrink: 0; transition: background 0.2s;
}
.buddy-icon-btn:hover { background: rgba(4, 120, 87, 0.1); }
.buddy-icon-btn .material-symbols-rounded { font-size: 22px; }

.buddy-scroll { flex: 1; min-height: 0; overflow-y: auto; padding: 16px 14px 8px; overscroll-behavior: contain; }

.buddy-welcome { display: flex; flex-direction: column; align-items: center; text-align: center; padding: 8px 4px 4px; }
.buddy-welcome-text { margin-top: 12px; font-weight: 700; font-size: 15px; line-height: 1.55; }
.buddy-welcome-sub { margin-top: 4px; font-size: 13px; color: var(--color-text-muted); }

.buddy-turn + .buddy-turn { margin-top: 14px; }
.buddy-bubble { border-radius: 16px; padding: 10px 13px; font-size: 14px; line-height: 1.6; word-break: break-word; }
.buddy-bubble--me { max-width: 85%; background: var(--color-accent); color: #fff; border-bottom-right-radius: 6px; font-weight: 500; }
.buddy-bubble--bot { background: #fff; border: 1px solid #E2EDE6; border-top-left-radius: 6px; }
.buddy-bubble--bot.is-error { border-color: #FECACA; background: #FFF7F7; }

.buddy-answer { display: flex; gap: 8px; align-items: flex-start; }
.buddy-answer-avatar { flex-shrink: 0; margin-top: 2px; }

.buddy-steps { margin-bottom: 6px; font-size: 12.5px; color: #35584A; }
.buddy-steps--pending {
  display: inline-flex; align-items: center; gap: 8px;
  background: #fff; border: 1px solid #E2EDE6; border-radius: 12px; padding: 8px 12px;
}
.buddy-steps-toggle {
  display: inline-flex; align-items: center; gap: 4px;
  background: #EAF6EF; border-radius: 10px; padding: 4px 8px 4px 6px; font-weight: 600;
}
.buddy-steps-ok { font-size: 16px; color: var(--color-accent); }
.buddy-steps-caret { font-size: 18px; transition: transform 0.2s; }
.buddy-steps-caret.open { transform: rotate(180deg); }
.buddy-steps-list { margin: 6px 0 2px 4px; display: grid; gap: 3px; }
.buddy-steps-list li { display: flex; align-items: flex-start; gap: 6px; }
.buddy-steps-list .material-symbols-rounded { font-size: 15px; color: var(--color-accent); margin-top: 1px; }

.buddy-dots { display: inline-flex; gap: 3px; }
.buddy-dots i { width: 6px; height: 6px; border-radius: 50%; background: var(--color-accent); animation: buddy-dot 1s infinite ease-in-out; }
.buddy-dots i:nth-child(2) { animation-delay: 0.15s; }
.buddy-dots i:nth-child(3) { animation-delay: 0.3s; }
@keyframes buddy-dot { 0%, 80%, 100% { opacity: 0.25; transform: translateY(0); } 40% { opacity: 1; transform: translateY(-3px); } }

.buddy-cards { display: flex; gap: 10px; overflow-x: auto; margin-top: 10px; padding-bottom: 6px; scroll-snap-type: x mandatory; }
.buddy-card {
  flex: 0 0 210px; scroll-snap-align: start;
  background: #fff; border: 1px solid #E2EDE6; border-radius: 14px; overflow: hidden;
  display: flex; flex-direction: column;
}
.buddy-card-media { position: relative; display: flex; align-items: center; justify-content: center; height: 112px; background: #E3F0E8; color: #6B8F7A; }
.buddy-card-media img { width: 100%; height: 100%; object-fit: cover; }
.buddy-card-badge { position: absolute; left: 8px; top: 8px; background: #DC2626; color: #fff; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 8px; }
.buddy-card-body { padding: 9px 10px 10px; display: flex; flex-direction: column; gap: 2px; flex: 1; }
.buddy-card-title { font-weight: 700; font-size: 14px; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.buddy-card-meta { display: flex; align-items: center; gap: 3px; font-size: 12px; color: var(--color-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.buddy-card-meta .material-symbols-rounded { font-size: 14px; }
.buddy-star { color: #F59E0B; font-variation-settings: 'FILL' 1; }
.buddy-card-foot { margin-top: auto; padding-top: 6px; display: flex; align-items: center; justify-content: space-between; gap: 6px; }
.buddy-card-price { font-weight: 800; font-size: 15px; }
.buddy-card-price small { font-size: 11px; font-weight: 600; color: var(--color-text-muted); }
.buddy-card-cta { font-size: 12px; font-weight: 700; color: #fff; background: var(--color-accent); border-radius: 10px; padding: 5px 10px; white-space: nowrap; }
.buddy-card-cta:hover { background: var(--color-primary); }

.buddy-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.buddy-action {
  display: inline-flex; align-items: center; gap: 5px;
  font-size: 13px; font-weight: 700; color: var(--color-accent);
  background: #fff; border: 1px solid #BFE3CF; border-radius: 12px; padding: 7px 11px;
  transition: background 0.2s, border-color 0.2s;
}
.buddy-action:hover { background: #EAF6EF; border-color: var(--color-accent); }
.buddy-action:disabled { opacity: 0.6; }
.buddy-action .material-symbols-rounded { font-size: 17px; }
.buddy-action--team { color: #9A3412; border-color: #FED7AA; }
.buddy-action--team:hover { background: #FFF7ED; border-color: #EA580C; }

.buddy-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
.buddy-chips--stack { flex-direction: column; align-items: stretch; width: 100%; margin-top: 16px; }
.buddy-chip {
  display: inline-flex; align-items: center; gap: 6px; text-align: left;
  font-size: 13px; font-weight: 600; color: #1F3D30;
  background: #fff; border: 1px solid #E2EDE6; border-radius: 12px; padding: 8px 12px;
  transition: border-color 0.2s, background 0.2s;
}
.buddy-chip:hover { border-color: var(--color-accent); background: #F2FAF5; }
.buddy-chip .material-symbols-rounded { font-size: 16px; color: var(--color-accent); }

.buddy-input { display: flex; gap: 8px; padding: 10px 12px 6px; border-top: 1px solid #E2EDE6; background: #fff; }
.buddy-input input {
  flex: 1; min-width: 0; border: 1px solid #DCE8E0; border-radius: 14px; padding: 10px 14px;
  font-size: 16px; outline: none; background: #F6FAF7;
}
.buddy-input input:focus { border-color: var(--color-accent); background: #fff; }
.buddy-send {
  width: 44px; height: 44px; border-radius: 14px; flex-shrink: 0;
  display: inline-flex; align-items: center; justify-content: center;
  background: var(--color-accent); color: #fff; transition: background 0.2s, opacity 0.2s;
}
.buddy-send:hover:not(:disabled) { background: var(--color-primary); }
.buddy-send:disabled { opacity: 0.4; }
.buddy-disclaimer { font-size: 11px; color: var(--color-text-muted); text-align: center; padding: 0 12px 10px; background: #fff; }

:deep(.buddy-rich p + p), :deep(.buddy-rich p + ul), :deep(.buddy-rich ul + p) { margin-top: 6px; }
:deep(.buddy-rich ul) { padding-left: 2px; display: grid; gap: 2px; }
:deep(.buddy-rich li) { position: relative; padding-left: 14px; }
:deep(.buddy-rich li)::before { content: ''; position: absolute; left: 3px; top: 0.7em; width: 5px; height: 5px; border-radius: 50%; background: var(--color-accent); }
:deep(.buddy-rich strong) { font-weight: 800; color: var(--color-primary); }
:deep(.buddy-caret) { display: inline-block; width: 2px; height: 1em; margin-left: 1px; vertical-align: -2px; background: var(--color-accent); animation: buddy-caret 0.8s steps(1) infinite; }
@keyframes buddy-caret { 50% { opacity: 0; } }

@media (prefers-reduced-motion: reduce) {
  .buddy-dots i, :deep(.buddy-caret) { animation: none; }
}
</style>
