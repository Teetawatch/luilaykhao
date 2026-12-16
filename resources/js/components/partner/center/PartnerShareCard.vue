<template>
  <!-- โค้ด + ลิงก์หลักของพาร์ทเนอร์ — แชร์/คัดลอกได้ในแตะเดียว -->
  <section class="pc-card p-5">
    <div class="flex items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="pc-eyebrow">{{ partner.kind === 'creator' ? 'โค้ดครีเอเตอร์' : 'โค้ดพาร์ทเนอร์' }}</p>
        <div class="mt-1 flex items-center gap-2">
          <span class="text-[28px] font-black leading-none tracking-[0.12em] text-[var(--color-primary)]">{{ partner.code }}</span>
          <button class="pc-icon-btn" :title="copied === 'code' ? 'คัดลอกแล้ว' : 'คัดลอกโค้ด'" @click="copy(partner.code, 'code')">
            <span class="material-symbols-rounded text-[18px]">{{ copied === 'code' ? 'check' : 'content_copy' }}</span>
          </button>
        </div>
        <p class="mt-1.5 text-[13px] text-[#5B6B63]">ลูกค้ากรอกโค้ดนี้ตอนจอง หรือกดลิงก์ของคุณ = นับเป็นยอดของคุณ</p>
      </div>
      <span class="shrink-0 rounded-full bg-[var(--color-accent-tint)] px-3 py-1 text-[13px] font-bold text-[var(--color-accent)]">คอมมิชชัน {{ partner.rate_label }}</span>
    </div>

    <div class="mt-4 flex items-center gap-2 rounded-xl border border-[#E3E8E5] bg-[#F7F9F8] py-1.5 pl-3 pr-1.5">
      <span class="material-symbols-rounded text-[18px] text-[#8A9A92]">link</span>
      <span class="min-w-0 flex-1 truncate text-[14px] text-[#2C4A3A]">{{ partner.share_url }}</span>
      <button class="pc-btn pc-btn--solid !py-1.5" @click="copyMain">{{ copied === 'url' ? 'คัดลอกแล้ว' : 'คัดลอก' }}</button>
    </div>

    <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-2 2xl:grid-cols-4">
      <button class="pc-share" @click="nativeShare">
        <span class="material-symbols-rounded text-[20px] text-[var(--color-accent)]">ios_share</span>แชร์
      </button>
      <button class="pc-share" @click="shareTo('line', partner.share_url)">
        <span class="pc-brand bg-[#06C755]">L</span>LINE
      </button>
      <button class="pc-share" @click="shareTo('facebook', partner.share_url)">
        <span class="pc-brand bg-[#1877F2]">f</span>Facebook
      </button>
      <button v-if="partner.liff_url" class="pc-share" @click="copyLiff">
        <span class="material-symbols-rounded text-[20px] text-[#06C755]">{{ copied === 'liff' ? 'check' : 'chat' }}</span>ลิงก์ LINE จอง
      </button>
      <button v-else class="pc-share" @click="$emit('build-link')">
        <span class="material-symbols-rounded text-[20px] text-[var(--color-accent)]">add_link</span>ลิงก์ใหม่
      </button>
    </div>
  </section>
</template>

<script setup>
import { logShare, shareTo, useCopy } from '../../../lib/partnerFormat';
import { useToast } from '../../../lib/toast';

const props = defineProps({ partner: { type: Object, required: true } });
defineEmits(['build-link']);

const toast = useToast();
const { copied, copy } = useCopy((m) => toast.error(m));

function copyMain() {
  copy(props.partner.share_url, 'url');
  logShare('copy');
}

function copyLiff() {
  copy(props.partner.liff_url, 'liff');
  logShare('line');
}

async function nativeShare() {
  const url = props.partner.share_url;
  if (navigator.share) {
    try {
      await navigator.share({ title: 'ทริปเที่ยวกับลุยเลเขา', url });
      logShare('other');
    } catch {
      // ผู้ใช้กดยกเลิก
    }
    return;
  }
  copyMain();
}
</script>
