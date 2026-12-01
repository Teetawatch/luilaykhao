<template>
  <div class="qr-login text-center">
    <p class="font-bold text-text-dark mb-1">{{ $t('สแกนเพื่อเข้าสู่ระบบ') }}</p>
    <p class="text-xs text-text-muted mb-4 leading-relaxed">{{ $t('ใช้แอปลุยเลเขาในมือถือ หรือกล้องมือถือสแกน') }}</p>

    <div class="relative mx-auto w-[200px] h-[200px] rounded-2xl border border-[#E2E6E4] bg-white p-2.5">
      <img v-if="qrImage" :src="qrImage" alt="" class="w-full h-full" :class="{ 'opacity-15': overlay }" />
      <div v-else class="w-full h-full flex items-center justify-center">
        <i class="fa-solid fa-circle-notch fa-spin text-accent text-xl"></i>
      </div>

      <!-- สแกนแล้ว รอกดอนุญาตในแอป -->
      <div v-if="status === 'scanned'" class="absolute inset-0 flex flex-col items-center justify-center gap-2 px-4">
        <span class="w-12 h-12 rounded-full bg-accent/10 flex items-center justify-center">
          <i class="fa-solid fa-mobile-screen-button text-accent text-xl"></i>
        </span>
        <p class="text-sm font-bold text-text-dark">{{ $t('สแกนแล้ว') }}</p>
        <p class="text-xs text-text-muted">{{ $t('กดอนุญาตในแอปเพื่อเข้าสู่ระบบ') }}</p>
      </div>

      <!-- หมดอายุบ่อยแล้วไม่มีใครสแกน / ถูกปฏิเสธ / ติดต่อเซิร์ฟเวอร์ไม่ได้ — กดขอใหม่ -->
      <button v-else-if="stopped" type="button" @click="restart"
        class="absolute inset-0 flex flex-col items-center justify-center gap-2 px-4 rounded-2xl">
        <span class="w-12 h-12 rounded-full bg-accent text-white flex items-center justify-center">
          <i class="fa-solid fa-rotate-right text-lg"></i>
        </span>
        <p class="text-sm font-bold text-text-dark">{{ stopMessage }}</p>
        <p class="text-xs text-accent font-semibold">{{ $t('กดเพื่อรับ QR ใหม่') }}</p>
      </button>
    </div>

    <!-- นับถอยหลัง 30 วินาที แล้วเปลี่ยน QR ให้เอง -->
    <div v-if="status === 'pending' && !stopped" class="mt-3 flex items-center justify-center gap-2 text-xs text-text-muted">
      <span class="relative w-24 h-1 rounded-full bg-sand-dark overflow-hidden">
        <span class="absolute inset-y-0 left-0 bg-accent transition-[width] duration-1000 ease-linear"
          :style="{ width: `${(secondsLeft / ttl) * 100}%` }"></span>
      </span>
      {{ $t('QR ใหม่ใน {seconds} วินาที', { seconds: secondsLeft }) }}
    </div>

    <p class="mt-4 text-[11px] text-text-muted leading-relaxed">
      {{ $t('ในแอป: บัญชี → สแกนเข้าสู่ระบบบนคอมพิวเตอร์') }}
    </p>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import QRCode from 'qrcode';
import api from '../../lib/axios';
import { useAuthStore } from '../../stores/auth';
import { useSeatsStore } from '../../stores/seats';

const emit = defineEmits(['success']);
const auth = useAuthStore();

const POLL_MS = 1500;
// ไม่มีใครสแกนครบ 6 ใบ (3 นาที) = คนน่าจะเดินออกไปแล้ว หยุดถามเซิร์ฟเวอร์ รอให้กดเอง
const MAX_ROTATIONS = 6;

const ttl = ref(30);
const session = ref(null); // { id, secret, url, expires_in }
const qrImage = ref('');
const status = ref('pending');
const secondsLeft = ref(30);
const stopped = ref(false);
const stopReason = ref('idle');
let rotations = 0;
let pollTimer = null;
let tickTimer = null;
let expiresAt = 0;
let alive = true;

const overlay = computed(() => status.value === 'scanned' || stopped.value);
const stopMessage = computed(() => ({
  denied: $t('ปฏิเสธการเข้าสู่ระบบแล้ว'),
  error: $t('ติดต่อเซิร์ฟเวอร์ไม่ได้'),
}[stopReason.value] || $t('QR หมดอายุแล้ว')));

function clearTimers() {
  clearTimeout(pollTimer);
  clearInterval(tickTimer);
}

function stop(reason) {
  clearTimers();
  stopped.value = true;
  stopReason.value = reason;
}

async function fresh() {
  clearTimers();
  if (!alive) return;
  if (rotations >= MAX_ROTATIONS) return stop('idle');
  rotations += 1;

  try {
    const res = await api.post('/auth/qr-login');
    if (!alive) return;
    session.value = res.data.data;
    ttl.value = session.value.expires_in || 30;
    expiresAt = Date.now() + ttl.value * 1000;
    status.value = 'pending';
    qrImage.value = await QRCode.toDataURL(session.value.url, { margin: 1, width: 360, errorCorrectionLevel: 'M' });
  } catch {
    return stop('error');
  }

  tick();
  tickTimer = setInterval(tick, 1000);
  schedulePoll();
}

function tick() {
  secondsLeft.value = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
  // หมดเวลาแต่ยังไม่มีใครสแกน — ขอใบใหม่เลย ไม่ต้องรอคำตอบของรอบถามถัดไป
  if (secondsLeft.value === 0 && status.value === 'pending') fresh();
}

function schedulePoll() {
  clearTimeout(pollTimer);
  pollTimer = setTimeout(poll, POLL_MS);
}

async function poll() {
  if (!alive || !session.value) return;
  // แท็บอยู่เบื้องหลัง ไม่ต้องถามถี่ — กลับมาแล้วค่อยถามต่อ
  if (document.hidden) return schedulePoll();

  const { id, secret } = session.value;
  try {
    const res = await api.get(`/auth/qr-login/${id}`, { params: { secret } });
    if (!alive || session.value?.id !== id) return;
    const data = res.data.data || {};

    if (data.status === 'approved' && data.token) {
      clearTimers();
      auth.setAuth({ user: data.user, token: data.token });
      useSeatsStore().restoreCountdown();
      emit('success');
      return;
    }
    if (data.status === 'denied') return stop('denied');
    if (data.status === 'expired') {
      // หมดระหว่างรอกดอนุญาต — ใบใหม่ให้สแกนอีกรอบ
      if (status.value === 'scanned') rotations = 0;
      return fresh();
    }
    if (data.status === 'scanned' && status.value !== 'scanned') {
      status.value = 'scanned';
      clearInterval(tickTimer);
    }
  } catch {
    // เน็ตสะดุดครั้งเดียวไม่ต้องหยุด ถามใหม่รอบหน้า
  }
  schedulePoll();
}

function restart() {
  rotations = 0;
  stopped.value = false;
  fresh();
}

onMounted(fresh);
onBeforeUnmount(() => {
  alive = false;
  clearTimers();
});
</script>
