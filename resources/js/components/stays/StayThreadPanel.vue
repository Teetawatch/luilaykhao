<template>
  <!-- แชทลูกค้า ↔ ที่พัก ฝั่งคนตอบ — หน้าเจ้าของที่พัก (ลิงก์ลับ) และหลังบ้านใช้ตัวเดียวกัน (ภาษาไทยล้วน) -->
  <div class="threads" :class="{ 'threads--open': current }">
    <aside class="threads__list">
      <div v-if="viewer === 'staff'" class="threads__filter">
        <button v-for="f in FILTERS" :key="f.key" class="threads__pill" :class="{ on: filter === f.key }" @click="filter = f.key; loadList()">{{ f.label }}</button>
      </div>
      <p v-if="loadingList" class="threads__empty">กำลังโหลด…</p>
      <p v-else-if="!list.length" class="threads__empty">{{ filter === 'unanswered' ? 'ตอบครบทุกห้องแล้ว' : 'ยังไม่มีข้อความจากแขก' }}</p>
      <button v-for="t in list" :key="t.id" type="button" class="threads__row" :class="{ on: current?.id === t.id }" @click="open(t)">
        <span class="min-w-0 flex-1 text-left">
          <span class="flex items-center gap-1.5">
            <strong class="truncate">{{ t.customer_name }}</strong>
            <span v-if="t.awaiting_reply" class="threads__wait">รอตอบ</span>
          </span>
          <span v-if="t.stay" class="block truncate text-[12px] font-bold text-[var(--color-accent)]">{{ t.stay.name }}<span v-if="!t.stay.host_linked" class="text-[var(--color-text-muted)]"> · เจ้าของไม่ได้รับแจ้งเตือน</span></span>
          <span class="block truncate text-[13px] text-[var(--color-text-muted)]">{{ t.last_sender_role === 'customer' ? '' : 'คุณ: ' }}{{ t.last_message_preview }}</span>
        </span>
        <span class="shrink-0 text-right">
          <span class="block text-[11px] text-[var(--color-text-muted)]">{{ when(t.last_message_at) }}</span>
          <span v-if="t.unread" class="threads__badge">{{ t.unread }}</span>
        </span>
      </button>
    </aside>

    <section v-if="current" class="threads__chat">
      <header class="threads__head">
        <button type="button" class="threads__back" @click="current = null"><span class="material-symbols-rounded">arrow_back</span></button>
        <div class="min-w-0 flex-1">
          <p class="truncate font-black text-[var(--color-text-dark)]">{{ current.customer_name }}<span v-if="currentMeta?.customer_phone" class="font-semibold text-[var(--color-text-muted)]"> · {{ currentMeta.customer_phone }}</span></p>
          <p v-if="current.booking" class="truncate text-[12px] font-semibold text-[var(--color-text-mid)]">
            {{ current.booking.ref }} · {{ current.booking.status_label }} · {{ current.booking.room_name }} · {{ short(current.booking.check_in) }}–{{ short(current.booking.check_out) }} · {{ current.booking.guests }} คน
          </p>
          <p v-else class="text-[12px] text-[var(--color-text-muted)]">ยังไม่ได้จอง — ถามก่อนตัดสินใจ</p>
        </div>
        <a v-if="currentMeta?.host_phone" :href="'tel:' + currentMeta.host_phone" class="threads__link" title="โทรหาเจ้าของที่พัก">โทรเจ้าของ</a>
        <a v-if="currentMeta?.host_url" :href="currentMeta.host_url + '?tab=messages'" target="_blank" rel="noopener" class="threads__link">หน้าเจ้าของ</a>
      </header>
      <div ref="scroller" class="threads__body">
        <div v-for="m in messages" :key="m.id" class="row" :class="{ 'row--right': m.role !== 'customer' }">
          <div class="bubble" :class="['bubble--' + m.role, { 'bubble--mine': m.mine }]">
            <p class="bubble__who">{{ m.sender_label }}</p>
            <p class="whitespace-pre-line break-words">{{ m.body }}</p>
            <p class="bubble__time">{{ when(m.created_at, true) }}</p>
          </div>
        </div>
      </div>
      <form class="threads__composer" @submit.prevent="send">
        <textarea v-model="draft" rows="2" maxlength="1000" :placeholder="viewer === 'staff' ? 'ตอบในนามทีมงานลุยเลเขา…' : 'ตอบแขก…'" @keydown.enter.exact.prevent="send"></textarea>
        <button type="submit" :disabled="!draft.trim() || sending">ส่ง</button>
      </form>
      <p class="px-3 pb-2 text-[11.5px] text-[var(--color-text-muted)]">ห้ามขอให้แขกโอนเงินตรงหรือจองนอกระบบ — ชำระผ่านลุยเลเขาเท่านั้น</p>
    </section>
    <section v-else class="threads__chat threads__chat--empty">
      <span class="material-symbols-rounded icon-32">forum</span>
      <p>เลือกห้องแชทด้านซ้าย</p>
    </section>
  </div>
