<template>
  <div class="partner-field">
    <!-- ยังเช็คอยู่ — ไม่โชว์อะไรเลย (เดิมโชว์ "มีรหัส?" ก่อน แล้วค่อยเปลี่ยนเป็นชื่อ ลูกค้าที่มาจากลิงก์เห็นว่าถามรหัสซ้ำ) -->
    <template v-if="!ready"></template>

    <!-- รู้แล้วว่าใครแนะนำ (จากลิงก์ / บัญชี / ที่พิมพ์) — ไม่ต้องกรอกอะไร -->
    <div v-else-if="partner" class="flex items-center justify-between gap-3 rounded-xl border border-[var(--color-accent-tint)] bg-[#F2F8F4] px-4 py-3">
      <div class="flex min-w-0 items-center gap-2 text-sm">
        <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">handshake</span>
        <span class="min-w-0">
          <span class="block truncate font-bold text-[var(--color-primary)]">{{ $t('แนะนำโดย {display_name}', { display_name: partner.display_name }) }}</span>
          <span v-if="!typed" class="block truncate text-xs text-[var(--color-text-muted)]">{{ $t('จากลิงก์ที่คุณเปิด — ไม่ต้องกรอกรหัส') }}</span>
        </span>
      </div>
      <!-- เอาออกได้เฉพาะรหัสที่ลูกค้าพิมพ์เอง (พิมพ์ผิดคน) — มาจากลิงก์ไม่ต้องมีปุ่ม -->
      <button v-if="typed" type="button" class="shrink-0 text-xs font-bold text-gray-400 hover:text-red-500" @click="remove">{{ $t('เอาออก') }}</button>
    </div>

    <button v-else-if="!open" type="button" class="text-xs font-bold text-gray-500 underline-offset-2 hover:text-accent hover:underline" @click="open = true">
      {{ $t('มีรหัสผู้แนะนำ/พาร์ทเนอร์?') }}
    </button>

    <div v-else class="space-y-1">
      <div class="flex gap-2">
        <input v-model="input" type="text" maxlength="20" :placeholder="$t('รหัสผู้แนะนำ')"
          class="min-w-0 flex-1 rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm font-bold uppercase text-gray-900 outline-none focus:border-accent"
          @keyup.enter="check" />
        <button type="button" :disabled="loading || !input.trim()" class="shrink-0 rounded-xl bg-gray-900 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50" @click="check">
          {{ $t('ตรวจสอบ') }}
        </button>
      </div>
      <p v-if="error" class="text-xs font-bold text-red-500">{{ error }}</p>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { onMounted, ref } from 'vue';
import api from '../lib/axios';
import { forgetPartnerCode, rememberPartnerCode, storedPartnerRef } from '../lib/partnerRef';
import { useAuthStore } from '../stores/auth';

// พาร์ทเนอร์ช่วยขาย — ใครแนะนำใบจองนี้: โค้ดจากลิงก์ที่จำไว้ในเครื่อง หรือคลิกลิงก์ที่จำไว้กับบัญชี
// (GET partners/check ไม่ส่ง code = ถามจากบัญชี) หรือให้ลูกค้าพิมพ์เอง ส่วนลดไม่มี มีไว้ให้คอมไปถึงคนที่แนะนำ
// หน้าจองอ่านโค้ดจาก storedPartnerRef() ตอนกดจอง · มาจากบัญชีไม่ต้องส่งอะไร เซิร์ฟเวอร์ผูกเองตอนจอง

const auth = useAuthStore();
const ready = ref(false);
const partner = ref(null);
const typed = ref(false);
const open = ref(false);
const input = ref('');
const loading = ref(false);
const error = ref('');

async function lookup(code) {
  const res = await api.get('/partners/check', { params: code ? { code } : {} });
  return res.data?.data?.valid ? res.data.data : null;
}

async function check() {
  if (loading.value) return;
  loading.value = true;
  error.value = '';
  try {
    const found = await lookup(input.value.trim());
    // ไม่พบ หรือเป็นพาร์ทเนอร์จากบัญชี (แปลว่ารหัสที่พิมพ์ใช้ไม่ได้)
    if (!found || found.source !== 'code') {
      error.value = $t('ไม่พบรหัสนี้ ลองตรวจตัวสะกดอีกครั้ง');
      return;
    }
    rememberPartnerCode(found.code, 'code');
    partner.value = found;
    typed.value = true;
  } catch {
    error.value = $t('ตรวจสอบรหัสไม่สำเร็จ ลองใหม่อีกครั้ง');
  } finally {
    loading.value = false;
  }
}

function remove() {
  forgetPartnerCode();
  partner.value = null;
  typed.value = false;
  input.value = '';
}

onMounted(async () => {
  const stored = storedPartnerRef();
  if (!stored && !auth.isLoggedIn) {
    ready.value = true;
    return;
  }
  try {
    const found = await lookup(stored?.code);
    // โค้ดที่จำไว้หยุดใช้ไปแล้ว (หรือเป็นของตัวเอง) ไม่ต้องจำต่อ
    if (stored && found?.source !== 'code') forgetPartnerCode();
    partner.value = found;
    typed.value = !!found && found.source === 'code' && stored?.source === 'code';
  } catch {
    // เน็ตหลุด — ยังส่งโค้ดไปกับการจองตามเดิม ให้เซิร์ฟเวอร์ตัดสิน · ไม่ถามรหัสซ้ำ
    if (stored) partner.value = { code: stored.code, display_name: stored.code };
    typed.value = stored?.source === 'code';
  } finally {
    ready.value = true;
  }
});
</script>
