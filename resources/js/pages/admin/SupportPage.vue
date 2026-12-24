<template>
  <div class="chat-page" :class="{ 'has-active': activeId }">
    <!-- ─── Sidebar : conversation list ─────────────── -->
    <div class="chat-sidebar">
      <div class="chat-sidebar-header">
        <h2><i class="fas fa-headset"></i> ศูนย์ช่วยเหลือ</h2>
        <button class="refresh-btn" :disabled="loadingList" @click="loadConversations()" title="รีเฟรช">
          <i class="fas fa-sync" :class="{ spin: loadingList }"></i>
        </button>
      </div>

      <!-- งบค่าแปลแชทเดือนนี้ (ห้องรวม + แชทส่วนตัว + ซัพพอร์ต) -->
      <div
        v-if="translateUsage"
        class="translate-usage"
        :class="{ warn: translateUsage.percent >= 80, paused: translateUsage.auto_paused }"
        :title="`เพดาน ${translateUsage.cap_thb.toLocaleString()} บาท/เดือน · ถึง ${translateUsage.auto_stop_percent}% พักแปลอัตโนมัติ · ครบ 100% ปุ่มกดแปลหยุด · ใช้คำแปลซ้ำ ${translateUsage.reused.toLocaleString()} ครั้ง (ไม่เสียเงิน)`"
      >
        <div class="translate-usage-row">
          <span><i class="fas fa-language"></i> ค่าแปลแชทเดือนนี้</span>
          <strong>฿{{ formatThb(translateUsage.spent_thb) }} / {{ translateUsage.cap_thb.toLocaleString() }}</strong>
        </div>
        <div class="translate-usage-bar"><span :style="{ width: Math.min(100, translateUsage.percent) + '%' }"></span></div>
        <div class="translate-usage-note">
          <template v-if="translateUsage.auto_paused">พักแปลอัตโนมัติแล้ว (ปุ่มกดแปลยังใช้ได้จนครบเพดาน)</template>
          <template v-else>วันนี้ ฿{{ formatThb(translateUsage.today_thb) }} · แปล {{ translateUsage.calls.toLocaleString() }} ครั้ง · ใช้ซ้ำ {{ translateUsage.reused.toLocaleString() }}</template>
        </div>
      </div>

      <!-- น้องนำทาง (ผู้ช่วย AI ปุ่มลอย) เดือนนี้ — ครบเพดานแล้วน้องพักและพาลูกค้ามาคุยกับทีมงาน -->
      <div
        v-if="buddyUsage && buddyUsage.enabled"
        class="translate-usage"
        :class="{ warn: buddyUsage.percent >= 80, paused: buddyUsage.paused }"
        :title="`เพดาน ${buddyUsage.cap_thb.toLocaleString()} บาท/เดือน · โมเดล ${buddyUsage.model} · ครบ 100% น้องนำทางพักและชวนลูกค้าคุยกับทีมงาน · ถูกกันไว้ ${buddyUsage.blocked.toLocaleString()} ครั้ง`"
      >
        <div class="translate-usage-row">
          <span><i class="fas fa-robot"></i> น้องนำทางเดือนนี้</span>
          <strong>฿{{ formatThb(buddyUsage.spent_thb) }} / {{ buddyUsage.cap_thb.toLocaleString() }}</strong>
        </div>
        <div class="translate-usage-bar"><span :style="{ width: Math.min(100, buddyUsage.percent) + '%' }"></span></div>
        <div class="translate-usage-note">
          <template v-if="buddyUsage.paused">ครบเพดานแล้ว — น้องนำทางพักจนต้นเดือนหน้า</template>
          <template v-else>วันนี้ ฿{{ formatThb(buddyUsage.today_thb) }} · ตอบ {{ buddyUsage.calls.toLocaleString() }} ครั้ง · ส่งต่อทีมงาน {{ buddyUsage.handoffs.toLocaleString() }}</template>
        </div>
      </div>

      <!-- โทรในแอป (เสียง) เดือนนี้ — แตะดูรายละเอียด -->
      <button
        v-if="callUsage && callUsage.configured"
        type="button"
        class="translate-usage call-usage"
        :class="{ warn: callUsage.percent >= callUsage.alert_percent, paused: callUsage.paused }"
        @click="callUsageOpen = true"
      >
        <div class="translate-usage-row">
          <span><i class="fas fa-phone-alt"></i> ค่าโทรในแอปเดือนนี้</span>
          <strong>฿{{ formatThb(callUsage.spent_thb) }} / {{ callUsage.cap_thb.toLocaleString() }}</strong>
        </div>
        <div class="translate-usage-bar"><span :style="{ width: Math.min(100, callUsage.percent) + '%' }"></span></div>
        <div class="translate-usage-note">
          <template v-if="callUsage.paused">ครบเพดานแล้ว — ปุ่มโทรในแอปพักไว้จนต้นเดือนหน้า</template>
          <template v-else>{{ callUsage.calls.toLocaleString() }} สาย · คุย {{ callUsage.talk_minutes.toLocaleString() }} นาที · ไม่ได้รับ {{ callUsage.missed.toLocaleString() }}</template>
        </div>
      </button>

      <div class="sidebar-search">
        <i class="fas fa-search"></i>
        <input v-model="search" type="text" placeholder="ค้นหาชื่อลูกค้า..." />
        <button v-if="search" class="clear-search" @click="search = ''"><i class="fas fa-times"></i></button>
      </div>

      <div class="sidebar-tabs">
        <button :class="{ active: tab === 'open' }" @click="switchTab('open')">
          รอตอบ
          <span class="tab-badge" v-if="openCount">{{ openCount }}</span>
        </button>
        <button :class="{ active: tab === 'all' }" @click="switchTab('all')">
          ทั้งหมด
          <span class="tab-badge" v-if="conversations.length">{{ conversations.length }}</span>
        </button>
      </div>

      <div v-if="loadingList" class="empty-hint">กำลังโหลด...</div>
      <div v-else-if="!filteredConversations.length" class="empty-hint">
        {{ search ? 'ไม่พบลูกค้าที่ค้นหา' : (tab === 'open' ? 'ไม่มีเคสรอตอบ' : 'ยังไม่มีการสนทนา') }}
      </div>

      <ul v-else class="conv-list">
        <li
          v-for="conv in filteredConversations"
          :key="conv.id"
          class="conv-item"
          :class="{ active: conv.id === activeId }"
          @click="openConversation(conv)"
        >
          <div class="conv-thumb">
            <img v-if="conv.user?.avatar_url" :src="conv.user.avatar_url" alt="" />
            <i v-else class="fas fa-user"></i>
          </div>
          <div class="conv-content">
            <div class="conv-top">
              <span class="conv-title">{{ customerName(conv.user) }}</span>
              <span class="conv-time" v-if="conv.last_message_at">{{ shortTime(conv.last_message_at) }}</span>
            </div>
            <div class="conv-sub">
              <span class="status-dot" :class="conv.status"></span>
              {{ conv.status === 'closed' ? 'ปิดเคสแล้ว' : 'เปิดอยู่' }}
              <span v-if="conv.user?.phone" class="conv-phone"><i class="fas fa-phone"></i> {{ conv.user.phone }}</span>
            </div>
            <div class="conv-bottom">
              <span class="conv-preview" v-if="conv.last_message_preview">{{ conv.last_message_preview }}</span>
              <span class="conv-preview muted" v-else>ยังไม่มีข้อความ</span>
              <span class="conv-count" v-if="conv.unread_count">{{ conv.unread_count }}</span>
            </div>
          </div>
        </li>
      </ul>
    </div>

    <!-- ─── Main : thread ───────────────────────────── -->
    <div class="chat-main">
      <div v-if="!activeId" class="chat-empty">
        <i class="fas fa-comments"></i>
        <p>เลือกการสนทนาเพื่อเริ่มตอบ</p>
        <span>ลูกค้าที่ทักเข้ามาจะแสดงอยู่ด้านซ้าย</span>
      </div>

      <template v-else>
        <div class="chat-header">
          <div class="chat-header-info">
            <button class="refresh-btn mobile-back" @click="closeConversation" title="กลับไปรายการสนทนา">
              <i class="fas fa-arrow-left"></i>
            </button>
            <div class="header-thumb">
              <img v-if="activeConv?.user?.avatar_url" :src="activeConv.user.avatar_url" alt="" />
              <i v-else class="fas fa-user"></i>
            </div>
            <div>
              <h3>{{ customerName(activeConv?.user) }}</h3>
              <span class="chat-sub">
                <span v-if="activeConv?.user?.phone"><i class="fas fa-phone"></i> {{ activeConv.user.phone }}</span>
                <span v-if="activeConv?.user?.email"> · <i class="fas fa-envelope"></i> {{ activeConv.user.email }}</span>
              </span>
              <span v-if="customerLangLabel" class="lang-pill" title="ข้อความของลูกค้าแสดงเป็นภาษาไทยให้แล้ว ตอบเป็นภาษาไทยได้เลย ระบบแปลให้ลูกค้าเอง">
                <i class="fas fa-language"></i> ลูกค้าอ่าน{{ customerLangLabel }} · ตอบเป็นไทยได้เลย ระบบแปลให้
              </span>
            </div>
          </div>
          <div class="header-actions">
            <span class="ws-pill" :class="{ on: wsConnected }">
              <span class="ws-dot"></span>
              {{ wsConnected ? 'เรียลไทม์' : 'ออฟไลน์' }}
            </span>
            <button
              class="status-btn"
              :class="activeConv?.status === 'closed' ? 'reopen' : 'close'"
              :disabled="updatingStatus"
              @click="toggleStatus"
            >
              <i class="fas" :class="activeConv?.status === 'closed' ? 'fa-rotate-left' : 'fa-check'"></i>
              {{ activeConv?.status === 'closed' ? 'เปิดเคสอีกครั้ง' : 'ปิดเคส' }}
            </button>
          </div>
        </div>

        <div ref="threadEl" class="chat-thread">
          <div v-if="loadingMessages" class="empty-hint">กำลังโหลดข้อความ...</div>

          <template v-for="(m, i) in messages" :key="m.id">
            <div v-if="m.sender_role === 'system'" class="system-notice">{{ m.body }}</div>
            <div v-else class="msg-row" :class="{ mine: m.is_mine }">
              <div class="msg-avatar" v-if="!m.is_mine && showAvatar(i)">
                <img :src="m.sender?.avatar_url || fallbackAvatar(m)" :alt="senderName(m)" />
              </div>
              <div class="msg-avatar spacer" v-else-if="!m.is_mine"></div>

              <div class="msg-col">
                <div class="msg-bubble" :class="{ customer: !m.is_mine }">
                  <div v-if="m.image_url" class="msg-image" @click="lightbox = m.image_url">
                    <img :src="m.image_url" alt="รูปภาพ" />
                  </div>
                  <div v-if="m.body" class="msg-body">{{ translator.display(m) }}</div>
                  <button
                    v-if="m.body && translator.translationOf(m)"
                    type="button"
                    class="msg-translated"
                    @click="translator.toggle(m.id)"
                  >
                    <i class="fas fa-language"></i>
                    {{ translator.state.original[m.id] ? 'ข้อความต้นฉบับ · ดูคำแปล' : 'แปลอัตโนมัติ · ดูต้นฉบับ' }}
                  </button>
                  <div class="msg-time">{{ formatTime(m.created_at) }}</div>
                </div>
              </div>
            </div>
          </template>
        </div>

        <!-- composer -->
        <div class="chat-composer">
          <div v-if="imagePreview" class="image-preview-bar">
            <div class="image-preview">
              <img :src="imagePreview" alt="" />
              <button class="remove-preview" @click="clearPendingImage"><i class="fas fa-times"></i></button>
            </div>
          </div>
          <form class="chat-input" @submit.prevent="send">
            <label class="attach-btn" :class="{ disabled: sending }" title="แนบรูปภาพ">
              <i class="fas fa-image"></i>
              <input type="file" accept="image/*" hidden :disabled="sending" @change="onPickImage" />
            </label>
            <input
              v-model="draft"
              type="text"
              placeholder="พิมพ์คำตอบถึงลูกค้า..."
              maxlength="2000"
              :disabled="sending"
            />
            <button type="submit" class="send-btn" :disabled="sending || (!draft.trim() && !pendingImage)">
              <i class="fas" :class="sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
            </button>
          </form>
        </div>
      </template>
    </div>

    <!-- ─── รายละเอียดค่าโทรในแอป ───────────────────── -->
    <div v-if="callUsageOpen && callUsage" class="cu-overlay" @click.self="callUsageOpen = false">
      <div class="cu-card" role="dialog" aria-label="ค่าโทรในแอป">
        <div class="cu-head">
          <div>
            <h3><i class="fas fa-phone-alt"></i> โทรในแอปเดือนนี้</h3>
            <p>ลูกทริป ↔ ทีมงาน · ประมาณจากนาทีที่ Agora คิด (นาทีต่อคน ปัดขึ้น)</p>
          </div>
          <button class="cu-close" @click="callUsageOpen = false" aria-label="ปิด"><i class="fas fa-times"></i></button>
        </div>

        <div class="cu-stats">
          <div><strong>฿{{ formatThb(callUsage.spent_thb) }}</strong><span>ใช้ไป / เพดาน ฿{{ callUsage.cap_thb.toLocaleString() }}</span></div>
          <div><strong>฿{{ formatThb(callUsage.today_thb) }}</strong><span>วันนี้</span></div>
          <div><strong>{{ callUsage.calls.toLocaleString() }}</strong><span>สายทั้งหมด</span></div>
          <div><strong>{{ callUsage.answered.toLocaleString() }}</strong><span>คุยกันได้</span></div>
          <div :class="{ bad: callUsage.missed > 0 }"><strong>{{ callUsage.missed.toLocaleString() }}</strong><span>ไม่ได้รับ</span></div>
          <div><strong>{{ callUsage.declined.toLocaleString() }}</strong><span>ปฏิเสธสาย</span></div>
          <div><strong>{{ formatDuration(callUsage.avg_seconds) }}</strong><span>เฉลี่ยต่อสาย</span></div>
          <div><strong>{{ callUsage.team_calls.toLocaleString() }}</strong><span>โทรหาทีมงาน (ดังทุกคน)</span></div>
        </div>

        <h4>รอบที่โทรเยอะ</h4>
        <table v-if="callUsage.top_schedules.length" class="cu-table">
          <thead><tr><th>ทริป</th><th>วันเดินทาง</th><th>สาย</th><th>นาที</th><th>ไม่ได้รับ</th></tr></thead>
          <tbody>
            <tr v-for="row in callUsage.top_schedules" :key="row.schedule_id">
              <td>{{ row.trip_title || `รอบ #${row.schedule_id}` }}</td>
              <td>{{ formatThaiDate(row.departure_date) }}</td>
              <td>{{ row.calls }}</td>
              <td>{{ row.minutes }}</td>
              <td :class="{ bad: row.missed > 0 }">{{ row.missed }}</td>
            </tr>
          </tbody>
        </table>
        <p v-else class="cu-empty">เดือนนี้ยังไม่มีการโทร</p>

        <h4>6 เดือนล่าสุด</h4>
        <div class="cu-months">
          <div v-for="m in callUsage.months" :key="m.month" class="cu-month">
            <div class="cu-month-bar"><span :style="{ height: monthBarHeight(m.thb) + '%' }"></span></div>
            <strong>฿{{ formatThb(m.thb) }}</strong>
            <span>{{ formatMonth(m.month) }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- ─── Image lightbox ──────────────────────────── -->
    <div v-if="lightbox" class="lightbox" @click="lightbox = null">
      <button class="lightbox-close"><i class="fas fa-times"></i></button>
      <img :src="lightbox" alt="รูปภาพ" @click.stop />
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useChatAutoTranslate } from '../../lib/chatAutoTranslate';
import { useEchoReady } from '../../lib/echo';
import { apiErrorMessage } from '../../lib/apiError';
import { createRequestIds } from '../../lib/requestId';