</template>

<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { apiErrorMessage } from '../../lib/apiError';

const props = defineProps({
  // เช่น /host/stays/{token} หรือ /admin
  base: { type: String, required: true },
  viewer: { type: String, default: 'host' },
});
const emit = defineEmits(['changed']);

const FILTERS = [
  { key: 'unanswered', label: 'รอตอบ' },
  { key: 'all', label: 'ทั้งหมด' },
];
const MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

const toast = useToast();
const list = ref([]);
const loadingList = ref(true);
const filter = ref(props.viewer === 'staff' ? 'unanswered' : 'all');
const current = ref(null);
const currentMeta = ref(null);
const messages = ref([]);
const draft = ref('');
const sending = ref(false);
const scroller = ref(null);
let timer = null;

const listUrl = () => (props.viewer === 'staff' ? `${props.base}/stay-threads` : `${props.base}/threads`);
const threadUrl = (id) => (props.viewer === 'staff' ? `${props.base}/stay-threads/${id}` : `${props.base}/threads/${id}`);

function short(ymd) {
  if (!ymd) return '';
  const [, m, d] = ymd.split('-').map(Number);
  return `${d} ${MONTHS[m - 1]}`;
}

function when(iso, withTime = false) {
  if (!iso) return '';
  const d = new Date(iso);
  const day = `${d.getDate()} ${MONTHS[d.getMonth()]}`;
  const time = d.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok' });
  return withTime || d.toDateString() === new Date().toDateString() ? `${withTime ? day + ' ' : ''}${time}` : day;
}

async function loadList() {
  try {
    const res = await api.get(listUrl(), { params: props.viewer === 'staff' ? { filter: filter.value } : {} });
    list.value = res.data.data;
  } catch {
    list.value = [];
  } finally {
    loadingList.value = false;
  }
}

async function scrollDown() {
  await nextTick();
  if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
}

async function loadThread(initial = false) {
  if (!current.value) return;
  const id = current.value.id;
  const lastId = messages.value.length ? messages.value[messages.value.length - 1].id : null;
  try {
    const res = await api.get(threadUrl(id), { params: initial || !lastId ? {} : { after_id: lastId } });
    if (current.value?.id !== id) return;
    currentMeta.value = res.data.data.thread;
    const fresh = res.data.data.messages;
    messages.value = initial || !lastId ? fresh : [...messages.value, ...fresh];
    if (initial || fresh.length) scrollDown();
  } catch {
    // ห้องอาจถูกลบไปพร้อมที่พัก
  }
}

async function open(t) {
  current.value = t;
  messages.value = [];
  await loadThread(true);
  t.unread = 0;
  emit('changed');
}

async function send() {
  const body = draft.value.trim();
  if (!body || !current.value || sending.value) return;
  sending.value = true;
  try {
    const res = await api.post(`${threadUrl(current.value.id)}/messages`, { body });
    messages.value = [...messages.value, res.data.data];
    draft.value = '';
    scrollDown();
    loadList();
    emit('changed');
  } catch (err) {
    toast.error(apiErrorMessage(err, 'ส่งไม่สำเร็จ'));
  } finally {
    sending.value = false;
  }
}

