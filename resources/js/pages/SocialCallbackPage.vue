<template>
  <div class="min-h-screen flex items-center justify-center bg-sand/20 px-6">
    <div class="text-center max-w-sm">
      <div v-if="state === 'working'" class="space-y-4">
        <i class="fa-solid fa-circle-notch fa-spin text-4xl text-accent"></i>
        <p class="text-text-muted font-anuphan">{{ $t('กำลังเข้าสู่ระบบ...') }}</p>
      </div>
      <!-- หน้าต่างเล็กปิดตัวเองไม่ได้ (บางเบราว์เซอร์) — หน้าเดิมไปต่อแล้ว บอกให้ปิดเอง -->
      <div v-else-if="state === 'popup-done'" class="space-y-4">
        <i class="fa-solid fa-circle-check text-4xl text-accent"></i>
        <p class="text-text-dark font-anuphan font-bold">{{ ok ? $t('เข้าสู่ระบบเรียบร้อย') : $t('ยังไม่ได้เข้าสู่ระบบ') }}</p>
        <p class="text-sm text-text-muted">{{ $t('ปิดหน้าต่างนี้แล้วกลับไปที่หน้าเดิมได้เลย') }}</p>
        <button type="button" class="text-accent hover:underline text-sm font-semibold" @click="closeWindow">{{ $t('ปิดหน้าต่าง') }}</button>
      </div>
      <div v-else class="space-y-4">
        <i class="fa-solid fa-circle-exclamation text-4xl text-red-500"></i>
        <p class="text-red-700 font-anuphan">{{ errorMsg }}</p>
        <router-link to="/login" class="text-accent hover:underline text-sm">{{ $t('กลับสู่หน้าเข้าสู่ระบบ') }}</router-link>
      </div>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { onMounted, ref } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { consumeReturnPath, reportPopupResult } from '../lib/socialAuth';
import { safeRedirect } from '../lib/safeRedirect';

const router = useRouter();
const route = useRoute();
const auth = useAuthStore();
const state = ref('working'); // working | popup-done | error
const errorMsg = ref('');
const ok = ref(false);

// หน้าต่างเล็กที่หน้าต่างเข้าสู่ระบบเปิดไว้ (หลังบ้านใส่ popup=1 มาให้)
const isPopup = route.query.popup === '1';

function closeWindow() {
  window.close();
}

function finishPopup(result) {
  reportPopupResult(result);
  ok.value = result.status === 'success';
  window.close();
  // ยังอยู่ = ปิดเองไม่ได้
  setTimeout(() => { state.value = 'popup-done'; }, 300);
}

onMounted(() => {
  const { token, user: userParam, error, message } = route.query;

  if (error || !token || !userParam) {
    if (isPopup) {
      finishPopup({
        status: error === 'social_auth_cancelled' ? 'cancelled' : 'error',
        message: message || $t('การเข้าสู่ระบบผ่าน Social ล้มเหลว กรุณาลองใหม่อีกครั้ง'),
      });
      return;
    }
    state.value = 'error';
    errorMsg.value = $t('การเข้าสู่ระบบผ่าน Social ล้มเหลว กรุณาลองใหม่อีกครั้ง');
    return;
  }

  try {
    const user = JSON.parse(userParam);
    auth.setAuth({ user, token });
  } catch {
    if (isPopup) {
      finishPopup({ status: 'error', message: $t('เกิดข้อผิดพลาดในการประมวลผลข้อมูล กรุณาลองใหม่อีกครั้ง') });
      return;
    }
    state.value = 'error';
    errorMsg.value = $t('เกิดข้อผิดพลาดในการประมวลผลข้อมูล กรุณาลองใหม่อีกครั้ง');
    return;
  }

  if (isPopup) {
    finishPopup({ status: 'success' });
    return;
  }

  // ไปทั้งหน้า (มือถือ) — กลับไปหน้าที่ลูกค้าอยู่ก่อนกดเข้าสู่ระบบ
  router.replace(consumeReturnPath() || safeRedirect(route.query.redirect, '/'));
});
</script>