const whenEcho = useEchoReady(); // โหลด Reverb เฉพาะหน้านี้ (lib/echo.js)

const conversations = ref([]);
const loadingList = ref(false);
const search = ref('');
const tab = ref('open');
const activeId = ref(null);
const activeConv = ref(null);
const messages = ref([]);
const loadingMessages = ref(false);
const draft = ref('');
const sending = ref(false);
const updatingStatus = ref(false);
const wsConnected = ref(false);
const threadEl = ref(null);
const pendingImage = ref(null);
const imagePreview = ref(null);
const lightbox = ref(null);
let currentChannel = null;
let listRefreshTimer = null;

// แปลอัตโนมัติ — ทีมงานอ่านทุกข้อความของลูกค้าเป็นภาษาไทย (ลูกค้าต่างชาติ)
const translator = useChatAutoTranslate({
  messages,
  isMine: (m) => m.sender_role === 'admin',
  fetch: async (lang, ids) => {
    const res = await api.post(`/admin/support/conversations/${activeId.value}/translations`, { lang, message_ids: ids });
    return res.data.data;
  },
});

const translateUsage = ref(null);
async function loadTranslateUsage() {
  try {
    const res = await api.get('/admin/support/translation-usage');
    translateUsage.value = res.data.data;
  } catch {
    translateUsage.value = null; // ไม่สำคัญต่อการตอบลูกค้า — ไม่มีก็ไม่แสดง
  }
}
const buddyUsage = ref(null);
async function loadBuddyUsage() {
  try {
    const res = await api.get('/admin/support/buddy-usage');
    buddyUsage.value = res.data.data;
  } catch {
    buddyUsage.value = null; // การ์ดเสริม — โหลดไม่ได้ก็ไม่แสดง
  }
}
const callUsage = ref(null);
const callUsageOpen = ref(false);
async function loadCallUsage() {
  try {
    const res = await api.get('/admin/support/call-usage');
    callUsage.value = res.data.data;
  } catch {
    callUsage.value = null; // การ์ดเสริม — โหลดไม่ได้ก็ไม่แสดง
  }
}
const THAI_MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
function formatMonth(ym) {
  const [y, m] = String(ym).split('-').map(Number);
  return `${THAI_MONTHS[(m || 1) - 1]} ${String((y || 0) + 543).slice(-2)}`;
}
function formatThaiDate(ymd) {
  if (!ymd) return '-';
  const [y, m, d] = String(ymd).split('-').map(Number);
  return `${d} ${THAI_MONTHS[m - 1]} ${String(y + 543).slice(-2)}`;
}
function formatDuration(sec) {
  const s = Number(sec || 0);
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}
function monthBarHeight(thb) {
  const max = Math.max(...(callUsage.value?.months || []).map((m) => m.thb), 0);
  return max > 0 ? Math.max(4, Math.round((thb / max) * 100)) : 4;
}
function formatThb(n) {
  return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const LANG_LABELS = { en: 'ภาษาอังกฤษ', zh: 'ภาษาจีน' };
const customerLangLabel = computed(() => LANG_LABELS[activeConv.value?.auto_translate?.customer_lang] || '');

const openCount = computed(() => conversations.value.filter((c) => c.status === 'open' && c.unread_count > 0).length);

const filteredConversations = computed(() => {
  let list = conversations.value;
  if (tab.value === 'open') list = list.filter((c) => c.status === 'open');
  const q = search.value.trim().toLowerCase();
  if (q) list = list.filter((c) => customerName(c.user).toLowerCase().includes(q));
  return list;
});

function customerName(user) {
  return (user && (user.nickname || user.name)) || 'ลูกค้า';
}

function senderName(m) {
  return (m.sender && (m.sender.nickname || m.sender.name)) || 'ลูกค้า';
}

function fallbackAvatar(m) {
  const name = encodeURIComponent(senderName(m));
  return `https://ui-avatars.com/api/?name=${name}&background=2D7A4F&color=fff`;
}

// แสดงรูปเฉพาะข้อความแรกของลูกค้าที่ส่งติดต่อกัน
function showAvatar(i) {
  if (i === 0) return true;
  const prev = messages.value[i - 1];
  return prev.is_mine || prev.sender_role === 'system';
}

function formatTime(d) {
  if (!d) return '';
  return new Date(d).toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' });
}

function shortTime(d) {
  if (!d) return '';
  const date = new Date(d);
  const today = new Date();
  const sameDay = date.toDateString() === today.toDateString();
  return sameDay
    ? date.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' })
    : date.toLocaleDateString('th-TH', { day: 'numeric', month: 'short' });
}

function switchTab(t) {
  tab.value = t;
}

async function loadConversations(silent = false) {
  if (!silent) loadingList.value = true;
  try {
    const res = await api.get('/admin/support/conversations');
    conversations.value = res.data.data || [];
    // keep the open thread's meta in sync with the freshly loaded list
    if (activeId.value) {
      const match = conversations.value.find((c) => c.id === activeId.value);
      if (match) match.unread_count = 0;
    }
  } finally {
    if (!silent) loadingList.value = false;
  }
}

function scheduleListRefresh() {
  clearTimeout(listRefreshTimer);
  listRefreshTimer = setTimeout(() => loadConversations(true), 700);
}

// มือถือเห็นทีละช่อง — ปุ่มย้อนกลับพาจากรายละเอียดกลับไปหน้ารายการ
function closeConversation() {
  leaveChannel();
  activeId.value = null;
  activeConv.value = null;
  messages.value = [];
  clearPendingImage();
}

async function openConversation(conv) {
  if (activeId.value === conv.id) return;
  leaveChannel();
  activeId.value = conv.id;
  activeConv.value = conv;
  clearPendingImage();
  conv.unread_count = 0;
  await loadMessages();
  subscribe(conv.id);
}

async function loadMessages() {
  loadingMessages.value = true;
  try {
    const res = await api.get(`/admin/support/conversations/${activeId.value}`, {
      params: { per_page: 50 },
    });
    messages.value = res.data.data?.messages || [];
    if (res.data.data?.conversation) activeConv.value = res.data.data.conversation;
    translator.applyMeta(activeConv.value?.auto_translate);
    translator.collect(messages.value);
    scrollToBottom();
  } finally {
    loadingMessages.value = false;
  }
}

function onPickImage(e) {
  const file = e.target.files?.[0];
  e.target.value = '';
  if (!file) return;
  if (file.size > 5 * 1024 * 1024) {
    alert('ไฟล์รูปต้องไม่เกิน 5MB');
    return;
  }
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
  const clientToken = requestIds.idFor({ room: activeId.value, body, file: file && [file.name, file.size, file.lastModified] });
  try {
    let res;
    if (file) {
      const fd = new FormData();
      if (body) fd.append('body', body);
      fd.append('image', file);
      fd.append('client_token', clientToken);
      res = await api.post(`/admin/support/conversations/${activeId.value}/messages`, fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
    } else {
      res = await api.post(`/admin/support/conversations/${activeId.value}/messages`, { body, client_token: clientToken });
    }
    requestIds.clear();
    // ข้อความที่ส่งถึงไปแล้วตั้งแต่ครั้งแรกอาจมาทางเรียลไทม์/poll ก่อนแล้ว
    if (!messages.value.some((m) => m.id === res.data.data.id)) messages.value.push(res.data.data);
    draft.value = '';
    clearPendingImage();
    scrollToBottom();
    bumpConversation(res.data.data);
  } catch (e) {
    alert(apiErrorMessage(e, 'ส่งข้อความไม่สำเร็จ'));
  } finally {
    sending.value = false;
  }
}

async function toggleStatus() {
  if (!activeConv.value || updatingStatus.value) return;
  const closing = activeConv.value.status !== 'closed';
  updatingStatus.value = true;
  try {
    const res = await api.post(
      `/admin/support/conversations/${activeId.value}/${closing ? 'close' : 'reopen'}`
    );
    activeConv.value = res.data.data;
    const conv = conversations.value.find((c) => c.id === activeId.value);
    if (conv) conv.status = res.data.data.status;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปเดตสถานะไม่สำเร็จ'));
  } finally {
    updatingStatus.value = false;
  }
}

// อัปเดต preview ในรายการด้านซ้ายเมื่อทีมงานตอบ
function bumpConversation(msg) {
  const conv = conversations.value.find((c) => c.id === activeId.value);
  if (!conv) return;
  conv.last_message_preview = msg.body || (msg.image_url ? '📷 รูปภาพ' : '');
  conv.last_message_at = msg.created_at;
  conv.status = 'open';
}

function subscribe(conversationId) {
  if (!window.Echo) return whenEcho(() => activeId.value === conversationId && subscribe(conversationId));
  currentChannel = window.Echo.private(`support.conversation.${conversationId}`)
    .listen('.support.message', (data) => {
      if (data.sender_role === 'admin') return; // our own reply, already appended
      messages.value.push({ ...data, is_mine: false });
      scrollToBottom();
      api.post(`/admin/support/conversations/${conversationId}/read`).catch(() => {});
    })
    // คำแปลอัตโนมัติของข้อความลูกค้าพร้อมแล้ว (มาหลังข้อความไม่กี่วินาที)
    .listen('.support.message.translated', (data) => translator.onSignal(data))
    .subscribed(() => { wsConnected.value = true; })
    .error(() => { wsConnected.value = false; });
}

function leaveChannel() {
  if (currentChannel && activeId.value && window.Echo) {
    window.Echo.leave(`support.conversation.${activeId.value}`);
  }
  currentChannel = null;
  wsConnected.value = false;
}

// รับสัญญาณห้องใหม่/ข้อความใหม่จากทุกห้อง เพื่ออัปเดตลิสต์ด้านซ้ายแบบเรียลไทม์
function subscribeInbox() {
  if (!window.Echo) return whenEcho(subscribeInbox);
  window.Echo.private('support.admins').listen('.support.inbox', () => {
    scheduleListRefresh();
  });
}

function scrollToBottom() {
  nextTick(() => {
    if (threadEl.value) threadEl.value.scrollTop = threadEl.value.scrollHeight;
  });
}

onMounted(() => {
  loadConversations();
  loadTranslateUsage();
  loadBuddyUsage();
  loadCallUsage();
  subscribeInbox();
});
onBeforeUnmount(() => {
  translator.dispose();
  leaveChannel();
  clearPendingImage();
  clearTimeout(listRefreshTimer);
  if (window.Echo) window.Echo.leave('support.admins');
});
</script>

<style scoped>
.chat-page {
  display: flex;
  height: calc(100vh - 120px);
  gap: 16px;
}

/* ─── Sidebar ──────────────────────────────────────── */
.chat-sidebar {
  width: 340px;
  background: #fff;
  border-radius: 16px;
  border: 1px solid #e5e7eb;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.chat-sidebar-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 16px;
  border-bottom: 1px solid #f0f0f0;
}
.translate-usage { margin: 0 12px 10px; padding: 9px 11px; border: 1px solid #eceff1; border-radius: 10px; background: #fafbfa; font-size: 12px; color: #4b5563; }
.translate-usage-row { display: flex; justify-content: space-between; gap: 8px; align-items: baseline; }
.translate-usage-row strong { color: #1f2937; font-size: 12.5px; white-space: nowrap; }
.translate-usage-bar { height: 5px; margin: 7px 0 5px; border-radius: 999px; background: #e5e7eb; overflow: hidden; }
.translate-usage-bar span { display: block; height: 100%; background: #2D7A4F; border-radius: 999px; }
.translate-usage.warn .translate-usage-bar span { background: #d97706; }
.translate-usage.paused .translate-usage-bar span { background: #dc2626; }
.translate-usage-note { font-size: 11px; color: #6b7280; }
button.call-usage { display: block; width: calc(100% - 24px); text-align: left; font: inherit; cursor: pointer; }
button.call-usage:hover { border-color: #cfd8d3; }

.cu-overlay { position: fixed; inset: 0; z-index: 60; background: rgba(15, 23, 20, 0.45); display: flex; align-items: center; justify-content: center; padding: 16px; }
.cu-card { width: min(640px, 100%); max-height: calc(100vh - 32px); overflow-y: auto; background: #fff; border-radius: 14px; padding: 18px 20px 20px; color: #1f2937; }
.cu-head { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; margin-bottom: 14px; }
.cu-head h3 { margin: 0; font-size: 17px; font-weight: 700; }
.cu-head p { margin: 4px 0 0; font-size: 12px; color: #6b7280; }
.cu-close { border: none; background: #f3f4f6; width: 32px; height: 32px; border-radius: 999px; cursor: pointer; color: #4b5563; flex-shrink: 0; }
.cu-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-bottom: 16px; }
.cu-stats > div { border: 1px solid #eceff1; border-radius: 10px; padding: 9px 10px; background: #fafbfa; }
.cu-stats strong { display: block; font-size: 16px; }
.cu-stats span { font-size: 11px; color: #6b7280; }
.cu-stats .bad strong, .cu-table .bad { color: #dc2626; }
.cu-card h4 { font-size: 13px; margin: 6px 0 8px; color: #374151; }
.cu-table { width: 100%; border-collapse: collapse; font-size: 12.5px; margin-bottom: 14px; }
.cu-table th { text-align: left; color: #6b7280; font-weight: 600; padding: 6px 6px; border-bottom: 1px solid #eceff1; }
.cu-table td { padding: 7px 6px; border-bottom: 1px solid #f3f4f6; }
.cu-empty { font-size: 12.5px; color: #6b7280; margin: 0 0 14px; }
.cu-months { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 8px; align-items: end; }
.cu-month { text-align: center; font-size: 11px; color: #6b7280; }
.cu-month strong { display: block; color: #1f2937; font-size: 11.5px; margin-top: 4px; }
.cu-month-bar { height: 70px; display: flex; align-items: flex-end; justify-content: center; }
.cu-month-bar span { display: block; width: 60%; background: #2D7A4F; border-radius: 6px 6px 2px 2px; }
@media (max-width: 520px) {
  .cu-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.chat-sidebar-header h2 { font-size: 16px; font-weight: 800; margin: 0; color: #1f2937; }
.refresh-btn { border: none; background: #f3f4f6; border-radius: 8px; padding: 8px 10px; cursor: pointer; color: #4b5563; }
.refresh-btn:hover { background: #e5e7eb; }
.spin { animation: spin 0.8s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }

.sidebar-search {
  position: relative;
  display: flex;
  align-items: center;
  padding: 10px 12px;
  border-bottom: 1px solid #f5f5f5;
}
.sidebar-search > i.fa-search { position: absolute; left: 22px; color: #9ca3af; font-size: 12px; }
.sidebar-search input {
  width: 100%;
  border: 1px solid #e5e7eb;
  border-radius: 999px;
  padding: 8px 32px;
  font-size: 13px;
  outline: none;
}
.sidebar-search input:focus { border-color: #2D7A4F; }
.clear-search { position: absolute; right: 20px; border: none; background: none; color: #9ca3af; cursor: pointer; }

.sidebar-tabs { display: flex; padding: 8px 12px; gap: 8px; border-bottom: 1px solid #f5f5f5; }
.sidebar-tabs button {
  flex: 1;
  border: 1px solid #e5e7eb;
  background: #fff;
  border-radius: 8px;
  padding: 7px 8px;
  font-size: 12.5px;
  font-weight: 700;
  color: #6b7280;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  transition: all 0.15s;
}
.sidebar-tabs button.active { background: #2D7A4F; border-color: #2D7A4F; color: #fff; }
.tab-badge {
  background: rgba(0,0,0,0.08);
  border-radius: 999px;
  padding: 0 7px;
  font-size: 11px;
  min-width: 18px;
}
.sidebar-tabs button.active .tab-badge { background: rgba(255,255,255,0.25); }

.conv-list { list-style: none; margin: 0; padding: 0; overflow-y: auto; flex: 1; }
.conv-item {
  display: flex;
  gap: 12px;
  padding: 12px 14px;
  border-bottom: 1px solid #f5f5f5;
  cursor: pointer;
  transition: background 0.15s;
}
.conv-item:hover { background: #f9fafb; }
.conv-item.active { background: #ecfdf5; box-shadow: inset 3px 0 0 #2D7A4F; }
.conv-thumb {
  width: 48px; height: 48px;
  border-radius: 50%;
  overflow: hidden;
  flex-shrink: 0;
  background: linear-gradient(135deg, #e7f5ee, #d1f0df);
  display: flex; align-items: center; justify-content: center;
  color: #2D7A4F;
}
.conv-thumb img { width: 100%; height: 100%; object-fit: cover; }
.conv-content { flex: 1; min-width: 0; }
.conv-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.conv-title { font-weight: 800; font-size: 13.5px; color: #111827; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.conv-time { font-size: 11px; color: #9ca3af; flex-shrink: 0; }
.conv-sub { font-size: 11.5px; color: #6b7280; margin-top: 2px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.status-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; background: #22c55e; }
.status-dot.closed { background: #cbd5e1; }
.conv-phone { display: inline-flex; align-items: center; gap: 3px; }
.conv-phone i { font-size: 10px; }
.conv-bottom { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 3px; }
.conv-preview { font-size: 12px; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1; }
.conv-preview.muted { color: #b0b6c0; font-style: italic; }
.conv-count {
  background: #ef4444;
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  border-radius: 999px;
  padding: 1px 8px;
  flex-shrink: 0;
}
.empty-hint { padding: 24px 16px; color: #9ca3af; font-size: 13px; text-align: center; }

/* ─── Main ─────────────────────────────────────────── */
.chat-main { flex: 1; background: #fff; border-radius: 16px; border: 1px solid #e5e7eb; display: flex; flex-direction: column; overflow: hidden; }
.chat-empty { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #c0c4cc; gap: 10px; }
.chat-empty i { font-size: 48px; }
.chat-empty p { margin: 0; font-size: 15px; font-weight: 700; color: #9ca3af; }
.chat-empty span { font-size: 12.5px; }

.chat-header { display: flex; align-items: center; justify-content: space-between; padding: 14px 20px; border-bottom: 1px solid #f0f0f0; gap: 12px; }
.chat-header-info { display: flex; align-items: center; gap: 12px; min-width: 0; }
.header-thumb {
  width: 42px; height: 42px; border-radius: 50%; overflow: hidden; flex-shrink: 0;
  background: linear-gradient(135deg, #e7f5ee, #d1f0df);
  display: flex; align-items: center; justify-content: center; color: #2D7A4F;
}
.header-thumb img { width: 100%; height: 100%; object-fit: cover; }
.chat-header h3 { margin: 0; font-size: 16px; font-weight: 800; color: #1f2937; }
.chat-sub { font-size: 12px; color: #6b7280; }
.chat-sub i { font-size: 11px; }
.header-actions { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
.ws-pill {
  display: inline-flex; align-items: center; gap: 6px;
  font-size: 11.5px; font-weight: 700; color: #9ca3af;
  background: #f3f4f6; border-radius: 999px; padding: 4px 10px;
}
.ws-pill.on { color: #15803d; background: #ecfdf5; }
.ws-dot { width: 8px; height: 8px; border-radius: 50%; background: #d1d5db; }
.ws-pill.on .ws-dot { background: #22c55e; }
.status-btn {
  display: inline-flex; align-items: center; gap: 6px;
  border: 1px solid #e5e7eb; background: #fff; border-radius: 8px;
  padding: 7px 12px; font-size: 12.5px; font-weight: 700; cursor: pointer;
}
.status-btn.close { color: #b45309; border-color: #fcd34d; background: #fffbeb; }
.status-btn.reopen { color: #15803d; border-color: #bbf7d0; background: #f0fdf4; }
.status-btn:disabled { opacity: 0.6; cursor: not-allowed; }

.chat-thread { flex: 1; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 4px; background: #fafafa; }
.system-notice {
  align-self: center; max-width: 80%; text-align: center;
  font-size: 12px; color: #6b7280; background: #fff;
  border: 1px solid #eceff1; border-radius: 12px; padding: 8px 14px; margin: 8px 0;
}
.msg-row { display: flex; align-items: flex-end; gap: 8px; margin-top: 6px; }
.msg-row.mine { justify-content: flex-end; }
.msg-avatar { width: 32px; height: 32px; border-radius: 50%; overflow: hidden; flex-shrink: 0; }
.msg-avatar img { width: 100%; height: 100%; object-fit: cover; }
.msg-avatar.spacer { background: transparent; }
.msg-col { display: flex; flex-direction: column; max-width: 70%; }
.msg-bubble { padding: 9px 13px; border-radius: 14px; background: #2D7A4F; color: #fff; border: 1px solid #2D7A4F; }
.msg-bubble.customer { background: #fff; color: #1f2937; border-color: #eceff1; }
.msg-image { margin: -2px 0 4px; cursor: pointer; border-radius: 10px; overflow: hidden; }
.msg-image img { display: block; max-width: 240px; max-height: 240px; width: 100%; object-fit: cover; transition: transform 0.2s; }
.msg-image:hover img { transform: scale(1.02); }
.msg-body { font-size: 13.5px; line-height: 1.45; white-space: pre-wrap; word-break: break-word; }
.msg-translated { display: inline-flex; align-items: center; gap: 5px; margin-top: 4px; padding: 0; border: 0; background: none; font-size: 11px; font-weight: 600; color: #6b7280; cursor: pointer; text-decoration: underline; text-underline-offset: 2px; }
.msg-translated i { font-size: 12px; }
.lang-pill { display: flex; width: fit-content; max-width: 100%; align-items: center; gap: 5px; margin-top: 4px; padding: 2px 8px; border-radius: 999px; background: #eef6f1; color: #2D7A4F; font-size: 11px; font-weight: 600; }
.msg-time { font-size: 10px; opacity: 0.65; margin-top: 4px; text-align: right; }

/* ─── Composer ─────────────────────────────────────── */
.chat-composer { border-top: 1px solid #f0f0f0; }
.image-preview-bar { padding: 10px 16px 0; }
.image-preview { position: relative; display: inline-block; }
.image-preview img { max-height: 80px; border-radius: 10px; border: 1px solid #e5e7eb; }
.remove-preview {
  position: absolute; top: -8px; right: -8px;
  width: 22px; height: 22px; border-radius: 50%;
  border: none; background: #ef4444; color: #fff; cursor: pointer;
  font-size: 11px; display: flex; align-items: center; justify-content: center;
}
.chat-input { display: flex; align-items: center; gap: 10px; padding: 14px 16px; }
.attach-btn {
  width: 40px; height: 40px; border-radius: 50%;
  background: #f3f4f6; color: #4b5563;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer; flex-shrink: 0; transition: background 0.15s;
}
.attach-btn:hover { background: #e5e7eb; }
.attach-btn.disabled { opacity: 0.5; cursor: not-allowed; }
.chat-input input[type="text"] { flex: 1; border: 1px solid #d1d5db; border-radius: 999px; padding: 10px 16px; font-size: 14px; outline: none; }
.chat-input input[type="text"]:focus { border-color: #2D7A4F; }
.send-btn { border: none; background: #2D7A4F; color: #fff; width: 44px; height: 44px; border-radius: 50%; cursor: pointer; flex-shrink: 0; }
.send-btn:disabled { background: #cbd5e1; cursor: not-allowed; }

/* ─── Lightbox ─────────────────────────────────────── */
.lightbox {
  position: fixed; inset: 0; z-index: 1000;
  background: rgba(0,0,0,0.85);
  display: flex; align-items: center; justify-content: center;
  padding: 40px;
}
.lightbox img { max-width: 90vw; max-height: 90vh; border-radius: 10px; }
.lightbox-close {
  position: absolute; top: 24px; right: 28px;
  background: rgba(255,255,255,0.15); color: #fff; border: none;
  width: 44px; height: 44px; border-radius: 50%; cursor: pointer; font-size: 18px;
}
.lightbox-close:hover { background: rgba(255,255,255,0.28); }

.mobile-back { display: none; }

/* มือถือ/แท็บเล็ตแนวตั้ง: สองช่องข้างกันบีบจนอ่านไม่ออก — แสดงรายการก่อน
   แตะแล้วเปิดรายละเอียดเต็มจอ มีปุ่มย้อนกลับที่หัว */
@media (max-width: 1023.98px) {
  .chat-page {
    flex-direction: row;
    height: calc(100vh - 96px - env(safe-area-inset-bottom));
    height: calc(100dvh - 96px - env(safe-area-inset-bottom));
    gap: 0;
  }

  .chat-sidebar { width: 100%; max-height: none; }
  .chat-page.has-active .chat-sidebar { display: none; }
  .chat-page:not(.has-active) .chat-main { display: none; }
  .chat-main { min-height: 0; }

  .mobile-back { display: inline-flex; flex-shrink: 0; }

  .chat-header { padding: 10px 12px; gap: 8px; flex-wrap: wrap; }
  .chat-header-info { min-width: 0; flex: 1 1 auto; }
}

@media (max-width: 1023.98px) {
  /* ปุ่มย้อนกลับมาแทนรูปปก — ที่ว่างเหลือให้ชื่อห้อง; สถานะเรียลไทม์เหลือแค่จุดสี */
  .header-thumb { display: none; }
  .ws-pill { font-size: 0; gap: 0; padding: 6px; }
}
</style>
