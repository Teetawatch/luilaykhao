<template>
  <div class="min-h-[calc(100vh-4rem)] flex items-center justify-center px-5 py-10 bg-sand/20">
    <!-- ปลายทางของ QR เข้าสู่ระบบเมื่อเครื่องที่สแกนไม่ได้เปิดแอปให้ (ยังไม่มีแอป
         หรือสแกนด้วยแอปอื่น) — การอนุญาตต้องทำในแอปที่ล็อกอินอยู่เท่านั้น -->
    <div class="w-full max-w-sm bg-white rounded-3xl border border-sand-dark/30 p-6 text-center">
      <div class="w-14 h-14 rounded-full bg-accent/10 flex items-center justify-center mx-auto mb-4">
        <i class="fa-solid fa-qrcode text-accent text-2xl"></i>
      </div>
      <h1 class="font-anuphan text-2xl font-bold text-text-dark mb-2">{{ $t('เข้าสู่ระบบบนคอมพิวเตอร์') }}</h1>
      <p class="text-sm text-text-muted leading-relaxed mb-6">
        {{ $t('QR นี้ใช้กับแอปลุยเลเขาเท่านั้น เปิดแอปที่เข้าสู่ระบบไว้ แล้วกดอนุญาตในแอป') }}
      </p>

      <a :href="appLink" class="w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl bg-accent text-white font-bold">
        <i class="fa-solid fa-mobile-screen-button"></i>{{ $t('เปิดในแอปลุยเลเขา') }}
      </a>
      <a v-if="storeUrl" :href="storeUrl" target="_blank" rel="noopener"
        class="mt-2 w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl border border-accent text-accent font-bold">
        <i class="fa-solid fa-download"></i>{{ $t('ยังไม่มีแอป? ดาวน์โหลดฟรี') }}
      </a>

      <p class="mt-6 text-[12px] text-text-muted leading-relaxed">
        <i class="fa-solid fa-shield-halved mr-1"></i>{{ $t('ไม่ได้เป็นคนเปิดหน้าเข้าสู่ระบบบนคอมพิวเตอร์เอง? ปิดหน้านี้ได้เลย อย่ากดอนุญาต') }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { storeUrlForThisDevice } from '../lib/appLinks';

const route = useRoute();
const id = String(route.params.id || '').replace(/[^A-Za-z0-9]/g, '');
const appLink = computed(() => `luilaykhao://qr-login/${id}`);
const storeUrl = storeUrlForThisDevice();
</script>
