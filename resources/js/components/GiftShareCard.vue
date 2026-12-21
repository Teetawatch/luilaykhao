<template>
  <!-- การ์ดของขวัญในหน้ารายละเอียดการจอง — ผู้ให้: โค้ด + ลิงก์ไว้ส่งต่อ, ผู้รับ: การ์ดอวยพร
       โค้ด/ลิงก์มาจาก BookingResource.gift ซึ่งเปิดให้เฉพาะผู้ให้เท่านั้น (ตรงกับ _GiftCard ในแอป) -->
  <section v-if="gift" class="gift-share rounded-[2rem] border border-accent/15 bg-white overflow-hidden">
    <div class="gift-share__head px-5 sm:px-6 pt-5 pb-4 flex items-start gap-3">
      <span class="w-11 h-11 rounded-2xl bg-accent text-white flex items-center justify-center shrink-0">
        <span class="material-symbols-rounded text-[24px]" style="font-variation-settings:'FILL' 1">redeem</span>
      </span>
      <div class="min-w-0 flex-1">
        <p class="text-[12px] font-bold text-accent">{{ gift.viewer_is_giver ? $t('ของขวัญที่คุณส่ง') : $t('ของขวัญจาก {name}', { name: gift.from_name || $t('เพื่อนของคุณ') }) }}</p>
        <h3 class="text-lg font-extrabold text-gray-900 leading-snug truncate">
          {{ gift.viewer_is_giver ? $t('ถึง {name}', { name: recipientName }) : tripTitle }}
        </h3>
      </div>
      <span v-if="gift.claimed" class="shrink-0 inline-flex items-center gap-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-100 px-2.5 py-1 text-xs font-bold">
        <span class="material-symbols-rounded text-[15px]">check_circle</span>{{ $t('รับแล้ว') }}
      </span>
    </div>

    <p v-if="gift.message" class="mx-5 sm:mx-6 mb-4 rounded-2xl bg-accent-tint/60 px-4 py-3 text-sm text-gray-700 leading-relaxed italic">
      “{{ gift.message }}”
    </p>

    <!-- ผู้ให้ ยังไม่มีคนรับ -->
    <div v-if="gift.viewer_is_giver && !gift.claimed" class="px-5 sm:px-6 pb-5 space-y-3">
      <p v-if="!gift.is_fully_paid" class="flex items-start gap-2 rounded-2xl bg-amber-50 border border-amber-100 px-4 py-3 text-sm font-semibold text-amber-800">
        <span class="material-symbols-rounded text-[18px] shrink-0 mt-px">schedule</span>
        <span>{{ $t('ชำระเงินให้ครบก่อน แล้วโค้ดของขวัญจะพร้อมส่งให้ผู้รับ') }}</span>
      </p>

      <div v-if="gift.code" class="flex items-center gap-3 rounded-2xl border border-dashed border-accent/40 bg-accent-tint/40 px-4 py-3">
        <div class="min-w-0 flex-1">
          <p class="text-[11px] font-bold text-gray-500">{{ $t('โค้ดของขวัญ') }}</p>
          <p class="font-mono text-2xl font-black tracking-[0.18em] text-accent-mid">{{ gift.code }}</p>
        </div>
        <button type="button" @click="copy(gift.code, $t('คัดลอกโค้ดของขวัญแล้ว'))"
          class="shrink-0 inline-flex items-center gap-1.5 h-10 px-3.5 rounded-xl bg-white border border-gray-200 text-sm font-bold text-gray-700 hover:border-accent/40 hover:text-accent transition-colors">
          <span class="material-symbols-rounded text-[18px]">content_copy</span>{{ $t('คัดลอก') }}
        </button>
      </div>

      <div v-if="gift.is_fully_paid && (gift.share_url || gift.code)" class="grid grid-cols-2 gap-2">
        <button type="button" @click="share"
          class="col-span-2 sm:col-span-1 inline-flex items-center justify-center gap-2 h-11 rounded-xl bg-accent text-white text-sm font-bold hover:bg-accent-mid transition-colors">
          <span class="material-symbols-rounded text-[19px]">ios_share</span>{{ $t('ส่งของขวัญให้ผู้รับ') }}
        </button>
        <a :href="lineShareUrl" target="_blank" rel="noopener"
          class="inline-flex items-center justify-center gap-2 h-11 rounded-xl bg-[#06C755] text-white text-sm font-bold hover:opacity-90 transition-opacity">
          <span class="material-symbols-rounded text-[19px]">chat</span>{{ $t('ส่งทาง LINE') }}
        </a>
        <button v-if="gift.share_url" type="button" @click="copy(gift.share_url, $t('คัดลอกลิงก์แล้ว'))"
          class="inline-flex items-center justify-center gap-2 h-11 rounded-xl bg-white border border-gray-200 text-sm font-bold text-gray-700 hover:border-accent/40 hover:text-accent transition-colors">
          <span class="material-symbols-rounded text-[19px]">link</span>{{ $t('คัดลอกลิงก์') }}
        </button>
      </div>

      <p class="text-xs text-gray-500 leading-relaxed">{{ $t('ผู้รับเปิดลิงก์แล้วกดรับบนเว็บไซต์ หรือกรอกโค้ดในแอป (โปรไฟล์ → รับของขวัญ) ทริปจะย้ายไปอยู่ในบัญชีของผู้รับ') }}</p>
    </div>

    <p v-else-if="gift.claimed && gift.viewer_is_giver" class="px-5 sm:px-6 pb-5 text-sm font-semibold text-emerald-700">
      {{ $t('ผู้รับกดรับของขวัญเรียบร้อยแล้ว ทริปนี้เป็นของผู้รับแล้ว 🎉') }}
    </p>
  </section>