onMounted(() => {
  loadList();
  timer = setInterval(() => {
    if (document.visibilityState !== 'visible') return;
    loadList();
    loadThread();
  }, 10000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<style scoped>
.threads { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0.75rem; }
@media (min-width: 900px) { .threads { grid-template-columns: 320px minmax(0, 1fr); } }
.threads__list { display: grid; align-content: start; gap: 0.4rem; }
@media (max-width: 899px) {
  .threads--open .threads__list { display: none; }
  .threads:not(.threads--open) .threads__chat { display: none; }
}
.threads__filter { display: flex; gap: 0.35rem; margin-bottom: 0.25rem; }
.threads__pill { padding: 0.35rem 0.85rem; border-radius: 999px; border: 1px solid var(--color-sand-dark, #e5e7eb); background: #fff; font-size: 13px; font-weight: 800; }
.threads__pill.on { background: var(--color-accent, #047857); border-color: transparent; color: #fff; }
.threads__empty { padding: 1rem; border-radius: 1rem; background: #fff; text-align: center; font-size: 14px; color: var(--color-text-muted, #6b7280); }
.threads__row { display: flex; gap: 0.5rem; padding: 0.75rem; border-radius: 1rem; background: #fff; border: 1px solid var(--color-sand-dark, #e5e7eb); }
.threads__row.on { border-color: var(--color-accent, #047857); box-shadow: inset 0 0 0 1px var(--color-accent, #047857); }
.threads__wait { flex-shrink: 0; padding: 0 0.45rem; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 11px; font-weight: 800; }
.threads__badge { display: inline-block; margin-top: 0.2rem; min-width: 1.25rem; padding: 0 0.35rem; border-radius: 999px; background: #ef4444; color: #fff; font-size: 11px; text-align: center; }
.threads__chat { display: flex; flex-direction: column; min-height: 460px; max-height: 70vh; border-radius: 1.25rem; background: #fff; border: 1px solid var(--color-sand-dark, #e5e7eb); overflow: hidden; }
.threads__chat--empty { align-items: center; justify-content: center; gap: 0.25rem; color: var(--color-text-muted, #6b7280); }
.threads__head { display: flex; align-items: center; gap: 0.5rem; padding: 0.75rem; border-bottom: 1px solid var(--color-sand-dark, #e5e7eb); }
.threads__back { display: none; }
@media (max-width: 899px) { .threads__back { display: inline-flex; } }
.threads__link { flex-shrink: 0; padding: 0.3rem 0.7rem; border-radius: 999px; background: var(--color-sand, #f3f4f6); font-size: 12px; font-weight: 800; }
.threads__body { flex: 1; overflow-y: auto; padding: 0.75rem; display: flex; flex-direction: column; gap: 0.45rem; background: var(--color-sand, #f9fafb); }
.row { display: flex; }
.row--right { justify-content: flex-end; }
.bubble { max-width: 80%; padding: 0.55rem 0.8rem; border-radius: 1rem; background: #fff; font-size: 14.5px; }
.bubble--host, .bubble--staff { background: #ecfdf5; }
.bubble--mine { background: var(--color-accent, #047857); color: #fff; }
.bubble__who { font-size: 11.5px; font-weight: 800; opacity: 0.75; }
.bubble__time { margin-top: 0.15rem; font-size: 11px; opacity: 0.6; text-align: right; }
.threads__composer { display: flex; gap: 0.5rem; padding: 0.6rem; border-top: 1px solid var(--color-sand-dark, #e5e7eb); }
.threads__composer textarea { flex: 1; resize: none; padding: 0.5rem 0.75rem; border-radius: 0.9rem; border: 1px solid var(--color-sand-dark, #e5e7eb); font-size: 14.5px; }
.threads__composer button { padding: 0 1.1rem; border-radius: 999px; background: var(--color-accent, #047857); color: #fff; font-weight: 900; }
.threads__composer button:disabled { opacity: 0.45; }
</style>