</template>

<script setup>
import { computed } from 'vue';
import { $t, DATE_LOCALE } from '@/i18n';
import { useToast } from '../lib/toast';

const props = defineProps({
  booking: { type: Object, required: true },
});

const toast = useToast();

const gift = computed(() => props.booking?.gift || null);
const tripTitle = computed(() => props.booking?.schedule?.trip?.title || '');
// ก่อนกดรับ ผู้เดินทางคนแรกคือชื่อผู้รับที่ผู้ให้พิมพ์ไว้ตอนซื้อ
const recipientName = computed(() => {
  const first = props.booking?.passengers?.[0];
  return first?.nickname || first?.name || $t('ผู้รับ');
});

const departureText = computed(() => {
  const date = props.booking?.schedule?.departure_date;
  return date ? new Date(date).toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short', year: 'numeric' }) : '';
});

// ข้อความเดียวกับปุ่มแชร์ในแอป (_GiftCard._shareMessage)
const shareText = computed(() => {
  const g = gift.value || {};
  return [
    $t('🎁 {from} ส่งของขวัญให้คุณ!', { from: g.from_name || $t('เพื่อนของคุณ') }),
    $t('ทริป "{title}" เดินทาง {date}', { title: tripTitle.value, date: departureText.value }),
    g.message ? `"${g.message}"` : null,
    '',
    g.share_url ? `${$t('เปิดของขวัญที่นี่:')}\n${g.share_url}` : $t('เปิดแอป → โปรไฟล์ → รับของขวัญ'),
    g.code ? $t('โค้ดของขวัญ: {code}', { code: g.code }) : null,
  ].filter((line) => line !== null).join('\n');
});

const lineShareUrl = computed(() => `https://line.me/R/msg/text/?${encodeURIComponent(shareText.value)}`);

async function copy(text, message) {
  try {
    await navigator.clipboard.writeText(text);
    toast.success(message);
  } catch {
    toast.error($t('คัดลอกไม่สำเร็จ'));
  }
}

async function share() {
  if (navigator.share) {
    try {
      await navigator.share({ title: $t('ของขวัญทริปเดินทาง 🎁'), text: shareText.value });
      return;
    } catch (e) {
      if (e?.name === 'AbortError') return;
    }
  }
  copy(shareText.value, $t('คัดลอกข้อความของขวัญแล้ว วางส่งให้ผู้รับได้เลย'));
}
</script>
